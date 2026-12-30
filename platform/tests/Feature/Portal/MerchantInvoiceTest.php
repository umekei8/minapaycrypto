<?php

namespace Tests\Feature\Portal;

use App\Mail\MerchantInvoiceMail;
use App\Mail\PaymentReceiptMail;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantInvoice;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class MerchantInvoiceTest extends TestCase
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

    private function form(array $over = []): array
    {
        return $over + [
            'customer_name' => '株式会社サンプル', 'honorific' => '御中', 'customer_contact' => '佐藤', 'customer_email' => 'billing@example.com',
            'customer_address' => '東京都千代田区1-1', 'title' => 'ケータリング（12/20 忘年会）', 'issued_on' => '', 'due_on' => '2026-12-31',
            'registration_number' => 't1234567890123', 'notes' => '当日の人数変更は前日までに。', 'price_mode' => 'excl',
            'lines' => [
                ['description' => 'ケータリング（30名）', 'quantity' => '1', 'unit_price' => '130000', 'tax_rate' => '10'],
                ['description' => 'ドリンク', 'quantity' => '30', 'unit_price' => '500', 'tax_rate' => '10'],
                ['description' => '', 'quantity' => '1', 'unit_price' => '', 'tax_rate' => '10'],   // blank row: ignored
                ['description' => 'お菓子', 'quantity' => '10', 'unit_price' => '333', 'tax_rate' => '8'],
            ],
            'action' => 'issue',
        ];
    }

    private function invoice(array $over = []): MerchantInvoice
    {
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices', $this->form($over));

        return MerchantInvoice::latest('id')->firstOrFail();
    }

    public function test_totals_are_taxed_once_per_rate(): void
    {
        $lines = [['quantity' => 3, 'unit_price' => 333, 'tax_rate' => '8'], ['quantity' => 1, 'unit_price' => 1005, 'tax_rate' => '10'],
            ['quantity' => 1, 'unit_price' => 1005, 'tax_rate' => '10'], ['quantity' => 1, 'unit_price' => 500, 'tax_rate' => '0']];
        // excl: 8%: 999 -> 79 / 10%: 2010 -> 201
        $this->assertSame(['subtotal_jpy' => 3509, 'total_jpy' => 3789, 'tax' => [10 => ['base' => 2010, 'tax' => 201], 8 => ['base' => 999, 'tax' => 79], 0 => ['base' => 500, 'tax' => 0]]],
            MerchantInvoice::totals($lines, 'excl'));
        // incl: 2010 * 10/110 = 182, 999 * 8/108 = 74
        $this->assertSame(['subtotal_jpy' => 3253, 'total_jpy' => 3509, 'tax' => [10 => ['base' => 1828, 'tax' => 182], 8 => ['base' => 925, 'tax' => 74], 0 => ['base' => 500, 'tax' => 0]]],
            MerchantInvoice::totals($lines, 'incl'));
    }

    public function test_merchant_drafts_then_issues_an_invoice(): void
    {
        Mail::fake();
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices', $this->form(['registration_number' => 'T123']))->assertSessionHasErrors('registration_number');
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices', $this->form(['lines' => [['description' => '', 'unit_price' => '']]]))->assertSessionHasErrors('lines');
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices', $this->form(['lines' => [['description' => 'x', 'quantity' => '1', 'unit_price' => 'abc', 'tax_rate' => '10']]]))
            ->assertSessionHasErrors('lines.0.unit_price');
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices', $this->form(['due_on' => '2026-12-01']))->assertSessionHasErrors('due_on');

        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices', $this->form(['action' => 'draft']))->assertSessionHas('status');
        $i = MerchantInvoice::firstOrFail();
        // 145,000 (10%) + 3,330 (8%): tax 14,500 + 266
        $this->assertSame([null, null, 'draft', 148330, 163096, 'T1234567890123', 3], [$i->number, $i->token, $i->status(), $i->subtotal_jpy, $i->total_jpy, $i->registration_number, count($i->lines)]);
        Mail::assertNothingSent();
        $this->actingAs($this->user, 'merchant')->get('/merchant/invoices/'.$i->id)->assertOk()->assertSee('下書き')->assertSee('¥163,096')->assertSee('※は軽減税率');
        $this->actingAs($this->user, 'merchant')->get('/merchant/invoices/'.$i->id.'/edit')->assertOk()->assertSee('ドリンク');
        $this->actingAs($this->user, 'merchant')->put('/merchant/invoices/'.$i->id, $this->form(['action' => 'draft', 'title' => '変更後の件名']))->assertSessionHas('status');
        $this->assertSame('変更後の件名', $i->fresh()->title);

        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices/'.$i->id.'/issue')->assertSessionHas('status');
        $i->refresh();
        $this->assertSame(['MP-INV-0001', 'sent', '2026-12-10', 1], [$i->number, $i->status(), $i->issued_on->format('Y-m-d'), $i->send_count]);
        Mail::assertSent(MerchantInvoiceMail::class, fn ($m) => $m->hasTo('billing@example.com') && str_contains($m->render(), '/i/'.$i->token)
            && str_contains($m->render(), '株式会社サンプル 御中') && ! str_contains($m->render(), 'bc1qtest'));
        $this->assertNotNull(AuditLog::where('action', 'merchant_invoice.issued')->first());

        // issued invoices are fixed
        $this->actingAs($this->user, 'merchant')->get('/merchant/invoices/'.$i->id.'/edit')->assertStatus(409);
        $this->actingAs($this->user, 'merchant')->put('/merchant/invoices/'.$i->id, $this->form())->assertStatus(409);
        $this->actingAs($this->user, 'merchant')->delete('/merchant/invoices/'.$i->id)->assertStatus(409);

        // second invoice issued directly; numbering continues; registration number is suggested
        $this->actingAs($this->user, 'merchant')->get('/merchant/invoices/create')->assertOk()->assertSee('T1234567890123');
        $j = $this->invoice(['registration_number' => '', 'price_mode' => 'incl']);
        $this->assertSame(['MP-INV-0002', 148330], [$j->number, $j->total_jpy]);
        $this->actingAs($this->user, 'merchant')->get('/merchant/invoices')->assertOk()->assertSee('MP-INV-0001')->assertSee('MP-INV-0002')->assertSee('送信済');

        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices/'.$j->id.'/resend')->assertSessionHas('status');
        $this->assertSame(2, $j->fresh()->send_count);

        // copy -> new draft; delete the draft
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices/'.$j->id.'/duplicate')->assertRedirect();
        $copy = MerchantInvoice::latest('id')->first();
        $this->assertSame([null, 'draft', 'incl', '2026-12-31'], [$copy->number, $copy->status(), $copy->price_mode, $copy->due_on->format('Y-m-d')]);
        $this->actingAs($this->user, 'merchant')->delete('/merchant/invoices/'.$copy->id)->assertRedirect('/merchant/invoices');
        $this->assertSame(2, MerchantInvoice::count());
    }

    public function test_blocked_without_online_usage_or_wallets_and_hidden_from_other_merchants(): void
    {
        Mail::fake();
        $i = $this->invoice();
        $other = Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '他社', 'store_name' => '他社の店', 'industry' => 'retail',
            'usage' => 'both', 'representative' => 'x', 'email' => 'o@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC']]);
        $u = MerchantUser::create(['merchant_id' => $other->id, 'name' => 'x', 'email' => 'o@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($u, 'merchant')->get('/merchant/invoices/'.$i->id)->assertNotFound();
        $this->actingAs($u, 'merchant')->post('/merchant/invoices/'.$i->id.'/void')->assertNotFound();
        $this->actingAs($u, 'merchant')->get('/merchant/invoices')->assertDontSee('MP-INV-0001');
        // numbers are per merchant
        $this->assertSame('MP-INV-0001', MerchantInvoice::nextNumber($other->id));

        $this->merchant->update(['usage' => 'terminal']);
        $this->user->unsetRelation('merchant');
        $this->actingAs($this->user, 'merchant')->get('/merchant/invoices')->assertOk()->assertSee('オンライン決済のご利用がない契約です');
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices', $this->form())->assertSessionHas('error');
        $this->merchant->update(['usage' => 'online']);
        $this->user->unsetRelation('merchant');
        MerchantWallet::query()->delete();
        $this->actingAs($this->user, 'merchant')->get('/merchant/invoices/create')->assertRedirect('/merchant/invoices');
        $this->assertSame(1, MerchantInvoice::count());
    }

    public function test_customer_pays_the_invoice_and_gets_a_receipt(): void
    {
        Mail::fake();
        $i = $this->invoice();
        $this->get('/i/'.$i->token)->assertOk()->assertSee('株式会社サンプル 御中')->assertSee('¥163,096')->assertSee('T1234567890123')
            ->assertSee('お菓子 ※')->assertSee('10%対象（税抜）¥145,000 消費税')->assertSee('BTC')->assertSee('/terms/user', false)->assertSee('<svg', false);
        $this->assertNotNull($i->fresh()->opened_at);
        $this->get('/i/wrong')->assertNotFound();

        $res = $this->post('/i/'.$i->token, ['currency' => 'BTC']);
        $p = Payment::firstOrFail();
        $res->assertRedirect('/pay/'.$p->public_id);
        $this->assertSame(['invoice', $i->id, 163096, 'MP-INV-0001', 'billing@example.com'], [$p->channel, $p->merchant_invoice_id, $p->amount_jpy, $p->order_id, $p->customer_email]);
        $this->get('/pay/'.$p->public_id)->assertOk()->assertSee('bc1qtest');
        $this->post('/i/'.$i->token, ['currency' => 'ETH'])->assertRedirect('/pay/'.$p->public_id);
        $this->assertSame(1, Payment::count());

        // changing the currency goes back to the invoice page
        $this->post('/pay/'.$p->public_id.'/cancel')->assertRedirect('/i/'.$i->token);
        $this->post('/i/'.$i->token, ['currency' => 'BTC']);
        $p = Payment::latest('id')->first();

        $sats = (int) (string) BigDecimal::of($p->crypto_amount)->withPointMovedRight(8)->toScale(0);
        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('900000'),
            'mempool.space/api/address/*' => Http::response([['txid' => 'tx1',
                'vin' => [['prevout' => ['scriptpubkey_address' => 'bc1qcustomer', 'value' => $sats + 1000]]],
                'vout' => [['scriptpubkey_address' => 'bc1qtest', 'value' => $sats]],
                'status' => ['confirmed' => true, 'block_height' => 900000, 'block_time' => now()->timestamp]]]),
        ]);
        $this->getJson('/pay/'.$p->public_id.'/status')->assertOk()->assertJson(['status' => 'confirmed']);
        Mail::assertSent(PaymentReceiptMail::class, fn ($m) => $m->hasTo('billing@example.com'));
        $this->assertSame('paid', $i->fresh()->status());
        $this->get('/i/'.$i->token)->assertOk()->assertSee('お支払いは完了しています');
        $this->post('/i/'.$i->token, ['currency' => 'BTC'])->assertSessionHas('error');
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices/'.$i->id.'/void')->assertStatus(409);
        $this->actingAs($this->user, 'merchant')->get('/merchant/invoices?status=paid')->assertOk()->assertSee('MP-INV-0001');
    }

    public function test_overdue_invoices_are_still_payable_until_voided(): void
    {
        Mail::fake();
        $i = $this->invoice();
        $this->travelTo(Carbon::parse('2027-01-05 10:00:00'));
        $this->assertSame('overdue', $i->fresh()->status());
        $this->get('/i/'.$i->token)->assertOk()->assertSee('お支払期限を過ぎていますが');
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices/'.$i->id.'/void')->assertSessionHas('status');
        $this->assertSame('void', $i->fresh()->status());
        $this->get('/i/'.$i->token)->assertOk()->assertSee('取り消されました');
        $this->post('/i/'.$i->token, ['currency' => 'BTC'])->assertSessionHas('error');
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices/'.$i->id.'/resend')->assertStatus(409);

        // a draft whose due date passed must be corrected before issuing
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $d = $this->invoice(['action' => 'draft']);
        $this->travelTo(Carbon::parse('2027-01-05 10:00:00'));
        $this->actingAs($this->user, 'merchant')->post('/merchant/invoices/'.$d->id.'/issue')->assertSessionHas('error');
        $this->assertNull($d->fresh()->number);
    }

    public function test_customer_paid_fee_is_added_on_the_invoice_page_without_being_shown(): void
    {
        Mail::fake();
        $this->merchant->update(['fee_payer' => 'customer']);
        $i = $this->invoice(['lines' => [['description' => '作業費', 'quantity' => '1', 'unit_price' => '10000', 'tax_rate' => '0']]]);
        // 1% fixture fee: ¥100 + 10% tax = ¥110
        $this->get('/i/'.$i->token)->assertOk()->assertSeeInOrder(['お支払い金額', '¥10,110'])->assertDontSee('利用料');
    }

    public function test_owner_uploads_a_seal_printed_on_invoices(): void
    {
        Mail::fake();
        Storage::fake('local');
        $png = UploadedFile::fake()->image('seal.png', 200, 200);
        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 's', 'email' => 'staff@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($staff, 'merchant')->post('/merchant/settings/seal', ['seal' => $png])->assertForbidden();
        $this->actingAs($this->user, 'merchant')->post('/merchant/settings/seal', ['seal' => UploadedFile::fake()->create('seal.pdf', 10, 'application/pdf')])->assertSessionHasErrors('seal');
        $this->actingAs($this->user, 'merchant')->post('/merchant/settings/seal', ['seal' => UploadedFile::fake()->image('tiny.png', 20, 20)])->assertSessionHasErrors('seal');

        $this->actingAs($this->user, 'merchant')->post('/merchant/settings/seal', ['seal' => $png])->assertSessionHas('status');
        $path = $this->merchant->fresh()->seal_path;
        Storage::disk('local')->assertExists($path);
        $i = $this->invoice();
        $this->get('/i/'.$i->token)->assertOk()->assertSee('alt="店印"', false)->assertSee('data:image/png;base64,', false);

        $this->actingAs($this->user, 'merchant')->delete('/merchant/settings/seal')->assertSessionHas('status');
        Storage::disk('local')->assertMissing($path);
        $this->get('/i/'.$i->token)->assertOk()->assertDontSee('alt="店印"', false);
    }
}
