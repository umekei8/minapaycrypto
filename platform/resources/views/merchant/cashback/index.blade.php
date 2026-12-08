@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 4), '0'), '.').'%';
    $nowTier = $tiers->last(fn ($t) => $t->nth <= $current['count'] + 1)?->nth;
    $carried = $statements->first()?->status === 'carried' ? (int) $statements->first()->total_jpy : 0;
@endphp
<x-app :portal="$portal" title="キャッシュバック">
  <div class="grid g4">
    <div class="card kpi" style="margin:0"><div class="l">今月の決済回数</div><div class="v">{{ $current['count'] }}回</div><div class="d">完了した決済</div></div>
    <div class="card kpi" style="margin:0"><div class="l">今月のキャッシュバック（見込）</div><div class="v">{{ PV::yen($current['amount']) }}</div><div class="d">月末に確定</div></div>
    <div class="card kpi" style="margin:0"><div class="l">繰越額</div><div class="v">{{ PV::yen($carried) }}</div><div class="d">{{ PV::yen($min) }}未満は翌月へ</div></div>
    <div class="card kpi" style="margin:0"><div class="l">次回支払予定</div><div class="v">{{ $next ? PV::yen($next->total_jpy) : '—' }}</div><div class="d">{{ $next ? $next->due_on->format('Y-m-d') : '確定後に表示' }}</div></div>
  </div>
  @if ($tiers->isNotEmpty())
    <div class="card" style="margin-top:16px"><h3>料率（月内の決済回数ごと）</h3><p class="hint" style="margin-top:0">緑色が次の決済に適用される料率です。</p>
      <div class="row" style="flex-wrap:wrap;gap:8px">@foreach ($tiers as $t)
        <span class="b {{ $t->nth === $nowTier ? 'ok' : '' }}">{{ $t->nth }}回目{{ $loop->last ? '以降' : '' }}：{{ $pct($t->rate) }}</span>
      @endforeach</div>
      <p class="hint" style="margin:8px 0 0">月内の n 回目の決済に n 回目の料率をかけます（受取数量 × 決済時レートの円換算・決済ごとに円未満切り捨て）。返金した決済も対象です。月末締め・翌月末払いで、{{ PV::yen($min) }}未満の月は翌月へ繰り越します。</p>
    </div>
  @endif
  <div class="card" style="margin-top:16px"><h3>振込先口座</h3>
    <p style="margin:0">{{ \App\Support\BankAccount::masked($merchant->bank_account) ?? '未登録です。' }}</p>
    <p class="hint" style="margin:6px 0 0">振込先の登録・変更は、加盟店情報の「変更を申請」から行えます（通帳の写しなどを添付・運営の確認後に反映）。</p>
  </div>
  <h2>月ごとの明細</h2>
  <div class="tw"><table>
    <thead><tr><th>対象月</th><th class="n">決済回数</th><th class="n">対象決済額（円換算）</th><th class="n">キャッシュバック</th><th class="n">繰越込み</th><th class="n">支払額</th><th>支払日</th><th>状態</th></tr></thead>
    <tbody>
      <tr><td><a href="{{ route('merchant.cashback.show', $period) }}">{{ MonthClose::label($period) }}</a></td><td class="n">{{ $current['count'] }}</td><td class="n">{{ PV::yen($current['base']) }}</td>
        <td class="n">{{ PV::yen($current['amount']) }}</td><td class="n">{{ PV::yen($current['total']) }}</td><td class="n">—</td><td>—</td><td><span class="hint">集計中</span></td></tr>
      @foreach ($statements as $s)
        <tr><td><a href="{{ route('merchant.cashback.show', $s->period) }}">{{ MonthClose::label($s->period) }}</a></td><td class="n">{{ $s->payment_count }}</td><td class="n">{{ PV::yen($s->base_jpy) }}</td>
          <td class="n">{{ PV::yen($s->amount_jpy) }}</td><td class="n">{{ PV::yen($s->total_jpy) }}</td>
          <td class="n">{{ in_array($s->status, ['unpaid', 'paid'], true) ? PV::yen($s->total_jpy) : '—' }}</td>
          <td>{{ $s->paid_on?->format('Y-m-d') ?? (in_array($s->status, ['unpaid'], true) ? $s->due_on->format('Y-m-d').'（予定）' : '—') }}</td><td>{!! $s->badge() !!}</td></tr>
      @endforeach
    </tbody>
  </table></div>
</x-app>
