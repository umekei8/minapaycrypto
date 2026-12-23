@php
    $methodLabel = ['password' => 'パスワードのみ（2段階認証オフ）', 'email' => 'メール', 'totp' => '認証アプリ', 'backup' => 'バックアップコード', 'trusted' => '省略（信頼済みブラウザ）'];
    $resultLabel = ['success' => ['完了', 'ok'], 'failed' => ['失敗', 'r'], 'locked' => ['ロック', 'r']];
@endphp
<x-app :portal="$portal" title="セキュリティ（ログイン・2段階認証）">

  @if ($off)
    <div class="card">
      <h3>2段階認証：オフ</h3>
      <div class="alert w">いまはパスワードだけでログインします。パスワードが漏れると、そのままログインされます。</div>
      <form class="form" method="post" action="{{ $portal->route('security.on') }}" style="max-width:420px">@csrf
        <x-field name="current_password" label="現在のパスワード" type="password" :required="true" autocomplete="current-password" />
        <button class="btn p" type="submit">2段階認証をオンにする（メールのコード）</button>
      </form>
    </div>
  @else
  <div class="card">
    <h3>2段階認証の方法</h3>
    <div class="opts">
      <div @class(['opt', 'on' => ! $usesTotp])><b>メール（標準）</b><span class="hint">ログインのたびに {{ $user->maskedEmail() }} へ確認コードを送ります。</span></div>
      <div @class(['opt', 'on' => $usesTotp])><b>認証アプリ</b><span class="hint">Google Authenticator・Microsoft Authenticator など。メールより安全で、メールが届かない時も使えます。</span></div>
    </div>
    <p class="hint" style="margin-bottom:0">現在の方法：<b>{{ $usesTotp ? '認証アプリ' : 'メール' }}</b>
      @if ($portal->trustedBrowserDays() > 0) ／ ログイン時に「このブラウザでは{{ $portal->trustedBrowserDays() }}日間コードを省略する」を選べます。設定を変更すると、省略中のブラウザもすべて解除されます。@else ／ Admin はログインのたびにコードを入力します。@endif
    </p>
  </div>

  @if (! $usesTotp)
    <div class="card" id="totp">
      <h3>認証アプリを設定する</h3>
      @if (! $pendingSecret)
        <form class="form" method="post" action="{{ $portal->route('security.totp.start') }}" style="max-width:420px">
          @csrf
          <p class="hint" style="margin:0">スマホに認証アプリを入れてから始めてください。本人確認のため、現在のパスワードを入力します。</p>
          <x-field name="current_password" label="現在のパスワード" type="password" :required="true" autocomplete="current-password" />
          <button class="btn p" type="submit">設定を始める</button>
        </form>
      @else
        <div class="steps"><div class="done">1. アプリを入れる</div><div class="cur">2. QRを読み取る</div><div>3. コードで確認</div><div>4. バックアップコード保存</div></div>
        <div class="sec" style="margin-top:12px">
          <div style="text-align:center">
            <div class="qrbox" style="width:180px;height:180px;margin:auto">{!! $qr !!}</div>
            <p class="hint">読み取れない場合のキー<br><code>{{ trim(chunk_split($pendingSecret, 4, ' ')) }}</code></p>
          </div>
          <form class="form" method="post" action="{{ $portal->route('security.totp.confirm') }}">
            @csrf
            <x-field name="code" label="アプリに表示された6桁のコード" :required="true" class="code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" />
            <button class="btn p" type="submit">確認して有効にする</button>
            <p class="hint">有効にすると、次回から認証アプリのコードでログインします。アプリが使えない時は、ログイン画面からメールでコードを受け取れます。</p>
          </form>
        </div>
      @endif
    </div>
  @else
    <div class="card" id="backup">
      <h3>バックアップコード</h3>
      @if ($newBackupCodes)
        <div class="alert err" role="alert">このコードは今だけ表示されます。印刷するか、安全な場所に保存してください。各コードは1回だけ使えます。</div>
        <div class="backup">@foreach ($newBackupCodes as $c)<code>{{ $c }}</code>@endforeach</div>
      @else
        <p class="hint" style="margin-top:0">スマホを紛失した時に1回ずつ使えるコードです。残り <b>{{ $backupLeft }}</b> 個。</p>
      @endif
      <form class="form" method="post" action="{{ $portal->route('security.backup') }}" style="max-width:420px;margin-top:16px">
        @csrf
        <x-field name="current_password" label="現在のパスワード" type="password" :required="true" autocomplete="current-password" />
        <x-field name="code" label="認証アプリのコード" :required="true" inputmode="numeric" maxlength="8" />
        <button class="btn" type="submit">バックアップコードを再発行する（以前のコードは無効）</button>
      </form>
    </div>
    <div class="card">
      <h3>認証アプリを解除してメールに戻す</h3>
      <form class="form" method="post" action="{{ $portal->route('security.totp.disable') }}" style="max-width:420px">
        @csrf @method('DELETE')
        <x-field name="current_password" label="現在のパスワード" type="password" :required="true" autocomplete="current-password" />
        <x-field name="code" label="認証アプリのコード" :required="true" inputmode="numeric" maxlength="8" />
        <button class="btn" type="submit">メールに戻す</button>
        <p class="hint">スマホを紛失してコードもバックアップコードも無い場合は、運営にご連絡ください。本人確認のうえメールに戻します。</p>
      </form>
    </div>
  @endif
  @if ($portal->allowsTwoFactorOff())
    <div class="card">
      <h3>2段階認証をオフにする</h3>
      <form class="form" method="post" action="{{ $portal->route('security.off') }}" style="max-width:420px" data-confirm="2段階認証をオフにして、パスワードだけでログインする" data-danger>@csrf
        <x-field name="current_password" label="現在のパスワード" type="password" :required="true" autocomplete="current-password" />
        @if ($usesTotp)<x-field name="code" label="認証アプリのコード" :required="true" inputmode="numeric" maxlength="8" />@endif
        <button class="btn o" type="submit">オフにする</button>
        <p class="hint">オフにすると、確認コードなしでログインできます。安全のため、オンのままにすることをおすすめします。</p>
      </form>
    </div>
  @endif
  @endif

  <div class="card">
    <h3>ログイン履歴（直近20件）</h3>
    <div class="tw"><table>
      <thead><tr><th>日時</th><th>方法</th><th>IPアドレス</th><th>ブラウザ</th><th>結果</th></tr></thead>
      <tbody>
      @forelse ($history as $h)
        <tr><td>{{ $h->created_at->format('Y-m-d H:i') }}</td><td>{{ $methodLabel[$h->method] ?? '—' }}</td><td>{{ $h->ip }}</td>
          <td class="hint">{{ \Illuminate\Support\Str::limit($h->user_agent, 60) }}</td>
          <td><span class="b {{ $resultLabel[$h->result][1] ?? '' }}">{{ $resultLabel[$h->result][0] ?? $h->result }}</span></td></tr>
      @empty
        <tr><td colspan="5" class="hint">履歴はまだありません。</td></tr>
      @endforelse
      </tbody>
    </table></div>
  </div>

  <div class="card">
    <h3>パスワード</h3>
    <form class="form" method="post" action="{{ $portal->route('security.password') }}" style="max-width:420px">
      @csrf @method('PUT')
      <x-field name="current_password" label="現在のパスワード" type="password" :required="true" autocomplete="current-password" />
      <x-field name="password" label="新しいパスワード" type="password" :required="true" hint="12文字以上、英字と数字を含む" autocomplete="new-password" />
      <x-field name="password_confirmation" label="新しいパスワード（確認）" type="password" :required="true" autocomplete="new-password" />
      <button class="btn" type="submit">変更する</button>
    </form>
  </div>
</x-app>
