@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Merchant;
    $code = $button->code();
@endphp
<x-app :portal="$portal" :title="'HTMLタグ：'.$button->title" :crumbs="[['HTMLタグ決済', route('merchant.buttons.index')]]">
  <div class="sec">
    <div class="card"><h3>貼り付けるコード</h3>
      <pre style="white-space:pre-wrap;word-break:break-all">{{ $code }}</pre>
      <div class="row" style="flex-wrap:wrap">
        <button type="button" class="btn" data-copy="{{ $code }}">コードをコピー</button>
        <a class="btn" href="{{ $button->url() }}" target="_blank" rel="noopener">決済画面を開いて確認</a>
      </div>
      <p class="hint">ボタンを置きたい場所に貼り付けてください。1ページに複数のボタンを置く場合、1行目（script）は1回だけで構いません。ボタンの文言や見た目（class・style）は自由に変えられます。</p>
      <p class="hint" style="margin-bottom:0">支払いが完了すると、ページに <code>minapay:paid</code> イベント（決済IDつき）が届き、戻り先URLがあれば自動で移動します（イベントで <code>preventDefault()</code> すると移動しません）。サイト側で使う場合の目安で、入金の確認は「取引管理」で行ってください。</p>
    </div>
    <div class="card"><h3>ボタンの設定</h3>
      <div class="row" style="margin-bottom:8px">{!! $button->badge() !!}<span class="hint">ボタンID <code>{{ $button->number }}</code></span>
        <span class="sp"></span>
        <form method="post" action="{{ route('merchant.buttons.toggle', $button) }}" @if (! $button->disabled_at) data-confirm="このボタンを停止しますか？お客様は支払えなくなります。" data-danger @endif>@csrf
          <button class="btn s {{ $button->disabled_at ? '' : 'o' }}" type="submit">{{ $button->disabled_at ? '再開する' : '停止する' }}</button></form>
      </div>
      <form class="form" method="post" action="{{ route('merchant.buttons.update', $button) }}">@csrf @method('PUT')
        @include('merchant.buttons._fields', ['merchant' => $button->merchant])
        <button class="btn p" type="submit">保存</button>
      </form>
      @if ($quote['fee_jpy'] > 0)<p class="hint" style="margin-bottom:0">お客様のお支払い額：{{ PV::yen($quote['total_jpy']) }}（利用料 {{ PV::yen($quote['fee_jpy']) }} を含む）</p>@endif
    </div>
  </div>
  <div class="card"><h3>このボタンでの決済（最新30件）</h3>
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
</x-app>
