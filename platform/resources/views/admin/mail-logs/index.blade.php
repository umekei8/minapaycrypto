@php $portal = \App\Support\Portal::Admin; @endphp
<x-app :portal="$portal" title="メール送信履歴" :crumbs="[['システム管理', route('admin.system')]]">
  @if ($mailer !== 'smtp')
    <div class="alert r">このサーバーはメールを送らない設定です（MAIL_MAILER={{ $mailer }}）。GitHub の Secrets に MAIL_USERNAME と MAIL_PASSWORD を登録してデプロイすると送信できます。</div>
  @endif
  <div class="alert i">「送信済」は、このサーバーのメールサーバー（{{ $from ?: '未設定' }}）が受け付けたという意味です。その先で迷惑メールに振り分けられることがあります。
    届かないときは、まずお客様に迷惑メールのフォルダを確認してもらってください。履歴は{{ \App\Models\MailLog::KEEP_DAYS }}日間残ります。</div>
  <div class="sec">
    <form class="card form" method="post" action="{{ route('admin.mail-logs.test') }}">@csrf<h3>テスト送信</h3>
      <x-field name="to" label="送信先メールアドレス" type="email" required maxlength="254" />
      <button class="btn p" type="submit">テストメールを送る</button></form>
    <form class="card form" method="get"><h3>絞り込み</h3>
      <x-field name="q" label="宛先・件名" :value="$q" />
      <x-select name="status" label="状態" :options="['' => 'すべて'] + array_map(fn ($s) => $s[0], \App\Models\MailLog::STATUS)" :value="$status ?? ''" />
      <button class="btn" type="submit">表示</button></form>
  </div>
  <div class="tw"><table><thead><tr><th>日時</th><th>種類</th><th>宛先</th><th>件名</th><th>状態</th><th>メールサーバーの応答</th></tr></thead><tbody>
    @forelse ($logs as $l)
      <tr><td>{{ $l->created_at->format('m-d H:i:s') }}</td><td>{{ $l->kind() }}</td><td>{{ $l->to }}</td><td>{{ $l->subject }}</td><td>{!! $l->statusBadge() !!}</td>
        <td class="hint" style="max-width:320px;word-break:break-all">{{ $l->error ?? $l->message_id ?? '' }}</td></tr>
    @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:16px">まだ送信したメールはありません。</td></tr>@endforelse
  </tbody></table></div>
  {{ $logs->links() }}
</x-app>
