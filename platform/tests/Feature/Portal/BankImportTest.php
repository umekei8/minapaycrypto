<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\BankDeposit;
use App\Models\FeeInvoice;
use App\Models\MonthClose;
use App\Models\TerminalOrder;
use App\Notifications\InvitationNotification;
use App\Services\Banking\ZenginStatement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class BankImportTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    /** A field: half-width text in Shift_JIS, padded with spaces (or zero-padded numbers). */
    private static function f(string|int $v, int $len, bool $num = false): string
    {
        $b = mb_convert_encoding((string) $v, 'SJIS-win', 'UTF-8');

        return $num ? str_pad($b, $len, '0', STR_PAD_LEFT) : str_pad(substr($b, 0, $len), $len, ' ');
    }

    /** @param list<array{0: string, 1: int, 2: string, 3?: string}> $rows [YYMMDD, amount, payer name, io] */
    private function file(array $rows, string $created = '081210', bool $crlf = true, ?int $badTotal = null, array $account = ['0005', '652', '0003148196']): string
    {
        $f = [self::class, 'f'];
        $recs = ['1'.'03'.'0'.$created.'081201'.'081210'.$account[0].$f('ﾐﾂﾋﾞｼﾕ-ｴﾌｼﾞｴｲ', 15).$account[1].$f('ﾌｸｵｶ', 15).'   '.'1'.$f($account[2], 10).$f('ｶ)ｶﾞﾈｯﾁ', 40).'0'.'0'.$f(0, 14, true).str_repeat(' ', 71)];
        $in = [0, 0];
        $out = [0, 0];
        foreach ($rows as $i => $r) {
            $io = $r[3] ?? '1';
            $io === '1' ? ($in = [$in[0] + 1, $in[1] + $r[1]]) : ($out = [$out[0] + 1, $out[1] + $r[1]]);
            $recs[] = '2'.$f($i + 1, 8, true).$r[0].$r[0].$io.'11'.$f($r[1], 12, true).$f(0, 12, true).'000000'.'000000'.' '.'       '.'   '
                .$f('', 10).$f($r[2], 48).$f('ｻｸﾗｷﾞﾝｺｳ', 15).$f('ｼﾌﾞﾔ', 15).$f('ﾌﾘｺﾐ', 20).$f('', 20).' ';
        }
        $recs[] = '8'.$f($in[0], 6, true).$f($badTotal ?? $in[1], 13, true).$f($out[0], 6, true).$f($out[1], 13, true).'0'.$f(0, 14, true).str_repeat(' ', 146);
        $recs[] = '9'.str_repeat(' ', 199);
        foreach ($recs as $r) {
            $this->assertSame(200, strlen($r));
        }

        return implode($crlf ? "\r\n" : '', $recs).($crlf ? "\r\n" : '');
    }

    private function upload(AdminUser $admin, string $bytes, string $name = 'meisai.txt')
    {
        return $this->actingAs($admin, 'admin')->post('/admin/bank-imports', ['file' => UploadedFile::fake()->createWithContent($name, $bytes)]);
    }

    public function test_parser_reads_reiwa_and_western_dates_and_checks_the_trailer(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $p = app(ZenginStatement::class);
        $s = $p->parse($this->file([['081205', 11000, 'M0001 ｷﾂｻﾐﾅﾄ'], ['081206', 500, 'ﾃｽｳﾘｮｳ', '2']]));
        $this->assertSame(['2026-12-01', '2026-12-10', 1, 11000], [$s['from'], $s['to'], $s['in_count'], $s['in_total']]);
        $this->assertSame(['2026-12-05', 'M0001 ｷﾂｻﾐﾅﾄ', '0005', '8196'], [$s['deposits'][0]['booked_on'], $s['deposits'][0]['payer_name'], $s['account']['bank_code'], $s['account']['account_last4']]);
        // without line breaks, and 西暦 dates
        $w = str_replace(['081210', '081201', '081205'], ['261210', '261201', '261205'], $this->file([['081205', 11000, 'M0001']], '081210', false));
        $this->assertSame('2026-12-05', $p->parse($w)['deposits'][0]['booked_on']);
        $this->expectException(RuntimeException::class);
        $p->parse($this->file([['081205', 11000, 'M0001']], badTotal: 1));
    }

    public function test_import_matches_by_code_and_amount_and_leaves_the_rest_for_review(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        Mail::fake();
        Notification::fake();
        $this->setUpMerchant();
        $admin = AdminUser::create(['name' => '経理', 'email' => 'acc@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
        $inv = fn ($n, $total, $period = '2026-11') => FeeInvoice::create(['number' => $n, 'merchant_id' => $this->merchant->id, 'period' => $period,
            'month_close_id' => MonthClose::firstOrCreate(['period' => $period], ['status' => 'confirmed', 'rates' => [], 'rates_fetched_at' => now()])->id,
            'lines' => [], 'issuer' => [], 'subtotal_jpy' => 0, 'tax_rate' => '0.1', 'tax_jpy' => 0, 'total_jpy' => $total, 'issued_on' => '2026-12-01', 'due_on' => '2026-12-31']);
        $fee = $inv('INV-2611-0001', 4210);
        $agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::firstOrFail()->id, 'business_type' => 'corp', 'company' => 'リンク',
            'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03-0000-0000', 'status' => 'awaiting_fee']);
        $owner = AgentUser::create(['agent_id' => $agent->id, 'name' => 'x', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $order = TerminalOrder::create(['number' => 'O-0078', 'agent_id' => $agent->id, 'quantity' => 3, 'lines' => [], 'taxes' => [], 'subtotal_jpy' => 0, 'tax_jpy' => 0,
            'total_jpy' => 198000, 'ship_to' => [], 'issuer' => [], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-08']);
        $join = AgentJoinFee::create(['number' => 'JF-0001', 'agent_id' => $agent->id, 'rank' => ['code' => 'L1', 'name' => 'x'], 'amount_jpy' => 110000,
            'tax_rate' => '0.1', 'tax_jpy' => 10000, 'issuer' => [], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-15']);
        $other = $inv('INV-2610-0001', 3880, '2026-10');

        $bytes = $this->file([
            ['081203', 4210, 'M0001 ｷﾂｻﾐﾅﾄ'],            // code first + amount: reconciled
            ['081204', 198000, 'O-0078 ｶ)ﾘﾝｸ'],          // order number with a hyphen: reconciled
            ['081204', 109560, 'JF0001 ｶ)ﾘﾝｸ'],          // ¥440 short (bank charge): review
            ['081204', 3880, 'ﾔﾏﾀﾞ ﾀﾛｳ'],               // amount only: review, suggested
            ['081205', 10000, 'ｶ)ﾃﾞﾓ'],                 // nothing: unmatched
            ['081205', 300, 'ﾘｿｸ', '2'],                // withdrawal: not imported
        ]);
        $this->upload($admin, $bytes)->assertRedirect('/admin/bank-imports')->assertSessionHas('status');
        $this->assertSame(['paid', '2026-12-03'], [$fee->fresh()->status, $fee->fresh()->paid_on->toDateString()]);
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(['unpaid', 'unpaid'], [$join->fresh()->status, $other->fresh()->status]);
        $this->assertSame(5, BankDeposit::count());
        $this->assertSame(['matched' => 2, 'review' => 2, 'unmatched' => 1], BankDeposit::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->sortKeys()->all());
        $short = BankDeposit::where('amount', 109560)->firstOrFail();
        $this->assertSame(['join', $join->id], [$short->target_type, (int) $short->target_id]);
        $this->assertStringContainsString('不足入金', $short->reason);
        $this->assertSame(['fee', $other->id], [BankDeposit::where('amount', 3880)->value('target_type'), (int) BankDeposit::where('amount', 3880)->value('target_id')]);

        $this->actingAs($admin, 'admin')->get('/admin/bank-imports')->assertOk()->assertSee('JF0001 ｶ)ﾘﾝｸ')->assertSee('不足入金')->assertDontSee('M0001 ｷﾂｻﾐﾅﾄ');
        $this->actingAs($admin, 'admin')->get('/admin/bank-imports?status=matched')->assertOk()->assertSee('M0001 ｷﾂｻﾐﾅﾄ');

        // the same file again is refused; an overlapping one skips known rows
        $this->upload($admin, $bytes)->assertSessionHasErrors('file');
        $this->upload($admin, $this->file([['081203', 4210, 'M0001 ｷﾂｻﾐﾅﾄ'], ['081209', 3880, 'M0001']]), 'b.txt')->assertSessionHas('status');
        $this->assertSame(6, BankDeposit::count());
        $this->assertSame('paid', $other->fresh()->status);   // M0001 + ¥3,880 → INV-2610-0001

        // the operator accepts the short payment: the join fee is paid and the agent starts
        $this->actingAs($admin, 'admin')->post("/admin/bank-imports/deposits/{$short->id}/link", ['target' => 'join:'.$join->id])->assertSessionHas('status');
        $this->assertSame(['paid', 'matched', 'admin'], [$join->fresh()->status, $short->fresh()->status, $short->fresh()->matched_by]);
        $this->assertSame('active', $agent->fresh()->status);
        Notification::assertSentTo($owner, InvitationNotification::class);
        $this->actingAs($admin, 'admin')->post("/admin/bank-imports/deposits/{$short->id}/link", ['target' => 'join:'.$join->id])->assertStatus(409);

        // unrelated income is set aside with a reason
        $none = BankDeposit::where('status', 'unmatched')->firstOrFail();
        $this->actingAs($admin, 'admin')->post("/admin/bank-imports/deposits/{$none->id}/ignore")->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post("/admin/bank-imports/deposits/{$none->id}/ignore", ['reason' => '利息'])->assertSessionHas('status');
        $this->assertSame('ignored', $none->fresh()->status);

        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->get('/admin/bank-imports')->assertForbidden();
    }

    public function test_a_statement_of_another_account_is_refused(): void
    {
        $admin = AdminUser::create(['name' => '経理', 'email' => 'acc@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
        $this->upload($admin, $this->file([['081203', 4210, 'M0001']], account: ['0001', '001', '0001234567']))
            ->assertSessionHasErrors(['file' => 'この明細は振込先口座（三菱UFJ銀行 福岡支店 普通 3148196）のものではありません。明細の口座：金融機関コード 0001・支店コード 001・口座番号の末尾 4567。']);
        $this->assertSame(0, BankDeposit::count());
        // same bank and number at another branch: refused too
        $this->upload($admin, $this->file([['081203', 4210, 'M0001']], account: ['0005', '001', '0003148196']))->assertSessionHasErrors('file');
        // the check is off when no receiving account is configured
        config(['operator.receiving_account' => []]);
        $this->upload($admin, $this->file([['081203', 4210, 'M0001']], account: ['0001', '001', '0001234567']))->assertSessionHas('status');
        $this->assertSame(1, BankDeposit::count());
        $this->actingAs($admin, 'admin')->get('/admin/bank-imports')->assertOk()->assertSee('入金待ちの書類（0件）');
    }

    public function test_a_join_fee_is_reconciled_by_the_agent_code_too(): void
    {
        $this->setUpMerchant();
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        Mail::fake();
        Notification::fake();
        $admin = AdminUser::create(['name' => '経理', 'email' => 'acc@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
        $agent = Agent::create(['code' => 'A-012', 'agent_rank_id' => AgentRank::firstOrFail()->id, 'business_type' => 'corp', 'company' => 'リンク',
            'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03-0000-0000', 'status' => 'awaiting_fee']);
        $join = AgentJoinFee::create(['number' => 'JF-0003', 'agent_id' => $agent->id, 'rank' => ['code' => 'L1', 'name' => 'x'], 'amount_jpy' => 110000,
            'tax_rate' => '0.1', 'tax_jpy' => 10000, 'issuer' => [], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-05']);
        $this->actingAs($admin, 'admin')->get('/admin/bank-imports')->assertOk()->assertSee('入金待ちの書類（1件）')->assertSee('JF-0003')
            ->assertSee('JF0003 / A012')->assertSee('期限超過');
        $this->upload($admin, $this->file([['081206', 110000, 'A012 ｶ)ﾘﾝｸ'], ['081206', 110000, 'A0121 ｶ)ﾍﾞﾂ']]))->assertSessionHas('status');
        $this->assertSame(['paid', '2026-12-06', 'active'], [$join->fresh()->status, $join->fresh()->paid_on->toDateString(), $agent->fresh()->status]);
        $this->assertSame('unmatched', BankDeposit::where('payer_name', 'like', 'A0121%')->value('status'));   // A-0121 is not A-012
    }
}
