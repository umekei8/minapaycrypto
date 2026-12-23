<?php

namespace App\Console\Commands;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentChangeRequest;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\ApiKey;
use App\Models\ApiRequest;
use App\Models\ApplicationDocument;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\FeeInvoice;
use App\Models\Inquiry;
use App\Models\LoginHistory;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantChangeRequest;
use App\Models\MerchantInvoice;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Models\PaymentAlert;
use App\Models\PaymentButton;
use App\Models\PaymentLink;
use App\Models\PaymentTransaction;
use App\Models\Refund;
use App\Models\Setting;
use App\Models\Terminal;
use App\Models\TerminalShipment;
use App\Models\TermsVersion;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use App\Services\Agents\JoinFees;
use App\Services\Agents\Settlements;
use App\Services\Auth\Invitations;
use App\Services\Banking\Reconciler;
use App\Services\Billing\Cashbacks;
use App\Services\Billing\FeeBilling;
use App\Services\BusinessCards\BusinessCardOrders;
use App\Services\Merchants\OnlineFees;
use App\Services\Payments\PaymentService;
use App\Services\Terminals\TerminalOrders;
use App\Support\BankAccount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fills a staging database with made-up data so every screen of the three portals has
 * something to show: merchants, agents, months of payments, refunds, alerts, closed months
 * (fee invoices, agent statements, cashback statements), terminals, applications, bank
 * imports, API keys and webhooks.
 *
 * Runs only outside production, once (a setting remembers it). Nothing is mailed while
 * seeding. With an e-mail address, the demo merchant (デモカフェ) and demo agent owners
 * use it as their login, and that address receives the two password-setup mails.
 * Every demo business has "デモ" in its name and uses example.com addresses.
 */
class DemoData extends Command
{
    protected $signature = 'mp:demo-data {email? : login for the demo merchant and agent owners}';

    protected $description = 'Seed made-up data for every screen (staging only, once)';

    /** First day of the demo history. Master rows in force from this day are added when missing. */
    private const START = '2026-08-01';

    private const RATES = ['BTC' => 15200000, 'ETH' => 520000, 'SOL' => 24000, 'XRP' => 360, 'JPYC' => 1];

    private const WALLETS = [
        'BTC' => 'bc1qdemo0000000000000000000000000000000000',
        'ETH' => '0x000000000000000000000000000000000000dEm0',
        'SOL' => 'DemoSo1ana11111111111111111111111111111111',
        'XRP' => 'rDemoXRPLedger11111111111111111',
        'JPYC' => '0x000000000000000000000000000000000000dEm0',
    ];

    private AdminUser $admin;

    /** @var array<string, Merchant> */
    private array $m = [];

    /** @var array<string, Agent> */
    private array $a = [];

    /** @var list<MerchantUser|AgentUser> users who get the password-setup mail */
    private array $logins = [];

    /** The real time the command started: "today" for the newest demo records. */
    private Carbon $now;

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Demo data is never seeded in production.');

