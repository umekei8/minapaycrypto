<?php

namespace Tests\Feature\Portal;

use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\PaymentButton;
use App\Models\RateSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class PaymentButtonTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
    }

    private function button(array $over = []): PaymentButton
    {
        $this->actingAs($this->user, 'merchant')->post('/merchant/buttons', $over + ['title' => 'オリジナルTシャツ', 'amount_jpy' => 5500, 'display' => 'modal', 'return_url' => 'https://shop.example.com/thanks']);

        return PaymentButton::latest('id')->firstOrFail();
    }

    public function test_merchant_creates_a_button_and_gets_the_code(): void
    {
        $this->actingAs($this->user, 'merchant')->post('/merchant/buttons', ['title' => 'x', 'amount_jpy' => 0, 'display' => 'modal'])->assertSessionHasErrors('amount_jpy');
        $this->actingAs($this->user, 'merchant')->post('/merchant/buttons', ['title' => 'x', 'amount_jpy' => 100, 'display' => 'modal', 'return_url' => 'http://shop.example.com'])->assertSessionHasErrors('return_url');
        $b = $this->button();
        $this->assertMatchesRegularExpression('/^btn_[A-Za-z0-9]{10}$/', $b->number);
        $this->assertNotNull(AuditLog::where('action', 'payment_button.created')->first());
        $this->actingAs($this->user, 'merchant')->get('/merchant/buttons/'.$b->number)->assertOk()
            ->assertSee('/v1/button.js', false)->assertSee('data-button=&quot;'.$b->number.'&quot;', false);
        $this->actingAs($this->user, 'merchant')->get('/merchant/buttons')->assertOk()->assertSee($b->number)->assertSee('¥5,500');

        $this->actingAs($this->user, 'merchant')->put('/merchant/buttons/'.$b->number, ['title' => 'Tシャツ（白）', 'amount_jpy' => 6000, 'display' => 'page', 'return_url' => ''])->assertSessionHas('status');
        $this->assertSame(['Tシャツ（白）', 6000, 'page', null], [$b->fresh()->title, $b->fresh()->amount_jpy, $b->fresh()->display, $b->fresh()->return_url]);

        // the script and the config read by it from any site
        $this->get('/v1/button.js')->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=utf-8')->assertSee('minapay-button', false);
        $this->getJson('/b/'.$b->number.'/config')->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJson(['display' => 'page', 'url' => $b->url(), 'active' => true]);
    }

    public function test_other_merchants_cannot_open_the_button_settings(): void
    {
        $b = $this->button();
        $other = Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '他社', 'store_name' => '他社の店', 'industry' => 'retail',
            'usage' => 'both', 'representative' => 'x', 'email' => 'o@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC']]);
        $u = MerchantUser::create(['merchant_id' => $other->id, 'name' => 'x', 'email' => 'o@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($u, 'merchant')->get('/merchant/buttons/'.$b->number)->assertNotFound();
        $this->actingAs($u, 'merchant')->post('/merchant/buttons/'.$b->number.'/toggle')->assertNotFound();
    }

    public function test_each_click_is_a_new_payment_without_session_or_csrf(): void
    {
        $b = $this->button();
        $this->get('/b/'.$b->number)->assertOk()->assertSee('¥5,500')->assertSee('オリジナルTシャツ')->assertSee('/terms/user', false);
        $this->get('/b/btn_doesnotexi')->assertNotFound();

        // inside the merchant's site (iframe) the browser sends no cookie: posts work without a CSRF token
        $res = $this->post('/b/'.$b->number, ['currency' => 'BTC']);
        $p = Payment::firstOrFail();
        $res->assertRedirect('/pay/'.$p->public_id);
        $this->assertSame(['tag', $b->id, 5500, 'オリジナルTシャツ'], [$p->channel, $p->payment_button_id, $p->amount_jpy, $p->description]);
        $this->get('/pay/'.$p->public_id)->assertOk()->assertSee('bc1qtest');
        $this->post('/pay/'.$p->public_id.'/cancel')->assertRedirect('/b/'.$b->number);
        $this->post('/b/'.$b->number, ['currency' => 'BTC']);
        $this->assertSame(2, Payment::count());

        $q = Payment::latest('id')->first();
        $q->forceFill(['status' => 'confirmed', 'received_amount' => $q->crypto_amount, 'confirmed_at' => now()])->save();
        $this->get('/pay/'.$q->public_id)->assertOk()->assertSee('https://shop.example.com/thanks')->assertSee('target="_top"', false)
            ->assertSee('data-paid="'.$q->public_id.'"', false);
        $this->post('/pay/'.$q->public_id.'/receipt', ['email' => 'bad'])->assertRedirect('/pay/'.$q->public_id);
        $this->actingAs($this->user, 'merchant')->get('/merchant/buttons')->assertOk();
        $this->assertSame(1, PaymentButton::withCount(['payments as month_count' => fn ($x) => $x->where('status', 'confirmed')])->first()->month_count);
    }

    public function test_stopped_buttons_and_blockers(): void
    {
        $b = $this->button();
        $this->actingAs($this->user, 'merchant')->post('/merchant/buttons/'.$b->number.'/toggle')->assertSessionHas('status');
        $this->assertNotNull($b->fresh()->disabled_at);
        $this->get('/b/'.$b->number)->assertOk()->assertSee('現在このボタンではお支払いいただけません');
        $this->post('/b/'.$b->number, ['currency' => 'BTC'])->assertOk()->assertSee('このボタンでは現在お支払いいただけません');
        $this->getJson('/b/'.$b->number.'/config')->assertJson(['active' => false]);
        $this->assertSame(0, Payment::count());
        $this->actingAs($this->user, 'merchant')->post('/merchant/buttons/'.$b->number.'/toggle');
        // a currency without a fresh rate: the message is shown and no payment is left behind
        RateSnapshot::where('currency', 'BTC')->delete();
        Http::fake(['*' => Http::response('', 500)]);   // rate sources down (CI can reach the real ones)
        $this->post('/b/'.$b->number, ['currency' => 'BTC'])->assertOk()->assertSee('為替レートを取得できませんでした');
        $this->assertSame(0, Payment::count());
        $this->assertNull($b->fresh()->disabled_at);

        $this->merchant->update(['usage' => 'terminal']);
        $this->user->unsetRelation('merchant');
        $this->actingAs($this->user, 'merchant')->get('/merchant/buttons')->assertSee('オンライン決済のご利用がない契約です');
        $this->merchant->update(['usage' => 'online']);
        $this->user->unsetRelation('merchant');
        MerchantWallet::query()->delete();
        $this->actingAs($this->user, 'merchant')->post('/merchant/buttons', ['title' => 'y', 'amount_jpy' => 100, 'display' => 'page'])->assertSessionHas('error');
        $this->assertSame(1, PaymentButton::count());
    }
}
