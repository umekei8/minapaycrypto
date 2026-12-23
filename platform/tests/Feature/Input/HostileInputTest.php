<?php

namespace Tests\Feature\Input;

use App\Models\MerchantUser;
use App\Models\PaymentLink;
use App\Support\Input;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** Odd and hostile values in normalized fields: never a 5xx, never stored as something they are not. */
class HostileInputTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private const HOSTILE = ["\xff\xfe", "0\x0090", '1e3', '0x10', '١٢٣', '+1', '-0', '9999999999999999999999', "\u{202E}1000", '<script>1</script>',
        "1000\r\nBcc: x@y.z", '１０００．５', '1,0000', ',', '円', '¥', '－', '〒', 'T', ' ', "\u{3000}"];

    public function test_helpers_survive_anything(): void
    {
        $methods = ['email', 'phone', 'postal', 'website', 'url', 'digits', 'integer', 'decimal', 'coordinate', 'registrationNumber',
            'partnerCode', 'code', 'token', 'bankHolder', 'asciiList'];
        foreach ($methods as $m) {
            foreach ([...self::HOSTILE, str_repeat('１', 50000)] as $v) {
                $this->assertIsString(Input::{$m}($v), "$m");
            }
        }
        // Bidirectional overrides and zero-width characters are not part of any code.
        $this->assertSame('1000', Input::integer("\u{202E}1000\u{200B}"));
        $this->assertSame('M-0001', Input::partnerCode("\u{2066}M-0001\u{2069}"));
    }

    public function test_arrays_and_nesting_where_strings_are_expected_do_not_break_the_middleware(): void
    {
        Route::post('/_input_probe', fn () => response()->json(request()->all()))->middleware('web');
        $got = $this->withoutMiddleware(ValidateCsrfToken::class)->postJson('/_input_probe', [
            'phone' => ['０９０', ['x' => '１']], 'email' => null, 'amount_jpy' => 12, 'quantity' => true, 'lines' => '１，０００',
            'website' => ['ｅｘａｍｐｌｅ．ｃｏｍ'],
        ])->assertOk()->json();
        // Values inside an unexpected array are left for validation to reject as "not a string".
        $this->assertSame(['０９０', ['x' => '１']], $got['phone']);
        $this->assertSame([null, 12, true, '１，０００'], [$got['email'], $got['amount_jpy'], $got['quantity'], $got['lines']]);
    }

    public function test_hostile_amounts_on_a_real_form_are_refused_in_japanese(): void
    {
        Mail::fake();
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $u = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        foreach ([...array_diff(self::HOSTILE, ['+1', "\u{202E}1000"]), ['1000'], '0', '１０００００００１'] as $i => $bad) {   // "+1" is 1 yen; the bidi mark is dropped
            $this->travel(4)->seconds();   // stay under the route's 20-per-minute limit
            $r = $this->actingAs($u, 'merchant')->post('/merchant/links', ['amount_jpy' => $bad, 'title' => 't', 'honorific' => '様', 'expires' => '3d', 'reusable' => '0', 'action' => 'link']);
            $this->assertLessThan(500, $r->getStatusCode(), "#$i");
            $r->assertSessionHasErrors('amount_jpy');
            $this->assertMatchesRegularExpression('/金額/u', session('errors')->first('amount_jpy'), "#$i");
        }
        $this->assertSame(0, PaymentLink::count());
    }
}
