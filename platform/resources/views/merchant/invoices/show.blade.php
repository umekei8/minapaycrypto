@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Merchant;
    $events = collect([[$invoice->created_at, '作成']]);
    if ($invoice->issued_at) $events->push([$invoice->issued_at, '発行（'.$invoice->number.'）']);
    if ($invoice->sent_at) $events->push([$invoice->sent_at, 'メール送信'.($invoice->send_count > 1 ? '（計'.$invoice->send_count.'回、最終）' : '')]);
    if ($invoice->opened_at) $events->push([$invoice->opened_at, 'お客様が請求書を開いた']);
    if ($invoice->last_opened_at && $invoice->last_opened_at->ne($invoice->opened_at)) $events->push([$invoice->last_opened_at, 'お客様が請求書を開いた（最終）']);
    foreach ($payments as $p) {
        $events->push([$p->created_at, $p->currency.' を選択（決済 '.$p->public_id.'）']);
        if ($p->detected_at) $events->push([$p->detected_at, '送金を検知']);
        if ($p->confirmed_at) $events->push([$p->confirmed_at, '決済完了']);
    }
    if ($invoice->voided_at) $events->push([$invoice->voided_at, '取り消し']);
    $events = $events->sortBy(fn ($e) => $e[0]->timestamp)->values();
@endphp
<x-app :portal="$portal" :title="'請求書：'.$invoice->label()" :crumbs="[['請求書決済', route('merchant.invoices.index')]]">
  <div class="row" style="margin-bottom:12px;flex-wrap:wrap">
    {!! $invoice->badge() !!}
    <span class="hint">宛先 {{ $invoice->customer_email }}@if ($invoice->sent_at) ／ {{ $invoice->sent_at->format('Y-m-d H:i') }} 送信@endif @if ($invoice->opened_at) ／ {{ $invoice->opened_at->format('Y-m-d H:i') }} お客様が開封@endif</span>
    <span class="sp"></span>
    @if ($state === 'draft')
      <a class="btn" href="{{ route('merchant.invoices.edit', $invoice) }}">編集</a>
      <form method="post" action="{{ route('merchant.invoices.destroy', $invoice) }}" data-confirm="この下書きを削除しますか？" data-danger>@csrf @method('DELETE')<button class="btn o" type="submit">削除</button></form>
      <form method="post" action="{{ route('merchant.invoices.issue', $invoice) }}" data-confirm="請求書を発行し、{{ $invoice->customer_email }} にメールで送りますか？発行後は内容を変更できません。">@csrf<button class="btn p" type="submit">発行してメール送信</button></form>
    @else
      @if ($invoice->acceptsPayments())
        <button type="button" class="btn" data-copy="{{ $invoice->url() }}">URLをコピー</button>
        <form method="post" action="{{ route('merchant.invoices.resend', $invoice) }}" data-confirm="{{ $invoice->customer_email }} に請求書のメールを再送しますか？">@csrf<button class="btn" type="submit">再送</button></form>
      @endif
      <form method="post" action="{{ route('merchant.invoices.duplicate', $invoice) }}">@csrf<button class="btn" type="submit">複製して作成</button></form>
      @if (in_array($state, ['sent', 'overdue', 'paying'], true))
        <form method="post" action="{{ route('merchant.invoices.void', $invoice) }}" data-confirm="この請求書を取り消しますか？お客様は支払えなくなります。" data-danger>@csrf<button class="btn o" type="submit">取り消し</button></form>
      @endif
    @endif
  </div>
  @if ($state === 'draft')<div class="alert i">下書きです。お客様にはまだ届いていません。「発行してメール送信」で請求番号が付き、お客様に請求書ページのURLがメールで届きます。</div>@endif
  @if ($quote['fee_jpy'] > 0)<p class="hint">プラットフォーム利用料はお客様負担の設定のため、お客様のお支払い額は {{ PV::yen($quote['total_jpy']) }}（利用料 {{ PV::yen($quote['fee_jpy']) }} を含む）になります。</p>@endif
  @include('invoices._paper', ['invoice' => $invoice, 'qr' => $invoice->url() ? \App\Http\Controllers\Public\CheckoutController::qr($invoice->url(), 120) : null])
  @if ($state !== 'draft')
  <div class="sec">
    <div class="card"><h3>この請求書での決済</h3>
      @if ($payments->isEmpty())
        <p class="hint" style="margin:0">まだ決済はありません。</p>
      @else
        <div class="tw"><table>
          <thead><tr><th>日時</th><th>決済ID</th><th>通貨</th><th class="n">金額</th><th>状態</th></tr></thead>
          <tbody>@foreach ($payments as $p)
            <tr><td>{{ $p->created_at->format('Y-m-d H:i') }}</td><td><a href="{{ route('merchant.payments.show', $p) }}"><code>{{ $p->public_id }}</code></a></td>
              <td>{!! PV::coinIcon($p->currency) !!}{{ $p->currency ?? '—' }}</td><td class="n">{{ PV::yen($p->total_jpy) }}</td><td>{!! PV::badge($p->status) !!}</td></tr>
          @endforeach</tbody>
        </table></div>
      @endif
    </div>
    <div class="card"><h3>経過</h3>
      <ul class="tl">@foreach ($events as [$at, $label])<li><time>{{ $at->format('Y-m-d H:i') }}</time> {{ $label }}</li>@endforeach</ul>
    </div>
  </div>
  @endif
</x-app>
