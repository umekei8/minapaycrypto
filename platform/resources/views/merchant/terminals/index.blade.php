@php $portal = \App\Support\Portal::Merchant; $ago = fn ($t) => $t ? $t->diffForHumans() : '—'; @endphp
<x-app :portal="$portal" title="端末管理">
  @if ($key)
    <div class="card" style="border-color:var(--red);margin-bottom:16px">
      <h3>アクティベートキーを発行しました</h3>
      <div style="display:flex;gap:20px;align-items:center;flex-wrap:wrap">
        <div class="qrkey" style="width:180px">{!! $qr !!}</div>
        <div>
          <p class="hint" style="margin:0">アクティベートキー</p>
          <p style="margin:4px 0"><code style="font-size:26px;font-weight:700;letter-spacing:.08em">{{ $key }}</code></p>
          <p class="hint">有効期限：発行から{{ \App\Models\TerminalActivationKey::VALID_HOURS }}時間（1回のみ使用可）。<br>このキーはこの画面でしか表示されません。閉じる前に端末に入力するか、控えてください。</p>
        </div>
      </div>
    </div>
  @endif
  @if (! $hasWallet)
    <div class="alert w" style="margin-bottom:10px" data-no-wallet>お支払いを受け取るウォレットがまだ登録されていません。端末で決済を受け付けるには、先にウォレットを登録してください（登録後にアクティベートキーを発行できます）。
      <a class="btn s p" href="{{ route('merchant.wallets.index') }}">ウォレットを登録する</a></div>
  @endif
  @if ($canEdit)
    <form class="row" method="post" action="{{ route('merchant.terminals.key') }}" style="margin-bottom:10px">@csrf<span class="sp" style="flex:1"></span><button class="btn p" type="submit" @disabled(! $hasWallet)>＋ アクティベートキーを発行</button></form>
  @else
    <div class="alert i">アクティベートキーの発行と端末の停止は、オーナー権限のユーザーだけが行えます。</div>
  @endif
  @if ($release)
    <div class="card" style="margin-bottom:16px">
      <div class="row" style="align-items:center;gap:16px;flex-wrap:wrap">
        <div style="flex:1;min-width:260px">
          <h3 style="margin:0 0 4px">端末アプリ</h3>
          <p style="margin:0">配信中の版：<b>{{ $release->version_name }}（{{ $release->version_code }}）</b>　{{ number_format($release->size / 1048576, 1) }} MB　{{ $release->created_at->setTimezone('Asia/Tokyo')->format('Y-m-d') }}</p>
          <p class="hint" style="margin:4px 0 0">SHA-256：<code style="word-break:break-all">{{ $release->sha256 }}</code></p>
        </div>
        <a class="btn p" href="{{ route('merchant.terminals.app') }}">APK をダウンロード</a>
      </div>
      <p class="hint" style="margin:12px 0 0">端末はふだん自動で更新されます。「署名が違うため更新できない」と表示される端末は、次の手順で入れ直してください：①端末で今のアプリをアンインストール　②この APK をインストール　③上の「アクティベートキーを発行」で新しいキーを発行し、端末でアクティベート。以後は自動で更新されます。</p>
    </div>
  @endif
  <div class="tw"><table>
    <thead><tr><th>端末番号</th><th>設置場所</th><th>アクティベート日</th><th>最終通信</th><th>アプリ版</th><th>状態</th><th class="n">操作</th></tr></thead>
    <tbody>
    @forelse ($terminals as $t)
      <tr><td><a href="{{ route('merchant.terminals.show', $t) }}">{{ $t->device_no }}</a></td><td>{{ $t->location ?: '（未設定）' }}</td>
        <td>{{ $t->activated_at?->format('Y-m-d') ?? '—' }}</td><td>{{ $ago($t->last_heartbeat_at) }}</td><td>{{ $t->app_version ?? '—' }}</td>
        <td>{!! $t->statusBadge() !!}</td><td class="act"><a class="btn s" href="{{ route('merchant.terminals.show', $t) }}">詳細</a></td></tr>
    @empty
      <tr><td colspan="7" class="hint" style="text-align:center;padding:20px">まだ端末はありません。端末が届いたら、アクティベートキーを発行して端末で入力してください。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($failures->isNotEmpty())
    <h2>アクティベートできなかった記録（直近7日）</h2>
    <div class="tw"><table><thead><tr><th>日時</th><th>理由</th><th>端末のシリアル</th></tr></thead><tbody>
      @foreach ($failures as $f)
        <tr><td>{{ $f->created_at->format('Y-m-d H:i') }}</td><td>{{ \App\Models\TerminalActivationKey::FAILURES[$f->after['why'] ?? ''] ?? '—' }}</td><td><code>{{ $f->after['serial'] ?? '' }}</code></td></tr>
      @endforeach
    </tbody></table></div>
    <p class="hint">キーは1回だけ使えます。アプリを入れ直した端末や、使用済み・期限切れのときは、新しいキーを発行してください。</p>
  @endif
  @if ($keys->isNotEmpty())
    <h2>発行したキー（最新10件）</h2>
    <div class="tw"><table><thead><tr><th>発行日時</th><th>有効期限</th><th>状態</th></tr></thead><tbody>
      @foreach ($keys as $k)
        <tr><td>{{ $k->created_at->format('Y-m-d H:i') }}</td><td>{{ $k->expires_at->format('Y-m-d H:i') }}</td>
          <td>@if ($k->used_at)<span class="b ok">使用済</span> {{ \App\Models\Terminal::whereKey($k->used_terminal_id)->value('device_no') }}@elseif ($k->expires_at->isPast())<span class="b">期限切れ</span>@else<span class="b i">未使用</span>@endif</td></tr>
      @endforeach
    </tbody></table></div>
  @endif
  <div class="card" style="margin-top:16px"><h3>端末を使い始めるまで</h3>
    <ol style="margin:0;padding-left:18px;line-height:2">
      <li>この画面で「アクティベートキーを発行」を押す</li>
      <li>端末アプリで、加盟店コード（またはメールアドレス）とパスワードを入力</li>
      <li>キーを入力する（またはQRを読み取る）</li>
      <li>端末がサーバーから店舗名・受取ウォレット・決済モードを取得して利用開始</li>
    </ol>
    <p class="hint" style="margin-bottom:0">受取ウォレットは端末では変更できません。「ウォレット管理」で登録・変更すると、端末には次回の設定取得で反映されます。</p>
  </div>
</x-app>
