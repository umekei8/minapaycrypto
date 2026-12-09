@php
    use App\Models\MonthClose;
    use App\Services\Agents\Rewards;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 4), '0'), '.').'%';
@endphp
<x-app :portal="$portal" title="取引・継続報酬">
  <form class="filters" method="get"><select name="period" aria-label="対象月" onchange="this.form.submit()">
    @foreach ($periods as $p)<option value="{{ $p }}" @selected($p === $period)>{{ MonthClose::label($p) }}</option>@endforeach</select>
    <a class="btn" href="{{ route('agent.payments.csv', ['period' => $period]) }}">CSVダウンロード</a>
    <noscript><button class="btn" type="submit">表示</button></noscript></form>
  <div class="grid g4">
    <div class="card kpi" style="margin:0"><div class="l">対象決済（円換算）</div><div class="v">{{ PV::yen($r['continuing']['yen']) }}</div><div class="d">完了分のみ・{{ $r['continuing']['count'] }}件</div></div>
    <div class="card kpi" style="margin:0"><div class="l">継続報酬料率</div><div class="v">{{ $pct($rate) }}</div><div class="d">{{ $r['rank']->code }} {{ $r['rank']->name }}</div></div>
    <div class="card kpi" style="margin:0"><div class="l">継続報酬（税込）</div><div class="v">{{ PV::yen($r['continuing']['amount']) }}</div><div class="d">{{ $period === now()->format('Y-m') ? '見込み・月末締め' : MonthClose::label($period).'分' }}</div></div>
    <div class="card kpi" style="margin:0"><div class="l">承認待ち（未計上）</div><div class="v">{{ PV::yen($waiting) }}</div><div class="d">完了後に計上</div></div>
  </div>
  @if ($r['continuing']['rows']->isNotEmpty())
    <div class="card" style="margin-top:16px"><h3>加盟店別</h3>
      <div class="tw"><table><thead><tr><th>加盟店</th><th class="n">件数</th><th class="n">対象決済（円換算）</th><th class="n">料率</th><th class="n">継続報酬</th></tr></thead><tbody>
        @foreach ($r['continuing']['rows'] as $row)
          <tr><td>{{ $row['merchant']->store_name }} <span class="hint">{{ $row['merchant']->code }}</span></td><td class="n">{{ $row['count'] }}</td><td class="n">{{ PV::yen($row['yen']) }}</td><td class="n">{{ $pct($row['rate']) }}</td><td class="n">{{ PV::yen($row['amount']) }}</td></tr>
        @endforeach
      </tbody></table></div>
    </div>
  @endif
  <h2>取引</h2>
  <div class="tw"><table><thead><tr><th>日時</th><th>加盟店</th><th>チャネル</th><th class="n">受取数量（円換算）</th><th>状態</th></tr></thead><tbody>
    @forelse ($payments as $p)
      <tr><td>{{ ($p->confirmed_at ?? $p->created_at)->format('Y-m-d H:i') }}</td><td>{{ $p->merchant->store_name }}</td><td>{{ PV::CHANNEL[$p->channel] ?? $p->channel }}</td>
        <td class="n">@if ($p->received_amount){!! PV::coinIcon($p->currency) !!}{{ PV::amount($p->received_amount, $p->currency) }} {{ $p->currency }}<br><span class="hint">{{ $p->rate_jpy ? PV::yen(Rewards::yen((string) $p->received_amount, (string) $p->rate_jpy)) : '' }}</span>@else—@endif</td>
        <td>@php([$l, $c] = PV::STATUS[$p->status] ?? [$p->status, ''])<span class="b {{ $c }}">{{ $l }}</span></td></tr>
    @empty
      <tr><td colspan="5" class="hint" style="text-align:center;padding:20px">この月の取引はありません。</td></tr>
    @endforelse
  </tbody></table></div>
  @if ($payments->hasPages())<div style="margin-top:12px">{{ $payments->links() }}</div>@endif
  <p class="hint">継続報酬は、紹介加盟店の完了した決済（返金分を含む）を決済時レートで円換算し、加盟店ごとに料率をかけて円未満を切り捨てた額です。承認待ちの決済は完了した月に計上します。報酬は月末締め・翌月末払いで、確定額は「報酬管理」の精算書をご確認ください。</p>
</x-app>
