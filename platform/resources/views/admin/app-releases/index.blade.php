@php $portal = \App\Support\Portal::Admin; @endphp
<x-app :portal="$portal" title="端末アプリ配信">
  <div class="alert i">ここで配信中のAPKを、端末アプリが5分ごとに確認します。待機中（金額未入力で決済をしていないとき）なら自動でダウンロードして更新します。決済中は「更新」ボタンを表示し、次の待機中の確認で自動更新します（Androidの確認が出る場合があります）。
    端末に入っているアプリと<b>同じ署名鍵</b>で作ったAPK（GitHub Actions の署名付きビルド）だけが更新できます。ステージングと本番は別のサーバーなので、それぞれの管理画面に対応するAPKを登録してください。<br>
    GitHub で署名付きビルドができると、その版が自動で登録され、すぐに配信されます。問題があれば「配信停止」を押してください（すでに更新した端末はそのままです）。</div>
  @error('publish')<div class="alert err" role="alert">{{ $message }}</div>@enderror

  <div class="sec">
    <div class="card"><h3>配信中の版</h3>
      @if ($latest)
        <dl class="kv"><dt>バージョン</dt><dd>{{ $latest->version_name }}（{{ $latest->version_code }}）</dd><dt>登録日</dt><dd>{{ $latest->created_at->format('Y-m-d H:i') }}</dd>
          <dt>SHA-256</dt><dd><code style="word-break:break-all;font-size:11px">{{ $latest->sha256 }}</code></dd></dl>
      @else
        <p class="hint" style="margin:0">まだ配信していません。</p>
      @endif
    </div>
    <div class="card"><h3>稼働中の端末の版</h3>
      @if ($versions->isEmpty())
        <p class="hint" style="margin:0">稼働中の端末はありません。</p>
      @else
        <dl class="kv">@foreach ($versions as $v => $n)<dt>{{ $v }}</dt><dd>{{ $n }}台</dd>@endforeach</dl>
      @endif
    </div>
  </div>

  <h2>配信履歴</h2>
  <div class="tw"><table><thead><tr><th>バージョン</th><th>コード</th><th>サイズ</th><th>変更内容</th><th>登録</th><th>状態</th><th></th></tr></thead><tbody>
    @forelse ($releases as $r)
      <tr><td>{{ $r->version_name }}</td><td>{{ $r->version_code }}</td><td>{{ number_format($r->size / 1048576, 1) }} MB</td>
        <td style="white-space:pre-line">{{ $r->notes }}</td><td>{{ $r->created_at->format('Y-m-d H:i') }}<br><span class="hint">{{ $r->uploader?->name ?? 'GitHub（自動登録）' }}</span></td>
        <td>{!! match ($r->status) { 'active' => '<span class="b ok">配信中</span>', 'pending' => '<span class="b i">公開前</span>', default => '<span class="b">停止</span>' } !!}</td>
        <td class="act"><a class="btn s" href="{{ route('admin.app-releases.download', $r) }}">APK</a>
          @if ($canEdit && $r->status === 'pending')<form method="post" action="{{ route('admin.app-releases.publish', $r) }}" data-confirm="{{ $r->version_name }}（{{ $r->version_code }}）を端末に配信する">@csrf<button class="btn s p" type="submit">公開</button></form>@endif
          @if ($canEdit && in_array($r->status, ['active', 'pending'], true))<form method="post" action="{{ route('admin.app-releases.withdraw', $r) }}" data-confirm="{{ $r->version_name }} の配信を停止する">@csrf<button class="btn s" type="submit">配信停止</button></form>@endif</td></tr>
    @empty<tr><td colspan="7" class="hint" style="text-align:center;padding:16px">まだ登録されていません。</td></tr>@endforelse
  </tbody></table></div>

  @if ($canEdit)
    <form class="card form" method="post" action="{{ route('admin.app-releases.store') }}" enctype="multipart/form-data" style="margin-top:16px">@csrf
      <h3 style="margin:0">新しい版を配信</h3>
      <div class="f"><label for="f-apk">APKファイル <span class="req">*</span></label><input id="f-apk" type="file" name="apk" accept=".apk" required>
        @error('apk')<div class="err">{{ $message }}</div>@enderror
        <div class="hint">GitHub Actions の「minapay-terminal-…」に入っている署名付きAPK（ファイル名の末尾に版とコードが付いたもの）。</div></div>
      <x-field name="version_name" label="バージョン名（空欄＝ファイル名から）" maxlength="32" placeholder="2.0.1" />
      <x-field name="version_code" label="バージョンコード（空欄＝ファイル名から）" type="number" placeholder="215" />
      <div class="f"><label for="f-notes">変更内容</label><textarea id="f-notes" name="notes" rows="3" maxlength="2000">{{ old('notes') }}</textarea></div>
      <div><button class="btn p" type="submit">配信する</button></div>
    </form>
  @endif
</x-app>
