@php
    use App\Models\TerminalOrder as O;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
    $ACT = ['terminal_order.placed' => '代理店が注文', 'terminal_order.paid' => '入金確認', 'terminal_order.assigned' => '端末番号を割当', 'terminal_order.shipped' => '発送',
        'terminal_order.delivered' => '到着確認', 'terminal_order.canceled' => 'キャンセル', 'terminal_order.refunded' => '返金済にする', 'terminal_order.unpaid' => '未入金に戻す（照合の取り消し）',
        'terminal_order.reminded' => 'お支払いのお知らせメール', 'terminal_order.mailed' => '請求書メールを再送'];
    $st = $o->ship_to;
@endphp
<x-app :portal="$portal" :title="'受注詳細：'.$o->number" :crumbs="[['端末の受注管理', route('admin.terminal-orders.index')]]">
  @if ($errors->has('reason'))<div class="alert err">{{ $errors->first('reason') }}</div>@endif
  <div class="row" style="margin-bottom:12px;align-items:center;flex-wrap:wrap">{!! $o->badge() !!} {!! $o->refundBadge() !!}
    <span class="hint">{{ $o->created_at->format('Y-m-d H:i') }} 注文 ／ 支払期限 {{ $o->due_on->format('Y-m-d') }}@if ($o->paid_on) ／ {{ $o->paid_on->format('Y-m-d') }} 入金@if ($o->payment_note)（{{ $o->payment_note }}）@endif @endif</span>
    <span class="sp" style="flex:1"></span>
    <a class="btn" href="{{ route('admin.agents.show', $o->agent) }}">代理店を開く</a>
    @if ($canShip && $o->status !== 'canceled')<form method="post" action="{{ route('admin.terminal-orders.resend', $o) }}" data-confirm="注文受付・請求書のメールを再送する">@csrf<button class="btn" type="submit">請求書メールを再送</button></form>@endif
    @if ($canShip && in_array($o->status, ['unpaid', 'paid', 'preparing'], true))
      <form method="post" action="{{ route('admin.terminal-orders.cancel', $o) }}" data-confirm="注文 {{ $o->number }} をキャンセルする" data-danger data-reason>@csrf<button class="btn o" type="submit">キャンセル</button></form>
    @endif
  </div>
  @include('terminal-orders._steps')

  <div class="sec">
    <div class="card"><h3>注文内容</h3><dl class="kv">
      <dt>代理店</dt><dd><a href="{{ route('admin.agents.show', $o->agent) }}">{{ $o->agent->code }} {{ $o->agent->company }}</a></dd>
      <dt>商品</dt><dd>MinaPay 決済端末 × {{ $o->quantity }}台</dd>
      <dt>金額（税込）</dt><dd>{{ PV::yen($o->total_jpy) }}</dd>
      <dt>お届け先</dt><dd>{{ $st['name'] }}<br>〒{{ $st['postal'] }} {{ $st['address'] }}<br>TEL {{ $st['phone'] }}</dd>
      @if ($o->carrier)<dt>配送</dt><dd>@include('partials.tracking', ['carrier' => $o->carrier, 'number' => $o->tracking_no])（{{ $o->shipped_at?->format('Y-m-d H:i') }}）</dd>@endif
    </dl></div>
    <div class="card"><h3>端末番号（{{ $terminals->count() }}／{{ $o->quantity }}台）</h3>
      @if ($terminals->isEmpty())<p class="hint">入金確認後に、出荷する端末のシリアルを登録します。</p>
      @else<ul style="margin:0;padding-left:18px">@foreach ($terminals as $t)<li><code>{{ $t->device_no }}</code> {{ $t->serial }}</li>@endforeach</ul>@endif
    </div>
  </div>

  @include('admin.terminal-orders._refund', ['action' => route('admin.terminal-orders.refunded', $o)])
  @if ($canPay && $o->status === 'unpaid')
    <form class="card form" method="post" action="{{ route('admin.terminal-orders.paid', $o) }}" style="margin-bottom:16px">@csrf<h3>入金の記録</h3>
      <div class="sec"><x-field name="paid_on" label="入金日" type="date" :value="today()->toDateString()" :required="true" /><x-field name="note" label="メモ（振込名義など）" /></div>
      <div class="row"><button class="btn p" type="submit">入金確認済にする（代理店へメール）</button></div></form>
  @endif
  @if ($canShip && in_array($o->status, ['paid', 'preparing'], true))
    <form class="card form" method="post" action="{{ route('admin.terminal-orders.assign', $o) }}" style="margin-bottom:16px">@csrf<h3>端末番号の割当</h3>
      <div class="f"><label for="f-serials">シリアル（1行に1台、{{ $o->quantity }}台分）<span class="req">*</span></label>
        <textarea id="f-serials" name="serials" autocapitalize="none" autocorrect="off" spellcheck="false" rows="{{ min(10, max(3, $o->quantity)) }}" required style="font-family:ui-monospace,monospace">{{ old('serials', $terminals->pluck('serial')->implode("\n")) }}</textarea>
        @error('serial_list')<div class="err">{{ $message }}</div>@enderror
        @php($se = collect($errors->getMessages())->first(fn ($m, $k) => str_starts_with($k, 'serial_list.')))
        @if ($se)<div class="err">{{ $se[0] }}</div>@endif
        <div class="hint">端末番号（T-00001…）は保存時に自動で振ります。登録した端末は、到着確認後に代理店の保有端末になります。</div></div>
      <div class="row"><button class="btn {{ $o->status === 'paid' ? 'p' : '' }}" type="submit">{{ $o->status === 'paid' ? '割当を保存（出荷準備中にする）' : '割当をやり直す' }}</button></div></form>
  @endif
  @if ($canShip && $o->status === 'preparing')
    <form class="card form" method="post" action="{{ route('admin.terminal-orders.ship', $o) }}" style="margin-bottom:16px">@csrf<h3>発送</h3>
      <div class="sec"><x-select name="carrier" label="配送業者" :options="array_combine(O::CARRIERS, O::CARRIERS)" :required="true" /><x-field name="tracking_no" label="追跡番号" /></div>
      <div class="row"><button class="btn p" type="submit">発送済にする（代理店へメール）</button></div></form>
  @endif
  @if ($canShip && $o->status === 'shipped')
    <form method="post" action="{{ route('admin.terminal-orders.delivered', $o) }}" data-confirm="代理店に代わって到着確認済にする" style="margin-bottom:16px">@csrf
      <button class="btn" type="submit">到着確認済にする</button> <span class="hint">通常は代理店が代理店管理画面で到着を確認します。</span></form>
  @endif

  @include('terminal-orders._paper')
  @if ($logs->isNotEmpty())
    <div class="card"><h3>履歴</h3><ul class="tl">@foreach ($logs as $l)<li><time>{{ $l->created_at->format('Y-m-d H:i') }}</time>
      {{ $l->actor_type === 'admin' ? ($admins[$l->actor_id] ?? '運営') : ($l->actor_type === 'system' ? '自動' : '代理店') }}：{{ $ACT[$l->action] ?? $l->action }}@if ($l->reason) <span class="hint">（{{ $l->reason }}）</span>@endif</li>@endforeach</ul></div>
  @endif
</x-app>
