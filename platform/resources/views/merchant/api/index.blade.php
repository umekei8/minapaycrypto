@php
    $portal = \App\Support\Portal::Merchant;
    $create = route('api.v1.payments.store');
    $v1 = preg_replace('#/payments$#', '', $create);
@endphp
<x-app :portal="$portal" title="API・開発者">
  @if ($plain)
    <div class="alert ok" role="status"><b>新しい秘密キーを発行しました。この画面でしか全体を表示できません。</b>今すぐコピーして、サーバーの安全な場所（環境変数など）に保存してください。
      <div class="row" style="margin-top:8px;flex-wrap:wrap"><code style="word-break:break-all;font-size:14px">{{ $plain }}</code> <button type="button" class="btn s" data-copy="{{ $plain }}">コピー</button></div>
      @if ($keys->count() > 1)<p class="hint" style="margin:8px 0 0">これまでのキーは24時間だけ使えます。その間に新しいキーへ切り替えてください。</p>@endif
    </div>
  @endif
  <div class="sec" style="grid-template-columns:minmax(0,1fr)">
    <div class="card"><h3>秘密キー</h3>
      @if ($keys->isEmpty())
        <p class="hint">まだキーはありません。</p>
      @else
        <div class="tw"><table>
          <thead><tr><th>キー</th><th>最終利用</th><th>期限</th><th class="n"></th></tr></thead>
          <tbody>@foreach ($keys as $k)
            <tr><td><code>{{ $k->masked() }}</code><br><span class="hint">{{ $k->created_at->format('Y-m-d') }} 作成</span></td><td>{{ $k->last_used_at?->format('m-d H:i') ?? '—' }}</td>
              <td>{{ $k->expires_at ? $k->expires_at->format('m-d H:i').' まで' : '—' }}</td>
              <td class="act">@if ($isOwner)<form method="post" action="{{ route('merchant.api.keys.revoke', $k) }}" data-confirm="このキーをすぐに失効させますか？このキーを使っているシステムは動かなくなります。" data-danger>@csrf<button class="btn s o" type="submit">失効</button></form>@endif</td></tr>
          @endforeach</tbody>
        </table></div>
      @endif
      @if ($isOwner)
        <form method="post" action="{{ route('merchant.api.keys.store') }}" style="margin-top:12px" @if ($keys->isNotEmpty()) data-confirm="新しいキーを発行しますか？今のキーは24時間後に使えなくなります。" @endif>@csrf
          <button class="btn p" type="submit">{{ $keys->isEmpty() ? '秘密キーを発行' : '新しいキーに切り替える（ローテーション）' }}</button></form>
      @else
        <p class="hint">キーの発行・失効は、オーナー権限のユーザーだけが行えます。</p>
      @endif
      <p class="hint" style="margin-bottom:0">秘密キーはサーバーからの呼び出し専用です。ブラウザやアプリ、公開リポジトリには絶対に置かないでください。漏れた場合はすぐに「失効」してください。</p>
    </div>
    <div class="card"><h3>使い方（最短手順）</h3>
      <ol style="margin-top:0;padding-left:18px">
        <li>サーバーから <code>POST {{ $create }}</code> で決済を作る</li>
        <li>返ってきた <code>checkout_url</code> にお客様を移動する（お客様が通貨を選んで支払う）</li>
        <li><code>GET {{ $v1 }}/payments/{id}</code> で <code>status</code> が <code>confirmed</code> になったら注文を確定する</li>
      </ol>
      <pre style="white-space:pre-wrap;word-break:break-all">curl {{ $create }} \
  -H "Authorization: Bearer sk_live_…" \
  -H "Idempotency-Key: （注文ごとに一意な値）" \
  -H "Content-Type: application/json" \
  -d '{"amount_jpy": 5500, "description": "オリジナルTシャツ", "order_id": "10023",
       "success_url": "https://shop.example.com/thanks", "cancel_url": "https://shop.example.com/cart"}'</pre>
      <p class="hint">使えるもの：決済の作成・取得・一覧・取消（<code>/payments</code>）、参考レート（<code>/rates</code>）、加盟店情報（<code>/account</code>）。お客様が戻ってきたこと（success_url）は支払いの証明にならないので、必ず API で状態を確認してください。</p>
      <p class="hint" style="margin-bottom:0">テストモード（実際の送金なしで試せるキー）と Webhook（状態が変わったときの通知）は準備中です。それまでは、少額の本番決済で動作を確かめてください。</p>
    </div>
  </div>
  <h2>API の呼び出し履歴（最新50件）</h2>
  <div class="tw"><table>
    <thead><tr><th>日時</th><th>メソッド</th><th>パス</th><th>結果</th><th>リクエストID</th></tr></thead>
    <tbody>
    @forelse ($requests as $r)
      <tr><td>{{ $r->created_at->format('m-d H:i:s') }}</td><td>{{ $r->method }}</td><td><code>{{ $r->path }}</code></td>
        <td><span class="b {{ $r->status < 400 ? 'ok' : ($r->status >= 500 ? 'err' : 'w') }}">{{ $r->status }}</span>@if ($r->error_code) <code>{{ $r->error_code }}</code>@endif</td><td><code>{{ $r->request_id }}</code></td></tr>
    @empty
      <tr><td colspan="5" class="hint" style="text-align:center;padding:20px">まだ呼び出しはありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
</x-app>
