@php
    use App\Models\AgentApplication as AP;
    use App\Support\PaymentView as PV;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 4), '0'), '.').'%';
@endphp
<x-app :portal="$portal" title="代理店紹介">
  @if ($own->isNotEmpty())
    <div class="card" style="margin-bottom:16px"><h3>自社の加盟金</h3>
      @foreach ($own as $o)<p style="margin:0"><a href="{{ route('agent.join-fees.show', $o) }}">{{ $o->number }}</a> {{ PV::yen($o->amount_jpy) }}（支払期限 {{ $o->due_on->format('Y-m-d') }}） {!! $o->badge() !!}</p>@endforeach
    </div>
  @endif
  <div class="tw"><table>
    <thead><tr><th>登録日</th><th>代理店名</th><th>ランク</th><th class="n">加盟金</th><th class="n">紹介報酬</th><th>状態</th></tr></thead>
    <tbody>
    @foreach ($applications as $ap)
      <tr><td>{{ $ap->submitted_at->format('Y-m-d') }}</td><td>{{ $ap->company }}</td><td>{{ $ap->rank->code }} {{ $ap->rank->name }}（希望）</td><td class="n">—</td><td class="n">—</td><td>{!! $ap->badge() !!}</td></tr>
    @endforeach
    @foreach ($agents as $a)
      @php($f = $fees[$a->id] ?? null)
      <tr><td>{{ $a->created_at->format('Y-m-d') }}</td><td>{{ $a->company }} <span class="hint">{{ $a->code }}</span></td><td>{{ $a->rank->code }} {{ $a->rank->name }}</td>
        <td class="n">{{ $f ? PV::yen($f->amount_jpy) : '—' }}</td>
        <td class="n">@if ($f?->referral_amount !== null){{ PV::yen($f->referral_amount) }}<br><span class="hint">{{ $f->paid_on->format('Y年n月') }}分</span>@elseif ($f)<span class="hint">入金確認後</span>@else—@endif</td>
        <td>@if ($a->status !== 'suspended' && $f){!! $f->status === 'paid' ? '<span class="b ok">加盟金入金済</span>' : '<span class="b w">加盟金入金待ち</span>' !!}@else<span class="b {{ \App\Models\Agent::STATUS[$a->status][1] ?? 'w' }}">{{ \App\Models\Agent::STATUS[$a->status][0] ?? $a->status }}</span>@endif</td></tr>
    @endforeach
    @if ($applications->isEmpty() && $agents->isEmpty())
      <tr><td colspan="6" class="hint" style="text-align:center;padding:20px">紹介した代理店はまだありません。</td></tr>
    @endif
    </tbody>
  </table></div>
  <p class="hint">紹介報酬 = 相手の加盟金（税込） × 自社ランクの紹介料率（紹介した加盟店のオンライン初期費用・オンライン月額費用も同じ料率で対象です。「報酬・精算」に表示します）（現在 {{ $rate !== null ? $pct($rate) : '—' }}・入金日時点の料率を適用）。加盟金の入金確認後、その月の報酬に計上されます。代理店の紹介URLは「紹介URL」にあります。</p>
</x-app>
