{{-- A4 payment notice / invoice. Uses only what was stored at the close. --}}
@php
    use App\Models\MonthClose;
    use App\Models\Agent;
    use App\Services\Agents\Settlements;
    use App\Support\PaymentView as PV;
    $is = $s->issuer;
    $a = $s->agent;
    $rate = (string) ($s->details['tax_rate'] ?? '0.1');
    $taxPct = rtrim(rtrim(number_format((float) $rate * 100, 2), '0'), '.');
    $feeTax = Settlements::includedTax($s->monthly_fee, $rate);
    $rewardTax = Settlements::includedTax($s->rewards(), $rate);
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 4), '0'), '.').'%';
    $invoice = $s->kind === 'invoice';
    $bank = $s->bank;
@endphp
<div class="pdfwrap"><div class="pdfbar"><span>{{ $s->number }}</span><span class="row"><button class="btn s" type="button" onclick="window.print()">印刷・PDF保存</button></span></div>
<div class="paper"><h2 class="ttl">{{ $invoice ? '請求書' : '支払通知書' }}</h2>
  <div class="two"><div><div class="to">{{ $a->company }} 御中</div>
      <p>代理店コード：{{ $a->code }}（{{ $s->rank['code'] }} {{ $s->rank['name'] }}）<br>
        @if (! empty($s->details['agent_registration_number']))登録番号：{{ $s->details['agent_registration_number'] }}<br>@endif
        {{ MonthClose::label($s->period) }}分の代理店報酬と月額費用を、下記のとおり{{ $invoice ? '精算し、差額をご請求申し上げます' : ($s->kind === 'payout' ? '精算し、お支払いします' : '精算しました') }}。</p>
      <div class="amt"><span>{{ $invoice ? 'ご請求金額（税込）' : 'お支払い金額' }}</span><b>{{ PV::yen($s->amount()) }}</b></div>
      @if ($s->kind !== 'none')<p>{{ $invoice ? '支払期限' : 'お支払い予定日' }}：<b>{{ $s->due_on->format('Y-m-d') }}</b></p>@endif</div>
    <div style="text-align:right"><p>番号：{{ $s->number }}<br>発行日：{{ $s->issued_on->format('Y-m-d') }}</p><img class="logo-p" src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto">
      <p>{{ $is['company'] }}<br>〒{{ $is['postal'] }} {{ $is['address'] }}<br>登録番号：{{ $is['registration_number'] }}</p></div></div>
  <table><thead><tr><th>区分</th><th>内容</th><th style="text-align:right">数量</th><th style="text-align:right">単価・料率</th><th style="text-align:right">金額</th></tr></thead><tbody>
    @foreach ($s->details['terminal'] ?? [] as $t)
      <tr><td>端末販売報酬</td><td>{{ $t['shipped_on'] }} 出荷 {{ $t['merchant'] }}</td><td style="text-align:right">{{ $t['units'] }}台</td><td style="text-align:right">{{ PV::yen($t['unit']) }}</td><td style="text-align:right">{{ PV::yen($t['amount']) }}</td></tr>
    @endforeach
    @foreach ($s->details['continuing'] ?? [] as $c)
      <tr><td>継続報酬</td><td>{{ $c['merchant'] }}（決済 {{ number_format($c['count']) }}件・{{ PV::yen($c['yen']) }}）</td><td style="text-align:right">—</td><td style="text-align:right">{{ $pct($c['rate']) }}</td><td style="text-align:right">{{ PV::yen($c['amount']) }}</td></tr>
    @endforeach
    @if ($s->referral_amount)<tr><td>紹介報酬</td><td></td><td></td><td></td><td style="text-align:right">{{ PV::yen($s->referral_amount) }}</td></tr>@endif
    @if ($s->rewards() === 0)<tr><td colspan="5" class="hint">この月の報酬はありません。</td></tr>@endif
  </tbody></table>
  <table class="sum" style="margin-top:12px"><tbody>
    <tr><td>報酬合計（税込・内消費税{{ $taxPct }}% {{ PV::yen($rewardTax) }}）</td><td style="text-align:right">{{ PV::yen($s->rewards()) }}</td></tr>
    <tr><td>月額費用 {{ MonthClose::label($s->period) }}分（税込・内消費税{{ $taxPct }}% {{ PV::yen($feeTax) }}）</td><td style="text-align:right">−{{ PV::yen($s->monthly_fee) }}</td></tr>
    <tr><td><b>{{ $invoice ? 'ご請求金額' : '差引お支払い金額' }}</b></td><td style="text-align:right"><b>{{ PV::yen($s->amount()) }}</b></td></tr></tbody></table>
  @if ($invoice)
    <h3>お振込先</h3><p style="white-space:pre-wrap">{{ $is['bank'] }}</p>
    <p>※ お振込名義の前に代理店コード「{{ str_replace('-', '', $a->code) }}」を入れてください。振込手数料はご負担ください。</p>
  @elseif ($s->kind === 'payout')
    <h3>お振込先</h3>
    <p>{{ $bank ? ($bank['bank'].' '.$bank['branch'].' '.(Agent::BANK_TYPES[$bank['type']] ?? $bank['type']).' '.$bank['number'].' '.$bank['holder']) : '未登録（サポートまで振込先をご連絡ください）' }}</p>
  @endif
  <p class="hint">金額はすべて税込です。月末締め・翌月末{{ $invoice ? 'お支払い期限' : '払い' }}です。月額費用は当月分を当月の報酬から差し引いています。源泉徴収はしていません。継続報酬は決済ごとに決済時のレートで円換算（円未満切り捨て）した額の合計に料率を掛け、加盟店ごとに円未満を切り捨てています。</p>
</div></div>
