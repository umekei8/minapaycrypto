<?php

namespace Tests\Feature\Api;

use App\Mail\MerchantInvoiceMail;
use App\Models\ApiKey;
use App\Models\MerchantInvoice;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class InvoiceApiTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    private string $test;

    private string $live;

    private const BODY = [
        'customer' => ['name' => '株式会社サンプル', 'email' => 'billing@example.com', 'address' => '東京都千代田区1-1'],
        'title' => '12月分 保守', 'due_date' => '2026-12-31', 'notes' => 'お振込手数料はご負担ください',
        'lines' => [['description' => '保守', 'quantity' => 2, 'unit_amount_jpy' => 10000, 'tax_rate' => '10'],
            ['description' => '軽減対象', 'quantity' => 1, 'unit_amount_jpy' => 1000, 'tax_rate' => '8']],
        'metadata' => ['contract' => 'C-1'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        $this->test = ApiKey::issue($this->merchant, null, false)[1];
        $this->live = ApiKey::issue($this->merchant, null)[1];
        Mail::fake();
    }

    private function api(string $key): static
    {
        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json']);
    }

    public function test_draft_finalize_send_pay_and_void(): void
    {
        $u = '/api/v1/invoices';
        $this->api($this->live)->postJson($u, ['customer' => ['name' => 'x']])->assertStatus(400);
        $this->api($this->live)->postJson($u, ['due_date' => '2026-12-01'] + self::BODY)->assertStatus(400)->assertJsonPath('error.param', 'due_date');
        $this->api($this->live)->postJson($u, ['lines' => [['description' => 'x', 'quantity' => 1, 'unit_amount_jpy' => 0, 'tax_rate' => '10']]] + self::BODY)
            ->assertStatus(400)->assertJsonPath('error.param', 'lines');

        $res = $this->api($this->live)->postJson($u, self::BODY)->assertCreated()->assertJson([
            'object' => 'invoice', 'number' => null, 'status' => 'draft', 'title' => '12月分 保守', 'subtotal_jpy' => 21000,
            'tax' => [['rate' => '10', 'base_jpy' => 20000, 'tax_jpy' => 2000], ['rate' => '8', 'base_jpy' => 1000, 'tax_jpy' => 80]],
            'total_jpy' => 23080, 'due_date' => '2026-12-31', 'hosted_invoice_url' => null, 'metadata' => ['contract' => 'C-1'], 'livemode' => true,
            'customer' => ['name' => '株式会社サンプル', 'honorific' => '御中'],
        ]);
        $id = $res->json('id');

        // Drafts can change and be deleted; finalized ones cannot.
        $this->api($this->live)->postJson("{$u}/{$id}", ['prices_include_tax' => true, 'title' => '12月分'])->assertOk()
            ->assertJson(['total_jpy' => 21000, 'prices_include_tax' => true, 'title' => '12月分', 'customer' => ['name' => '株式会社サンプル']]);
        $this->api($this->live)->postJson("{$u}/{$id}/void")->assertStatus(422)->assertJsonPath('error.code', 'invoice_not_open');

        $this->api($this->live)->postJson("{$u}/{$id}/finalize")->assertOk()->assertJson(['number' => 'MP-INV-0001', 'status' => 'open', 'sent_at' => null]);
        Mail::assertNothingSent();
        $this->actingAs($this->owner, 'merchant')->get('/merchant/invoices')->assertOk()->assertSee('MP-INV-0001')->assertSee('発行済');
        $this->api($this->live)->postJson("{$u}/{$id}", ['title' => 'x'])->assertStatus(422)->assertJsonPath('error.code', 'invoice_not_draft');
        $this->api($this->live)->deleteJson("{$u}/{$id}")->assertStatus(422);
        $this->api($this->live)->postJson("{$u}/{$id}/finalize")->assertStatus(422);

        $this->api($this->live)->postJson("{$u}/{$id}/send")->assertOk()->assertJsonPath('sent_at', '2026-12-10T12:00:00+09:00');
        Mail::assertSent(MerchantInvoiceMail::class, 1);

        // Paid through the hosted page.
        $i = MerchantInvoice::first();
        $this->post(route('pay.invoice.start', $i->token), ['currency' => 'BTC'])->assertRedirect();
        $p = Payment::first();
        $p->moveTo('confirmed', 'test', ['received_amount' => $p->crypto_amount, 'confirmed_at' => now()]);
        $this->api($this->live)->getJson("{$u}/{$id}")->assertJson(['status' => 'paid', 'payment' => $p->public_id]);
        $this->api($this->live)->postJson("{$u}/{$id}/void")->assertStatus(422);
        $this->api($this->live)->getJson("{$u}?status=paid")->assertJsonCount(1, 'data');
        $this->api($this->live)->getJson("{$u}?status=open")->assertJsonCount(0, 'data');

        // Create and send at once, then void.
        $two = $this->api($this->live)->postJson($u, ['send' => true] + self::BODY)->assertCreated()
            ->assertJson(['number' => 'MP-INV-0002', 'status' => 'open'])->json('id');
        Mail::assertSent(MerchantInvoiceMail::class, 2);
        $this->api($this->live)->postJson("{$u}/{$two}/void")->assertOk()->assertJson(['status' => 'void', 'hosted_invoice_url' => null]);
        $this->assertSame(['invoice.sent', 'invoice.paid', 'invoice.sent', 'invoice.voided'], WebhookEvent::where('type', 'like', 'invoice.%')->orderBy('id')->pluck('type')->all());

        // A draft is deleted.
        $three = $this->api($this->live)->postJson($u, self::BODY)->json('id');
        $this->api($this->live)->deleteJson("{$u}/{$three}")->assertOk()->assertJson(['deleted' => true]);
        $this->api($this->live)->getJson($u)->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $two);
        $this->api($this->test)->getJson("{$u}/{$id}")->assertNotFound();
    }

    public function test_invoice_mail_in_the_customers_language(): void
    {
        Mail::fake();
        $u = '/api/v1/invoices';
        $body = ['customer' => ['locale' => 'en'] + self::BODY['customer'], 'send' => true] + self::BODY;
        $this->api($this->live)->postJson($u, ['customer' => ['locale' => 'de'] + self::BODY['customer']] + self::BODY)
            ->assertStatus(400)->assertJsonPath('error.param', 'customer.locale');
        $id = $this->api($this->live)->postJson($u, $body)->assertCreated()->assertJsonPath('customer.locale', 'en')->json('id');
        Mail::assertSent(MerchantInvoiceMail::class, fn ($m) => $m->locale === 'en' && str_contains($m->render(), 'View and pay invoice') && str_contains($m->render(), '?lang=en'));
        // Updating without customer keeps it; the default is Japanese.
        $draft = $this->api($this->live)->postJson($u, self::BODY)->assertCreated()->assertJsonPath('customer.locale', 'ja')->json('id');
        $this->api($this->live)->postJson("{$u}/{$draft}", ['title' => '変更'])->assertOk()->assertJsonPath('customer.locale', 'ja');
        $this->api($this->live)->postJson("{$u}/{$draft}", ['customer' => ['locale' => 'en'] + self::BODY['customer']])->assertOk()->assertJsonPath('customer.locale', 'en');
        $this->api($this->live)->postJson("{$u}/{$draft}", ['title' => '変更2'])->assertOk()->assertJsonPath('customer.locale', 'en');
        $this->assertNotNull($id);
    }

    public function test_test_invoices_are_not_mailed_and_stay_out_of_the_portal(): void
    {
        $res = $this->api($this->test)->postJson('/api/v1/invoices', ['send' => true] + self::BODY)->assertCreated()->assertJson(['livemode' => false, 'status' => 'open']);
        $this->assertStringStartsWith('TEST-', $res->json('number'));
        Mail::assertNothingSent();
        $this->assertFalse((bool) WebhookEvent::where('type', 'invoice.sent')->value('livemode'));

        $this->get($res->json('hosted_invoice_url'))->assertOk()->assertSee('テストモード');
        $i = MerchantInvoice::anyMode()->first();
        $this->post(route('pay.invoice.start', $i->token), ['currency' => 'ETH'])->assertRedirect();
        $p = Payment::anyMode()->first();
        $this->assertFalse((bool) $p->livemode);
        $this->api($this->test)->postJson("/api/v1/test/payments/{$p->public_id}/confirm")->assertOk();
        $this->api($this->test)->getJson('/api/v1/invoices/'.$res->json('id'))->assertJson(['status' => 'paid']);

        $this->actingAs($this->owner, 'merchant')->get('/merchant/invoices')->assertOk()->assertDontSee($res->json('number'));
        $this->actingAs($this->owner, 'merchant')->get('/merchant/invoices/'.$i->id)->assertNotFound();
        $this->api($this->live)->postJson('/api/v1/invoices', ['send' => true] + self::BODY)->assertJsonPath('number', 'MP-INV-0001');
    }

    public function test_a_failed_mail_keeps_the_issued_invoice_and_a_retry_does_not_make_a_second_one(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp refused'));
        $u = '/api/v1/invoices';
        $this->api($this->live)->withHeaders(['Idempotency-Key' => 'inv-mail-fail'])->postJson($u, ['send' => true] + self::BODY)
            ->assertCreated()->assertJson(['status' => 'open', 'sent_at' => null]);
        $this->api($this->live)->withHeaders(['Idempotency-Key' => 'inv-mail-fail'])->postJson($u, ['send' => true] + self::BODY)
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, MerchantInvoice::anyMode()->count());
    }
}
