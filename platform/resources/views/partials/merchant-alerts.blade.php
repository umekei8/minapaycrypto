{{-- Open alerts of the merchant's payments, each with 確認済みにする (needs \$alerts). --}}
  @if ($alerts->isNotEmpty())
    <div class="alert w" style="margin-bottom:12px"><b>確認が必要な取引があります</b>
      @foreach ($alerts as $a)
        <div class="row" style="align-items:center;gap:8px;margin-top:6px">
          <span>{!! $a->badge() !!} <a href="{{ route('merchant.payments.show', $a->payment) }}"><code>{{ $a->payment->public_id }}</code></a> {{ $a->message }}</span>
          <form method="post" action="{{ route('merchant.alerts.ack') }}" style="margin-left:auto">@csrf<input type="hidden" name="ids[]" value="{{ $a->id }}"><button class="btn s" type="submit">確認済みにする</button></form>
        </div>
      @endforeach
      @if ($alerts->count() > 1)
        <form method="post" action="{{ route('merchant.alerts.ack') }}" style="margin-top:8px">@csrf
          @foreach ($alerts as $a)<input type="hidden" name="ids[]" value="{{ $a->id }}">@endforeach
          <button class="btn s" type="submit">すべて確認済みにする</button></form>
      @endif
      <div class="hint" style="margin-top:6px">確認済みにすると、この一覧から消えます（取引の記録と運営側の対応状況はそのまま残ります）。</div>
    </div>
  @endif
