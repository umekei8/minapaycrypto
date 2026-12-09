@php use App\Support\PaymentView as PV; $portal = \App\Support\Portal::Merchant; $checks = $w->checks['items'] ?? null; @endphp
<x-app :portal="$portal" :title="'ウォレット詳細：'.$c->code" :crumbs="[['ウォレット管理', route('merchant.wallets.index')]]">
  <div class="card"><div class="row" style="align-items:center;gap:14px;flex-wrap:wrap">
    {!! PV::coinIcon($c->code, 36) !!}
    <div style="flex:1;min-width:240px"><div style="font-weight:600">{{ $c->name }} 受取アドレス</div><code style="word-break:break-all;font-size:15px">{{ $w->address }}</code>
      @if ($w->destination_tag !== null)<div class="hint">宛先タグ {{ $w->destination_tag }}</div>@endif</div>
    <span class="b ok">有効</span>
    @if ($canEdit)<a class="btn" href="{{ route('merchant.wallets.edit', $c->code) }}">変更</a>@endif
  </div></div>
  <div class="sec">
    <div class="card"><h3>チェック結果（登録時）</h3>
      @if ($checks)
        <div class="tw"><table><thead><tr><th>チェック</th><th>結果</th></tr></thead><tbody>
          @foreach ($checks as [$label, $cls, $text])<tr><td>{{ $label }}</td><td><span class="b {{ $cls }}">{{ ['ok' => '完了', 'w' => '要確認'][$cls] ?? '参考' }}</span> {{ $text }}</td></tr>@endforeach
          <tr><td>本人の確認チェック</td><td>同意済み（{{ \Illuminate\Support\Carbon::parse($w->checks['agreed_at'] ?? $w->verified_at)->format('Y-m-d') }}）</td></tr>
        </tbody></table></div>
      @else
        <p class="hint" style="margin:0">この機能より前に登録したアドレスのため、記録がありません（登録日 {{ $w->created_at->format('Y-m-d') }}）。</p>
      @endif
    </div>
    <div class="card"><h3>このアドレスへの今月の受取</h3>
      <div style="font-size:22px;font-weight:700">{{ PV::amount((string) $month['qty'], $c->code) }} {{ $c->code }}</div>
      <div class="hint">{{ PV::yen($month['yen']) }}（決済時の請求額の合計）／ {{ number_format($month['count']) }}件</div>
    </div>
  </div>
  <h2>このアドレスへの決済（最近30件）</h2>
  <div class="tw"><table><thead><tr><th>日時</th><th>決済ID</th><th class="n">請求額</th><th>受取数量</th><th>状態</th></tr></thead><tbody>
    @forelse ($recent as $p)
      <tr><td>{{ $p->created_at->format('Y-m-d H:i') }}</td><td><a href="{{ route('merchant.payments.show', $p) }}"><code>{{ $p->public_id }}</code></a></td><td class="n">{{ PV::yen($p->total_jpy) }}</td>
        <td>{{ $p->received_amount ? PV::amount($p->received_amount, $c->code).' '.$c->code : '—' }}</td><td>{!! PV::badge($p->status) !!}</td></tr>
    @empty<tr><td colspan="5" class="hint" style="text-align:center;padding:16px">このアドレスへの決済はまだありません。</td></tr>@endforelse
  </tbody></table></div>
</x-app>
