@php
    $ACT = ['fee_invoice.paid' => '入金済にした', 'fee_invoice.unpaid' => '未入金に戻した', 'fee_invoice.mailed' => 'メールを再送', 'fee_invoice.voided' => '取り消した', 'fee_invoice.reminded' => '入金のお願いを自動送信'];
    $admins = \App\Models\AdminUser::whereIn('id', $logs->pluck('actor_id'))->pluck('name', 'id');
@endphp
<x-app :portal="$portal" :title="'請求書：'.$inv->number" :crumbs="[['利用料の月次請求', route('admin.fee-invoices.index')]]">
  @if ($errors->any())<div class="alert err" style="margin-bottom:12px">{{ $errors->first() }}</div>@endif
  <div class="row" style="margin-bottom:12px">{!! $inv->badge() !!}
    <span class="hint">@if ($inv->status === 'paid'){{ $inv->paid_on->format('Y-m-d') }} 入金@if ($inv->payment_note)（{{ $inv->payment_note }}）@endif @else支払期限 {{ $inv->due_on->format('Y-m-d') }}@endif ／ メール：{{ $inv->mailed_at?->format('Y-m-d H:i') ?? '未送信' }}</span>
    <span class="sp" style="flex:1"></span>
    <a class="btn" href="{{ route('admin.merchants.show', $inv->merchant) }}">加盟店を開く</a>
    @if ($canEdit && $inv->status !== 'void')<form method="post" action="{{ route('admin.fee-invoices.resend', $inv) }}" data-confirm="請求書のメールを再送する">@csrf<button class="btn" type="submit">メールを再送</button></form>@endif
  </div>
  @if ($canEdit && $inv->status === 'unpaid')
    <form class="card form" method="post" action="{{ route('admin.fee-invoices.paid', $inv) }}" style="margin-bottom:16px">@csrf<h3>入金の記録</h3>
      <div class="sec"><x-field name="paid_on" label="入金日" type="date" :value="today()->toDateString()" :required="true" /><x-field name="note" label="メモ（振込名義など）" /></div>
      <div class="row"><button class="btn p" type="submit">入金済にする</button></div></form>
    <form method="post" action="{{ route('admin.fee-invoices.void', $inv) }}" data-confirm="この請求書を取り消す（督促・入金消込の対象から外れます）" data-danger data-reason style="margin:-4px 0 16px">@csrf<button class="btn o" type="submit">請求書を取り消す</button></form>
  @elseif ($canEdit && $inv->status === 'paid')
    <form method="post" action="{{ route('admin.fee-invoices.unpaid', $inv) }}" data-confirm="未入金に戻す" data-reason style="margin-bottom:16px">@csrf<button class="btn o" type="submit">未入金に戻す</button></form>
  @endif
  @include('fee-invoices._paper')
  @if ($logs->isNotEmpty())
    <div class="card"><h3>履歴</h3><ul class="tl">@foreach ($logs as $l)<li><time>{{ $l->created_at->format('Y-m-d H:i') }}</time>{{ $l->actor_id ? ($admins[$l->actor_id] ?? '') : 'システム' }}：{{ $l->action === 'fee_invoice.reminded' ? ((['due_soon' => '支払期限7日前のお知らせ', 'overdue' => '未入金のお知らせ（1回目）', 'final' => '督促（2回目）'][$l->after['step'] ?? ''] ?? '入金のお願い').'を自動送信') : ($ACT[$l->action] ?? $l->action) }}@if ($l->reason) <span class="hint">（{{ $l->reason }}）</span>@endif</li>@endforeach</ul></div>
  @endif
</x-app>
