<?php

namespace Tests\Feature\Portal;

use App\Mail\FeeInvoiceMail;
use App\Mail\MerchantInitialFeeMail;
use App\Models\AdminUser;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantChangeRequest;
use App\Models\MerchantInitialFee;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\TermsVersion;
use App\Notifications\InvitationNotification;
use App\Services\Billing\FeeBilling;
use App\Services\Billing\Journal;
use App\Services\Billing\Revenue;
use App\Services\Merchants\InitialFeeDunning;
use App\Services\Merchants\OnlineFees;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentService;
use App\Services\Webhooks\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** オンラインのみ plan fees: the initial fee holds live payments until paid, the monthly fee rides on the fee invoice. */
class OnlinePlanFeesTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private const ISSUER = ['company' => 'GANECCI株式会社', 'postal' => '100-0001', 'address' => '東京都千代田区1-1',
        'registration_number' => 'T1234567890123', 'bank' => "三菱UFJ銀行（0005） 福岡支店（652）\n普通 3148196"];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
        $this->setUpMerchant();
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => self::ISSUER]);
        Mail::fake();
        Notification::fake();
        Http::fake(['api.coingecko.com/*' => Http::response('', 503), 'api.bitflyer.com/*' => Http::response('', 503), 'pro-api.coinmarketcap.com/*' => Http::response('', 503)]);
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::firstOrCreate(['email' => "{$role}@example.com"], ['name' => $role, 'password' => 'correct-horse-42', 'role' => $role]);
    }

    private function merchant(string $code, string $usage, array $over = []): Merchant
    {
        $m = Merchant::create($over + ['code' => $code, 'business_type' => 'corp', 'company' => "株式会社{$code}", 'store_name' => "店舗{$code}",
            'industry' => 'ec', 'usage' => $usage, 'representative' => '佐藤', 'email' => strtolower($code).'@example.com', 'phone' => '03-0000-0000',
            'enabled_currencies' => ['BTC', 'XRP']]);
        foreach (['BTC' => 'bc1qtest', 'XRP' => 'rXRPaddr'] as $c => $a) {
            MerchantWallet::create(['merchant_id' => $m->id, 'currency' => $c, 'address' => $a]);
        }

        return $m;
    }

    /** An online-only merchant just approved: fees from today, live on hold, invoice issued. */
    private function approvedOnline(string $code = 'M-0100'): array
    {
        $m = $this->merchant($code, 'online', OnlineFees::approvalAttributes('online'));
        $fee = app(OnlineFees::class)->issue($m, $this->admin());

        return [$m->fresh(), $fee];
    }

    private function completed(Merchant $m, string $currency, string $received): Payment
    {
        $p = app(PaymentService::class)->create($m, ['amount_jpy' => 10000, 'currency' => $currency], 'terminal');
        $p->forceFill(['status' => 'confirmed', 'received_amount' => $received, 'confirmed_at' => now(),
            'fee_crypto' => Payment::feeFor($received, (string) $p->fee_rate, $p->amount_jpy, $p->total_jpy)])->save();

        return $p;
    }

    /** Closes a month (rates fetched and confirmed) and returns its invoices by merchant code. */
    private function close(string $period): array
    {
        $billing = app(FeeBilling::class);
        $close = $billing->prepare($period);
        $this->assertSame([], $billing->blockers($close->fresh()));

        return collect($billing->confirm($close->fresh(), $this->admin('accounting')))->keyBy(fn ($i) => $i->merchant->code)->all();
    }

    private function api(string $key): static
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json']);
    }

    public function test_prices_are_seeded_tax_exclusive_and_shown_where_a_plan_is_chosen(): void
    {
        $this->assertSame(['¥43,780', '¥11,000'], OnlineFees::priceTexts());
        $this->assertSame([39800, 3980], [OnlineFees::initialPrice()->amount_excl_tax, OnlineFees::initialPrice()->taxAmount()]);
        TermsVersion::create(['kind' => 'merchant', 'version' => '第1.0版', 'body' => "第1条\n本文", 'effective_at' => now()->subDay()]);
        $this->get('/merchant/apply')->assertOk()->assertSee('初期費用 ¥43,780・月額 ¥11,000（税込）')->assertSee('初期費用 0円・月額 0円（別途 端末代金）');
        // editable with the other product prices in the masters screen
        $this->actingAs($this->admin(), 'admin')->get('/admin/masters')->assertOk()->assertSee('オンラインのみプランの初期費用')->assertSee('オンラインのみプランの月額費用');
        $this->actingAs($this->admin(), 'admin')->post('/admin/masters/price', ['item' => 'online_monthly_fee', 'effective_from' => '2027-02-01',
            'amount' => 12000, 'tax_percent' => '10'])->assertRedirect('/admin/masters');
        $this->assertSame(12000, OnlineFees::monthlyPrice('2027-02-01')->amount_excl_tax);
    }

    public function test_approval_of_an_online_application_issues_the_invoice_and_mentions_it_in_the_approval_mail(): void
    {
        $terms = TermsVersion::create(['kind' => 'merchant', 'version' => '第1.0版', 'body' => "第1条\n本文", 'effective_at' => now()->subDay()]);
        $app = fn (string $usage, string $email) => MerchantApplication::create(['public_id' => 'R-'.random_int(1000, 9999), 'status' => 'contract', 'business_type' => 'corp',
            'company' => '株式会社ウェブ', 'store_name' => 'ウェブ店', 'industry' => 'ec', 'usage' => $usage, 'representative' => '森 恵', 'email' => $email,
            'phone' => '03-1234-5678', 'address' => '福岡県福岡市1-1', 'terms_version_id' => $terms->id, 'terms_agreed_at' => now(), 'submitted_at' => now()]);
        $online = $app('online', 'web@example.com');
        $this->actingAs($this->admin(), 'admin')->post("/admin/reviews/{$online->public_id}/approve")->assertRedirect()
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'OF-0001'));

        $m = Merchant::where('email', 'web@example.com')->sole();
        $this->assertSame(['2026-12-20', true], [$m->online_fees_from->toDateString(), $m->liveBlocked()]);
        $fee = MerchantInitialFee::sole();
        $this->assertSame(['OF-0001', $m->id, 43780, 3980, '2027-01-03', 'unpaid'], [$fee->number, $fee->merchant_id, $fee->amount_jpy, $fee->tax_jpy, $fee->due_on->toDateString(), $fee->status]);
        Mail::assertSent(MerchantInitialFeeMail::class, fn ($mail) => $mail->hasTo('web@example.com') && str_contains($mail->render(), '¥43,780') && str_contains($mail->render(), 'OF0001'));
        $owner = MerchantUser::where('email', 'web@example.com')->sole();
        Notification::assertSentTo($owner, InvitationNotification::class, fn ($n) => str_contains($n->toMail($owner)->render(), 'オンライン初期費用')
            && str_contains($n->toMail($owner)->render(), '請求書を別のメールでお送りします'));

        // 端末＋オンライン: no fees at all
        $both = $app('both', 'both@example.com');
        $this->actingAs($this->admin(), 'admin')->post("/admin/reviews/{$both->public_id}/approve")->assertRedirect();
        $b = Merchant::where('email', 'both@example.com')->sole();
        $this->assertSame([null, false], [$b->online_fees_from, $b->liveBlocked()]);
        $this->assertSame(1, MerchantInitialFee::count());
    }

    public function test_live_is_refused_test_mode_works_and_payment_lifts_the_block(): void
    {
        [$m, $fee] = $this->approvedOnline();
        $owner = MerchantUser::create(['merchant_id' => $m->id, 'name' => '森', 'email' => 'owner@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        $live = ApiKey::issue($m, null)[1];
        $test = ApiKey::issue($m, null, false)[1];

        // API: live refused with a documented code, test keys work
        $this->api($live)->postJson('/api/v1/payments', ['amount_jpy' => 5000])->assertStatus(403)
            ->assertJsonPath('error.code', 'initial_fee_unpaid')->assertJsonPath('error.type', 'permission_error');
        $this->api($test)->postJson('/api/v1/payments', ['amount_jpy' => 5000])->assertCreated()->assertJsonPath('livemode', false);
        $this->api($live)->postJson('/api/v1/payment_links', ['amount_jpy' => 5000, 'description' => 'x'])->assertStatus(403)->assertJsonPath('error.code', 'initial_fee_unpaid');
        $this->api($test)->postJson('/api/v1/payment_links', ['amount_jpy' => 5000, 'description' => 'x'])->assertCreated();
        $this->api($live)->postJson('/api/v1/webhook_endpoints', ['url' => 'https://shop.example.com/h', 'enabled_events' => ['*']])->assertStatus(403)
            ->assertJsonPath('error.code', 'initial_fee_unpaid');
        $draft = $this->api($live)->postJson('/api/v1/invoices', ['customer' => ['name' => '顧客', 'email' => 'c@example.com'], 'due_date' => '2027-01-10',
            'lines' => [['description' => '制作', 'quantity' => 1, 'unit_amount_jpy' => 1000, 'tax_rate' => '10']]])->assertCreated()->json('id');
        $this->api($live)->postJson("/api/v1/invoices/{$draft}/finalize")->assertStatus(403)->assertJsonPath('error.code', 'initial_fee_unpaid');
        // the reference documents the code
        $this->get('/docs/api')->assertOk()->assertSee('initial_fee_unpaid');

        // customer-facing pages get a neutral message (no contract details)
        try {
            app(PaymentService::class)->create($m, ['amount_jpy' => 1000, 'livemode' => true], 'link');
            $this->fail('expected a refusal');
        } catch (PaymentException $e) {
            $this->assertSame(['initial_fee_unpaid', OnlineFees::CUSTOMER_MESSAGE], [$e->errorCode, $e->getMessage()]);
        }

        // portal: banner, setup step, refused live actions
        $this->actingAs($owner, 'merchant')->get('/merchant')->assertOk()->assertSee('オンライン初期費用のお支払い待ちです')->assertSee('初期費用のお支払い')
            ->assertSee('/merchant/initial-fees/OF-0001', false);
        $this->actingAs($owner, 'merchant')->post('/merchant/links', ['amount_jpy' => 3000, 'title' => 'x', 'expires' => '3d', 'reusable' => '0', 'action' => 'save'])
            ->assertSessionHas('error', OnlineFees::PORTAL_MESSAGE);
        $this->actingAs($owner, 'merchant')->get('/merchant/initial-fees/OF-0001')->assertOk()->assertSee('¥43,780')->assertSee('OF0001');
        $this->actingAs($owner, 'merchant')->get('/merchant/fee-invoices')->assertOk()->assertSee('OF-0001');

        // payment recorded by the operator: live payments start, the merchant is told
        $this->actingAs($this->admin('accounting'), 'admin')->post('/admin/initial-fees/OF-0001/paid', ['paid_on' => '2026-12-20'])->assertSessionHas('status');
        $this->assertFalse($m->fresh()->liveBlocked());
        Mail::assertSent(MerchantInitialFeeMail::class, fn ($mail) => $mail->step === 'paid');
        $this->api($live)->postJson('/api/v1/payments', ['amount_jpy' => 5000])->assertCreated()->assertJsonPath('livemode', true);
        $this->actingAs($owner->fresh(), 'merchant')->get('/merchant')->assertOk()->assertDontSee('オンライン初期費用のお支払い待ちです');

        // reverting the payment puts the merchant on hold again
        $this->actingAs($this->admin('accounting'), 'admin')->post('/admin/initial-fees/OF-0001/unpaid', ['reason' => '誤入力'])->assertSessionHas('status');
        $this->assertTrue($m->fresh()->liveBlocked());
        $this->assertSame('unpaid', $fee->fresh()->status);
    }

    public function test_void_keeps_the_block_and_the_operator_can_reissue_or_waive_and_reminders_go_out(): void
    {
        [$m, $fee] = $this->approvedOnline();
        $acc = $this->admin('accounting');
        $this->actingAs($this->admin('viewer'), 'admin')->post('/admin/initial-fees/OF-0001/void', ['reason' => 'x'])->assertForbidden();
        $this->actingAs($acc, 'admin')->get('/admin/merchants/'.$m->id)->assertOk()->assertSee('OF-0001')->assertSee('初期費用の入金待ち');
        $this->actingAs($acc, 'admin')->get('/admin/initial-fees/OF-0001')->assertOk()->assertSee('入金済みにする');

        // reminders: 3 days before the due date
        $this->travelTo(Carbon::parse('2026-12-31 10:00:00'));
        $this->assertSame(1, app(InitialFeeDunning::class)->run());
        Mail::assertSent(MerchantInitialFeeMail::class, fn ($mail) => $mail->step === 'due_soon');

        $this->actingAs($acc, 'admin')->post('/admin/initial-fees/OF-0001/void', ['reason' => '金額誤り'])->assertSessionHas('status');
        $this->assertSame('void', $fee->fresh()->status);
        $this->assertTrue($m->fresh()->liveBlocked());
        $this->actingAs($acc, 'admin')->post('/admin/initial-fees/issue/'.$m->id)->assertRedirect('/admin/initial-fees/OF-0002');
        $this->actingAs($acc, 'admin')->post('/admin/initial-fees/waive/'.$m->id, ['reason' => 'x'])->assertSessionHas('error');
        $this->actingAs($acc, 'admin')->post('/admin/initial-fees/OF-0002/void', ['reason' => '免除のため']);
        $this->actingAs($acc, 'admin')->post('/admin/initial-fees/waive/'.$m->id, ['reason' => 'キャンペーン'])->assertSessionHas('status');
        $this->assertFalse($m->fresh()->liveBlocked());
        $this->assertTrue(AuditLog::where('action', 'merchant.live_unblocked')->where('reason', 'like', '%キャンペーン%')->exists());
    }

    public function test_bank_import_reconciles_the_initial_fee_by_its_number(): void
    {
        [$m] = $this->approvedOnline();
        $this->travelTo(Carbon::parse('2026-12-22 10:00:00'));
        $f = function (string|int $v, int $len, bool $num = false): string {
            $b = mb_convert_encoding((string) $v, 'SJIS-win', 'UTF-8');

            return $num ? str_pad($b, $len, '0', STR_PAD_LEFT) : str_pad(substr($b, 0, $len), $len, ' ');
        };
        $recs = ['1'.'03'.'0'.'081222'.'081201'.'081222'.'0005'.$f('ﾐﾂﾋﾞｼﾕ-ｴﾌｼﾞｴｲ', 15).'652'.$f('ﾌｸｵｶ', 15).'   '.'1'.$f('0003148196', 10).$f('ｶ)ｶﾞﾈｯﾁ', 40).'0'.'0'.$f(0, 14, true).str_repeat(' ', 71)];
        $recs[] = '2'.$f(1, 8, true).'081221'.'081221'.'1'.'11'.$f(43780, 12, true).$f(0, 12, true).'000000'.'000000'.' '.'       '.'   '
            .$f('', 10).$f('OF0001 ｶ)ｳｴﾌﾞ', 48).$f('ｻｸﾗｷﾞﾝｺｳ', 15).$f('ｼﾌﾞﾔ', 15).$f('ﾌﾘｺﾐ', 20).$f('', 20).' ';
        $recs[] = '8'.$f(1, 6, true).$f(43780, 13, true).$f(0, 6, true).$f(0, 13, true).'0'.$f(0, 14, true).str_repeat(' ', 146);
        $recs[] = '9'.str_repeat(' ', 199);
        $this->actingAs($this->admin('accounting'), 'admin')->get('/admin/bank-imports')->assertOk()->assertSee('オンライン初期費用')->assertSee('OF-0001');
        $this->actingAs($this->admin('accounting'), 'admin')->post('/admin/bank-imports', ['file' => UploadedFile::fake()->createWithContent('meisai.txt', implode("\r\n", $recs)."\r\n")])
            ->assertRedirect('/admin/bank-imports');
        $fee = MerchantInitialFee::sole();
        $this->assertSame(['paid', '2026-12-21'], [$fee->status, $fee->paid_on->toDateString()]);
        $this->assertFalse($m->fresh()->liveBlocked());
    }

    public function test_monthly_fee_on_the_fee_invoice_including_starting_and_suspended_months(): void
    {
        [$online] = $this->approvedOnline('M-0100');                                       // from 2026-12-20, no payments
        $withPayments = $this->merchant('M-0200', 'online', ['online_fees_from' => '2026-11-15']);
        $both = $this->merchant('M-0300', 'both');
        $existing = $this->merchant('M-0400', 'online');                                     // registered before the fees: null, not charged
        $this->completed($withPayments, 'BTC', '0.001');                                     // fee 0.00001 BTC = ¥150
        $this->completed($both, 'BTC', '0.001');
        $this->completed($this->merchant, 'BTC', '0.001');                                  // M-0001 terminal

        $this->travelTo(Carbon::parse('2027-01-01 09:00:00'));
        $this->rate('BTC', '15000000');
        $dec = $this->close('2026-12');
        // starting month in full, even without any payment
        $this->assertSame([10000, 10000, 1000, 11000, []], [$dec['M-0100']->online_monthly_jpy, $dec['M-0100']->subtotal_jpy, $dec['M-0100']->tax_jpy,
            $dec['M-0100']->total_jpy, $dec['M-0100']->lines]);
        // payment fees and the monthly fee, tax once on the subtotal
        $this->assertSame([10000, 10150, 1015, 11165], [$dec['M-0200']->online_monthly_jpy, $dec['M-0200']->subtotal_jpy, $dec['M-0200']->tax_jpy, $dec['M-0200']->total_jpy]);
        $this->assertSame([0, 165], [$dec['M-0300']->online_monthly_jpy, $dec['M-0300']->total_jpy]);   // 端末＋オンライン: payment fees only
        $this->assertSame(0, $dec['M-0001']->online_monthly_jpy);
        $this->assertArrayNotHasKey('M-0400', $dec);
        Mail::assertSent(FeeInvoiceMail::class, fn ($m) => $m->hasTo('m-0100@example.com'));
        $owner = MerchantUser::create(['merchant_id' => $online->id, 'name' => '森', 'email' => 'owner@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->actingAs($owner, 'merchant')->get('/merchant/fee-invoices/'.$dec['M-0100']->number)->assertOk()->assertSee('オンライン月額費用')->assertSee('¥11,000');

        // January: suspended all month, still charged; the operator starts the fees of the existing merchant from January
        $online->update(['status' => 'suspended']);
        $this->actingAs($this->admin(), 'admin')->post('/admin/initial-fees/months/'.$existing->id, ['online_fees_from' => '2027-01', 'reason' => 'オーナー決定'])
            ->assertSessionHas('status');
        $this->assertSame('2027-01-01', $existing->fresh()->online_fees_from->toDateString());
        $this->assertTrue(AuditLog::where('action', 'merchant.online_fees_updated')->where('subject_id', $existing->id)->where('reason', 'オーナー決定')->exists());
        $this->actingAs($this->admin('viewer'), 'admin')->post('/admin/initial-fees/months/'.$existing->id, ['online_fees_from' => '', 'reason' => 'x'])->assertForbidden();
        $this->travelTo(Carbon::parse('2027-02-01 09:00:00'));
        $jan = $this->close('2027-01');
        $this->assertSame([11000, 11000, 11000], [$jan['M-0100']->total_jpy, $jan['M-0200']->total_jpy, $jan['M-0400']->total_jpy]);
        $this->assertArrayNotHasKey('M-0300', $jan);

        // clearing it stops the fees
        $this->actingAs($this->admin(), 'admin')->post('/admin/initial-fees/months/'.$existing->id, ['online_fees_from' => '', 'reason' => '取りやめ']);
        $this->assertNull($existing->fresh()->online_fees_from);
        $this->assertArrayNotHasKey($existing->id, app(OnlineFees::class)->monthlyFor('2027-02'));
    }

    public function test_plan_changes_start_and_stop_the_monthly_fee_without_an_initial_fee(): void
    {
        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'owner@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->merchant->update(['usage' => 'both']);
        $this->actingAs($owner, 'merchant')->get('/merchant/profile/change')->assertOk()->assertSee('月額 ¥11,000（税込）の費用がかかります', false)
            ->assertSee('初期費用（¥43,780）はかかりません', false);
        $change = fn (string $from, string $to) => MerchantChangeRequest::create(['merchant_id' => $this->merchant->id, 'requested_by' => $owner->id,
            'fields' => ['usage' => [$from, $to]]]);

        // 端末＋オンライン → オンラインのみ on 2027-01-10: monthly fee from January, no initial fee, no block
        $this->travelTo(Carbon::parse('2027-01-10 10:00:00'));
        $c = $change('both', 'online');
        $this->actingAs($this->admin(), 'admin')->post("/admin/reviews/changes/{$c->id}/approve")->assertRedirect();
        $m = $this->merchant->fresh();
        $this->assertSame(['online', '2027-01-10', null, false], [$m->usage, $m->online_fees_from->toDateString(), $m->online_fees_until, $m->liveBlocked()]);
        $this->assertSame(0, MerchantInitialFee::count());
        $this->assertSame([$m->id => 10000], app(OnlineFees::class)->monthlyFor('2027-01'));
        $this->assertSame([], app(OnlineFees::class)->monthlyFor('2026-12'));
        $this->actingAs($owner->fresh(), 'merchant')->get('/merchant/profile')->assertOk()->assertSee('月額は2027年1月分から');

        // オンラインのみ → 端末＋オンライン on 2027-02-05: February in full, nothing from March
        $this->travelTo(Carbon::parse('2027-02-05 10:00:00'));
        $c = $change('online', 'both');
        $this->actingAs($this->admin(), 'admin')->post("/admin/reviews/changes/{$c->id}/approve")->assertRedirect();
        $m = $m->fresh();
        $this->assertSame('2027-02-05', $m->online_fees_until->toDateString());
        $this->assertSame([$m->id => 10000], app(OnlineFees::class)->monthlyFor('2027-02'));
        $this->assertSame([], app(OnlineFees::class)->monthlyFor('2027-03'));

        // back to online within the next month: continuous
        $this->travelTo(Carbon::parse('2027-03-03 10:00:00'));
        $c = $change('both', 'online');
        $this->actingAs($this->admin(), 'admin')->post("/admin/reviews/changes/{$c->id}/approve")->assertRedirect();
        $this->assertSame(['2027-01-10', null], [$m->fresh()->online_fees_from->toDateString(), $m->fresh()->online_fees_until]);
        $this->assertSame([$m->id => 10000], app(OnlineFees::class)->monthlyFor('2027-03'));
    }

    public function test_revenue_and_journal_include_the_initial_and_monthly_fees(): void
    {
        [$m, $fee] = $this->approvedOnline();
        app(OnlineFees::class)->markPaid($fee, '2026-12-22', null, $this->admin());
        $this->travelTo(Carbon::parse('2027-01-01 09:00:00'));
        $this->close('2026-12');

        $r = app(Revenue::class)->forMonth('2026-12');
        $row = fn ($key) => collect($r['sales'])->firstWhere('key', $key);
        $this->assertSame([43780, 43780, 0], [$row('online_initial')['billed'], $row('online_initial')['collected'], $row('online_initial')['open']]);
        $this->assertSame([11000, 11000], [$row('online_monthly')['billed'], $row('online_monthly')['open']]);
        $this->assertSame(0, $row('fee')['billed']);
        $this->assertSame(54780, $r['sales_total']);
        $cash = app(Revenue::class)->forMonth('2026-12', 'cash');
        $this->assertSame(43780, collect($cash['sales'])->firstWhere('key', 'online_initial')['billed']);

        $rows = collect(app(Journal::class)->forMonth('2026-12'));
        $this->assertTrue($rows->contains(fn ($x) => $x[1] === 'OF-0001' && $x[2] === '売掛金' && $x[6] === 'オンライン初期費用' && $x[4] === 43780));
        $this->assertTrue($rows->contains(fn ($x) => $x[1] === 'OF-0001' && $x[2] === '普通預金' && $x[4] === 43780));
        $this->assertTrue($rows->contains(fn ($x) => $x[6] === 'オンライン月額費用' && $x[4] === 11000));
        $this->assertFalse($rows->contains(fn ($x) => $x[6] === 'プラットフォーム利用料'));   // nothing but the monthly fee was billed
        $this->actingAs($this->admin('accounting'), 'admin')->get('/admin/revenue?period=2026-12')->assertOk()->assertSee('オンライン初期費用')->assertSee('オンライン月額費用');
    }

    public function test_existing_online_merchants_get_the_monthly_fee_from_january_2027_only(): void
    {
        $old = $this->merchant('M-0201', 'online');
        $set = $this->merchant('M-0202', 'online', ['online_fees_from' => '2027-03-01']);
        $both = $this->merchant('M-0203', 'both');
        $migration = require database_path('migrations/2027_02_07_000100_online_monthly_fee_for_existing_merchants.php');
        $migration->up();
        $this->assertSame('2027-01-01', substr((string) $old->fresh()->online_fees_from, 0, 10));
        $this->assertFalse((bool) $old->fresh()->online_initial_fee_pending);
        $this->assertSame('2027-03-01', substr((string) $set->fresh()->online_fees_from, 0, 10));
        $this->assertNull($both->fresh()->online_fees_from);
        $this->assertDatabaseHas('audit_logs', ['action' => 'merchant.online_fees_updated', 'subject_id' => $old->id, 'actor_type' => 'system']);
        $migration->down();
        $this->assertNull($old->fresh()->online_fees_from);
        $this->assertSame('2027-03-01', substr((string) $set->fresh()->online_fees_from, 0, 10));
    }
}
