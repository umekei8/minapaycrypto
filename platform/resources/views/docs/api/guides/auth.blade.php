<p>シークレットキーを <code>Authorization: Bearer</code> ヘッダーに付けて送ります。キーは加盟店管理画面の「API・開発者」で発行し、全体は発行時に一度だけ表示されます。キーがない・無効なときは <code>401 invalid_api_key</code>。</p>
<table class="tbl">
  <thead><tr><th>接頭辞</th><th>用途</th></tr></thead>
  <tbody>
    <tr><td><code>sk_live_</code></td><td>本番。実際の送金を受け付けます</td></tr>
    <tr><td><code>sk_test_</code></td><td>テスト。本番とデータが分かれ、送金・メール送付は行いません</td></tr>
  </tbody>
</table>
<div class="callout warn">キーはサーバーだけで使ってください。ブラウザ・スマホアプリ・公開リポジトリに入れないでください。</div>
<h3>キーの入れ替え</h3>
<p>再発行すると、旧キーも24時間は使えます。その間にサーバーの設定を差し替えてください。</p>
<h3>IP アドレス制限（任意）</h3>
<p>キーごとに、呼び出しを受け付ける IP アドレスを登録できます（1件ずつのアドレスと範囲。IPv6 可、20件まで）。ほかの場所からの呼び出しは <code>403 ip_not_allowed</code> です。送信元のアドレスが固定でない環境（一部のレンタルサーバー・サーバーレスなど）では設定しないでください。</p>
