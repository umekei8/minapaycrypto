@php
    use App\Models\Refund as R;
    use App\Support\PaymentView as PV;
    $admin = $portal === \App\Support\Portal::Admin;
    $p = $r->payment;
    $users = \App\Models\MerchantUser::where('merchant_id', $r->merchant_id)->pluck('name', 'id');
    $keys = \App\Models\ApiKey::where('merchant_id', $r->merchant_id)->pluck('last4', 'id');
    $ACT = ['refund.created' => '返金を記録', 'refund.updated' => '記録を編集', 'refund.canceled' => '記録を取消',
        'refund.verified' => 'チェーン照合：一致', 'refund.verification_failed' => 'チェーン照合：不一致・見つからない'];
    $FIELD = ['scope' => '範囲', 'amount_jpy' => '返金額', 'reason' => '理由', 'method' => '方法', 'currency' => '通貨', 'crypto_amount' => '数量', 'to_address' => '返金先', 'tx_hash' => 'トランザクションID', 'status' => '状態', 'memo' => 'メモ', 'refunded_at' => '返金日'];
@endphp
<x-app :portal="$portal" :title="'返金の記録：'.$r->public_id" :crumbs="[[$admin ? '返金記録' : '返金管理', $portal->route('refunds.index')]]">
  <div class="card"><div class="hero">
    @if ($r->currency)<img src="{{ asset('img/coins/'.strtolower($r->currency).'.png') }}" alt="{{ $r->currency }}">@endif
    <div><div class="q">@if ($r->currency){{ PV::amount($r->crypto_amount, $r->currency) }} {{ $r->currency }} を返金@else{{ PV::yen($r->amount_jpy) }} を返金@endif</div>
      <div class="y">返金額 {{ PV::yen($r->amount_jpy) }}（記録用）／ {{ R::METHODS[$r->method] ?? $r->method }}</div></div>
    <span class="sp" style="flex:1"></span>{!! $r->badge() !!}
  </div>
  @if ($r->status === 'canceled')<div class="alert r" style="margin-top:12px">この記録は取り消されています。理由：{{ $r->cancel_reason }}</div>@endif
  @error('reason')<div class="alert err" style="margin-top:12px">{{ $message }}</div>@enderror
  </div>
  <div class="sec">
    <div class="card"><h3>返金の内容</h3><dl class="kv">
      <dt>返金ID</dt><dd>{{ $r->public_id }}</dd>
      <dt>元の決済</dt><dd><a href="{{ $portal->route('payments.show', $p) }}"><code>{{ $p->public_id }}</code></a>（{{ PV::yen($p->total_jpy) }}）</dd>
      @if ($admin)<dt>加盟店</dt><dd><a href="{{ route('admin.merchants.show', $r->merchant) }}">{{ $r->merchant->code }} {{ $r->merchant->store_name }}</a></dd>@endif
      <dt>範囲</dt><dd>{{ $r->scope === 'full' ? '全額' : '一部' }}</dd>
      <dt>理由</dt><dd>{{ R::REASONS[$r->reason] ?? $r->reason }}</dd>
      @if ($r->isCrypto())
        <dt>返金先</dt><dd><code style="word-break:break-all">{{ $r->to_address ?? '—' }}</code></dd>
        <dt>トランザクションID</dt><dd>@if ($r->tx_hash)@if ($u = PV::explorer($r->currency, $r->tx_hash))<a href="{{ $u }}" target="_blank" rel="noopener noreferrer"><code>{{ PV::shortAddress($r->tx_hash) }}</code></a>@else<code>{{ $r->tx_hash }}</code>@endif @else<span class="hint">未入力</span>@endif</dd>
        @if ($cb = $r->chainBadge())
          <dt>チェーン照合</dt><dd><span class="b {{ $cb[1] }}">{{ $cb[0] }}</span>
            @if ($r->chain_issues)<span class="hint">{{ implode('・', array_map(fn ($k) => R::CHAIN_ISSUES[$k] ?? $k, $r->chain_issues)) }}</span>@endif
            @if ($r->chain_status === 'pending')<br><span class="hint">チェーン上の送金を確認しています（見つかるまで最大24時間、承認待ちは最大7日）。</span>
            @elseif ($r->chain_status === 'not_found')<br><span class="hint">このトランザクションIDはチェーン上で見つかりませんでした。入力ミスがないか確認し、正しいIDに編集すると再度照合します。</span>
            @elseif ($r->chain_checked_at)<br><span class="hint">{{ $r->chain_checked_at->format('Y-m-d H:i') }} 照合</span>@endif</dd>
        @endif
      @endif
      <dt>返金日</dt><dd>{{ $r->refunded_at?->format('Y-m-d') ?? '—' }}</dd>
      @if ($r->customer_notified_at)<dt>お客様への通知</dt><dd>{{ $r->customer_notified_at->format('Y-m-d H:i') }} にメール送信</dd>@endif
      @if ($r->memo)<dt>メモ</dt><dd style="white-space:pre-wrap">{{ $r->memo }}</dd>@endif
    </dl></div>
    <div class="card"><h3>履歴（変更・取消もすべて残ります）</h3><ul class="tl">
      @foreach ($logs as $l)
        <li><time>{{ $l->created_at->format('Y-m-d H:i') }}</time>{{ $l->actor_type === 'api' ? 'API（キー末尾 '.($keys[$l->actor_id] ?? '—').'）' : ($l->actor_type === 'system' ? 'システム' : ($users[$l->actor_id] ?? '')) }}：{{ $ACT[$l->action] ?? $l->action }}@if ($l->action === 'refund.updated' && is_array($l->after))（{{ implode('・', array_map(fn ($k) => $FIELD[$k] ?? $k, array_keys($l->after))) }}）@endif @if ($l->reason)<span class="hint">理由：{{ $l->reason }}</span>@endif</li>
      @endforeach
    </ul></div>
  </div>
  @if ($admin)
    <p class="hint">Admin は閲覧のみです（加盟店とお客様の間の返金のため）。</p>
  @elseif ($r->status !== 'canceled')
    <div class="row">
      @if (auth('merchant')->user()?->role === 'owner')
        <a class="btn" href="{{ route('merchant.refunds.edit', $r) }}">編集</a>
        <form method="post" action="{{ route('merchant.refunds.cancel', $r) }}" data-confirm="{{ $r->public_id }} の記録を取り消す" data-danger data-reason>@csrf<button class="btn o" type="submit">記録を取消</button></form>
      @endif
      <a class="btn" href="{{ route('merchant.refunds.paper', $r) }}">返金控え（印刷・PDF）</a>
    </div>
  @endif
</x-app>
