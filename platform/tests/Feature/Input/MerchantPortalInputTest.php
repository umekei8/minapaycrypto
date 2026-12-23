<?php

namespace Tests\Feature\Input;

use App\Models\MerchantChangeRequest;
use App\Models\MerchantInvoice;
use App\Models\MerchantUser;
use App\Models\PaymentLink;
use App\Models\Refund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** Merchant portal forms filled in on a Japanese phone keyboard: accepted, stored in the plain form. */
class MerchantPortalInputTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both', 'address' => '東京都千代田区1-1', 'postal_code' => '100-0001']);
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'owner@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        Mail::fake();
        Storage::fake('local');
    }

    public function test_payment_link_amount_and_email_typed_full_width(): void
    {
        foreach (['３，２４０' => 3240, '3,240円' => 3240, '¥3,240' => 3240, ' ３２４０ ' => 3240, "3240\u{3000}" => 3240] as $typed => $yen) {
            $this->actingAs($this->owner, 'merchant')->post('/merchant/links', ['amount_jpy' => $typed, 'title' => '　コーヒー豆　', 'customer_email' => 'ｋａｎａ＠ｅｘａｍｐｌｅ。ｃｏｍ ',
                'customer_name' => '佐藤 花子', 'honorific' => '様', 'expires' => '3d', 'reusable' => '0', 'message' => '', 'action' => 'link'])
                ->assertSessionHasNoErrors();
            $l = PaymentLink::latest('id')->firstOrFail();
            $this->assertSame([$yen, 'kana@example.com', 'コーヒー豆'], [$l->amount_jpy, $l->customer_email, $l->title], $typed);
        }
        // Still refused when it is not a yen amount, with a Japanese message naming the field.
        foreach (['1,5', '12.5', 'abc', '１万'] as $bad) {
            $this->actingAs($this->owner, 'merchant')->post('/merchant/links', ['amount_jpy' => $bad, 'title' => 'x', 'honorific' => '様', 'expires' => '3d', 'action' => 'link'])
                ->assertSessionHasErrors('amount_jpy');
            $this->assertStringContainsString('金額', session('errors')->first('amount_jpy'));
            $this->assertDoesNotMatchRegularExpression('/[a-z]+_[a-z]+/', session('errors')->first('amount_jpy'));
        }
    }

    public function test_invoice_lines_and_registration_number_typed_on_a_phone(): void
    {
        $this->actingAs($this->owner, 'merchant')->post('/merchant/invoices', [
            'customer_name' => '株式会社サンプル', 'honorific' => '御中', 'customer_email' => 'Billing＠Example.com', 'title' => '請求', 'due_on' => '2026-12-31',
            'registration_number' => 'ｔ１２３４－５６７８ ９０１２３', 'price_mode' => 'excl', 'action' => 'draft',
            'lines' => [['description' => 'ケータリング', 'quantity' => '２', 'unit_price' => '１，３００円', 'tax_rate' => '10'],
                ['description' => 'ドリンク', 'quantity' => ' 30 ', 'unit_price' => '¥500', 'tax_rate' => '10']],
        ])->assertSessionHasNoErrors();
        $i = MerchantInvoice::latest('id')->firstOrFail();
        $this->assertSame('T1234567890123', $i->registration_number);
        $this->assertSame('Billing@Example.com', $i->customer_email);
        $this->assertSame([[2, 1300], [30, 500]], collect($i->lines)->map(fn ($l) => [(int) $l['quantity'], (int) $l['unit_price']])->all());

        // 13 digits without the "T" are taken as meant.
        $this->actingAs($this->owner, 'merchant')->post('/merchant/invoices', ['customer_name' => 'x', 'honorific' => '御中', 'customer_email' => 'a@example.com', 'title' => 't',
            'due_on' => '2026-12-31', 'registration_number' => '1234567890123', 'price_mode' => 'excl', 'action' => 'draft',
            'lines' => [['description' => 'a', 'quantity' => '1', 'unit_price' => '100', 'tax_rate' => '10']]])->assertSessionHasNoErrors();
        $this->assertSame('T1234567890123', MerchantInvoice::latest('id')->first()->registration_number);
    }

    public function test_profile_change_with_phone_postal_and_bank_account_typed_on_a_phone(): void
    {
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', [
            'store_name' => 'テスト店', 'postal_code' => '〒１５０ー０００１', 'address' => '　東京都渋谷区神宮前１－２－３　', 'phone' => '０９０ー１２３４ー５６７８',
            'website' => 'ｅｘａｍｐｌｅ．ｃｏｍ', 'company' => '株式会社テスト', 'representative' => '山田', 'email' => 'ＳＨＯＰ＠ｅｘａｍｐｌｅ．ｃｏｍ',
            'usage' => 'both', 'industry' => 'retail', 'change_bank' => '1',
            'bank_name' => 'みなと銀行', 'bank_code' => '０００１', 'bank_branch' => '本店', 'branch_code' => '００１', 'bank_type' => 'ordinary',
            'bank_number' => '０１２－３４５６', 'bank_holder' => 'かぶしきがいしゃ　てすと', 'document' => UploadedFile::fake()->create('d.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect('/merchant/profile');
        $c = MerchantChangeRequest::latest('id')->firstOrFail();
        $this->assertSame('150-0001', $c->fields['postal_code'][1]);
        $this->assertSame('090-1234-5678', $c->fields['phone'][1]);
        $this->assertSame('https://example.com', $c->fields['website'][1]);
        $this->assertSame('東京都渋谷区神宮前１－２－３', $c->fields['address'][1]);   // Japanese text: only trimmed
        $this->assertArrayNotHasKey('email', $c->fields);                              // same address as before, typed full-width
        $this->assertSame(['bank_code' => '0001', 'branch_code' => '001', 'number' => '0123456', 'holder' => 'カブシキガイシャ テスト'],
            array_intersect_key($c->bank_account, array_flip(['bank_code', 'branch_code', 'number', 'holder'])));
    }

    public function test_unchanged_profile_typed_again_is_not_a_change(): void
    {
        $this->merchant->update(['phone' => '03-0000-0000', 'website' => 'https://example.com']);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', [
            'store_name' => 'テスト店 ', 'postal_code' => '1000001', 'address' => '東京都千代田区1-1', 'phone' => '０３ー００００ー００００', 'website' => 'https://example.com',
            'company' => '株式会社テスト', 'representative' => '山田', 'email' => 'shop@example.com', 'usage' => 'both', 'industry' => 'retail',
        ])->assertSessionHasErrors('change');
        $this->assertSame(0, MerchantChangeRequest::count());
    }

    public function test_bank_holder_in_kanji_gets_a_japanese_explanation(): void
    {
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', [
            'store_name' => 'テスト店', 'address' => '東京都千代田区1-1', 'phone' => '03-0000-0000', 'company' => '株式会社テスト', 'representative' => '山田',
            'email' => 'shop@example.com', 'usage' => 'both', 'industry' => 'retail', 'change_bank' => '1',
            'bank_name' => 'みなと銀行', 'bank_code' => '1', 'bank_branch' => '本店', 'branch_code' => '001', 'bank_type' => 'ordinary', 'bank_number' => '123456', 'bank_holder' => '山田太郎',
        ])->assertSessionHasErrors(['bank_holder', 'bank_code', 'bank_number']);
        $e = session('errors');
        $this->assertStringContainsString('カナ', $e->first('bank_holder'));
        $this->assertStringContainsString('4桁', $e->first('bank_code'));
        $this->assertStringContainsString('先頭に0', $e->first('bank_number'));
    }

    public function test_map_position_pasted_as_one_pair_or_full_width(): void
    {
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/map', ['latitude' => '35.6812, 139.7671'])->assertSessionHasNoErrors();
        $this->assertSame(['35.6812', '139.7671'], [(string) (float) $this->merchant->fresh()->latitude, (string) (float) $this->merchant->fresh()->longitude]);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/map', ['latitude' => '３５．６９', 'longitude' => '１３９．７０'])->assertSessionHasNoErrors();
        $this->assertSame(['35.69', '139.7'], [(string) (float) $this->merchant->fresh()->latitude, (string) (float) $this->merchant->fresh()->longitude]);
    }

    public function test_refund_amounts_and_address_typed_on_a_phone(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $p->moveTo('confirmed', 'test', ['received_amount' => $p->crypto_amount, 'confirmed_at' => now()]);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/payments/'.$p->public_id.'/refunds', [
            'scope' => 'partial', 'amount_jpy' => '１，０００', 'reason' => 'customer', 'method' => 'crypto_same', 'currency' => 'BTC',
            'crypto_amount' => '０．０００１', 'to_address' => " bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq\u{200B} ", 'tx_hash' => '', 'status' => 'pending',
        ])->assertSessionHasNoErrors();
        $r = Refund::latest('id')->firstOrFail();
        $this->assertSame([1000, '0.0001', 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq'], [$r->amount_jpy, rtrim(rtrim((string) $r->crypto_amount, '0'), '.'), $r->to_address]);
    }
}
