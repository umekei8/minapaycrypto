@php
    use App\Models\WebhookEndpoint;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Merchant;
    $create = route('api.v1.payments.store');
    $v1 = preg_replace('#/payments$#', '', $create);
    $plainTest = $plain && str_starts_with($plain, \App\Models\ApiKey::TEST_PREFIX);
@endphp
<x-app :portal="$portal" title="API・開発者">
  @if ($plain)
    <div class="alert ok" role="status"><b>新しい{{ $plainTest ? 'テスト用' : '本番用' }}秘密キーを発行しました。この画面でしか全体を表示できません。</b>今すぐコピーして、サーバーの安全な場所（環境変数など）に保存してください。
      <div class="row" style="margin-top:8px;flex-wrap:wrap"><code style="word-break:break-all;font-size:14px">{{ $plain }}</code> <button type="button" class="btn s" data-copy="{{ $plain }}">コピー</button></div>
      @if ($keys->where('livemode', ! $plainTest)->count() > 1)<p class="hint" style="margin:8px 0 0">これまでのキーは24時間だけ使えます。その間に新しいキーへ切り替えてください。</p>@endif
    </div>
  @endif

  <div class="sec" style="grid-template-columns:minmax(0,1fr)">
    <div class="card"><h3>秘密キー</h3>
      @error('ips')<div class="alert err" role="alert">{{ $message }}</div>@enderror
      <div>
        @foreach ([true => '本番（sk_live_）', false => 'テスト（sk_test_）'] as $live => $label)
          @php $list = $keys->where('livemode', (bool) $live); @endphp
          <div @if (! $live) style="margin-top:20px" @endif>
            <h4 style="margin:0 0 8px">{{ $label }} @if (! $live)<span class="b w">送金なし</span>@endif</h4>
            @if ($list->isEmpty())
              <p class="hint">まだキーはありません。</p>
            @else
              <div class="tw"><table>
                <thead><tr><th>キー</th><th>最終利用</th><th>期限</th><th>IPアドレス制限</th><th class="n"></th></tr></thead>
                <tbody>@foreach ($list as $k)
                  <tr><td><code>{{ $k->masked() }}</code><br><span class="hint">{{ $k->created_at->format('Y-m-d') }} 作成</span></td><td>{{ $k->last_used_at?->format('m-d H:i') ?? '—' }}</td>
                    <td>{{ $k->expires_at ? $k->expires_at->format('m-d H:i').' まで' : '—' }}</td>
                    <td>@if ($k->allowed_ips)<span class="b w">{{ count($k->allowed_ips) }}件に制限</span><br><span class="hint" style="word-break:break-all">{{ implode(', ', $k->allowed_ips) }}</span>@else<span class="hint">制限なし</span>@endif
                      @if ($isOwner)<details style="margin-top:4px"><summary class="hint" style="cursor:pointer">変更</summary>
                        <form class="form" method="post" action="{{ route('merchant.api.keys.ips', $k) }}" style="margin-top:6px">@csrf
                          <textarea name="ips" autocapitalize="none" autocorrect="off" spellcheck="false" rows="3" aria-label="許可するIPアドレス（末尾 {{ $k->last4 }}）" placeholder="203.0.113.10&#10;198.51.100.0/24">{{ implode("\n", $k->allowed_ips ?? []) }}</textarea>
                          <p class="hint" style="margin:4px 0">1行に1件。範囲は 198.51.100.0/24 の形。空にすると制限なし。最大{{ \App\Models\ApiKey::MAX_IPS }}件。</p>
                          <button class="btn s" type="submit">保存</button></form></details>@endif</td>
                    <td class="act">@if ($isOwner)<form method="post" action="{{ route('merchant.api.keys.revoke', $k) }}" data-confirm="このキーをすぐに失効させますか？このキーを使っているシステムは動かなくなります。" data-danger>@csrf<button class="btn s o" type="submit">失効</button></form>@endif</td></tr>
                @endforeach</tbody>
              </table></div>
            @endif
            @if ($isOwner)
              <form method="post" action="{{ route('merchant.api.keys.store') }}" style="margin-top:10px" @if ($list->isNotEmpty()) data-confirm="新しいキーを発行しますか？今のキーは24時間後に使えなくなります。" @endif>@csrf
                <input type="hidden" name="mode" value="{{ $live ? 'live' : 'test' }}">
                <button class="btn {{ $live ? 'p' : '' }}" type="submit">{{ $list->isEmpty() ? ($live ? '本番キーを発行' : 'テストキーを発行') : '新しいキーに切り替える' }}</button></form>
            @endif
          </div>
        @endforeach
      </div>
      @unless ($isOwner)<p class="hint">キーと Webhook の発行・変更は、オーナー権限のユーザーだけが行えます。</p>@endunless
      <p class="hint" style="margin-bottom:0">秘密キーはサーバーからの呼び出し専用です。ブラウザやアプリ、公開リポジトリには絶対に置かないでください。漏れた場合はすぐに「失効」してください。呼び出し元のサーバーのIPアドレスが固定なら、「IPアドレス制限」で他の場所からの利用を止められます（キーを切り替えても引き継ぎます）。テストキーで作った決済は本番のデータ（取引一覧・売上・利用料）に入らず、ブロックチェーンも使いません。</p>
    </div>

    <div class="card"><h3>Webhook（状態が変わったときの通知）</h3>
      @if ($endpoints->isEmpty())
        <p class="hint">まだ送信先はありません。</p>
      @else
        <div class="tw"><table>
          <thead><tr><th>送信先 URL</th><th>モード</th><th>イベント</th><th>状態</th><th>直近の送信</th></tr></thead>
          <tbody>@foreach ($endpoints as $e)
            @php [$bc, $bl] = $e->badge(); $d = $lastDelivery[$e->id] ?? null; @endphp
            <tr><td><a href="{{ route('merchant.webhooks.show', $e) }}" style="word-break:break-all">{{ $e->url }}</a>@if ($e->description)<br><span class="hint">{{ $e->description }}</span>@endif</td>
              <td>@if ($e->livemode)本番@else<span class="b w">テスト</span>@endif</td>
              <td>{{ $e->enabled_events === null ? 'すべて' : count($e->enabled_events).'種類' }}</td>
              <td><span class="b {{ $bc }}">{{ $bl }}</span></td>
              <td>@if ($d)@php [$dc, $dl] = $d->badge(); @endphp<span class="b {{ $dc }}">{{ $dl }}</span> <span class="hint">{{ $d->last_attempt_at->format('m-d H:i') }}</span>@else — @endif</td></tr>
          @endforeach</tbody>
        </table></div>
      @endif
      @if ($isOwner)
        <details style="margin-top:12px" @if ($errors->any() && ! $errors->has('ips')) open @endif><summary class="btn">送信先を追加</summary>
          <form class="form" method="post" action="{{ route('merchant.webhooks.store') }}" style="margin-top:12px">@csrf
            @include('merchant.api._webhook_fields', ['endpoint' => null])
            <button class="btn p" type="submit">追加して署名鍵を表示</button>
          </form>
        </details>
      @endif
      <p class="hint" style="margin-bottom:0">注文の確定・発送は <code>payment.confirmed</code> を受けてから行ってください。通知には署名（<code>MinaPay-Signature</code>）が付きます。応答が 2xx でない・10秒以内に応答がない場合は、3日間で最大16回まで再送します。5日間失敗が続く送信先は自動で停止し、メールでお知らせします。</p>
    </div>

    <div class="card"><h3>使い方（最短手順）</h3>
      <p style="margin-top:0"><a class="btn s" href="{{ route('docs.api') }}" target="_blank" rel="noopener">APIリファレンス</a> <span class="hint">項目・エラーコード・Webhook の署名検証などの詳細</span></p>
      <ol style="margin-top:0;padding-left:18px">
        <li>テストキー（<code>sk_test_</code>）とテスト用の Webhook 送信先を用意する</li>
        <li>サーバーから <code>POST {{ $create }}</code> で決済を作り、返ってきた <code>checkout_url</code> にお客様を移動する</li>
        <li>Webhook の <code>payment.confirmed</code>（または <code>GET {{ $v1 }}/payments/{id}</code> の <code>status</code>）で注文を確定する</li>
        <li>テストで流れを確かめたら、本番キー（<code>sk_live_</code>）と本番の送信先に切り替える</li>
      </ol>
      <pre style="white-space:pre-wrap;word-break:break-all">curl {{ $create }} \
  -H "Authorization: Bearer sk_test_…" \
  -H "Idempotency-Key: （注文ごとに一意な値）" \
  -H "Content-Type: application/json" \
  -d '{"amount_jpy": 5500, "description": "オリジナルTシャツ", "order_id": "10023",
       "success_url": "https://shop.example.com/thanks", "cancel_url": "https://shop.example.com/cart"}'</pre>
      <p class="hint">テストの決済ページには「テスト操作」のボタンが出ます。API でも <code>POST {{ $v1 }}/test/payments/{id}/detect</code>（<code>amount</code> で不足・過剰も再現）、<code>/confirm</code>、<code>/expire</code>、<code>/delay</code>（承認遅延の通知）で状態を進められます。</p>
      <p class="hint" style="margin-bottom:0">使えるもの：決済の作成・取得・一覧・取消（<code>/payments</code>）、決済リンクの作成・取得・一覧・無効化（<code>/payment_links</code>。管理画面の「メールリンク決済」と同じもの）、請求書の作成・確定・送付・無効化（<code>/invoices</code>。管理画面の「請求書決済」と同じもの。印刷・PDF保存は <code>hosted_invoice_url</code> のページから）、返金の記録（<code>/payments/{id}/refunds</code>・<code>/refunds</code>。送金はしません。<code>tx_hash</code> を入れるとチェーンと照合し <code>refund.verified</code> / <code>refund.verification_failed</code> で通知。テストでは <code>test_ok_…</code> が一致、<code>test_ng_…</code> が不一致）、イベント（<code>/events</code>、直近30日）、Webhook 送信先の管理（<code>/webhook_endpoints</code>。キーと同じモードの送信先だけ）、参考レート（<code>/rates</code>）、加盟店情報（<code>/account</code>）。お客様が戻ってきたこと（success_url）は支払いの証明にならないので、必ず Webhook か API で状態を確認してください。</p>
    </div>
  </div>

  @if ($testPayments->isNotEmpty())
    <h2>テスト決済（最新10件）</h2>
    <div class="tw"><table>
      <thead><tr><th>作成</th><th>決済ID</th><th>金額</th><th>状態</th><th class="n"></th></tr></thead>
      <tbody>@foreach ($testPayments as $tp)
        <tr><td>{{ $tp->created_at->format('m-d H:i') }}</td><td><code>{{ $tp->public_id }}</code>@if ($tp->order_id)<br><span class="hint">注文 {{ $tp->order_id }}</span>@endif</td>
          <td>{{ PV::yen($tp->total_jpy) }}@if ($tp->currency) <span class="hint">{{ $tp->currency }}</span>@endif</td><td>{!! PV::badge($tp->status) !!}</td>
          <td class="act"><a class="btn s" href="{{ route('pay.show', $tp) }}" target="_blank" rel="noopener">決済ページ</a></td></tr>
      @endforeach</tbody>
    </table></div>
  @endif

  <h2>API の呼び出し履歴（最新50件）</h2>
  <div class="tw"><table>
    <thead><tr><th>日時</th><th>モード</th><th>メソッド</th><th>パス</th><th>結果</th><th>リクエストID</th></tr></thead>
    <tbody>
    @forelse ($requests as $r)
      <tr><td>{{ $r->created_at->format('m-d H:i:s') }}</td><td>@if ($r->livemode)本番@else<span class="b w">テスト</span>@endif</td><td>{{ $r->method }}</td><td><code>{{ $r->path }}</code></td>
        <td><span class="b {{ $r->status < 400 ? 'ok' : ($r->status >= 500 ? 'err' : 'w') }}">{{ $r->status }}</span>@if ($r->error_code) <code>{{ $r->error_code }}</code>@endif</td><td><code>{{ $r->request_id }}</code></td></tr>
    @empty
      <tr><td colspan="6" class="hint" style="text-align:center;padding:20px">まだ呼び出しはありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
</x-app>
