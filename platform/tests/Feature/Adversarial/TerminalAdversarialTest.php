<?php

namespace Tests\Feature\Adversarial;

use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\TerminalActivationKey;
use App\Services\Payments\TestPayments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/**
 * The terminal is set up by shop staff on an Android device with a Japanese keyboard: the activation
 * screen must take what that keyboard types. The rest of the API must refuse odd values with a 4xx.
 */
class TerminalAdversarialTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private const API = '/api/terminal/v1';

    private const PW = 'correct-horse-42';

    private MerchantUser $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '店主', 'email' => 'owner@shop.example', 'password' => self::PW]);
    }

    private function activate(array $body)
    {
        Cache::flush();   // the per-minute activation limit is tested separately

        return $this->flushHeaders()->postJson(self::API.'/activate', $body + ['serial' => 'Z108-'.random_int(1000, 9999), 'app_version' => '2.0.0']);
    }

    private function token(): string
    {
        return $this->activate(['activation_key' => TerminalActivationKey::issue($this->merchant), 'login' => 'M-0001', 'password' => self::PW])
            ->assertCreated()->json('token');
    }

    /** Login, password and key typed with a Japanese keyboard, or copied with spaces, still activate. */
    public function test_activation_takes_what_a_japanese_keyboard_types(): void
    {
        $cases = [
            [fn ($k) => $k, 'Ｍ－０００１', self::PW],
            [fn ($k) => strtolower($k), 'mー0001', 'ｃｏｒｒｅｃｔ－ｈｏｒｓｅ－４２'],
            [fn ($k) => ' '.str_replace('-', ' ', $k).' ', ' owner@shop.example ', 'correctーhorseー42'],
            [fn ($k) => str_replace('-', '', $k), 'ＯＷＮＥＲ＠ＳＨＯＰ．ＥＸＡＭＰＬＥ', self::PW.' '],
            [fn ($k) => mb_convert_kana(str_replace('-', 'ー', $k), 'R'), 'M-0001', self::PW],
            [fn ($k) => strtolower(str_replace('-', '－', $k)), "M-0001\u{3000}", self::PW],
        ];
        foreach ($cases as $i => [$garble, $login, $pw]) {
            $key = TerminalActivationKey::issue($this->merchant);
            $r = $this->activate(['activation_key' => $garble($key), 'login' => $login, 'password' => $pw]);
            $this->assertSame(201, $r->getStatusCode(), "#$i ".$r->getContent());
            $this->assertNotNull(TerminalActivationKey::latest('id')->first()->used_at, "#$i key used");
        }
        // Loosening does not let a wrong key, login or password through.
        $key = TerminalActivationKey::issue($this->merchant);
        foreach ([
            ['activation_key' => substr($key, 0, -1).(str_ends_with($key, 'A') ? 'B' : 'A'), 'login' => 'M-0001', 'password' => self::PW],
            ['activation_key' => $key.'X', 'login' => 'M-0001', 'password' => self::PW],
            ['activation_key' => $key, 'login' => 'M-0002', 'password' => self::PW],
            ['activation_key' => $key, 'login' => 'M-0001', 'password' => 'correct horse 42'],
            ['activation_key' => $key, 'login' => 'M-0001', 'password' => 'CORRECT-HORSE-42'],
        ] as $i => $body) {
            $this->activate($body)->assertStatus(422)->assertJsonPath('error.code', 'activation_failed');
        }
        $this->assertNull(TerminalActivationKey::latest('id')->first()->used_at);
    }

    /** A suspended merchant or user cannot activate, and an active terminal is cut off at once. */
    public function test_suspension_blocks_activation_and_running_terminals(): void
    {
        $token = $this->token();
        $this->merchant->update(['status' => 'suspended']);
        $this->flushHeaders()->withToken($token)->getJson(self::API.'/config')->assertStatus(403)->assertJsonPath('error.code', 'merchant_suspended');
        $this->flushHeaders()->withToken($token)->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->assertStatus(403);
        $this->activate(['activation_key' => TerminalActivationKey::issue($this->merchant), 'login' => 'M-0001', 'password' => self::PW])->assertStatus(422);
        $this->merchant->update(['status' => 'active']);
        $this->owner->update(['status' => 'suspended']);
        $this->activate(['activation_key' => TerminalActivationKey::issue($this->merchant), 'login' => 'M-0001', 'password' => self::PW])->assertStatus(422);
    }

    /** Amounts in every odd shape: refused with 422, never a 5xx and never a payment. */
    public function test_payment_amounts_in_odd_shapes(): void
    {
        $token = $this->token();
        $before = Payment::count();
        foreach (['１０００', '1,000', '1000円', '¥1000', ' 1000x', '1e3', '0x3E8', '1000.5', '-1000', '0', '', 'NaN', 'Infinity', [1000], ['a' => 1], 10000001, 99999999999999999999] as $amount) {
            $r = $this->flushHeaders()->withToken($token)->postJson(self::API.'/payments', ['amount_jpy' => $amount, 'currency' => 'ETH']);
            $this->assertSame(422, $r->getStatusCode(), json_encode($amount).' → '.$r->getContent());
            $this->assertIsString($r->json('error.code') ?? $r->json('message'), json_encode($amount));
            $q = $this->flushHeaders()->withToken($token)->getJson(self::API.'/quote?'.http_build_query(['amount_jpy' => $amount]));
            $this->assertSame(422, $q->getStatusCode(), 'quote '.json_encode($amount).' → '.$q->getContent());
        }
        $this->assertSame($before, Payment::count());
        // The smallest and largest accepted amounts, and a numeric string the app might send.
        $this->flushHeaders()->withToken($token)->postJson(self::API.'/payments', ['amount_jpy' => 1, 'currency' => 'ETH'])->assertCreated();
        $this->flushHeaders()->withToken($token)->postJson(self::API.'/payments', ['amount_jpy' => '1500', 'currency' => 'ETH'])->assertCreated()->assertJsonPath('amount_jpy', 1500);
        // Currencies the merchant did not enable, unknown ones, odd case: a clean refusal, no payment left behind.
        $count = Payment::count();
        foreach (['DOGE', 'eth ', '<b>', "ETH\0", 'ＥＴＨ', ''] as $cur) {
            $r = $this->flushHeaders()->withToken($token)->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => $cur]);
            $this->assertContains($r->getStatusCode(), [201, 409, 422], json_encode($cur).' '.$r->getContent());
            if ($r->getStatusCode() === 201) {
                $this->assertSame('ETH', $r->json('currency'), json_encode($cur));
                $count++;
            }
        }
        $this->assertSame($count, Payment::count());
    }

    /** List and lookups with odd cursors and IDs. */
    public function test_list_and_lookups_with_odd_parameters(): void
    {
        $token = $this->token();
        $id = $this->flushHeaders()->withToken($token)->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->json('id');
        foreach (['starting_after[]=x', 'starting_after[a]=b', 'limit[]=5', 'limit=-5', 'limit=99999', 'limit=abc', 'starting_after='.str_repeat('x', 3000)] as $qs) {
            $r = $this->flushHeaders()->withToken($token)->getJson(self::API.'/payments?'.$qs);
            $this->assertLessThan(500, $r->getStatusCode(), "$qs → ".mb_substr((string) $r->getContent(), 0, 300));
        }
        $this->flushHeaders()->withToken($token)->getJson(self::API.'/payments?limit=99999')->assertOk();
        foreach (['../'.$id, strtolower($id), $id.' ', '%00', str_repeat('9', 500)] as $bad) {
            $r = $this->flushHeaders()->withToken($token)->getJson(self::API.'/payments/'.rawurlencode($bad));
            $this->assertContains($r->getStatusCode(), [404], $bad);
        }
    }

    /** Cancelling twice, or after the money arrived, answers with the payment and never changes a received one. */
    public function test_cancel_after_cancel_and_after_money_arrived(): void
    {
        $token = $this->token();
        $id = $this->flushHeaders()->withToken($token)->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->json('id');
        $this->flushHeaders()->withToken($token)->postJson(self::API."/payments/$id/cancel")->assertOk()->assertJsonPath('status', 'canceled');
        $r = $this->flushHeaders()->withToken($token)->postJson(self::API."/payments/$id/cancel");
        $this->assertLessThan(500, $r->getStatusCode());
        $this->assertSame('canceled', Payment::where('public_id', $id)->value('status'));

        $id = $this->flushHeaders()->withToken($token)->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->json('id');
        $payment = Payment::where('public_id', $id)->first();
        app(TestPayments::class)->detect($payment->forceFill(['livemode' => false]), null, 'test');
        $r = $this->flushHeaders()->withToken($token)->postJson(self::API."/payments/$id/cancel");
        $this->assertContains($r->getStatusCode(), [409, 422], $r->getContent());
        $this->assertNotSame('canceled', $payment->fresh()->status);
    }
}
