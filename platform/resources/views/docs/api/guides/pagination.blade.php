<p>一覧は新しい順のカーソル方式です。<code>limit</code>（1〜100、既定 20）で件数を、<code>starting_after</code> に直前のページの最後の ID を入れて次のページを取ります。<code>has_more</code> が <code>false</code> になったら終わりです。決済の一覧だけ <code>ending_before</code> も使えます。</p>
<p>SDK の <code>each()</code> は、ページ送りを自動で行います。</p>