            return self::FAILURE;
        }
        if (Setting::get('demo_data_seeded_at')) {
            $this->line('Demo data already seeded: nothing to do.');

            return self::SUCCESS;
        }
        $admin = AdminUser::where('role', 'super')->orderBy('id')->first();
        if (! $admin) {
            $this->line('No admin yet: demo data waits for the first admin.');

            return self::SUCCESS;
        }
        $this->admin = $admin;
        $this->now = Carbon::now();
        $email = $this->argument('email');
        $mailer = config('mail.default');
        config(['mail.default' => 'array']);
        app('mail.manager')->forgetMailers();
        mt_srand(20260901);
        try {
            DB::transaction(function () use ($email) {
                $this->masters();
                $this->agents($email);
                $this->merchants($email);
                $this->terminals();
                $this->payments();
                $this->online();
                $this->refundsAndAlerts();
                $this->closeMonths();
                $this->bankImport();
                $this->applications();
                $this->changeRequests();
                $this->developers();
                $this->inquiries();
                $this->businessCards();
                $this->history();
                Setting::updateOrCreate(['key' => 'demo_data_seeded_at'], ['value' => now()->toIso8601String()]);
            });
        } finally {
            Carbon::setTestNow(Carbon::hasTestNow() && app()->runningUnitTests() ? $this->now : null);
            config(['mail.default' => $mailer]);
            app('mail.manager')->forgetMailers();
        }
        foreach ($this->logins as $user) {
            try {
                app(Invitations::class)->send($user);
            } catch (Throwable $e) {
                report($e);
            }
        }
        $this->info(sprintf('Demo data seeded: %d merchants, %d agents, %d payments.', count($this->m), count($this->a), Payment::count()));

        return self::SUCCESS;
    }

    private function at(string|Carbon $time): Carbon
    {
        $t = $time instanceof Carbon ? $time : Carbon::parse($time);
        Carbon::setTestNow($t);

        return $t;
    }

    /** The master tables start on the operator's launch date; the demo history needs them earlier. */
    private function masters(): void
    {
        foreach (['fee_rates', 'tax_rates', 'agent_rank_terms', 'cashback_tiers', 'product_prices'] as $table) {
            if (DB::table($table)->where('effective_from', '<=', self::START)->exists()) {
                continue;
            }
            $first = DB::table($table)->min('effective_from');
            foreach (DB::table($table)->where('effective_from', $first)->get() as $row) {
                $copy = (array) $row;
                unset($copy['id']);
                DB::table($table)->insert(['effective_from' => self::START, 'created_at' => now(), 'updated_at' => now()] + $copy);
            }
        }
        // Invoices need every issuer field; staging gets clearly fictitious ones where the owner has not set them.
        $issuer = app(FeeBilling::class)->issuer();
        $fill = ['company' => 'みなペイ Crypto（検証環境）', 'postal' => '100-0000', 'address' => '東京都千代田区（検証用の住所）',
            'registration_number' => 'T0000000000000', 'bank' => config('operator.receiving_account.text')];
        foreach ($fill as $k => $v) {
            if (trim((string) ($issuer[$k] ?? '')) === '') {
                $issuer[$k] = $v;
            }
        }
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => $issuer]);
    }

    private function bank(string $holder): array
    {
        return BankAccount::fromInput(['bank_name' => '検証銀行', 'bank_code' => '0009', 'bank_branch' => '本店', 'branch_code' => '001',
            'bank_type' => 'ordinary', 'bank_number' => str_pad((string) mt_rand(1, 9999999), 7, '0', STR_PAD_LEFT), 'bank_holder' => $holder]);
    }

    private function mail(string $key): string
    {
        return "demo-{$key}@example.com";
    }

    private function agents(?string $email): void
    {
        $email = $email && ! AgentUser::where('email', $email)->exists() ? $email : null;   // that login already has an agent
        $rank = fn ($code) => AgentRank::where('code', $code)->firstOrFail();
        $rows = [
            'p' => ['2026-08-20', 'L3', 'corp', 'デモ販売パートナーズ株式会社', '佐藤 健一', '東京都渋谷区道玄坂1-2-3', 'active', null],
            's' => ['2026-09-10', 'L2', 'sole', 'デモ営業サポート', '鈴木 美咲', '大阪府大阪市北区梅田2-4-6', 'active', 'p'],
            'w' => ['2026-12-03', 'L2', 'corp', 'デモ新規代理店合同会社', '高橋 誠', '福岡県福岡市中央区天神1-1-1', 'awaiting_fee', 'p'],
        ];
        foreach ($rows as $key => [$on, $rankCode, $type, $company, $rep, $address, $status, $ref]) {
            $this->at($on.' 10:00');
            $agent = Agent::create([
                'code' => Agent::nextCode(), 'agent_rank_id' => $rank($rankCode)->id, 'referrer_agent_id' => $ref ? $this->a[$ref]->id : null,
                'business_type' => $type, 'company' => $company, 'representative' => $rep, 'email' => $this->mail("agent-{$key}"),
                'phone' => '03-0000-'.str_pad((string) mt_rand(0, 9999), 4, '0', STR_PAD_LEFT), 'postal_code' => '100-0001', 'address' => $address,
                'bank_account' => $this->bank('ﾃﾞﾓ'), 'status' => $status, 'invoice_registration_number' => $type === 'corp' ? 'T1'.str_pad((string) mt_rand(0, 999999999999), 12, '0', STR_PAD_LEFT) : null,
            ]);
            $owner = AgentUser::create(['agent_id' => $agent->id, 'name' => $rep, 'role' => 'owner', 'password' => Invitations::randomPassword(),
                'email' => $key === 'p' && $email ? $email : $this->mail("agent-{$key}")]);
            if ($key === 'p') {
                AgentUser::create(['agent_id' => $agent->id, 'name' => '営業 太郎', 'role' => 'staff', 'password' => Invitations::randomPassword(), 'email' => $this->mail('agent-p-staff')]);
                if ($email) {
                    $this->logins[] = $owner;
                }
            }
            AuditLog::record('agent.created', $this->admin, $agent, null, ['code' => $agent->code, 'demo' => true]);
            $this->a[$key] = $agent;
        }
        // Join fees: the referred agent paid (referral reward for the parent), the newest still owes it.
        foreach (['s' => '2026-09-18', 'w' => null] as $key => $paidOn) {
            $this->at($this->a[$key]->created_at->copy()->addHour());
            $fee = app(JoinFees::class)->issue($this->a[$key], $this->admin);
            if ($fee && $paidOn) {
                $this->at($paidOn.' 11:00');
                $fee->update(['status' => 'paid', 'paid_on' => $paidOn, 'payment_note' => '振込（デモ）', 'referral_rate' => '0.07',
                    'referral_amount' => (int) floor($fee->amount_jpy * 0.07)]);
            }
        }
    }

    private function merchants(?string $email): void
    {
        $email = $email && ! MerchantUser::where('email', $email)->exists() ? $email : null;   // that login already has a merchant
        $rows = [
            'cafe' => ['2026-08-25', 'p', 'corp', '株式会社デモフーズ', 'デモカフェ 渋谷店', 'food', 'both', '佐藤 健一', '東京都渋谷区宇田川町10-1', 'normal', 'merchant', 'active'],
            'shop' => ['2026-09-05', 'p', 'corp', '有限会社デモ商店', 'デモ雑貨店 吉祥寺', 'retail', 'terminal', '田中 花子', '東京都武蔵野市吉祥寺本町1-5-2', 'speed', 'merchant', 'active'],
            'hotel' => ['2026-09-12', 's', 'corp', '株式会社デモホテルズ', 'デモホテル 京都', 'lodging', 'both', '山本 大輔', '京都府京都市下京区四条通1-1', 'security', 'customer', 'active'],
            'salon' => ['2026-09-20', null, 'sole', 'デモ美容室', 'デモ美容室 Lien', 'beauty', 'terminal', '中村 由美', '神奈川県横浜市西区みなとみらい2-2', 'normal', 'merchant', 'active'],
            'ec' => ['2026-10-01', 's', 'corp', 'デモEC株式会社', 'デモ EC ストア', 'ec', 'online', '小林 拓也', '大阪府大阪市中央区本町3-3', 'normal', 'merchant', 'active'],
            'clinic' => ['2026-10-15', 'p', 'sole', 'デモ整体院', 'デモ整体院 新宿', 'service', 'terminal', '加藤 修', '東京都新宿区西新宿1-1-1', 'normal', 'merchant', 'suspended'],
            'web' => ['2026-12-01', 'p', 'corp', '株式会社デモウェブ', 'デモ Web ショップ', 'ec', 'online', '森 恵', '福岡県福岡市中央区天神1-1-1', 'normal', 'merchant', 'active'],
        ];
        foreach ($rows as $key => [$on, $agent, $type, $company, $store, $industry, $usage, $rep, $address, $mode, $payer, $status]) {
            $this->at($on.' 14:00');
            $merchant = Merchant::create([
                'code' => Merchant::nextCode(), 'agent_id' => $agent ? $this->a[$agent]->id : null, 'business_type' => $type, 'company' => $company,
                'store_name' => $store, 'industry' => $industry, 'usage' => $usage, 'representative' => $rep, 'email' => $this->mail("m-{$key}"),
                'phone' => '03-1111-'.str_pad((string) mt_rand(0, 9999), 4, '0', STR_PAD_LEFT), 'postal_code' => '150-0001', 'address' => $address,
                'website' => in_array($usage, ['both', 'online'], true) ? 'https://example.com/'.$key : null, 'bank_account' => $this->bank('ﾃﾞﾓ'),
                'payment_mode' => $mode, 'fee_payer' => $payer, 'enabled_currencies' => array_keys(self::RATES), 'status' => $status,
                'suspend_reason' => $status === 'suspended' ? '本人確認書類の再提出待ち（デモ）' : null,
            ]);
            foreach (self::WALLETS as $c => $addr) {
                MerchantWallet::create(['merchant_id' => $merchant->id, 'currency' => $c, 'address' => $addr,
                    'destination_tag' => $c === 'XRP' ? (string) (1000 + $merchant->id) : null, 'tag_required' => $c === 'XRP', 'verified_at' => now()]);
            }
            $owner = MerchantUser::create(['merchant_id' => $merchant->id, 'name' => $rep, 'role' => 'owner', 'password' => Invitations::randomPassword(),
                'email' => $key === 'cafe' && $email ? $email : $this->mail("m-{$key}")]);
            if ($key === 'cafe') {
                MerchantUser::create(['merchant_id' => $merchant->id, 'name' => '店長 山田', 'role' => 'staff', 'password' => Invitations::randomPassword(), 'email' => $this->mail('m-cafe-staff')]);
                if ($email) {
                    $this->logins[] = $owner;
                }
            }
            AuditLog::record('merchant.created', $this->admin, $merchant, null, ['code' => $merchant->code, 'demo' => true]);
            $this->m[$key] = $merchant;
        }
        // The partner agent is also the cafe's operator: its portal shows the agent features.
        $this->a['p']->update(['merchant_id' => $this->m['cafe']->id]);
        // オンラインのみ: the EC store paid its initial fee (monthly fee from its start), the web shop still owes it
        // (live payments on hold, test mode only), so staging shows both.
        foreach (['ec' => '2026-10-08', 'web' => null] as $key => $paidOn) {
            $merchant = $this->m[$key];
            $merchant->update(['online_fees_from' => $merchant->created_at->toDateString(), 'online_initial_fee_pending' => true]);
            $this->at($merchant->created_at->copy()->addHour());
            $fee = app(OnlineFees::class)->issue($merchant, $this->admin);
            if ($fee && $paidOn) {
                $this->at($paidOn.' 11:00');
                app(OnlineFees::class)->markPaid($fee, $paidOn, '振込（デモ）', $this->admin);
            }
        }
    }

    private function terminals(): void
    {
        $orders = app(TerminalOrders::class);
        $owner = fn ($k) => $this->a[$k]->users()->where('role', 'owner')->first();
        $plan = [
            ['p', '2026-08-28', 6, 'delivered'], ['s', '2026-09-22', 3, 'delivered'], ['p', '2026-11-20', 2, 'shipped'], ['p', '2026-12-07', 3, 'unpaid'],
        ];
        foreach ($plan as [$k, $on, $qty, $status]) {
            $this->at($on.' 15:00');
            $agent = $this->a[$k];
            $order = $orders->place($owner($k), $qty, ['name' => $agent->company, 'postal' => '100-0001', 'address' => $agent->address, 'phone' => $agent->phone]);
            if ($status === 'unpaid') {
                continue;
            }
            $paid = Carbon::parse($on)->addDays(2);
            $order->update(['status' => $status, 'paid_on' => $paid->toDateString(), 'payment_note' => '振込（デモ）', 'carrier' => 'ヤマト運輸',
                'tracking_no' => (string) mt_rand(100000000000, 999999999999), 'shipped_at' => $paid->copy()->addDays(2), 'delivered_at' => $status === 'delivered' ? $paid->copy()->addDays(3) : null]);
            for ($i = 0; $i < $qty; $i++) {
                Terminal::create(['serial' => 'Z108'.str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT), 'device_no' => Terminal::nextDeviceNo(),
                    'owner_agent_id' => $agent->id, 'status' => 'stock', 'terminal_order_id' => $order->id]);
            }
        }
        // Shipments from the agents' stock to their merchants (activated, sending heartbeats).
        $ship = [['cafe', '2026-09-03', 2], ['shop', '2026-09-08', 1], ['hotel', '2026-09-25', 2], ['clinic', '2026-10-18', 1]];
        foreach ($ship as [$k, $on, $qty]) {
            $merchant = $this->m[$k];
            $this->at($on.' 09:00');
            $s = TerminalShipment::create(['number' => TerminalShipment::nextNumber(), 'merchant_id' => $merchant->id, 'agent_id' => $merchant->agent_id,
                'quantity' => $qty, 'ship_to' => ['name' => $merchant->store_name, 'company' => $merchant->company, 'postal' => (string) $merchant->postal_code,
                    'address' => (string) $merchant->address, 'phone' => (string) $merchant->phone],
                'due_on' => Carbon::parse($on)->addDays(TerminalShipment::DUE_DAYS)->toDateString(), 'source' => 'application', 'notified_at' => now()]);
            $units = Terminal::where('owner_agent_id', $merchant->agent_id)->where('status', 'stock')->whereNull('merchant_id')->orderBy('id')->limit($qty)->get();
            $s->update(['status' => 'shipped', 'shipped_on' => Carbon::parse($on)->addDay()->toDateString(), 'carrier' => 'ヤマト運輸',
                'tracking_no' => (string) mt_rand(100000000000, 999999999999), 'shipped_by_type' => 'agent', 'shipped_by' => $merchant->agent->users()->first()->id]);
            foreach ($units as $t) {
                $stopped = $k === 'clinic';
                $t->update(['merchant_id' => $merchant->id, 'terminal_shipment_id' => $s->id, 'status' => $stopped ? 'stopped' : 'active',
                    'activated_at' => Carbon::parse($on)->addDays(3), 'last_heartbeat_at' => $stopped ? Carbon::parse('2026-11-30 18:00') : $this->now->copy()->subMinutes(5),
                    'app_version' => '1.4.2', 'location' => $merchant->store_name.' レジ', 'stop_reason' => $stopped ? '加盟店の利用停止に伴う遠隔停止（デモ）' : null,
                    'last_status' => ['battery' => mt_rand(40, 100), 'network' => 'wifi', 'printer' => 'ok']]);
            }
        }
        // Operator stock, and an open shipment for the shop's second terminal.
        foreach (range(1, 2) as $i) {
            Terminal::create(['serial' => 'Z108'.str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT), 'device_no' => Terminal::nextDeviceNo(), 'status' => 'stock']);
        }
        $this->at('2026-12-06 10:00');
        $shop = $this->m['shop'];
        TerminalShipment::create(['number' => TerminalShipment::nextNumber(), 'merchant_id' => $shop->id, 'agent_id' => $shop->agent_id, 'quantity' => 1,
            'ship_to' => ['name' => $shop->store_name, 'company' => $shop->company, 'postal' => (string) $shop->postal_code, 'address' => (string) $shop->address, 'phone' => (string) $shop->phone],
            'due_on' => '2026-12-13', 'source' => 'merchant', 'notified_at' => now()]);
    }

    private function rate(string $c, Carbon $day): string
    {
        $base = self::RATES[$c];
        if ($c === 'JPYC') {
            return '1';
        }
        $wave = 1 + 0.06 * sin($day->dayOfYear / 9 + strlen($c)) + (mt_rand(-100, 100) / 10000);

        return (string) BigDecimal::of($base)->multipliedBy((string) round($wave, 6))->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * One payment through its life. $outcome: confirmed | overpaid | short (underpaid, then expired) | expired | canceled.
     */
    private function payment(Merchant $merchant, Carbon $at, int $amount, string $currency, string $outcome, string $channel, array $extra = []): Payment
    {
        $this->at($at);
        $q = PaymentService::quote($amount, $merchant->fee_payer);
        $cur = Currency::where('code', $currency)->firstOrFail();
        $rate = $this->rate($currency, $at);
        $crypto = BigDecimal::of($q['total_jpy'])->dividedBy($rate, $cur->decimals, RoundingMode::Up);
        $terminal = $channel === 'terminal' ? Terminal::where('merchant_id', $merchant->id)->whereIn('status', ['active', 'stopped'])->inRandomOrder()->value('id') : null;
        $p = Payment::create([
            'public_id' => 'pay_'.Str::random(20), 'merchant_id' => $merchant->id, 'channel' => $channel, 'terminal_id' => $terminal,
            'amount_jpy' => $amount, 'fee_payer' => $merchant->fee_payer, 'fee_rate' => $q['fee_rate'], 'tax_rate' => $q['tax_rate'],
            'fee_jpy' => $q['fee_jpy'], 'total_jpy' => $q['total_jpy'], 'mode' => $merchant->payment_mode, 'status' => 'requires_currency',
            'expires_at' => $at->copy()->addMinutes(15), 'livemode' => true,
            'order_id' => $channel === 'api' ? 'ORD-'.mt_rand(10000, 99999) : null,
            'description' => $extra['description'] ?? null,
        ] + array_diff_key($extra, ['description' => 1]));
        $p->statusLogs()->create(['from' => null, 'to' => 'requires_currency', 'source' => $channel, 'at' => now()]);
        if ($outcome === 'canceled' && mt_rand(0, 1)) {
            $this->at($at->copy()->addMinutes(2));
            $p->moveTo('canceled', $channel);

            return $p;
        }
        $this->at($at->copy()->addSeconds(20));
        $p->moveTo('awaiting_payment', $channel, [
            'currency' => $currency, 'network' => $cur->network, 'market_rate_jpy' => $rate, 'rate_jpy' => $rate, 'rate_locked_until' => now()->addMinutes(15),
            'crypto_amount' => (string) $crypto, 'pay_to_address' => self::WALLETS[$currency], 'destination_tag' => $currency === 'XRP' ? (string) mt_rand(100000, 999999) : null,
            'required_confirmations' => (int) ($cur->confirmations[$merchant->payment_mode] ?? 1), 'expires_at' => now()->addMinutes(15),
        ]);
        if ($outcome === 'canceled') {
            $this->at($at->copy()->addMinutes(3));
            $p->moveTo('canceled', $channel);

            return $p;
        }
        if ($outcome === 'expired') {
            $this->at($at->copy()->addMinutes(16));
            $p->moveTo('expired', 'cron', ['last_checked_at' => now()]);

            return $p;
        }
        $received = match ($outcome) {
            'overpaid' => $crypto->multipliedBy('1.08')->toScale($cur->decimals, RoundingMode::Down),
            'short' => $crypto->multipliedBy('0.85')->toScale($cur->decimals, RoundingMode::Down),
            default => $crypto,
        };
        $this->at($at->copy()->addSeconds(mt_rand(40, 150)));
        PaymentTransaction::create(['payment_id' => $p->id, 'tx_hash' => $this->txHash($currency), 'amount' => (string) $received,
            'from_address' => $currency === 'XRP' ? 'rCustomer'.Str::random(20) : (str_starts_with(self::WALLETS[$currency], '0x') ? '0x'.Str::lower(Str::random(40)) : Str::random(34)),
            'block_height' => mt_rand(800000, 23000000), 'confirmations' => $p->required_confirmations, 'detected_at' => now(), 'status' => 'confirmed']);
        if ($outcome === 'short') {
            $p->moveTo('underpaid', 'cron', ['received_amount' => (string) $received, 'detected_at' => now()]);
            $this->at($at->copy()->addMinutes(16));
            $p->moveTo('expired', 'cron', ['last_checked_at' => now()]);

            return $p;
        }
        $p->moveTo('detected', 'cron', ['received_amount' => (string) $received, 'detected_at' => now()]);
        $this->at($at->copy()->addMinutes(mt_rand(3, 25)));
        $p->moveTo($outcome === 'overpaid' ? 'overpaid' : 'confirmed', 'cron', [
            'confirmed_at' => now(), 'current_confirmations' => $p->required_confirmations, 'last_checked_at' => now(),
            'fee_crypto' => Payment::feeFor((string) $received, (string) $p->fee_rate, $p->amount_jpy, $p->total_jpy),
            'receipt_sent_at' => $p->customer_email ? now() : null,
        ]);

        return $p;
    }

    private function txHash(string $currency): string
    {
        return match ($currency) {
            'XRP' => strtoupper(bin2hex(random_bytes(32))),
            'SOL' => Str::random(88),
            'ETH', 'JPYC' => '0x'.bin2hex(random_bytes(32)),
            default => bin2hex(random_bytes(32)),
        };
    }

    private function pick(array $weights): string
    {
        $r = mt_rand(1, array_sum($weights));
        foreach ($weights as $k => $w) {
            if (($r -= $w) <= 0) {
                return $k;
            }
        }

        return array_key_first($weights);
    }

    /** Terminal payments every day since each merchant started. */
    private function payments(): void
    {
        $profile = [
            'cafe' => [[600, 4800], 4], 'shop' => [[1200, 18000], 3], 'hotel' => [[18000, 160000], 2], 'salon' => [[4400, 22000], 2], 'clinic' => [[3300, 8800], 2],
        ];
        $coins = ['BTC' => 30, 'ETH' => 22, 'XRP' => 18, 'SOL' => 12, 'JPYC' => 18];
        $outcomes = ['confirmed' => 84, 'expired' => 7, 'canceled' => 5, 'short' => 2, 'overpaid' => 2];
        $today = $this->now->copy()->startOfDay();
        foreach ($profile as $key => [[$min, $max], $perDay]) {
            $merchant = $this->m[$key];
            $day = $merchant->created_at->copy()->addDays(4)->startOfDay();
            $until = $key === 'clinic' ? Carbon::parse('2026-11-30') : $today->copy()->subDay();
            for (; $day->lte($until); $day->addDay()) {
                $n = mt_rand(0, $perDay + ($day->isWeekend() ? 1 : 0));
                for ($i = 0; $i < $n; $i++) {
                    $at = $day->copy()->setTime(mt_rand(10, 20), mt_rand(0, 59), mt_rand(0, 59));
                    $amount = (int) (round(mt_rand($min, $max) / 100) * 100);
                    $this->payment($merchant, $at, $amount, $this->pick($coins), $this->pick($outcomes), 'terminal');
                }
            }
        }
        // Today so far.
        foreach (['cafe' => 3, 'shop' => 1, 'hotel' => 1] as $key => $n) {
            for ($i = 0; $i < $n; $i++) {
                $this->payment($this->m[$key], $this->now->copy()->subMinutes(30 + $i * 25), mt_rand(8, 60) * 100, $this->pick($coins), 'confirmed', 'terminal');
            }
        }
    }

    /** Payment links, buttons, merchant invoices and API payments for the online merchants. */
    private function online(): void
    {
        $ec = $this->m['ec'];
        $ecOwner = $ec->users()->first();
        $cafe = $this->m['cafe'];
        $cafeOwner = $cafe->users()->where('role', 'owner')->first();
        $coins = ['BTC' => 3, 'ETH' => 3, 'JPYC' => 4, 'SOL' => 1, 'XRP' => 1];

        // API payments of the EC store.
        $day = Carbon::parse('2026-10-05');
        for (; $day->lt($this->now->copy()->startOfDay()); $day->addDay()) {
            for ($i = mt_rand(0, 3); $i > 0; $i--) {
                $this->payment($ec, $day->copy()->setTime(mt_rand(0, 23), mt_rand(0, 59)), mt_rand(20, 300) * 100, $this->pick($coins),
                    $this->pick(['confirmed' => 85, 'expired' => 10, 'canceled' => 5]), 'api', ['customer_email' => $this->mail('customer'.mt_rand(1, 40))]);
            }
        }

        // Payment links: used once, reusable, expired unused.
        $links = [
            ['2026-11-12 13:00', $cafe, $cafeOwner, 'ケータリング（12名様分）', 48000, false, 'confirmed'],
            ['2026-11-20 10:00', $ec, $ecOwner, 'オンライン講座 受講料', 9800, true, 'confirmed'],
            ['2026-12-01 16:00', $cafe, $cafeOwner, '貸切パーティー 予約金', 30000, false, null],
        ];
        foreach ($links as [$on, $merchant, $user, $title, $amount, $reusable, $outcome]) {
            $this->at($on);
            $link = PaymentLink::create(['number' => PaymentLink::nextNumber(), 'token' => PaymentLink::newToken(), 'merchant_id' => $merchant->id, 'livemode' => true,
                'title' => $title, 'amount_jpy' => $amount, 'customer_email' => $reusable ? null : $this->mail('guest'), 'message' => 'ご利用ありがとうございます。',
                'reusable' => $reusable, 'expires_at' => now()->addDays($reusable ? 30 : 3), 'created_by' => $user->id,
                'sent_at' => $reusable ? null : now(), 'send_count' => $reusable ? 0 : 1, 'opened_at' => $outcome ? now()->addHour() : null]);
            if ($outcome) {
                foreach (range(1, $reusable ? 4 : 1) as $n) {
                    $this->payment($merchant, Carbon::parse($on)->addHours(2 + $n * 20), $amount, $this->pick($coins), $outcome, 'link',
                        ['payment_link_id' => $link->id, 'description' => $title]);
                }
            }
        }

        // Payment buttons (HTML tag).
        foreach ([['ドリップバッグ 10個セット', 2400], ['オリジナルマグカップ', 3800]] as $i => [$title, $amount]) {
            $this->at('2026-11-0'.($i + 2).' 11:00');
            $button = PaymentButton::create(['number' => PaymentButton::newNumber(), 'merchant_id' => $ec->id, 'title' => $title, 'amount_jpy' => $amount,
                'display' => $i ? 'page' : 'modal', 'return_url' => 'https://example.com/thanks', 'created_by' => $ecOwner->id]);
            foreach (range(1, 5 + $i * 3) as $n) {
                $this->payment($ec, Carbon::parse('2026-11-05')->addDays($n * 3)->setTime(21, $n), $amount, $this->pick($coins), 'confirmed', 'tag',
                    ['payment_button_id' => $button->id, 'description' => $title]);
            }
        }

        // Merchant invoices (請求書決済): paid, sent and waiting, draft.
        $inv = [
            ['2026-11-05 10:00', '株式会社サンプル商事', '御中', '11月分 コーヒー豆卸', [['description' => 'コーヒー豆 ブレンド 1kg', 'quantity' => 12, 'unit_price' => 3200, 'tax_rate' => '8'], ['description' => '配送料', 'quantity' => 1, 'unit_price' => 1500, 'tax_rate' => '10']], 'paid'],
            ['2026-12-02 10:00', '合同会社テスト企画', '御中', 'イベント出店費', [['description' => '出店ブース利用料', 'quantity' => 1, 'unit_price' => 55000, 'tax_rate' => '10']], 'sent'],
            ['2026-12-08 17:00', '山田 太郎', '様', 'ケータリング お見積り', [['description' => 'ランチボックス', 'quantity' => 20, 'unit_price' => 1200, 'tax_rate' => '8']], 'draft'],
        ];
        foreach ($inv as [$on, $customer, $hon, $title, $lines, $state]) {
            $this->at($on);
            $totals = MerchantInvoice::totals($lines, 'excl');
            $invoice = MerchantInvoice::create(['merchant_id' => $cafe->id, 'livemode' => true, 'created_by' => $cafeOwner->id, 'customer_name' => $customer, 'honorific' => $hon,
                'customer_email' => $this->mail('billing'), 'title' => $title, 'due_on' => Carbon::parse($on)->addDays(14)->toDateString(), 'price_mode' => 'excl', 'lines' => $lines,
                'registration_number' => 'T1234567890123', 'notes' => 'お支払いは請求書のリンクから暗号資産でお願いします。', ...$totals]);
            if ($state === 'draft') {
                continue;
            }
            $invoice->forceFill(['number' => MerchantInvoice::nextNumber($cafe->id), 'token' => MerchantInvoice::newToken(), 'issued_on' => today(), 'issued_at' => now(),
                'sent_at' => now(), 'send_count' => 1, 'opened_at' => now()->addHours(3), 'last_opened_at' => now()->addDay()])->save();
            if ($state === 'paid') {
                $this->payment($cafe, Carbon::parse($on)->addDays(2), $invoice->total_jpy, 'JPYC', 'confirmed', 'invoice', ['merchant_invoice_id' => $invoice->id, 'description' => $title]);
            }
        }
    }

    private function refundsAndAlerts(): void
    {
        $owner = fn (Merchant $m) => $m->users()->where('role', 'owner')->first();
        $done = Payment::whereIn('status', ['confirmed'])->whereIn('merchant_id', [$this->m['cafe']->id, $this->m['shop']->id, $this->m['hotel']->id])
            ->where('confirmed_at', '<', '2026-12-05')->orderBy('id')->get()
            ->groupBy('merchant_id')->map->shuffle(mt_rand())->flatMap->take(3)->shuffle(mt_rand())->take(7)->values();   // seeded: every demo merchant gets refunds
        $plans = [
            ['cash', 'done', 'customer', 'full'], ['bank', 'done', 'defect', 'part'], ['crypto_same', 'done', 'customer', 'full'],
            ['crypto_same', 'done', 'duplicate', 'full'], ['cash', 'pending', 'defect', 'part'], ['other', 'canceled', 'other', 'part'], ['crypto_other', 'done', 'customer', 'part'],
        ];
        foreach ($done->values() as $i => $p) {
            [$method, $status, $reason, $scope] = $plans[$i];
            $this->at($p->confirmed_at->copy()->addDays(mt_rand(1, 5))->setTime(15, 0));
            $amount = $scope === 'full' ? $p->total_jpy : (int) (floor($p->total_jpy / 3 / 100) * 100 ?: 100);
            $crypto = str_starts_with($method, 'crypto');
            $currency = $method === 'crypto_other' ? 'JPYC' : $p->currency;
            $r = Refund::create([
                'public_id' => Refund::nextId(), 'payment_id' => $p->id, 'merchant_id' => $p->merchant_id, 'livemode' => true, 'created_by' => $owner($p->merchant)->id,
                'scope' => $scope, 'amount_jpy' => $amount, 'reason' => $reason, 'method' => $method, 'status' => $status === 'canceled' ? 'pending' : $status,
                'currency' => $crypto ? $currency : null, 'crypto_amount' => $crypto ? (string) BigDecimal::of($amount)->dividedBy($currency === 'JPYC' ? '1' : (string) $p->rate_jpy, 8, RoundingMode::Down) : null,
                'to_address' => $crypto ? ($currency === 'XRP' ? 'rCustomerRefund1111111111111111' : '0x'.str_repeat('a', 40)) : null,
                'tx_hash' => $crypto && $status === 'done' ? $this->txHash($currency) : null, 'refunded_at' => $status === 'done' ? now() : null,
                'chain_status' => $crypto && $status === 'done' ? 'matched' : null, 'chain_checked_at' => $crypto && $status === 'done' ? now() : null,
                'memo' => 'デモの返金記録です。',
            ]);
            if ($status === 'canceled') {
                $r->update(['status' => 'canceled', 'cancel_reason' => '二重に記録したため取消（デモ）']);
            }
            Refund::syncPaymentStatus($p);
            AuditLog::record('refund.created', $owner($p->merchant), $r, null, ['status' => $r->status, 'amount_jpy' => $amount]);
        }

        // Alerts: the short and over payments raised them; some are dealt with.
        foreach (Payment::where('status', 'expired')->where('received_amount', '>', 0)->orderBy('id')->get() as $i => $p) {
            PaymentAlert::create(['type' => 'underpaid', 'payment_id' => $p->id, 'merchant_id' => $p->merchant_id, 'currency' => $p->currency,
                'message' => '期限までに不足分が届きませんでした（デモ）', 'raised_at' => $p->updated_at, 'notified_at' => $p->updated_at,
                'status' => $i % 2 ? 'resolved' : 'open', 'resolved_at' => $i % 2 ? $p->updated_at->copy()->addDay() : null,
                'resolved_by' => $i % 2 ? $this->admin->id : null, 'resolution' => $i % 2 ? '加盟店が不足分を現金で受領' : null]);
        }
        foreach (Payment::where('status', 'overpaid')->orderBy('id')->get() as $i => $p) {
            PaymentAlert::create(['type' => 'overpaid', 'payment_id' => $p->id, 'merchant_id' => $p->merchant_id, 'currency' => $p->currency,
                'message' => '請求額を超える送金を受け取りました（デモ）', 'raised_at' => $p->confirmed_at, 'notified_at' => $p->confirmed_at,
                'status' => $i ? 'resolved' : 'open', 'resolved_at' => $i ? $p->confirmed_at->copy()->addDays(2) : null,
                'resolved_by' => $i ? $this->admin->id : null, 'resolution' => $i ? '超過分を返金済み' : null]);
        }
        $delayed = Payment::where('status', 'confirmed')->where('currency', 'BTC')->orderByDesc('id')->first();
        PaymentAlert::create(['type' => 'delay', 'payment_id' => $delayed?->id, 'merchant_id' => $delayed?->merchant_id, 'currency' => 'BTC',
            'message' => '承認が120分を超えています（デモ）', 'raised_at' => '2026-12-04 13:00', 'status' => 'resolved', 'resolved_at' => '2026-12-04 15:10', 'resolution' => '決済が完了したため自動で解消']);
        PaymentAlert::create(['type' => 'monitor_error', 'currency' => 'SOL', 'message' => 'SOL のチェーン監視でエラーが続いています（デモ）',
            'raised_at' => '2026-11-18 03:12', 'status' => 'resolved', 'resolved_at' => '2026-11-18 03:40', 'resolution' => '自動復旧']);
        PaymentAlert::create(['type' => 'rate_spread', 'currency' => 'XRP', 'message' => 'XRP のレート取得元の差が2%を超えました（デモ）', 'raised_at' => '2026-12-08 22:05', 'status' => 'open']);
    }

    /** August to November: rates confirmed, invoices, agent statements and cashback statements issued; most of it paid. */
    private function closeMonths(): void
    {
        foreach (['2026-08', '2026-09', '2026-10', '2026-11'] as $period) {
            if (MonthClose::where('period', $period)->exists()) {
                continue;
            }
            [, $end] = MonthClose::range($period);
            $last = $end->copy()->subDay();
            $rates = [];
            foreach (array_keys(self::RATES) as $c) {
                $r = $this->rate($c, $last);
                $rates[$c] = ['rate' => $r, 'sources' => $c === 'JPYC' ? ['fixed' => '1'] : ['coingecko' => $r, 'coinmarketcap' => $r]];
            }
            $this->at($last->copy()->setTime(23, 59));
            $close = MonthClose::create(['period' => $period, 'status' => 'draft', 'rates' => $rates, 'rates_fetched_at' => now()]);
            $this->at($end->copy()->setTime(10, 0));
            $invoices = app(FeeBilling::class)->confirm($close, $this->admin);
            $settlements = app(Settlements::class)->confirm($period, $this->admin);
            $cashbacks = app(Cashbacks::class)->confirm($period, $this->admin);
            if ($period === '2026-11') {
                continue;   // issued on 1 December: still open (some are reconciled by the bank import)
            }
            $paidOn = $end->copy()->addDays(mt_rand(10, 25))->toDateString();
            foreach ($invoices as $i => $inv) {
                // One October invoice stays unpaid: it shows up in the dunning tab.
                if ($period === '2026-10' && $i === 0) {
                    $inv->update(['reminders' => ['due_soon' => '2026-11-23', 'overdue' => '2026-12-01', 'final' => '2026-12-07']]);

                    continue;
                }
                $inv->update(['status' => 'paid', 'paid_on' => $paidOn, 'payment_note' => '振込（デモ）']);
            }
            foreach ($settlements as $s) {
                if ($s->status === 'unpaid') {
                    $s->update(['status' => 'paid', 'paid_on' => $s->due_on, 'payment_note' => $s->kind === 'payout' ? '振込済（デモ）' : '入金確認（デモ）']);
                }
            }
            foreach ($cashbacks as $c) {
                if ($c->status === 'unpaid') {
                    $c->update(['status' => 'paid', 'paid_on' => $c->due_on, 'payment_note' => '振込済（デモ）']);
                }
            }
        }
    }

    /** A 全銀 statement for early December: two November invoices and a terminal order paid, one transfer left to check. */
    private function bankImport(): void
    {
        $this->at('2026-12-08 09:30');
        $rows = [];
        foreach (FeeInvoice::with('merchant')->where('period', '2026-11')->orderBy('id')->limit(2)->get() as $i => $inv) {
            $rows[] = ['08120'.($i + 3), $inv->total_jpy, str_replace('-', '', $inv->merchant->code).' ﾃﾞﾓ'];
        }
        $rows[] = ['081205', 12345, 'ﾔﾏﾀﾞ ﾀﾛｳ'];
        try {
            app(Reconciler::class)->import($this->zengin($rows), 'demo-meisai-202612.txt', $this->admin);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function f(string|int $v, int $len, bool $num = false): string
    {
        $b = mb_convert_encoding((string) $v, 'SJIS-win', 'UTF-8');

        return $num ? str_pad($b, $len, '0', STR_PAD_LEFT) : str_pad(substr($b, 0, $len), $len, ' ');
    }

    /** @param list<array{0: string, 1: int, 2: string}> $rows [和暦 YYMMDD, amount, payer] */
    private function zengin(array $rows): string
    {
        $f = [self::class, 'f'];
        $recs = ['1'.'03'.'0'.'081208'.'081201'.'081208'.'0009'.$f('ｹﾝｼｮｳｷﾞﾝｺｳ', 15).'001'.$f('ﾎﾝﾃﾝ', 15).'   '.'1'.$f('0000001', 10).$f('ﾐﾅﾍﾟｲ', 40).'0'.'0'.$f(0, 14, true).str_repeat(' ', 71)];
        $total = 0;
        foreach ($rows as $i => [$on, $amount, $payer]) {
            $total += $amount;
            $recs[] = '2'.$f($i + 1, 8, true).$on.$on.'1'.'11'.$f($amount, 12, true).$f(0, 12, true).'000000'.'000000'.' '.'       '.'   '
                .$f('', 10).$f($payer, 48).$f('ｻｸﾗｷﾞﾝｺｳ', 15).$f('ｼﾌﾞﾔ', 15).$f('ﾌﾘｺﾐ', 20).$f('', 20).' ';
        }
        $recs[] = '8'.$f(count($rows), 6, true).$f($total, 13, true).$f(0, 6, true).$f(0, 13, true).'0'.$f(0, 14, true).str_repeat(' ', 146);
        $recs[] = '9'.str_repeat(' ', 199);

        return implode("\r\n", $recs)."\r\n";
    }

    /** A tiny PDF that says it is a sample, for the document viewers. */
    private function samplePdf(string $dir, string $name): array
    {
        $text = 'DEMO SAMPLE - NOT A REAL DOCUMENT';
        $stream = "BT /F1 18 Tf 60 400 Td ({$text}) Tj ET";
        $objs = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objs as $i => $o) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$o}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref
0 '.(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }
        $pdf .= 'trailer << /Size '.(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
        $path = $dir.'/'.Str::random(16).'.pdf';
        Storage::disk('local')->put($path, $pdf);

        return ['path' => $path, 'name' => $name, 'mime' => 'application/pdf', 'size' => strlen($pdf)];
    }

    /** Merchant and agent applications at every step of the review. */
    private function applications(): void
    {
        $terms = TermsVersion::current('merchant');
        $agentTerms = TermsVersion::current('agent');
        if (! $terms || ! $agentTerms) {
            return;
        }
        $rows = [
            ['2026-12-08 11:00', 'documents', 'カフェ デモ珈琲', 'food', null],
            ['2026-12-06 15:00', 'incomplete', 'デモ古着店', 'retail', 'p'],
            ['2026-12-04 10:00', 'review', 'デモ旅館 箱根', 'lodging', 's'],
            ['2026-12-02 09:00', 'contract', 'デモネイルサロン', 'beauty', null],
            ['2026-11-25 13:00', 'rejected', 'デモ投資スクール', 'other', null],
        ];
        foreach ($rows as $i => [$on, $status, $store, $industry, $agent]) {
            $this->at($on);
            $app = MerchantApplication::create([
                'public_id' => MerchantApplication::nextId(), 'status' => $status, 'source' => $agent ? 'agent_proxy' : 'web', 'agent_id' => $agent ? $this->a[$agent]->id : null,
                'business_type' => $i % 2 ? 'sole' : 'corp', 'company' => $store.'（運営会社）', 'store_name' => $store, 'industry' => $industry, 'usage' => 'terminal',
                'representative' => '申込 太郎'.($i + 1), 'email' => $this->mail('apply'.($i + 1)), 'phone' => '03-2222-000'.$i, 'postal_code' => '100-0001',
                'address' => '東京都千代田区丸の内1-'.($i + 1), 'monthly_volume' => array_keys(MerchantApplication::VOLUMES)[$i % 4], 'terminal_count' => 1 + $i % 2,
                'terms_version_id' => $terms->id, 'terms_agreed_at' => now(), 'submitted_at' => now(), 'ip' => '192.0.2.'.(10 + $i),
                'screening' => in_array($status, ['review', 'contract', 'rejected'], true) ? ($status === 'rejected' ? 'ng' : 'ok') : null,
                'industry_check' => in_array($status, ['review', 'contract', 'rejected'], true) ? ($status === 'rejected' ? 'ng' : 'ok') : null,
                'decision_reason' => $status === 'rejected' ? '取扱不可の業種のため（デモ）' : null, 'decided_at' => $status === 'rejected' ? now()->addDay() : null,
                'assignee_id' => $status === 'documents' ? null : $this->admin->id,
            ]);
            foreach (['identity' => 'license', 'registration' => null] as $kind => $idType) {
                $doc = $this->samplePdf("applications/{$app->public_id}", $kind.'.pdf');
                ApplicationDocument::create(['merchant_application_id' => $app->id, 'kind' => $kind, 'id_type' => $idType, 'path' => $doc['path'],
                    'original_name' => $doc['name'], 'mime' => $doc['mime'], 'size' => $doc['size'],
                    'status' => $status === 'incomplete' && $kind === 'identity' ? 'returned' : ($status === 'documents' ? 'pending' : 'accepted')]);
            }
        }
        $this->at('2026-12-07 14:00');
        $docs = [];
        foreach (['identity' => 'license', 'registration' => null] as $kind => $idType) {
            $docs[] = ['kind' => $kind, 'id_type' => $idType, 'status' => 'pending'] + $this->samplePdf('agent-applications/demo', $kind.'.pdf');
        }
        AgentApplication::create([
            'public_id' => AgentApplication::nextId(), 'status' => 'documents', 'referrer_agent_id' => $this->a['p']->id,
            'agent_rank_id' => AgentRank::where('code', 'L1')->value('id'), 'business_type' => 'corp', 'company' => 'デモ紹介エージェント株式会社',
            'representative' => '伊藤 さくら', 'email' => $this->mail('agent-apply'), 'phone' => '03-3333-0000', 'postal_code' => '100-0001',
            'address' => '東京都港区芝公園4-2-8', 'documents' => $docs, 'terms_version_id' => $agentTerms->id, 'terms_agreed_at' => now(),
            'submitted_at' => now(), 'ip' => '192.0.2.50', 'source' => 'web',
        ]);
    }

    private function changeRequests(): void
    {
        $this->at('2026-12-05 16:00');
        $cafe = $this->m['cafe'];
        $doc = $this->samplePdf('change-requests', 'passbook.pdf');
        MerchantChangeRequest::create(['merchant_id' => $cafe->id, 'requested_by' => $cafe->users()->first()->id,
            'fields' => ['phone' => [$cafe->phone, '03-9999-0000'], 'bank_account' => [BankAccount::masked($cafe->bank_account), BankAccount::masked($newBank = $this->bank('ﾃﾞﾓﾌｰｽﾞ'))]],
            'bank_account' => $newBank,
            'reason' => '電話番号と振込先口座を変更しました。', 'document_path' => $doc['path'], 'document_name' => $doc['name'], 'document_mime' => $doc['mime'], 'status' => 'pending']);
        $this->at('2026-11-10 10:00');
        $hotel = $this->m['hotel'];
        MerchantChangeRequest::create(['merchant_id' => $hotel->id, 'requested_by' => $hotel->users()->first()->id,
            'fields' => ['website' => [$hotel->website, 'https://example.com/hotel-kyoto']], 'reason' => 'サイトを移転しました。',
            'status' => 'approved', 'decided_by' => $this->admin->id, 'decided_at' => now()->addDay()]);
        $this->at('2026-12-01 12:00');
        $s = $this->a['s'];
        AgentChangeRequest::create(['agent_id' => $s->id, 'requested_by' => $s->users()->first()->id,
            'fields' => ['address' => [$s->address, '大阪府大阪市北区中之島1-1-1']], 'reason' => '事務所を移転しました。', 'status' => 'pending']);
    }

    /** API keys, a webhook endpoint with its recent deliveries, and API request logs. */
    private function developers(): void
    {
        $this->at('2026-10-02 10:00');
        $ec = $this->m['ec'];
        $owner = $ec->users()->first();
        [$live] = ApiKey::issue($ec, $owner, true);
        ApiKey::issue($ec, $owner, false);
        $live->update(['last_used_at' => '2026-12-08 21:40']);
        $endpoint = WebhookEndpoint::create(['public_id' => WebhookEndpoint::newPublicId(), 'merchant_id' => $ec->id, 'livemode' => true,
            'url' => 'https://example.com/webhooks/minapay', 'description' => '受注システム（デモ）', 'enabled_events' => ['payment.confirmed', 'payment.expired', 'refund.created'],
            'secret' => WebhookEndpoint::newSecret(), 'created_by' => $owner->id]);
        $recent = Payment::where('merchant_id', $ec->id)->whereIn('status', ['confirmed', 'expired'])->where('created_at', '>=', '2026-12-03')->orderBy('id')->get();
        foreach ($recent as $i => $p) {
            $type = $p->status === 'confirmed' ? 'payment.confirmed' : 'payment.expired';
            $event = WebhookEvent::where('payment_id', $p->id)->where('type', $type)->first();
            if (! $event) {
                continue;
            }
            $failed = $i % 7 === 3;
            WebhookDelivery::create(['event_id' => $event->id, 'webhook_endpoint_id' => $endpoint->id, 'status' => $failed ? 'failed' : 'succeeded',
                'attempts' => $failed ? 15 : 1, 'last_attempt_at' => $event->created_at, 'response_status' => $failed ? 500 : 200,
                'error' => $failed ? 'http_error' : null, 'duration_ms' => mt_rand(80, 900)]);
        }
        foreach ($recent->take(30) as $i => $p) {
            ApiRequest::create(['merchant_id' => $ec->id, 'api_key_id' => $live->id, 'request_id' => 'req_'.Str::random(16),
                'method' => 'POST', 'path' => '/api/v1/payments', 'status' => $i % 10 === 9 ? 422 : 201, 'error_code' => $i % 10 === 9 ? 'invalid_amount' : null,
                'ip' => '192.0.2.80', 'livemode' => true, 'created_at' => $p->created_at]);
        }
    }

    /** Contact-form inquiries from the corporate site (fictitious senders). */
    private function inquiries(): void
    {
        $rows = [
            ['merchant', '居酒屋みなと（デモ）', '佐藤 花子', 'demo-inquiry-1@example.com', '03-0000-1111', "3店舗で導入を検討しています。\n端末の台数と導入までの期間を相談したいです。", 'ja', '/merchant.html', 2],
            ['agent', 'デモ商事株式会社', '鈴木 一郎', 'demo-inquiry-2@example.com', null, '飲食店向けの営業網があります。代理店のランクと端末の仕入れについて説明を聞きたいです。', 'ja', '/agent.html', 5],
            ['merchant', 'Demo Travel Inc.', 'Alex Kim', 'demo-inquiry-3@example.com', null, 'We run a hotel in Osaka and would like to accept USDC from overseas guests.', 'en', '/en/merchant.html', 9],
        ];
        foreach ($rows as [$kind, $company, $name, $email, $phone, $message, $locale, $page, $daysAgo]) {
            $at = $this->now->copy()->subDays($daysAgo)->setTime(10 + $daysAgo, 12);
            Inquiry::create(['kind' => $kind, 'company' => $company, 'name' => $name, 'email' => $email, 'phone' => $phone,
                'message' => $message, 'locale' => $locale, 'page' => $page, 'created_at' => $at, 'mailed_at' => $at]);
        }
    }

    /** Business card orders: one shipped and one awaiting payment (BC-0001 is the first agent's, for the manual). */
    private function businessCards(): void
    {
        $orders = app(BusinessCardOrders::class);
        $plan = [['p', '2026-11-25', 3, 'shipped', 'Kenichi Sato', 'Demo Sales Partners Inc.', '1-2-3 Dogenzaka, Shibuya-ku, Tokyo'],
            ['s', '2026-12-05', 1, 'unpaid', 'Misaki Suzuki', 'Demo Sales Support', '2-4-6 Umeda, Kita-ku, Osaka']];
        foreach ($plan as [$k, $on, $qty, $status, $nameEn, $companyEn, $addressEn]) {
            $this->at($on.' 11:00');
            $agent = $this->a[$k];
            $owner = $agent->users()->where('role', 'owner')->first();
            $order = $orders->place($owner, $qty, ['name_ja' => $agent->representative, 'name_en' => $nameEn, 'email' => $agent->email,
                'company_ja' => $agent->company, 'company_en' => $companyEn, 'postal' => '100-0001', 'address_ja' => $agent->address, 'address_en' => $addressEn],
                ['name' => $agent->company, 'postal' => '100-0001', 'address' => $agent->address, 'phone' => $agent->phone]);
            if ($status === 'shipped') {
                $order->update(['status' => 'shipped', 'paid_on' => Carbon::parse($on)->addDay()->toDateString(), 'payment_note' => '振込（デモ）',
                    'producing_at' => Carbon::parse($on)->addDays(2), 'carrier' => '日本郵便', 'tracking_no' => '1234-5678-9012', 'shipped_at' => Carbon::parse($on)->addDays(4)]);
            }
        }
        $this->at($this->now->copy());
    }

    private function history(): void
    {
        $users = [[MerchantUser::class, $this->m['cafe']->users()->first()], [AgentUser::class, $this->a['p']->users()->first()]];
        foreach ($users as [$class, $u]) {
            foreach (range(1, 6) as $i) {
                LoginHistory::create(['user_type' => $class::USER_TYPE, 'user_id' => $u->id, 'email' => $u->email,
                    'result' => $i === 4 ? 'failed' : 'success', 'method' => $i === 4 ? null : 'email', 'ip' => '192.0.2.'.(100 + $i), 'user_agent' => 'Mozilla/5.0 (demo)',
                    'created_at' => $this->now->copy()->subDays($i * 3)]);
            }
        }
    }
}
