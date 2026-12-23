@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $max = max(1, $history->max('sales_total'));
    $label = MonthClose::label($period);
    $cash = $basis === 'cash';
    $yen = fn (int $v) => ($v < 0 ? '−' : '').PV::yen(abs($v));
    $q = fn ($extra = []) => array_filter($extra + ['period' => $period, 'basis' => $cash ? 'cash' : null]);
@endphp
<x-app :portal="$portal" title="収益管理">
  <form class="filters" method="get"><select name="period" aria-label="対象月" onchange="this.form.submit()">
    @foreach ($periods as $p)<option value="{{ $p }}" @selected($p === $period)>{{ MonthClose::label($p) }}{{ $loop->first ? '（今月・発生中）' : '' }}</option>@endforeach</select>
    <select name="basis" aria-label="集計基準" onchange="this.form.submit()">@foreach (\App\Services\Billing\Revenue::BASES as $k => $l)<option value="{{ $k }}" @selected($k === $basis)>{{ $l }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">表示</button></noscript><span class="sp"></span>
    <a class="btn" href="{{ route('admin.revenue.csv', $q()) }}">CSV</a>
    <a class="btn" href="{{ route('admin.revenue.journal', ['period' => $period]) }}" title="会計ソフト取込用（税込経理・汎用形式）">仕訳CSV</a></form>
  <div class="grid g4">
    <div class="card kpi" style="margin:0"><div class="l">{{ $label }}の売上（税込）</div><div class="v">{{ $yen($r['sales_total']) }}</div><div class="d">{{ $cash ? 'この月に入金されたもの（返金を差引）' : '利用料・端末・名刺・加盟金・月額費用（取消を差引）' }}</div></div>
    <div class="card kpi" style="margin:0"><div class="l">支払・原価（税込）</div><div class="v">{{ $yen($r['costs_total']) }}</div><div class="d">報酬・CB・端末仕入原価</div></div>
    <div class="card kpi" style="margin:0"><div class="l">差引（粗利・税込）</div><div class="v">{{ $r['gross'] < 0 ? '−' : '' }}{{ PV::yen(abs($r['gross'])) }}</div><div class="d">売上 − 支払・原価</div></div>
    @if ($cash)
      <div class="card kpi" style="margin:0"><div class="l">集計基準</div><div class="v" style="font-size:18px">入金ベース</div><div class="d">未回収は請求ベースで確認できます</div></div>
    @else
      <div class="card kpi" style="margin:0"><div class="l">未回収</div><div class="v" style="{{ $r['unpaid'] ? 'color:var(--red)' : '' }}">{{ PV::yen($r['unpaid']) }}</div><div class="d">請求済・未入金</div></div>
    @endif
  </div>
  @php($open = array_keys(array_filter($r['confirmed'], fn ($v) => ! $v)))
  @if ($open && ! $cash)
    <div class="alert w" style="margin-top:16px">{{ $label }}分は、まだ確定していないものがあります（{{ collect($open)->map(fn ($k) => ['fee' => '利用料の月次請求', 'agents' => '代理店精算', 'cashback' => 'キャッシュバック'][$k])->implode('・') }}）。確定した書類の金額だけを集計しています。</div>
  @endif
  <div class="card" style="margin-top:16px"><h3>売上の内訳（{{ $label }}・税込）</h3>
    <div class="tw"><table><thead><tr><th>収益の種類</th><th class="n">件数</th>@if ($cash)<th class="n">入金額</th><th class="n">返金（取消）</th>@else<th class="n">請求額</th><th class="n">取消</th><th class="n">入金済</th><th class="n">未入金</th>@endif<th class="n">差引</th><th style="width:18%">構成</th></tr></thead><tbody>
      @foreach ($r['sales'] as $s)
        <tr><td>{{ $s['label'] }}</td><td class="n">{{ $s['count'] }}</td><td class="n">{{ PV::yen($s['billed']) }}</td><td class="n">{{ $s['canceled'] ? $yen(-$s['canceled']) : '—' }}</td>
          @unless ($cash)<td class="n">{{ PV::yen($s['collected']) }}</td><td class="n">{{ PV::yen($s['open']) }}</td>@endunless
          <td class="n">{{ $yen($s['billed'] - $s['canceled']) }}</td>
          @php($share = $r['billed_total'] ? round(max(0, $s['billed'] - $s['canceled']) / $r['billed_total'] * 100) : 0)
          <td><div class="row" style="gap:6px;align-items:center"><div style="height:8px;border-radius:4px;background:var(--red);width:{{ $share * 0.7 }}%" aria-hidden="true"></div><span class="hint">{{ $share }}%</span></div></td></tr>
      @endforeach
      <tr><td><b>合計</b></td><td></td><td class="n"><b>{{ PV::yen($r['billed_total']) }}</b></td><td class="n"><b>{{ $r['canceled_total'] ? $yen(-$r['canceled_total']) : '—' }}</b></td>
        @unless ($cash)<td class="n"><b>{{ PV::yen($r['collected']) }}</b></td><td class="n"><b>{{ PV::yen($r['unpaid']) }}</b></td>@endunless<td class="n"><b>{{ $yen($r['sales_total']) }}</b></td><td></td></tr>
    </tbody></table></div>
    @if ($cash)
      <p class="hint" style="margin:8px 0 0">入金日がこの月の書類を集計します（あとでキャンセルされた注文も、入金された月に残ります）。キャンセル後に返金した代金は、返金した月の「返金（取消）」に計上します。代理店月額費用は、精算書の支払・入金が済んだ月（精算なしの月は発行月）に、報酬との相殺分も含めて計上します。</p>
    @else
      <p class="hint" style="margin:8px 0 0">利用料は対象月の請求書、端末販売はその月に発行した注文の請求書、名刺販売はその月の注文、代理店月額費用はその月の精算書で集計します。注文や加盟金があとでキャンセル・取消になっても元の月は変わらず、キャンセル・取消した月の「取消」に差し引きで計上します。加盟金はその月に発行した請求書、月額費用は報酬との相殺分を入金済として扱います。</p>
    @endif
  </div>
  <div class="card" style="margin-top:16px"><h3>支払・原価の内訳（{{ $label }}・税込）</h3>
    <div class="tw"><table><thead><tr><th>種類</th><th class="n">対象</th><th class="n">金額</th><th class="n">取消</th><th class="n">差引</th></tr></thead><tbody>
      @foreach ($r['costs'] as $c)<tr><td>{{ $c['label'] }}</td><td class="n">{{ $c['count'] }}</td><td class="n">{{ PV::yen($c['amount']) }}</td>
        <td class="n">{{ $c['canceled'] ? $yen(-$c['canceled']) : '—' }}</td><td class="n">{{ $yen($c['amount'] - $c['canceled']) }}</td></tr>@endforeach
      <tr><td><b>合計</b></td><td></td><td></td><td></td><td class="n"><b>{{ $yen($r['costs_total']) }}</b></td></tr>
    </tbody></table></div>
    @if ($cash)
      <p class="hint" style="margin:8px 0 0">報酬は支払・入金が済んだ代理店精算書、キャッシュバックはこの月に振り込んだ額（繰越分を含む）、仕入原価はこの月に入金された注文の台数 × マスタの端末原価（税込）です。</p>
    @else
      <p class="hint" style="margin:8px 0 0">報酬は確定した代理店精算書、キャッシュバックは確定した明細（繰越分を除く当月発生分）、仕入原価はマスタの端末原価（税込）× 注文台数です。</p>
    @endif
  </div>
  <div class="grid g2" style="margin-top:16px">
    <div class="card" style="margin:0"><h3>利用料の多い加盟店（{{ $label }}分）</h3>
      <div class="tw"><table><thead><tr><th>加盟店</th><th class="n">決済額</th><th class="n">利用料（税込）</th><th>入金</th></tr></thead><tbody>
        @forelse ($top as $t)
          <tr><td>@if ($t['merchant'])<a href="{{ route('admin.merchants.show', $t['merchant']) }}">{{ $t['merchant']->code }}</a> {{ $t['merchant']->store_name }}@endif</td>
            <td class="n">{{ PV::yen($t['volume']) }}</td><td class="n">{{ PV::yen($t['fee']) }}</td><td>{!! $t['invoice']->badge() !!}</td></tr>
        @empty
          <tr><td colspan="4" class="hint" style="text-align:center">この月の利用料の請求書はまだありません。</td></tr>
        @endforelse
      </tbody></table></div></div>
    <div class="card" style="margin:0"><h3>代理店別（{{ $label }}・{{ $cash ? '入金ベース' : '請求ベース' }}）</h3>
      <div class="tw"><table><thead><tr><th>代理店</th><th class="n">売上（端末・名刺・加盟金・月額、取消を差引）</th><th class="n">支払（報酬）</th></tr></thead><tbody>
        @forelse ($agents as $a)
          <tr><td>@if ($a['agent'])<a href="{{ route('admin.agents.show', $a['agent']) }}">{{ $a['agent']->code }}</a> {{ $a['agent']->company }}@endif</td>
            <td class="n">{{ $yen($a['sales']) }}</td><td class="n">{{ PV::yen($a['costs']) }}</td></tr>
        @empty
          <tr><td colspan="3" class="hint" style="text-align:center">対象の書類はありません。</td></tr>
        @endforelse
      </tbody></table></div></div>
  </div>
  <div class="card" style="margin-top:16px"><h3>月別の売上と粗利（直近12か月・税込・{{ $cash ? '入金ベース' : '請求ベース' }}）</h3>
    <div class="tw"><table><thead><tr><th>月</th><th class="n">売上</th><th class="n">支払・原価</th><th class="n">粗利</th><th style="width:40%"></th></tr></thead><tbody>
      @foreach ($history as $h)
        <tr><td><a href="?{{ http_build_query($q(['period' => $h['period']])) }}">{{ MonthClose::label($h['period']) }}</a></td><td class="n">{{ $yen($h['sales_total']) }}</td><td class="n">{{ $yen($h['costs_total']) }}</td>
          <td class="n">{{ $h['gross'] < 0 ? '−' : '' }}{{ PV::yen(abs($h['gross'])) }}</td>
          <td><div style="height:10px;border-radius:5px;background:var(--red);width:{{ round(max(0, $h['sales_total']) / $max * 100, 1) }}%" aria-hidden="true"></div></td></tr>
      @endforeach
    </tbody></table></div>
  </div>
</x-app>
