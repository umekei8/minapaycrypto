<x-app :portal="$portal" title="アップデート">
  <div class="sec">
    <div class="card"><h3>現在のバージョン</h3><dl class="kv">
      <dt>リリース</dt><dd><code>{{ $current['name'] }}</code></dd>
      <dt>適用日時</dt><dd>{{ $current['at']?->format('Y-m-d H:i') ?? '—' }}</dd>
      <dt>コミット</dt><dd>@if ($current['sha'])<a href="{{ $repository }}/commit/{{ $current['sha'] }}" target="_blank" rel="noopener"><code>{{ $current['sha'] }}</code></a>@else — @endif</dd>
      <dt>DBマイグレーション</dt><dd>{{ $migrationCount }}件適用済</dd>
      <dt>PHP</dt><dd>{{ PHP_VERSION }}</dd>
    </dl></div>
    <div class="card"><h3>アップデートの方法</h3>
      <ol class="hint" style="margin:0;padding-left:1.2em;line-height:1.9">
        <li>GitHub のリリース用ブランチにコードが入ると、自動テスト（CI）が走ります。</li>
        <li>テストに通ったものだけを、サーバーの新しいリリースフォルダに配置します。</li>
        <li>DBマイグレーションを実行し、成功したときだけ公開を新しいリリースに切り替えます（失敗時は切り替えず、今の版が動き続けます）。</li>
        <li>切替後に死活確認を行います。</li>
      </ol>
      <p class="hint" style="margin-bottom:0">サーバー上のファイルを直接編集・zip をアップロードする運用は行いません（ローカルとサーバーの食い違いを防ぐため）。前の版に戻すときは、GitHub で戻すコミットを入れて同じ手順で適用します。</p></div>
  </div>
  <h2>サーバー上のリリース</h2>
  <div class="card"><div class="tw"><table><thead><tr><th>適用日時</th><th>リリース</th><th>コミット</th><th>状態</th></tr></thead><tbody>
    @forelse ($releases as $r)
      <tr><td>{{ $r['at']->format('Y-m-d H:i') }}</td><td><code>{{ $r['name'] }}</code></td>
        <td><a href="{{ $repository }}/commit/{{ $r['sha'] }}" target="_blank" rel="noopener"><code>{{ $r['sha'] }}</code></a></td>
        <td>@if ($r['live'])<span class="b ok">稼働中</span>@else<span class="b">待機（直近の版）</span>@endif</td></tr>
    @empty
      <tr><td colspan="4" class="hint">この環境はリリースフォルダ構成ではありません（開発環境など）。</td></tr>
    @endforelse
  </tbody></table></div><p class="hint" style="margin:8px 0 0">サーバーには直近5つのリリースを残します。変更内容はコミットのリンク（GitHub）で確認できます。</p></div>
  <h2>DBマイグレーション（新しい順・15件）</h2>
  <div class="card"><div class="tw"><table><thead><tr><th>マイグレーション</th><th class="n">バッチ</th></tr></thead><tbody>
    @foreach ($migrations as $m)<tr><td><code>{{ $m->migration }}</code></td><td class="n">{{ $m->batch }}</td></tr>@endforeach
  </tbody></table></div></div>
</x-app>
