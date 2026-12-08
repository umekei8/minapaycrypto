@php
    use App\Support\PaymentView as PV;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 4), '0'), '.').'%';
@endphp
<h2>対象の決済</h2>
<div class="tw"><table>
  <thead><tr><th class="n">回数</th><th>日時</th><th>決済ID</th><th class="n">受取数量（円換算）</th><th class="n">料率</th><th class="n">キャッシュバック</th></tr></thead>
  <tbody>
  @forelse ($rows as $r)
    <tr><td class="n">{{ $r['nth'] }}</td><td>{{ $r['confirmed_at'] }}</td><td><code>{{ $r['payment'] }}</code></td>
      <td class="n">{{ PV::amount($r['qty'], $r['currency']) }} {{ $r['currency'] }}<br><span class="hint">{{ PV::yen($r['yen']) }}</span></td>
      <td class="n">{{ $pct($r['rate']) }}</td><td class="n">{{ PV::yen($r['amount']) }}</td></tr>
  @empty
    <tr><td colspan="6" class="hint" style="text-align:center;padding:16px">完了した決済はありません。</td></tr>
  @endforelse
  </tbody>
</table></div>
