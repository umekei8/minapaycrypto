{{-- 加盟金とお支払い方法, shown before an agent application: amounts per rank, when it is billed, where to pay. --}}
@php
    use App\Services\Agents\JoinFees;
    use App\Services\Agents\Settlements;
    $yen = fn ($n) => '¥'.number_format($n);
    $taxRate = \App\Models\TaxRate::inForceOn(today())->first()?->rate;
    $bank = trim((string) (app(\App\Services\Billing\FeeBilling::class)->issuer()['bank'] ?? ''));
@endphp
<div class="card" style="margin:0" data-join-fee-info>
  <h3 style="margin-top:0">加盟金とお支払い方法</h3>
  <div class="tbl"><table><thead><tr><th>ランク</th><th style="text-align:right">加盟金（税込）</th><th style="text-align:right">うち消費税</th><th style="text-align:right">月額（税込）</th></tr></thead><tbody>
    @foreach ($ranks as $r)
      @php($t = $r->termsOn())
      <tr><td>{{ $r->code }} {{ $r->name }}</td>
        <td style="text-align:right">{{ $yen($t?->join_fee ?? 0) }}</td>
        <td style="text-align:right">{{ $taxRate && ($t?->join_fee ?? 0) > 0 ? $yen(Settlements::includedTax((int) $t->join_fee, (string) $taxRate)) : '—' }}</td>
        <td style="text-align:right">{{ $yen($t?->monthly_fee ?? 0) }}</td></tr>
    @endforeach
  </tbody></table></div>
  <ol style="margin:12px 0 0;padding-left:1.4em;line-height:1.8">
    <li>お申込み後に審査を行います。ランクは審査で決定し、加盟金は決定したランクの金額です。</li>
    <li>承認後、加盟金の請求書（請求番号「JF-0001」の形式）をメールでお送りします。</li>
    <li>請求書の発行日から{{ JoinFees::DUE_DAYS }}日以内に、下記の口座へお振込みください。<b>お振込名義の前に請求番号（ハイフンなし。例：JF0001 カ）ミナペイ）</b>を入れてください。振込手数料はご負担ください。</li>
    <li>ご入金を確認しましたら、代理店の機能をご利用いただけます（ご案内をメールでお送りします）。加盟金が0円のランクは、承認後すぐにご利用いただけます。</li>
  </ol>
  @if ($bank !== '')
    <dl class="kv" style="margin:12px 0 0"><dt>お振込先</dt><dd style="white-space:pre-wrap">{{ $bank }}</dd></dl>
  @endif
</div>
