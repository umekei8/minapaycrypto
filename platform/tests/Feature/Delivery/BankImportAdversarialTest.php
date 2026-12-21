<?php

namespace Tests\Feature\Delivery;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentSettlement;
use App\Models\BankDeposit;
use App\Models\BankImport;
use App\Models\FeeInvoice;
use App\Models\MonthClose;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** 入金消込 under hostile or unusual statements and operator mistakes. */
class BankImportAdversarialTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        Mail::fake();
        $this->setUpMerchant();   // M-0001
        $this->admin = AdminUser::create(['name' => '経理', 'email' => 'acc@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
    }

    private static function f(string|int $v, int $len, bool $num = false): string
    {
        $b = mb_convert_encoding((string) $v, 'SJIS-win', 'UTF-8');

        return $num ? str_pad($b, $len, '0', STR_PAD_LEFT) : str_pad(substr($b, 0, $len), $len, ' ');
    }

    /** A 全銀 入出金取引明細 file; rows are [YYMMDD (令和), amount, payer name]. */
    private function file(array $rows, string $kind = '03', ?int $badTotal = null): string
    {
        $f = [self::class, 'f'];
        $recs = ['1'.$kind.'0'.'081210'.'081201'.'081210'.'0005'.$f('ﾐﾂﾋﾞｼﾕ-ｴﾌｼﾞｴｲ', 15).'652'.$f('ﾌｸｵｶ', 15).'   '.'1'.$f('0003148196', 10).$f('ｶ)ｶﾞﾈｯﾁ', 40).'0'.'0'.$f(0, 14, true).str_repeat(' ', 71)];
        $in = [0, 0];
        foreach ($rows as $i => $r) {
            $in = [$in[0] + 1, $in[1] + $r[1]];
            $recs[] = '2'.$f($i + 1, 8, true).$r[0].$r[0].'1'.'11'.$f($r[1], 12, true).$f(0, 12, true).'000000'.'000000'.' '.'       '.'   '
                .$f('', 10).$f($r[2], 48).$f('ｻｸﾗｷﾞﾝｺｳ', 15).$f('ｼﾌﾞﾔ', 15).$f('ﾌﾘｺﾐ', 20).$f('', 20).' ';
        }
        $recs[] = '8'.$f($in[0], 6, true).$f($badTotal ?? $in[1], 13, true).$f(0, 6, true).$f(0, 13, true).'0'.$f(0, 14, true).str_repeat(' ', 146);
        $recs[] = '9'.str_repeat(' ', 199);

        return implode("\r\n", $recs)."\r\n";
    }

    private function upload(string $bytes, string $name = 'meisai.txt')
    {
        return $this->actingAs($this->admin, 'admin')->post('/admin/bank-imports', ['file' => UploadedFile::fake()->createWithContent($name, $bytes)]);
    }

    private function feeInvoice(string $number, int $total): FeeInvoice
    {
        return FeeInvoice::create(['number' => $number, 'merchant_id' => $this->merchant->id, 'period' => '2026-11',
            'month_close_id' => MonthClose::firstOrCreate(['period' => '2026-11'], ['status' => 'confirmed', 'rates' => [], 'rates_fetched_at' => now()])->id,
            'lines' => [], 'issuer' => [], 'subtotal_jpy' => 0, 'tax_rate' => '0.1', 'tax_jpy' => 0, 'total_jpy' => $total, 'issued_on' => '2026-12-01', 'due_on' => '2026-12-31']);
    }

    /** 形式の壊れたファイル（空・バイナリ・長さ違い・種別コード違い・口座複数・合計不一致・存在しない日付）は取り込まれず、理由が表示される */
    public function test_broken_files_are_refused_with_a_reason(): void
    {
        $good = $this->file([['081205', 1000, 'ﾔﾏﾀﾞ']]);
        $lines = explode("\r\n", rtrim($good));
        $cases = [
            'empty' => '',
            'binary' => random_bytes(400),
            'short line' => substr($good, 0, 150)."\r\n",
            'kind 01' => $this->file([['081205', 1000, 'ﾔﾏﾀﾞ']], '01'),
            'two headers' => implode("\r\n", [$lines[0], ...$lines])."\r\n",
            'no trailer' => implode("\r\n", array_slice($lines, 0, 2))."\r\n",
            'bad total' => $this->file([['081205', 1000, 'ﾔﾏﾀﾞ']], badTotal: 999),
            'Feb 30' => $this->file([['080230', 1000, 'ﾔﾏﾀﾞ']]),
            'csv' => "日付,金額,名義\n2026-12-05,1000,ﾔﾏﾀﾞ\n",
        ];
        foreach ($cases as $label => $bytes) {
            $this->upload($bytes, $label.'.txt')->assertSessionHasErrors('file');
        }
        $this->assertSame([0, 0], [BankImport::count(), BankDeposit::count()]);
        $this->upload('', 'x.txt')->assertSessionHasErrors('file');
        $this->actingAs($this->admin, 'admin')->post('/admin/bank-imports', [])->assertSessionHasErrors('file');
    }

    /** 振込名義の番号は前方一致でも桁が続く場合は別番号とみなす（M0001 と M00012 を取り違えない） */
    public function test_a_longer_code_is_not_taken_for_a_shorter_one(): void
    {
        $fee = $this->feeInvoice('INV-2611-0001', 4210);
        $this->upload($this->file([['081205', 4210, 'M00012 ｶ)ﾍﾞﾂ']]))->assertSessionHas('status');
        $this->assertSame('unpaid', $fee->fresh()->status);
        $d = BankDeposit::sole();
        $this->assertNotSame('matched', $d->status);
    }

    /** 全角・小文字・全角ハイフンで書かれた番号（ｍ－０００１）も同じ番号として自動消込される */
    public function test_full_width_and_lower_case_codes_match(): void
    {
        $fee = $this->feeInvoice('INV-2611-0001', 4210);
        $this->upload($this->file([['081205', 4210, 'ｍ－０００１　ｷﾂｻ']]))->assertSessionHas('status');
        $this->assertSame(['paid', 'matched'], [$fee->fresh()->status, BankDeposit::sole()->status]);
    }

    /** 同じ番号・同じ金額の入金が2件あっても、請求は1回だけ入金済になり、2件目は要確認（二重入金の疑い）になる */
    public function test_a_second_identical_transfer_does_not_pay_twice(): void
    {
        $fee = $this->feeInvoice('INV-2611-0001', 4210);
        $this->upload($this->file([['081205', 4210, 'M0001 ｷﾂｻ'], ['081206', 4210, 'M0001 ｷﾂｻ']]))->assertSessionHas('status');
        $this->assertSame('paid', $fee->fresh()->status);
        $this->assertSame('2026-12-05', $fee->fresh()->paid_on->toDateString());
        $statuses = BankDeposit::orderBy('id')->pluck('status')->all();
        $this->assertSame('matched', $statuses[0]);
        $this->assertNotSame('matched', $statuses[1]);
    }

    /** 0円・1円・上限桁（12桁）の入金額も正しく読み取れる */
    public function test_amount_boundaries(): void
    {
        $this->upload($this->file([['081205', 0, 'A'], ['081205', 1, 'B'], ['081205', 999999999999, 'C']]))->assertSessionHas('status');
        $this->assertSame([0, 1, 999999999999], BankDeposit::orderBy('id')->pluck('amount')->map(fn ($a) => (int) $a)->all());
    }

    /** 支払側の代理店精算書（運営→代理店への振込）に入金を紐付けて「入金済」にすることはできない */
    public function test_a_deposit_cannot_settle_a_payout_statement(): void
    {
        $agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::firstOrFail()->id, 'business_type' => 'corp', 'company' => 'リンク',
            'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03']);
        $payout = AgentSettlement::create(['number' => 'AS-2611-0001', 'agent_id' => $agent->id, 'period' => '2026-11', 'rank' => ['code' => 'L1', 'name' => 'x'],
            'terminal_amount' => 20000, 'continuing_amount' => 0, 'referral_amount' => 0, 'monthly_fee' => 3000, 'net' => 17000, 'kind' => 'payout',
            'details' => [], 'issuer' => [], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-31', 'status' => 'unpaid', 'confirmed_by' => $this->admin->id]);
        $this->upload($this->file([['081205', 17000, 'A0001 ﾘﾝｸ']]))->assertSessionHas('status');
        $d = BankDeposit::sole();
        $this->assertNotSame('matched', $d->status);
        $this->actingAs($this->admin, 'admin')->post("/admin/bank-imports/deposits/{$d->id}/link", ['target' => 'settlement:'.$payout->id])->assertSessionHasErrors('target');
        $this->assertSame('unpaid', $payout->fresh()->status);
        $this->assertNotSame('matched', $d->fresh()->status);
    }

    /** 紐付け先の指定が不正（種別違い・存在しないID・形式違い）の場合はエラーになり、入金は未処理のまま残る */
    public function test_link_targets_are_checked(): void
    {
        $this->upload($this->file([['081205', 1000, 'ﾔﾏﾀﾞ']]))->assertSessionHas('status');
        $d = BankDeposit::sole();
        foreach (['payment:1', 'fee:999999', 'fee:', 'fee:1;drop', '', 'fee:-1'] as $target) {
            $this->actingAs($this->admin, 'admin')->post("/admin/bank-imports/deposits/{$d->id}/link", ['target' => $target])->assertSessionHasErrors('target');
        }
        $this->assertSame('unmatched', $d->fresh()->status);
        $this->actingAs($this->admin, 'admin')->post("/admin/bank-imports/deposits/{$d->id}/restore")->assertStatus(409);   // not ignored
    }
}
