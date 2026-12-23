<?php

namespace Tests\Feature\Portal;

use App\Mail\BusinessCardOrderMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\BankDeposit;
use App\Models\BusinessCardOrder;
use App\Models\FeeInvoice;
use App\Models\MonthClose;
use App\Models\TerminalOrder;
use App\Services\Banking\Receivables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** Business card orders in 入金消込, and 照合を取り消す for a deposit matched to the wrong document. */
class BankUnmatchTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private AdminUser $acc;

    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        Mail::fake();
        Notification::fake();
        $this->setUpMerchant();
        $this->acc = AdminUser::create(['name' => '経理', 'email' => 'acc@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
        $this->agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::firstOrFail()->id, 'business_type' => 'corp', 'company' => 'リンク',
            'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03-0000-0000']);
    }

    /** A field: half-width text in Shift_JIS, padded with spaces (or zero-padded numbers). */
    private static function f(string|int $v, int $len, bool $num = false): string
    {
        $b = mb_convert_encoding((string) $v, 'SJIS-win', 'UTF-8');

        return $num ? str_pad($b, $len, '0', STR_PAD_LEFT) : str_pad(substr($b, 0, $len), $len, ' ');
    }

    /** A 全銀協 入出金取引明細 of the receiving account with incoming transfers [YYMMDD, amount, payer name]. */
    private function file(array $rows): string
    {
        $f = [self::class, 'f'];
        $recs = ['1'.'03'.'0'.'081210'.'081201'.'081210'.'0005'.$f('ﾐﾂﾋﾞｼﾕ-ｴﾌｼﾞｴｲ', 15).'652'.$f('ﾌｸｵｶ', 15).'   '.'1'.$f('0003148196', 10).$f('ｶ)ｶﾞﾈｯﾁ', 40).'0'.'0'.$f(0, 14, true).str_repeat(' ', 71)];
        $total = 0;
        foreach ($rows as $i => $r) {
            $total += $r[1];
            $recs[] = '2'.$f($i + 1, 8, true).$r[0].$r[0].'1'.'11'.$f($r[1], 12, true).$f(0, 12, true).'000000'.'000000'.' '.'       '.'   '
                .$f('', 10).$f($r[2], 48).$f('ｻｸﾗｷﾞﾝｺｳ', 15).$f('ｼﾌﾞﾔ', 15).$f('ﾌﾘｺﾐ', 20).$f('', 20).' ';
        }
        $recs[] = '8'.$f(count($rows), 6, true).$f($total, 13, true).$f(0, 6, true).$f(0, 13, true).'0'.$f(0, 14, true).str_repeat(' ', 146);
        $recs[] = '9'.str_repeat(' ', 199);

        return implode("\r\n", $recs)."\r\n";
    }

    private function upload(array $rows)
    {
        return $this->actingAs($this->acc, 'admin')->post('/admin/bank-imports', ['file' => UploadedFile::fake()->createWithContent('m'.count($rows).uniqid().'.txt', $this->file($rows))]);
    }

    private function card(array $over = []): BusinessCardOrder
    {
        return BusinessCardOrder::create($over + ['number' => BusinessCardOrder::nextNumber(), 'agent_id' => $this->agent->id, 'quantity' => 4,
            'unit_price_jpy' => 1100, 'subtotal_jpy' => 4400, 'shipping_jpy' => 480, 'total_jpy' => 4880, 'tax_jpy' => 443,
            'card' => ['name_ja' => '山田'], 'ship_to' => ['name' => 'x', 'postal' => '1', 'address' => 'x', 'phone' => '0'], 'payee' => ['bank' => 'x'], 'due_on' => '2026-12-17']);
    }

    private function invoice(string $number, int $total): FeeInvoice
    {
        return FeeInvoice::create(['number' => $number, 'merchant_id' => $this->merchant->id, 'period' => '2026-11',
            'month_close_id' => MonthClose::firstOrCreate(['period' => '2026-11'], ['status' => 'confirmed', 'rates' => [], 'rates_fetched_at' => now()])->id,
            'lines' => [], 'issuer' => [], 'subtotal_jpy' => 0, 'tax_rate' => '0.1', 'tax_jpy' => 0, 'total_jpy' => $total, 'issued_on' => '2026-12-01', 'due_on' => '2026-12-31']);
    }

    public function test_business_card_orders_are_reconciled_by_their_transfer_ref(): void
    {
        $card = $this->card();
        $other = $this->card(['total_jpy' => 1340]);
        $this->actingAs($this->acc, 'admin')->get('/admin/bank-imports')->assertOk()->assertSee('名刺注文')->assertSee($card->number)->assertSee('BC0001');
        $this->assertContains(['card', $card->id], app(Receivables::class)->open()->map(fn ($r) => [$r['type'], $r['id']])->all());

        $this->upload([['081205', 4880, 'BC0001 ｶ)ﾘﾝｸ'], ['081205', 1000, 'BC0002 ｶ)ﾘﾝｸ']])->assertSessionHas('status');
        $this->assertSame(['paid', '2026-12-05'], [$card->fresh()->status, $card->fresh()->paid_on->toDateString()]);
        $this->assertStringContainsString('入金消込', $card->fresh()->payment_note);
        Mail::assertSent(BusinessCardOrderMail::class, fn ($m) => $m->kind === 'paid');
        $short = BankDeposit::where('amount', 1000)->firstOrFail();
        $this->assertSame(['review', 'card', $other->id], [$short->status, $short->target_type, (int) $short->target_id]);

        // linked by hand
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$short->id}/link", ['target' => 'card:'.$other->id])->assertSessionHas('status');
        $this->assertSame(['paid', 'matched'], [$other->fresh()->status, $short->fresh()->status]);
        $this->assertTrue(AuditLog::where('action', 'business_card_order.paid')->where('subject_id', $other->id)->exists());
    }

    public function test_a_wrong_match_is_undone_and_the_deposit_can_be_linked_again(): void
    {
        $wrong = $this->invoice('INV-2611-0001', 4210);
        $right = $this->invoice('INV-2611-0002', 3880);   // e.g. the amount was a typo
        $this->upload([['081203', 4210, 'M0001 ｷﾂｻﾐﾅﾄ']]);
        $this->assertSame('paid', $wrong->fresh()->status);
        $d = BankDeposit::firstOrFail();
        $this->assertSame(['matched', 'fee', $wrong->id], [$d->status, $d->target_type, (int) $d->target_id]);
        $this->actingAs($this->acc, 'admin')->get('/admin/bank-imports?status=matched')->assertOk()->assertSee('照合を取り消す');

        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->post("/admin/bank-imports/deposits/{$d->id}/unmatch", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$d->id}/unmatch")->assertSessionHasErrors('reason');
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$d->id}/unmatch", ['reason' => '別の請求書'])->assertSessionHas('status');
        $this->assertSame(['unpaid', null, null], [$wrong->fresh()->status, $wrong->fresh()->paid_on, $wrong->fresh()->payment_note]);
        $d->refresh();
        $this->assertSame(['unmatched', null, null], [$d->status, $d->target_type, $d->target_id]);
        $this->assertStringContainsString('別の請求書', $d->reason);
        $this->assertSame(['fee_invoice.unpaid', 'bank_deposit.unmatched'], AuditLog::whereIn('action', ['fee_invoice.unpaid', 'bank_deposit.unmatched'])->orderBy('id')->pluck('action')->all());
        // twice: nothing left to undo
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$d->id}/unmatch", ['reason' => 'x'])->assertSessionHas('error');

        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$d->id}/link", ['target' => 'fee:'.$right->id])->assertSessionHas('status');
        $this->assertSame(['unpaid', 'paid'], [$wrong->fresh()->status, $right->fresh()->status]);

        // 未入金に戻す on the invoice takes the same path: the deposit goes back to 未照合 too
        $this->actingAs($this->acc, 'admin')->post("/admin/fee-invoices/{$right->number}/unpaid", ['reason' => '取り違え'])->assertSessionHas('status', fn ($s) => str_contains($s, '未照合'));
        $this->assertSame(['unpaid', 'unmatched'], [$right->fresh()->status, $d->fresh()->status]);
        $this->actingAs($this->acc, 'admin')->post("/admin/fee-invoices/{$right->number}/unpaid", ['reason' => 'x'])->assertSessionHas('error');
    }

    public function test_orders_go_back_only_while_nothing_followed_the_payment(): void
    {
        $order = TerminalOrder::create(['number' => 'O-0001', 'agent_id' => $this->agent->id, 'quantity' => 1, 'lines' => [], 'taxes' => [], 'subtotal_jpy' => 0, 'tax_jpy' => 0,
            'total_jpy' => 66000, 'ship_to' => [], 'issuer' => [], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-08']);
        $card = $this->card();
        $this->upload([['081204', 66000, 'O0001 ｶ)ﾘﾝｸ'], ['081204', 4880, 'BC0001 ｶ)ﾘﾝｸ']]);
        [$dOrder, $dCard] = [BankDeposit::where('amount', 66000)->firstOrFail(), BankDeposit::where('amount', 4880)->firstOrFail()];
        $this->assertSame(['matched', 'matched'], [$dOrder->status, $dCard->status]);

        // the terminal order moved on: refused with what to do
        $order->update(['status' => 'preparing']);
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$dOrder->id}/unmatch", ['reason' => 'x'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'O-0001') && str_contains($e, '出荷準備中') && str_contains($e, '手作業'));
        $this->assertSame(['preparing', 'matched'], [$order->fresh()->status, $dOrder->fresh()->status]);
        // canceled after payment: refund instead
        $order->update(['status' => 'canceled', 'refund_status' => 'pending']);
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$dOrder->id}/unmatch", ['reason' => 'x'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, '要返金'));
        $order->update(['status' => 'paid', 'refund_status' => null]);
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$dOrder->id}/unmatch", ['reason' => '別の代理店の振込'])->assertSessionHas('status');
        $this->assertSame(['unpaid', null, 'unmatched'], [$order->fresh()->status, $order->fresh()->paid_on, $dOrder->fresh()->status]);
        $this->assertTrue(AuditLog::where('action', 'terminal_order.unpaid')->where('reason', '別の代理店の振込')->exists());

        // business card order: still 入金確認済 → back to 入金待ち; once 手配中, refused
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$dCard->id}/unmatch", ['reason' => 'x'])->assertSessionHas('status');
        $this->assertSame(['unpaid', 'unmatched'], [$card->fresh()->status, $dCard->fresh()->status]);
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$dCard->id}/link", ['target' => 'card:'.$card->id])->assertSessionHas('status');
        $card->update(['status' => 'producing']);
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$dCard->id}/unmatch", ['reason' => 'x'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, '手配中'));
    }

    public function test_a_join_fee_goes_back_only_when_it_started_nothing(): void
    {
        $owner = AgentUser::create(['agent_id' => $this->agent->id, 'name' => 'x', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->assertNotNull($owner);
        $waiting = Agent::create(['code' => 'A-002', 'agent_rank_id' => AgentRank::firstOrFail()->id, 'business_type' => 'corp', 'company' => 'ニュー',
            'representative' => 'x', 'email' => 'n@example.com', 'phone' => '03-0000-0000', 'status' => 'awaiting_fee']);
        $fee = fn (Agent $a, string $n, array $over = []) => AgentJoinFee::create($over + ['number' => $n, 'agent_id' => $a->id, 'rank' => ['code' => 'L1', 'name' => 'x'],
            'amount_jpy' => 110000, 'tax_rate' => '0.1', 'tax_jpy' => 10000, 'issuer' => [], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-15']);
        $starts = $fee($waiting, 'JF-0001');
        $plain = $fee($this->agent, 'JF-0002');   // the agent is already active and nobody referred it
        $this->upload([['081205', 110000, 'JF0001 ﾆﾕ-'], ['081205', 110000, 'JF0002 ﾘﾝｸ']]);
        $this->assertSame(['paid', 'paid', 'active'], [$starts->fresh()->status, $plain->fresh()->status, $waiting->fresh()->status]);
        [$d1, $d2] = [BankDeposit::where('payer_name', 'like', 'JF0001%')->firstOrFail(), BankDeposit::where('payer_name', 'like', 'JF0002%')->firstOrFail()];

        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$d1->id}/unmatch", ['reason' => 'x'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'A-002') && str_contains($e, '利用が始まっている'));
        $this->assertSame(['paid', 'matched', 'active'], [$starts->fresh()->status, $d1->fresh()->status, $waiting->fresh()->status]);

        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$d2->id}/unmatch", ['reason' => '別口'])->assertSessionHas('status');
        $this->assertSame(['unpaid', null, 'unmatched'], [$plain->fresh()->status, $plain->fresh()->paid_on, $d2->fresh()->status]);

        // a referral reward fixed by the payment cannot be undone either
        $referred = $fee($this->agent, 'JF-0003', ['referrer_agent_id' => $waiting->id, 'status' => 'paid', 'paid_on' => '2026-12-05', 'referral_rate' => '0.1', 'referral_amount' => 11000]);
        try {
            app(Receivables::class)->unpay('join', $referred, 'x', $this->acc);
            $this->fail('expected a refusal');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('紹介報酬', $e->getMessage());
        }
        $this->assertSame('paid', $referred->fresh()->status);
    }

    public function test_the_409_page_is_friendly(): void
    {
        $inv = $this->invoice('INV-2611-0001', 4210);
        $this->upload([['081203', 4210, 'M0001']]);
        $d = BankDeposit::firstOrFail();
        $this->actingAs($this->acc, 'admin')->post("/admin/bank-imports/deposits/{$d->id}/link", ['target' => 'fee:'.$inv->id])
            ->assertStatus(409)->assertSee('状態が変わったため、この操作はできませんでした。画面を更新して、最新の状態をご確認ください。')->assertSee('前の画面に戻る');
    }
}
