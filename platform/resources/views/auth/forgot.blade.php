<x-guest :portal="$portal" title="パスワードの再設定">
  <form class="form" method="post" action="{{ $portal->route('password.email') }}">
    @csrf
    <p style="margin:0">ご登録のメールアドレスを入力してください。パスワード再設定用のリンクを送ります（有効期限60分）。</p>
    <x-field name="email" label="メールアドレス" type="email" :required="true" autocomplete="email" autofocus />
    <button class="btn p w" type="submit">再設定メールを送る</button>
    <a class="hint" href="{{ $portal->route('login') }}" style="text-align:center">ログイン画面に戻る</a>
  </form>
</x-guest>
