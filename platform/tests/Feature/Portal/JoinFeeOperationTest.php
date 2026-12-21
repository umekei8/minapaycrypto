<?php

namespace Tests\Feature\Portal;

use App\Mail\AgentApplicationMail;
use App\Mail\AgentJoinFeeMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AgentRank;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\Setting;
use App\Models\TermsVersion;
use App\Services\Agents\JoinFeeDunning;
use App\Services\Agents\JoinFees;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** 代理店加盟金: shown before applying, billed with the receiving account, reminded when unpaid. */
class JoinFeeOperationTest extends TestCase
{
    use RefreshDatabase;

    private const BANK = "三菱UFJ銀行（0005） 福岡支店（652）\n普通 3148196\n口座名義：カ）ガネツチ";

    private function agent(array $over = []): Agent
    {
        return Agent::create($over + ['code' => 'A-001', 'agent_rank_id' => AgentRank::where('code', 'L2')->value('id'), 'business_type' => 'corp',
            'company' => '株式会社モック販売', 'representative' => 'x', 'email' => 'agent@example.com', 'phone' => '03-0000-0000', 'status' => 'awaiting_fee']);
    }

    private function admin(): AdminUser
    {
        return AdminUser::firstOrCreate(['email' => 'acc@example.com'], ['name' => '経理', 'password' => 'correct-horse-42', 'role' => 'accounting']);
    }

    private function issue(Agent $agent): AgentJoinFee
    {
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['registration_number' => 'T1234567890123'] + (array) Setting::get('invoice_issuer', [])]);

        return app(JoinFees::class)->issue($agent, $this->admin());
    }

    public function test_the_receiving_account_is_seeded_only_when_none_is_registered(): void
    {
        $this->seed(MasterSeeder::class);
        $this->assertSame(self::BANK, Setting::get('invoice_issuer')['bank']);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['bank' => '別の口座'] + (array) Setting::get('invoice_issuer')]);
        $this->seed(MasterSeeder::class);
        $this->assertSame('別の口座', Setting::get('invoice_issuer')['bank']);
    }

    public function test_the_application_form_and_the_receipt_mail_state_the_join_fee_and_where_to_pay(): void
    {
        $this->seed(MasterSeeder::class);
        Storage::fake('local');
        Mail::fake();
        Notification::fake();
        $this->get('/agent/apply')->assertOk()->assertSee('加盟金とお支払い方法')->assertSee('¥398,000')->assertSee('¥36,181')
            ->assertSee('14日以内')->assertSee('お振込名義の前に請求番号')->assertSee('三菱UFJ銀行（0005） 福岡支店（652）')->assertSee('普通 3148196')->assertSee('カ）ガネツチ');

        $this->post('/agent/apply', ['agent_rank_id' => AgentRank::where('code', 'L2')->value('id'), 'business_type' => 'corp', 'company' => '株式会社モック販売',
            'representative' => '山田 太郎', 'email' => 'agent@example.com', 'phone' => '03-1234-5678', 'address' => '東京都千代田区1-1', 'consent' => '1', 'consent_read' => '1',
            'merchant_terms' => '1', 'merchant_terms_read' => '1', 'merchant_review' => '1', 'id_type' => 'license',
            'identity' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'), 'usage' => 'online', 'store_name' => 'モック販売', 'industry' => 'retail',
            'terms_version' => TermsVersion::current('agent')->id, 'merchant_terms_version' => TermsVersion::current('merchant')->id])->assertRedirect('/agent/apply/done');
        Mail::assertSent(AgentApplicationMail::class, function ($m) {
            $html = $m->render();

            return $m->kind === 'received' && str_contains($html, 'L2') && str_contains($html, '¥398,000') && str_contains($html, '普通 3148196');
        });
    }

    public function test_the_invoice_mail_carries_the_account_and_the_transfer_name_and_reminders_go_once_per_step(): void
    {
        $this->seed(MasterSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        Mail::fake();
        $fee = $this->issue($this->agent());
        $this->assertSame(['JF-0001', '2026-12-24', self::BANK], [$fee->number, $fee->due_on->toDateString(), $fee->issuer['bank']]);
        Mail::assertSent(AgentJoinFeeMail::class, function ($m) {
            $html = $m->render();

            return $m->step === null && str_contains($html, '普通 3148196') && str_contains($html, '「JF0001」') && str_contains($html, 'うち消費税 ¥36,181');
        });

        $dunning = app(JoinFeeDunning::class);
        $this->assertSame(0, $dunning->run());   // 14 days left
        $this->travelTo(Carbon::parse('2026-12-21 10:23:00'));
        $this->assertSame(1, $dunning->run());
        $this->assertSame(0, $dunning->run());   // once per step
        Mail::assertSent(AgentJoinFeeMail::class, fn ($m) => $m->step === 'due_soon' && str_contains($m->render(), 'お支払期限が近づいています'));
        // found late: only the latest step goes out, the skipped one is marked
        $this->travelTo(Carbon::parse('2027-01-02 10:23:00'));
        $this->assertSame(1, $dunning->run());
        $this->assertSame(['due_soon', 'overdue', 'final'], array_keys($fee->fresh()->reminders));
        $this->assertSame('skipped', $fee->fresh()->reminders['overdue']);
        $this->assertStringContainsString('督促中', $fee->fresh()->badge());
        Mail::assertSent(AgentJoinFeeMail::class, fn ($m) => $m->step === 'final' && str_contains($m->render(), 'support@'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'agent_join_fee.reminded']);

        // a paid invoice is never reminded
        $other = $this->issue($this->agent(['code' => 'A-002', 'email' => 'b@example.com']));
        app(JoinFees::class)->markPaid($other, today()->toDateString(), null, $this->admin());
        $this->travelTo(Carbon::parse('2027-02-01 10:23:00'));
        $this->assertSame(0, $dunning->run());
    }

    public function test_a_merchant_waiting_to_start_as_agent_sees_the_amount_and_the_account(): void
    {
        $this->seed(MasterSeeder::class);
        Mail::fake();
        $merchant = Merchant::create(['code' => 'M-0001', 'business_type' => 'corp', 'company' => '株式会社喫茶', 'store_name' => '喫茶みなと', 'industry' => 'food',
            'usage' => 'online', 'enabled_currencies' => ['BTC'], 'representative' => '港 花子', 'email' => 'cafe@example.com', 'phone' => '03-1111-2222', 'address' => '東京都港区1-1']);
        $owner = MerchantUser::create(['merchant_id' => $merchant->id, 'name' => '港 花子', 'email' => 'cafe@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($owner, 'merchant')->get('/merchant/agent')->assertOk()->assertSee('加盟金とお支払い方法')->assertSee('¥398,000');
        $this->issue($this->agent(['merchant_id' => $merchant->id, 'email' => 'cafe@example.com']));
        $this->actingAs($owner, 'merchant')->get('/merchant/agent')->assertOk()->assertSee('JF-0001')->assertSee('¥398,000')->assertSee('普通 3148196')
            ->assertSee('「JF0001」')->assertSee('join-fee-invoice/JF-0001');
    }
}
