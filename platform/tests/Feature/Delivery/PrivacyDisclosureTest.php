<?php

namespace Tests\Feature\Delivery;

use App\Mail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentSettlement;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\BusinessCardOrder;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MerchantCashback;
use App\Models\MerchantChangeRequest;
use App\Models\MerchantInvoice;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\PaymentAlert;
use App\Models\PaymentLink;
use App\Models\PaymentTransaction;
use App\Models\Refund;
use App\Models\RegistrationDocument;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use App\Support\IdentityDocuments;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * Personal and financial data stay where they belong: CSV exports and mails carry no wallet addresses or
 * bank details, audit logs name a changed bank account without its details, and document views are logged.
 */
class PrivacyDisclosureTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $super;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);   // hermetic: no chain, rate or webhook calls
        $this->travelTo(Carbon::parse('2026-12-09 10:00:00'));
        Storage::fake('local');
        config(['mail.default' => 'array']);
        $this->seed(MasterSeeder::class);
        $this->super = AdminUser::create(['name' => 'super', 'email' => 'super@example.com', 'password' => 'correct-horse-42', 'role' => 'super']);
        $this->artisan('mp:demo-data', ['email' => 'owner@example.com'])->assertSuccessful();
    }

    /** Wallet / sender / refund addresses and bank account numbers in the demo data. */
    private function secrets(): array
    {
        $banks = Merchant::all()->pluck('bank_account')->merge(Agent::all()->pluck('bank_account'))->filter()->pluck('number');
        $addresses = MerchantWallet::pluck('address')
            ->merge(PaymentTransaction::query()->pluck('from_address'))
            ->merge(Refund::anyMode()->pluck('to_address'));
        $out = $banks->merge($addresses)->filter(fn ($v) => is_string($v) && strlen($v) >= 7)->unique()->values()->all();
        $this->assertNotEmpty($banks->all());
        $this->assertGreaterThan(5, count($out));

        return $out;
    }

    private function assertNoSecrets(string $text, string $where): void
    {
        foreach ($this->secrets() as $s) {
            $this->assertStringNotContainsString($s, $text, "{$where} contains {$s}");
        }
    }

    private function body($res): string
    {
        $res->assertOk();

        return $res->baseResponse instanceof StreamedResponse ? $res->streamedContent() : $res->getContent();
    }

    /** 管理・加盟店・代理店のすべてのCSV出力に、ウォレットアドレス・送金元/返金先アドレス・口座番号が含まれない */
    public function test_csv_exports_contain_no_addresses_or_bank_numbers(): void
    {
        $csv = [];
        foreach (['/admin/merchants.csv', '/admin/agents.csv', '/admin/payments.csv', '/admin/refunds.csv', '/admin/map/csv', '/admin/revenue/csv?period=2026-11'] as $url) {
            $csv[$url] = $this->body($this->actingAs($this->super, 'admin')->get($url));
        }
        $owner = MerchantUser::where('email', 'owner@example.com')->sole();
        $fee = FeeInvoice::where('merchant_id', $owner->merchant_id)->firstOrFail();
        foreach (['/merchant/payments.csv', '/merchant/refunds.csv', "/merchant/fee-invoices/{$fee->number}/csv"] as $url) {
            $csv[$url] = $this->body($this->actingAs($owner, 'merchant')->get($url));
        }
        $agent = AgentUser::where('email', 'owner@example.com')->sole();
        $csv['/agent/payments.csv'] = $this->body($this->actingAs($agent, 'agent')->get('/agent/payments.csv'));
        foreach ($csv as $url => $text) {
            $this->assertGreaterThan(1, substr_count($text, "\n"), "{$url} is empty");
            $this->assertNoSecrets($text, $url);
        }
    }

    /** 加盟店・代理店・お客様に送るメール（領収書・入金通知・返金・キャッシュバック・精算・請求・端末）に、アドレスや口座番号が載らない */
    public function test_mails_contain_no_addresses_or_bank_details(): void
    {
        $first = fn (string $class) => method_exists($class, 'anyMode') ? $class::anyMode()->orderBy('id')->first() : $class::query()->orderBy('id')->first();
        $done = Payment::whereIn('status', ['confirmed', 'overpaid'])->orderBy('id')->firstOrFail();
        $mails = array_filter([
            new Mail\PaymentReceiptMail($done),
            new Mail\PaymentNoticeMail($done, 'confirmed'),
            ($r = $first(Refund::class)) ? new Mail\RefundNoticeMail($r) : null,
            ($a = $first(PaymentAlert::class)) ? new Mail\PaymentAlertMail($a) : null,
            ($c = $first(MerchantCashback::class)) ? new Mail\CashbackMail($c) : null,
            ($s = $first(AgentSettlement::class)) ? new Mail\AgentSettlementMail($s) : null,
            ($f = $first(FeeInvoice::class)) ? new Mail\FeeInvoiceMail($f) : null,
            ($l = $first(PaymentLink::class)) ? new Mail\PaymentLinkMail($l) : null,
            ($i = $first(MerchantInvoice::class)) ? new Mail\MerchantInvoiceMail($i) : null,
            ($o = $first(TerminalOrder::class)) ? new Mail\TerminalOrderMail($o, 'placed') : null,
            ($bc = $first(BusinessCardOrder::class)) ? new Mail\BusinessCardOrderMail($bc, 'placed') : null,
            $bc ? new Mail\BusinessCardOrderReceivedMail($bc) : null,
            ($sh = $first(TerminalShipment::class)) ? new Mail\TerminalShipmentMail($sh, 'request') : null,
            ($ch = $first(MerchantChangeRequest::class)) ? new Mail\ChangeRequestMail($ch) : null,
        ]);
        $this->assertGreaterThanOrEqual(8, count($mails));
        foreach ($mails as $m) {
            $this->assertNoSecrets($m->render(), class_basename($m));
        }
    }

    /** 振込口座の変更を承認しても、監査ログには「（変更あり）」とだけ記録され、口座番号は一切残らない */
    public function test_bank_changes_are_logged_without_details(): void
    {
        $change = MerchantChangeRequest::where('status', 'pending')->whereNotNull('bank_account')->firstOrFail();
        $new = $change->bank_account['number'];
        $this->actingAs($this->super, 'admin')->post("/admin/reviews/changes/{$change->id}/approve")->assertRedirect();
        $this->assertSame($new, $change->merchant->fresh()->bank_account['number']);
        $log = AuditLog::where('action', 'merchant.change_approved')->latest('id')->firstOrFail();
        $this->assertSame('（変更あり）', $log->after['bank_account']);
        $this->assertSame('（変更あり）', $log->before['bank_account']);
        $dump = json_encode(DB::table('audit_logs')->get(), JSON_UNESCAPED_UNICODE);
        $this->assertNoSecrets($dump, 'audit_logs');
        $this->assertStringNotContainsString($new, $dump);
        // the operator's detail page does not show the full new number either
        $this->actingAs($this->super, 'admin')->get("/admin/reviews/changes/{$change->id}")->assertOk()->assertDontSee($new);
    }

    /** 本人確認書類の閲覧は担当者ごとに監査ログに残り、閲覧権限のない担当者は開けず記録も残らない */
    public function test_identity_document_views_are_logged_and_limited(): void
    {
        $m = Merchant::orderBy('id')->firstOrFail();
        $this->actingAs($this->super, 'admin')->post("/admin/merchants/{$m->id}/documents", [
            'kind' => 'identity', 'id_type' => array_key_first(IdentityDocuments::ID_TYPES), 'file' => UploadedFile::fake()->create('id.pdf', 50, 'application/pdf'),
        ])->assertRedirect();
        $doc = RegistrationDocument::where('merchant_id', $m->id)->latest('id')->firstOrFail();
        $before = AuditLog::where('action', 'document.viewed')->count();

        $accounting = AdminUser::create(['name' => 'acc', 'email' => 'acc@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
        $this->actingAs($accounting, 'admin')->get("/admin/registration-documents/{$doc->id}")->assertForbidden();
        $this->assertSame($before, AuditLog::where('action', 'document.viewed')->count());

        $res = $this->actingAs($this->super, 'admin')->get("/admin/registration-documents/{$doc->id}");
        $res->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
        $log = AuditLog::where('action', 'document.viewed')->latest('id')->firstOrFail();
        $this->assertSame([$before + 1, 'admin', $this->super->id, 'Merchant', $m->id, 'identity'],
            [AuditLog::where('action', 'document.viewed')->count(), $log->actor_type, (int) $log->actor_id, $log->subject_type, (int) $log->subject_id, $log->after['document']]);
    }
}
