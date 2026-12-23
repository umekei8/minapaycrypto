@php
    use App\Models\AgentSettlement as S;
    use App\Models\MonthClose;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" :title="S::KIND[$s->kind].'：'.$s->number" :crumbs="[['代理店精算', route('admin.agent-rewards.index', ['period' => $s->period])]]">
  @if ($later)
    <div class="alert w">確定後に変動あり：差額 {{ \App\Support\PaymentView::signedYen($later) }}（翌月以降の精算に含めます）</div>
  @endif
  <div class="sec" style="margin-bottom:16px">
    <div class="card"><h3>精算の状態</h3><dl class="kv">
      <dt>代理店</dt><dd><a href="{{ route('admin.agents.show', $s->agent) }}">{{ $s->agent->code }}</a> {{ $s->agent->company }}</dd>
      <dt>対象月</dt><dd>{{ MonthClose::label($s->period) }}</dd>
      <dt>状態</dt><dd>{!! $s->badge() !!}</dd>
      <dt>{{ $s->kind === 'invoice' ? '請求額' : '支払額' }}</dt><dd>{{ \App\Support\PaymentView::yen($s->amount()) }}</dd>
      <dt>{{ $s->kind === 'invoice' ? '支払期限' : '支払予定日' }}</dt><dd>{{ $s->due_on->format('Y-m-d') }}</dd>
      @if ($s->paid_on)<dt>{{ $s->kind === 'invoice' ? '入金日' : '振込日' }}</dt><dd>{{ $s->paid_on->format('Y-m-d') }} {{ $s->payment_note }}</dd>@endif
      <dt>通知メール</dt><dd>{{ $s->notified_at?->format('Y-m-d H:i') ?? '未送信' }}</dd>
    </dl>
    @if ($s->kind === 'payout' && ! $s->bank)<div class="alert w" style="margin-top:12px">確定時点で振込先口座が未登録でした。代理店情報で口座を登録し、振込後に下で記録してください。</div>@endif
    </div>
    <div class="card"><h3>記録</h3>
      @if ($s->status === 'unpaid')
        <form class="form" method="post" action="{{ route('admin.agent-settlements.paid', $s) }}" data-confirm="{{ $s->kind === 'invoice' ? '入金済み' : '振込済み' }}にしますか？">@csrf
          <x-field name="paid_on" type="date" :label="$s->kind === 'invoice' ? '入金日' : '振込日'" :value="today()->toDateString()" :required="true" />
          <x-field name="payment_note" label="メモ（任意）" maxlength="255" />
          <div><button class="btn p" type="submit">{{ $s->kind === 'invoice' ? '入金済みにする' : '振込済みにする' }}</button></div>
        </form>
      @else
        <p class="hint" style="margin-top:0">記録することはありません。</p>
      @endif
      <form method="post" action="{{ route('admin.agent-settlements.resend', $s) }}" style="margin-top:12px">@csrf<button class="btn" type="submit">通知メールを再送</button></form>
    </div>
  </div>
  @include('agent-settlements._paper')
</x-app>
