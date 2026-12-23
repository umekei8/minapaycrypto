<x-guest :portal="$portal" title="2段階認証">
  <form class="form" method="post" action="{{ $portal->route('two-factor.verify') }}">
    @csrf
    @if ($via === 'totp')
      <p style="margin:0">認証アプリ（Google Authenticator など）に表示されている6桁のコードを入力してください。</p>
    @else
      <p style="margin:0">登録メールアドレス <b>{{ $user->maskedEmail() }}</b> に6桁の確認コードを送りました（有効期限10分）。</p>
    @endif
    @if ($locked)<div class="alert err" role="alert">確認コードを続けて間違えたため、あと{{ $locked }}分間ロックしています。</div>@endif
    @php($backup = $user->usesTotp())
    <x-field name="code" :label="$backup ? '確認コード（6桁）または バックアップコード' : '確認コード（6桁）'" :required="true" class="code" inputmode="numeric" autocomplete="one-time-code" maxlength="11" autofocus />
    @if ($backup)
      {{-- Backup codes (abcde-12345) contain letters: switch the phone keyboard from numbers to text. --}}
      <label class="chk"><input type="checkbox" data-backup-code> バックアップコードを使う（英字を含むコード）</label>
      <script>
        document.querySelector('[data-backup-code]').addEventListener('change', e => {
          const f = document.getElementById('f-code');
          f.setAttribute('inputmode', e.target.checked ? 'text' : 'numeric');
          f.setAttribute('autocomplete', e.target.checked ? 'off' : 'one-time-code');
          f.placeholder = e.target.checked ? 'abcde-12345' : '';
          f.blur(); f.focus();
        });
      </script>
    @endif
    @if ($trustDays > 0)
      <label class="chk"><input type="checkbox" name="trust_browser" value="1"> このブラウザでは{{ $trustDays }}日間コードを省略する</label>
    @endif
    <button class="btn p w" type="submit">確認してログイン</button>
  </form>
  <form method="post" action="{{ $portal->route('two-factor.resend') }}" style="margin-top:12px">
    @csrf
    @if ($via === 'totp')
      <button class="btn w" type="submit">認証アプリが使えない場合：メールでコードを受け取る</button>
    @else
      <button class="btn w" type="submit" @disabled($resendWait > 0)>コードを再送{{ $resendWait > 0 ? '（'.$resendWait.'秒後に可能）' : '' }}</button>
    @endif
  </form>
  <p class="hint" style="text-align:center">@if ($user->usesTotp())スマホを紛失した場合は、「バックアップコードを使う」にチェックを入れ、保存したバックアップコード（例：abcde-12345）を上の欄に入力できます。<br>@endif<a href="{{ $portal->route('login') }}">ログイン画面に戻る</a></p>
</x-guest>
