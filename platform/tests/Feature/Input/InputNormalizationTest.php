<?php

namespace Tests\Feature\Input;

use App\Http\Middleware\NormalizeInput;
use App\Support\Input;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The shared rules for what phone keyboards type, and the middleware that applies them by field name. */
class InputNormalizationTest extends TestCase
{
    public function test_each_kind_of_field(): void
    {
        $cases = [
            ['email', 'ＴＡＲＯ＠ｅｘａｍｐｌｅ．ｃｏｍ', 'TARO@example.com'],
            ['email', " taro @ example。com\u{200B}", 'taro@example.com'],
            ['phone', '０９０ー１２３４ー５６７８', '090-1234-5678'],
            ['phone', '＋８１　９０　１２３４　５６７８', '+81 90 1234 5678'],
            ['phone', '（０３）１２３４‐５６７８', '(03)1234-5678'],
            ['postal', '〒１００ー０００１', '100-0001'],
            ['postal', '1000001', '100-0001'],
            ['postal', '100 0001', '100-0001'],
            ['postal', '10000', '10000'],                             // left for validation to reject
            ['website', 'ｅｘａｍｐｌｅ．ｃｏｍ', 'https://example.com'],
            ['website', 'www.example.co.jp/shop', 'https://www.example.co.jp/shop'],
            ['website', 'http://example.com', 'http://example.com'],
            ['website', 'お店のサイト', 'お店のサイト'],
            ['url', 'ｈｔｔｐｓ：／／example．com／hook ', 'https://example.com/hook'],
            ['digits', '０００１', '0001'],
            ['digits', '012-3456', '0123456'],
            ['integer', '１，０００', '1000'],
            ['integer', '¥12,345円', '12345'],
            ['integer', '1 000', '1000'],
            ['integer', '1,5', '1,5'],                               // not a thousands separator: rejected later
            ['integer', '－５', '-5'],
            ['decimal', '０．００１２', '0.0012'],
            ['decimal', '0。5', '0.5'],
            ['decimal', '2.5%', '2.5'],
            ['decimal', '1,234.5', '1234.5'],
            ['coordinate', '35.68, 139.76', '35.68,139.76'],
            ['registrationNumber', 'ｔ１２３４５６７８９０１２３', 'T1234567890123'],
            ['registrationNumber', 'T-1234-5678-90123', 'T1234567890123'],
            ['registrationNumber', '1234567890123', 'T1234567890123'],
            ['partnerCode', 'ａー１', 'A-001'],
            ['partnerCode', 'M1', 'M-0001'],
            ['partnerCode', 'm－０１２３', 'M-0123'],
            ['partnerCode', 'A-1234', 'A-1234'],
            ['partnerCode', 'NONE', 'NONE'],
            ['code', '１２３　４５６', '123456'],
            ['code', 'ａｂｃｄー１２３４', 'abcd-1234'],
            ['token', " 0xAbC\u{3000}DEF\n", '0xAbCDEF'],
            ['bankHolder', 'やまだ　たろう', 'ヤマダ タロウ'],
            ['bankHolder', 'ｶ)ﾐﾅﾄｼｮｳｼﾞ', 'カ)ミナトショウジ'],
            ['bankHolder', 'ｙａｍａｄａ ｔａｒｏ', 'YAMADA TARO'],
            ['bankHolder', '山田太郎', '山田太郎'],                   // kanji: rejected with an explanation
            ['asciiList', '１９２．０．２．１、198.51.100.0/24', '192.0.2.1,198.51.100.0/24'],
        ];
        foreach ($cases as [$method, $typed, $expected]) {
            $this->assertSame($expected, Input::{$method}($typed), "$method: $typed");
            $this->assertSame($expected, Input::{$method}($expected), "$method is idempotent: $expected");
        }
    }

    public function test_middleware_changes_only_listed_fields_and_never_passwords_or_japanese_text(): void
    {
        Route::post('/_input_probe', fn () => response()->json(request()->all()))->middleware('web');
        $sent = [
            'phone' => '０９０ー１２３４ー５６７８', 'company' => '　株式会社ＡＢＣ　', 'address' => "東京都千代田区１－２－３\u{3000}",
            'password' => ' ｐａｓｓ ', 'note' => 'ＡＢＣ ー 123', 'lines' => [['quantity' => '２', 'unit_price' => '１，０００', 'description' => '　ＡＢＣ　']],
            'amount_jpy' => '　　', 'ship' => ['１００', ''],
        ];
        $got = $this->withoutMiddleware(ValidateCsrfToken::class)->postJson('/_input_probe', $sent)->assertOk()->json();
        $this->assertSame('090-1234-5678', $got['phone']);
        $this->assertSame('株式会社ＡＢＣ', $got['company']);                   // trimmed (U+3000 too), nothing else
        $this->assertSame('東京都千代田区１－２－３', $got['address']);
        $this->assertSame(' ｐａｓｓ ', $got['password']);                       // never touched
        $this->assertSame('ＡＢＣ ー 123', $got['note']);
        $this->assertSame(['quantity' => '2', 'unit_price' => '1000', 'description' => 'ＡＢＣ'], $got['lines'][0]);
        $this->assertNull($got['amount_jpy']);
        $this->assertSame(['100', null], $got['ship']);
    }

    public function test_every_listed_method_exists(): void
    {
        foreach (array_unique(NormalizeInput::FIELDS) as $method) {
            $this->assertTrue(method_exists(Input::class, $method), $method);
        }
    }
}
