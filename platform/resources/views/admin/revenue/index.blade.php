@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $max = max(1, $history->max('sales_total'));
    $label = MonthClose::label($period);
@endphp
<x-app :portal="$portal" title="収益管理">
  <form class="filters" method="get"><select name="period" aria-label="対象月" onchange="this.form.submit()">
    @foreach ($periods as $p)<option value="{{ $p }}" @selected($p === $period)>{{ MonthClose::label($p) }}{{ $loop->first ? '（今月・発生中）' : '' }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">表示</button></noscript><span class="sp"></span>
    <a class="btn" href="{{ route('admin.revenue.csv', ['period' => $period]) }}">CSV</a></form>
  <div class="grid g4">
    <div class="card kpi" style="margin:0"><div class="l">{{ $label }}の売上（税込）</div><div class="v">{{ PV::yen($r['sales_total']) }}</div><div class="d">利用料・端末・代理店月額</div></div>
    <div class="card kpi" style="margin:0"><div class="l">支払・原価（税込）</div><div class="v">{{ PV::yen($r['costs_total']) }}</div><div class="d">報酬・CB・端末仕入原価</div></div>
    <div class="card kpi" style="margin:0"><div class="l">差引（粗利・税込）</div><div class="v">{{ $r['gross'] < 0 ? '−' : '' }}{{ PV::yen(abs($r['gross'])) }}</div><div class="d">売上 − 支払・原価</div></div>
    <div class="card kpi" style="margin:0"><div class="l">未回収</div><div class="v" style="{{ $r['unpaid'] ? 'color:var(--red)' : '' }}">{{ PV::yen($r['unpaid']) }}</div><div class="d">請求済・未入金</div></div>
  </div>
  @php($open = array_keys(array_filter($r['confirmed'], fn ($v) => ! $v)))
  @if ($open)
    <div class="alert w" style="margin-top:16px">{{ $label }}分は、まだ確定していないものがあります（{{ collect($open)->map(fn ($k) => ['fee' => '利用料の月次請求', 'agents' => '代理店精算', 'cashback' => 'キャッシュバック'][$k])->implode('・') }}）。確定した書類の金額だけを集計しています。</div>
  @endif
  <div class="card" style="margin-top:16px"><h3>売上の内訳（{{ $label }}・税込）</h3>
    <div class="tw"><table><thead><tr><th>収益の種類</th><th class="n">件数</th><th class="n">請求額</th><th class="n">入金済</th><th class="n">未入金</th></tr></thead><tbody>
      @foreach ($r['sales'] as $s)
        <tr><td>{{ $s['label'] }}</td><td class="n">{{ $s['count'] }}</td><td class="n">{{ PV::yen($s['billed']) }}</td><td class="n">{{ PV::yen($s['collected']) }}</td><td class="n">{{ PV::yen($s['billed'] - $s['collected']) }}</td></tr>
      @endforeach
      <tr><td><b>合計</b></td><td></td><td class="n"><b>{{ PV::yen($r['sales_total']) }}</b></td><td class="n"><b>{{ PV::yen($r['collected']) }}</b></td><td class="n"><b>{{ PV::yen($r['unpaid']) }}</b></td></tr>
    </tbody></table></div>
    <p class="hint" style="margin:8px 0 0">利用料は対象月の請求書、端末販売はその月に発行した注文の請求書、代理店月額費用はその月の精算書で集計します。月額費用は報酬との相殺分を入金済として扱います。代理店の加盟金はまだ請求の仕組みがないため含みません。</p>
  </div>
  <div class="card" style="margin-top:16px"><h3>支払・原価の内訳（{{ $label }}・税込）</h3>
    <div class="tw"><table><thead><tr><th>種類</th><th class="n">金額</th></tr></thead><tbody>
      @foreach ($r['costs'] as $c)<tr><td>{{ $c['label'] }}</td><td class="n">{{ PV::yen($c['amount']) }}</td></tr>@endforeach
      <tr><td><b>合計</b></td><td class="n"><b>{{ PV::yen($r['costs_total']) }}</b></td></tr>
    </tbody></table></div>
    <p class="hint" style="margin:8px 0 0">報酬は確定した代理店精算書、キャッシュバックは確定した明細（繰越分を除く当月発生分）、仕入原価はマスタの端末原価（税込）× 注文台数です。</p>
  </div>
  <div class="card" style="margin-top:16px"><h3>月別の売上と粗利（直近12か月・税込）</h3>
    <div class="tw"><table><thead><tr><th>月</th><th class="n">売上</th><th class="n">支払・原価</th><th class="n">粗利</th><th style="width:40%"></th></tr></thead><tbody>
      @foreach ($history as $h)
        <tr><td><a href="?period={{ $h['period'] }}">{{ MonthClose::label($h['period']) }}</a></td><td class="n">{{ PV::yen($h['sales_total']) }}</td><td class="n">{{ PV::yen($h['costs_total']) }}</td>
          <td class="n">{{ $h['gross'] < 0 ? '−' : '' }}{{ PV::yen(abs($h['gross'])) }}</td>
          <td><div style="height:10px;border-radius:5px;background:var(--red);width:{{ round($h['sales_total'] / $max * 100, 1) }}%" aria-hidden="true"></div></td></tr>
      @endforeach
    </tbody></table></div>
  </div>
</x-app>
