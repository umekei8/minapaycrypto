<x-guest :portal="$portal" title="お申込み">
  @if (session('resubmitted'))
    <div class="alert ok" role="status">書類を受け付けました。確認のうえ、審査を進めます。</div>
  @else
    <div class="alert ok" role="status">お申込みを受け付けました。確認のメールをお送りしました。</div>
    <p>内容と書類を確認し、審査のうえ結果をメールでお知らせします。審査を通過すると、ログイン用のパスワード設定のご案内が届きます。@if ($portal === \App\Support\Portal::Agent)代理店のお申込みは、加盟店審査の通過後に加盟店管理画面のご案内が届き、代理店の機能もそこからご利用いただけます。@endif</p>
  @endif
  @if ($id)<p class="hint">申込ID：<b>{{ $id }}</b>（お問い合わせの際にお伝えください）</p>@endif
</x-guest>
