<x-guest :portal="$portal" title="ログイン">
  <form class="form" method="post" action="{{ $portal->route('login.attempt') }}">
    @csrf
    <x-field name="login" :label="$portal->loginLabel()" :required="true" autocomplete="username" autofocus />
    <x-field name="password" label="パスワード" type="password" :required="true" autocomplete="current-password" />
    <button class="btn p w" type="submit">ログイン</button>
    <a class="hint" href="{{ $portal->route('password.request') }}" style="text-align:center">パスワードを忘れた方</a>
  </form>
</x-guest>
