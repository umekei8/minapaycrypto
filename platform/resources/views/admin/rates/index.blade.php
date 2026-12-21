@php
    use App\Services\Billing\FeeBilling as FB;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" title="為替レート管理">
  <div class="row" style="margin-bottom:12px;align-items:center">
    <span class="hint">取得元のレートを毎分取得し、{{ (int) (config('rates.max_age_seconds') / 60) }}分以内に取得できた取得元の平均を使います（APIキーのない取得元は使いません）。</span>
    <span class="sp" style="flex:1"></span>
    @if ($canFetch)<form method="post" action="{{ route('admin.rates.refresh') }}">@csrf<button class="btn s" type="submit">今すぐ取得</button></form>@endif
  </div>
  <div class="tw"><table>
    <thead><tr><th>通貨</th>@foreach ($sources as $l)<th class="n">{{ $l }}</th>@endforeach<th class="n">平均（採用）</th><th class="n">取得元の差</th><th>状態</th></tr></thead>
    <tbody>
    @foreach ($rows as $r)
      <tr><td>{!! PV::coinIcon($r['code']) !!}{{ $r['code'] }}</td>
        @foreach ($sources as $k => $l)
          @php($s = $r['sources'][$k] ?? null)
          <td class="n">@if ($r['fixed'] !== null)—@elseif ($s){{ FB::rateText((string) $s->rate_jpy) }}<br><span class="hint">{{ $s->fetched_at->diffForHumans() }}</span>@else<span class="hint">—</span>@endif</td>
        @endforeach
        <td class="n"><b>@if ($r['fixed'] !== null)¥{{ $r['fixed'] }}（固定）@elseif ($r['current']){{ FB::rateText($r['current']['rate']) }}@else—@endif</b></td>
        <td class="n">{{ $r['spread'] !== null ? $r['spread'].'%' : '—' }}</td>
        <td>@if ($r['current'])<span class="b ok">決済可</span>@else<span class="b r">停止中</span><br><span class="hint">{{ $r['sources']->isNotEmpty() ? '取得元の差が上限超え' : '取得できていません' }}</span>@endif</td></tr>
    @endforeach
    </tbody>
  </table></div>
  <p class="hint">お客様に提示する数量は「平均 ÷ (1 + 上乗せ)」のレートで計算します。取得元の差が上限を超えた通貨は、レートが正しくない恐れがあるため決済を止め、承認アラートに出します（差が戻ると自動で再開します）。</p>

  <div style="margin-top:16px">
    <div class="card"><h3>設定</h3>
      @if ($canEdit)
        <form class="form" method="post" action="{{ route('admin.rates.update') }}">@csrf @method('PUT')
          <x-field name="rate_markup_percent" label="決済時のレートの上乗せ（%）" :value="$markup" :required="true" inputmode="decimal" hint="0〜10%。例：1 にすると、お客様は平均レートより1%多い数量を送ります。" />
          <x-field name="rate_max_spread_percent" label="取得元の差の上限（%）" :value="$maxSpread" :required="true" inputmode="decimal" hint="取得元どうしの差がこれを超えたら、その通貨の決済を止めます。" />
          <div><button class="btn p" type="submit">保存</button></div>
        </form>
      @else
        <dl class="kv"><dt>レートの上乗せ</dt><dd>{{ $markup }}%</dd><dt>取得元の差の上限</dt><dd>{{ $maxSpread }}%</dd></dl>
      @endif
    </div>
    <div class="card" style="margin-top:16px"><h3>月末確定レートの履歴</h3>
      <div class="tw"><table><thead><tr><th>対象月</th><th>状態</th>@foreach (PV::coins() as $c)<th class="n">{{ $c }}</th>@endforeach</tr></thead><tbody>
        @forelse ($closes as $cl)
          <tr><td><a href="{{ route('admin.fee-invoices.index') }}">{{ $cl->period }}</a></td><td>@if ($cl->isConfirmed())<span class="b ok">確定</span>@else<span class="b w">下書き</span>@endif</td>
            @foreach (PV::coins() as $c)<td class="n">{{ isset($cl->rates[$c]) ? FB::rateText($cl->rates[$c]['rate']) : '—' }}</td>@endforeach</tr>
        @empty<tr><td colspan="{{ 2 + count(PV::coins()) }}" class="hint" style="text-align:center">まだありません。</td></tr>@endforelse
      </tbody></table></div>
      <p class="hint" style="margin-bottom:0">月末23:59に取得し、「利用料の月次請求」で確定します。</p>
    </div>
  </div>
</x-app>
