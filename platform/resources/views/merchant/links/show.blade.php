@php
    use App\Models\PaymentLink as L;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Merchant;
    $open = $link->acceptsPayments();
    $events = collect([[$link->created_at, 'リンク作成']]);
    if ($link->sent_at) $events->push([$link->sent_at, 'メール送信'.($link->send_count > 1 ? '（計'.$link->send_count.'回、最終）' : '')]);
    if ($link->opened_at) $events->push([$link->opened_at, 'お客様がリンクを開いた（決済ページ表示）']);
    if ($link->last_opened_at && $link->last_opened_at->ne($link->opened_at)) $events->push([$link->last_opened_at, 'お客様がリンクを開いた（最終）']);
    foreach ($payments as $p) {
        $events->push([$p->created_at, $p->currency.' を選択（決済 '.$p->public_id.'）']);
        if ($p->detected_at) $events->push([$p->detected_at, '送金を検知']);
        if ($p->confirmed_at) $events->push([$p->confirmed_at, '決済完了']);
    }
    if ($link->disabled_at) $events->push([$link->disabled_at, 'リンクを無効化']);
    $events = $events->sortBy(fn ($e) => $e[0]->timestamp)->values();
@endphp
<x-app :portal="$portal" :title="'メールリンク：'.$link->number" :crumbs="[['メールリンク決済', route('merchant.links.index')]]">
  <div class="sec">
    <div class="card"><h3>リンクの内容</h3>
      <dl class="kv">
        <dt>件名</dt><dd>{{ $link->title }}</dd>
        <dt>金額</dt><dd>{{ PV::yen($link->amount_jpy) }}</dd>
        <dt>状態</dt><dd>{!! $link->badge() !!}</dd>
        <dt>宛名</dt><dd>{{ $link->addressee() ?? 'お客様（未入力）' }}</dd>
        <dt>送信先</dt><dd>{{ $link->customer_email ?: '—' }}</dd>
        <dt>有効期限</dt><dd>{{ $link->expires_at->format('Y-m-d H:i') }}</dd>
        <dt>利用回数</dt><dd>{{ $link->usage() }}</dd>
        @if ($link->message)<dt>メッセージ</dt><dd style="white-space:pre-line">{{ $link->message }}</dd>@endif
        <dt>URL</dt><dd><code style="word-break:break-all">{{ $link->url() }}</code> <button type="button" class="btn s" data-copy="{{ $link->url() }}">コピー</button></dd>
      </dl>
      <div class="row" style="margin-top:12px;flex-wrap:wrap">
        @if ($open && $link->customer_email)
          <form method="post" action="{{ route('merchant.links.resend', $link) }}" data-confirm="{{ $link->customer_email ?: '—' }} にメールを再送しますか？">@csrf<button class="btn" type="submit">メールを再送</button></form>
        @endif
        @if (in_array($state, ['issued', 'sent', 'expired', 'paying'], true))
          <form method="post" action="{{ route('merchant.links.disable', $link) }}" data-confirm="このリンクを無効にしますか？お客様は支払えなくなります。" data-danger>@csrf<button class="btn o" type="submit">無効にする</button></form>
        @endif
      </div>
      @if (in_array($state, ['issued', 'sent', 'expired'], true))
        <form class="row" method="post" action="{{ route('merchant.links.extend', $link) }}" style="margin-top:12px;align-items:flex-end">@csrf
          <x-select name="expires" label="期限を延長（今から）" :options="collect(L::EXPIRES)->map(fn ($e) => $e[0])->all()" value="7d" :required="true" />
          <button class="btn" type="submit" style="margin-bottom:16px">延長する</button>
        </form>
      @endif
    </div>
    <div class="card"><h3>経過</h3>
      <ul class="tl">@foreach ($events as [$at, $label])<li><time>{{ $at->format('Y-m-d H:i') }}</time> {{ $label }}</li>@endforeach</ul>
    </div>
  </div>
  <div class="card"><h3>このリンクでの決済</h3>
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
