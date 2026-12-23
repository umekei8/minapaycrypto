<x-guest :portal="$portal" :title="$invite ? 'パスワードの設定' : '新しいパスワード'">
  <form class="form" method="post" action="{{ $portal->route('password.update') }}" data-remember-login>
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    @if ($invite)<input type="hidden" name="invite" value="1">@endif
    <x-field name="email" label="メールアドレス" type="email" :required="true" :value="$email" autocomplete="email" />
    <x-field name="password" label="新しいパスワード" type="password" :required="true" hint="12文字以上、英字と数字を含む" autocomplete="new-password" />
    <x-field name="password_confirmation" label="新しいパスワード（確認）" type="password" :required="true" autocomplete="new-password" />
    <button class="btn p w" type="submit">{{ $invite ? 'パスワードを設定する' : 'パスワードを再設定する' }}</button>
  </form>
  <script>
    // The login form that follows is filled with this address (this tab only, for a few minutes).
    document.querySelector('[data-remember-login]').addEventListener('submit', e => {
      try { sessionStorage.setItem('mp:login-id', JSON.stringify({id: e.target.querySelector('[name=email]').value.trim(), at: Date.now()})); } catch (err) { /* storage unavailable */ }
    });
  </script>
</x-guest>
