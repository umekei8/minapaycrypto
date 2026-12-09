@php
    use App\Models\Merchant as M;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
    $ACTIONS = ['merchant.created' => 'アカウント発行', 'merchant.updated' => '情報を変更', 'merchant.suspended' => '利用停止', 'merchant.resumed' => '利用再開', 'merchant.invitation_resent' => '案内メールを再送', 'terminal.key_issued' => 'アクティベートキーを発行'];
    $FIELD = ['business_type' => '法人／個人', 'company' => '会社名', 'store_name' => '店舗名', 'industry' => '業種', 'usage' => 'ご利用方法', 'representative' => '代表者', 'email' => 'メール', 'phone' => '電話', 'postal_code' => '郵便番号', 'address' => '住所', 'website' => 'Web', 'agent_id' => '紹介代理店', 'payment_mode' => '決済モード', 'fee_payer' => '利用料負担', 'enabled_currencies' => '通貨'];
@endphp
<x-app :portal="$portal" :title="'加盟店詳細：'.$m->store_name" :crumbs="[['加盟店管理', route('admin.merchants.index')]]">
  <div class="row" style="margin-bottom:14px;align-items:center;flex-wrap:wrap">
    @if ($m->status === 'active')<span class="b ok">稼働中</span>@else<span class="b r">停止中</span>@endif
    <span class="hint">{{ $m->code }} ／ 紹介代理店 {{ $m->agent?->code ?? 'なし' }} ／ 登録 {{ $m->created_at->format('Y-m-d') }}</span>
    <span class="sp" style="flex:1"></span>
    @if ($canEdit)<a class="btn" href="{{ route('admin.merchants.edit', $m) }}">編集</a>
      <form method="post" action="{{ route('admin.merchants.view-as', $m) }}" target="_blank" data-native title="加盟店のオーナーとして閲覧専用で表示します（{{ \App\Http\Controllers\Auth\AdminViewController::MINUTES }}分・操作ログに記録）">@csrf<button class="btn" type="submit">加盟店画面を確認</button></form>@endif
    @if ($canSuspend)
      @if ($m->status === 'active')
        <form method="post" action="{{ route('admin.merchants.suspend', $m) }}" data-confirm="{{ $m->store_name }} の利用を停止する" data-danger data-reason>@csrf<button class="btn o" type="submit">利用停止</button></form>
      @else
        <form method="post" action="{{ route('admin.merchants.resume', $m) }}" data-confirm="{{ $m->store_name }} の利用を再開する" data-reason>@csrf<button class="btn" type="submit">利用再開</button></form>
      @endif
    @endif
  </div>
  @error('view')<div class="alert r">{{ $message }}</div>@enderror
  @if ($m->status === 'suspended')<div class="alert r">利用停止中：{{ $m->suspend_reason }}（ログイン・決済・端末は使えません）</div>@endif
  @error('reason')<div class="alert err">{{ $message }}</div>@enderror

  <div class="sec">
    <div class="card"><h3>基本情報</h3><dl class="kv">
      <dt>店舗名</dt><dd>{{ $m->store_name }}</dd>
      <dt>{{ M::BUSINESS_TYPES[$m->business_type] ?? '' }}</dt><dd>{{ $m->company }}</dd>
      <dt>代表者</dt><dd>{{ $m->representative }}</dd>
      <dt>連絡先メール</dt><dd>{{ $m->email }}</dd>
      <dt>電話番号</dt><dd>{{ $m->phone }}</dd>
      <dt>住所</dt><dd>@if ($m->postal_code)〒{{ $m->postal_code }} @endif{{ $m->address }}</dd>
      @if ($m->website)<dt>Webサイト</dt><dd>{{ $m->website }}</dd>@endif
      <dt>業種</dt><dd>{{ M::INDUSTRIES[$m->industry] ?? $m->industry }}</dd>
      <dt>ご利用方法</dt><dd>{{ M::USAGES[$m->usage] ?? $m->usage }}</dd>
      <dt>決済モード</dt><dd>{{ M::PAYMENT_MODES[$m->payment_mode] ?? $m->payment_mode }}</dd>
      <dt>利用料の負担</dt><dd>{{ M::FEE_PAYERS[$m->fee_payer] ?? $m->fee_payer }}</dd>
      <dt>利用する通貨</dt><dd>{{ implode('・', (array) $m->enabled_currencies) }}</dd>
      <dt>キャッシュバック振込先</dt><dd>{{ \App\Support\BankAccount::text($m->bank_account) ?? "未登録" }}</dd>
    </dl></div>
    <div>
      <div class="card"><h3>今月の受取（完了分）</h3>
        @forelse ($month as $cur => $ps)
          <p style="margin:4px 0">{!! PV::coinIcon($cur) !!}{{ PV::amount($ps->reduce(fn ($s, $p) => \Brick\Math\BigDecimal::of($s)->plus($p->received_amount), '0'), $cur) }} {{ $cur }} <span class="hint">（{{ $ps->count() }}件・{{ PV::yen($ps->sum('total_jpy')) }}）</span></p>
        @empty<p class="hint" style="margin:0">今月の完了した決済はありません。</p>@endforelse
      </div>
      <div class="card" style="margin-top:16px"><h3>ログインユーザー</h3>
        <div class="tw"><table><thead><tr><th>名前・メール</th><th>権限</th><th>最終ログイン</th><th></th></tr></thead><tbody>
          @foreach ($users as $u)
            <tr><td>{{ $u->name }}<br><span class="hint">{{ $u->email }}</span></td><td>{{ $u->role === 'owner' ? 'オーナー' : 'スタッフ' }}</td><td>{{ $u->last_login_at?->format('Y-m-d H:i') ?? '未ログイン' }}</td>
              <td class="act">@if ($canEdit && ! $u->last_login_at)<form method="post" action="{{ route('admin.merchants.invitation', [$m, $u]) }}" data-confirm="{{ $u->email }} に案内メールを再送する">@csrf<button class="btn s" type="submit">案内を再送</button></form>@endif</td></tr>
          @endforeach
        </tbody></table></div>
      </div>
    </div>
  </div>

  <div class="sec">
    @include('partials.registration-documents', ['canView' => $canEdit, 'uploadUrl' => $canEdit ? route('admin.merchants.documents.store', $m) : null])
    <div class="card"><h3>受取ウォレット</h3>
      <div class="tw"><table><thead><tr><th>通貨</th><th>アドレス</th></tr></thead><tbody>
        @foreach ((array) $m->enabled_currencies as $c)
          @php($w = $wallets[$c] ?? null)
          <tr><td>{!! PV::coinIcon($c) !!}{{ $c }}</td><td>@if ($w)<code style="word-break:break-all">{{ $w->address }}</code>@if ($w->destination_tag !== null)<br><span class="hint">宛先タグ {{ $w->destination_tag }}</span>@endif @else<span class="b w">未登録</span>@endif</td></tr>
        @endforeach
      </tbody></table></div>
      <p class="hint" style="margin-bottom:0">受取アドレスは加盟店が自分で登録します（運営は変更できません）。</p>
    </div>
    <div class="card"><h3>端末</h3>
      <div class="tw"><table><thead><tr><th>端末番号</th><th>設置場所</th><th>最終通信</th><th>状態</th></tr></thead><tbody>
        @forelse ($terminals as $t)
          <tr><td><a href="{{ route('admin.terminals.show', $t) }}">{{ $t->device_no }}</a></td><td>{{ $t->location ?: '—' }}</td><td>{{ $t->last_heartbeat_at?->diffForHumans() ?? '—' }}</td><td>{!! $t->statusBadge() !!}</td></tr>
        @empty<tr><td colspan="4" class="hint" style="text-align:center">端末はまだありません。</td></tr>@endforelse
      </tbody></table></div>
      @foreach ($shipments as $sh)
        <p class="hint" style="margin:8px 0 0">出荷指示 <a href="{{ route('admin.shipping.show', $sh) }}">{{ $sh->number }}</a>：{{ $sh->quantity }}台・期限 {{ $sh->due_on->format('Y-m-d') }} {!! $sh->badge() !!}</p>
      @endforeach
      @if (auth('admin')->user()->hasRole('super', 'admin'))<div class="row" style="margin-top:10px"><a class="btn s" href="{{ route('admin.shipping.create', ['merchant' => $m->code]) }}">＋ 出荷指示を作成</a></div>@endif
    </div>
  </div>

  <h2>最近の取引 <a class="btn s" href="{{ route('admin.payments.index', ['merchant' => $m->code]) }}" style="margin-left:8px">すべて見る</a></h2>
  <div class="tw"><table><thead><tr><th>日時</th><th>決済ID</th><th class="n">請求額</th><th>受取数量</th><th>状態</th></tr></thead><tbody>
    @forelse ($payments as $p)
      <tr><td>{{ $p->created_at->format('Y-m-d H:i') }}</td><td><a href="{{ route('admin.payments.show', $p) }}"><code>{{ $p->public_id }}</code></a></td><td class="n">{{ PV::yen($p->total_jpy) }}</td>
        <td>@if ($p->currency){!! PV::coinIcon($p->currency) !!}{{ PV::amount($p->crypto_amount, $p->currency) }} {{ $p->currency }}@else—@endif</td><td>{!! PV::badge($p->status) !!}</td></tr>
    @empty<tr><td colspan="5" class="hint" style="text-align:center;padding:16px">まだ取引はありません。</td></tr>@endforelse
  </tbody></table></div>

  <h2>操作ログ</h2>
  <div class="tw"><table><thead><tr><th>日時</th><th>操作者</th><th>内容</th></tr></thead><tbody>
    @forelse ($logs as $l)
      <tr><td>{{ $l->created_at->format('Y-m-d H:i') }}</td>
        <td>{{ match ($l->actor_type) { 'admin' => '運営：'.($admins[$l->actor_id] ?? ''), 'merchant' => '加盟店', default => 'システム' } }}</td>
        <td>{{ $ACTIONS[$l->action] ?? $l->action }}@if ($l->action === 'merchant.updated' && is_array($l->after))（{{ implode('・', array_map(fn ($k) => $FIELD[$k] ?? $k, array_keys($l->after))) }}）@endif @if ($l->reason)<span class="hint">理由：{{ $l->reason }}</span>@endif</td></tr>
    @empty<tr><td colspan="3" class="hint" style="text-align:center">記録はありません。</td></tr>@endforelse
  </tbody></table></div>
</x-app>
