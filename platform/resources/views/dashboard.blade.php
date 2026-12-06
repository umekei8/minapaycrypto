<x-app :portal="$portal" title="ダッシュボード">
  <div class="card">
    <h3>ようこそ、{{ $user->name }} さん</h3>
    <p class="hint" style="margin:0">ダッシュボードの集計（取引・利用料・報酬など）は、決済機能の実装後に表示されます。左のメニューで「準備中」と表示されている画面は順次公開します。</p>
  </div>
</x-app>
