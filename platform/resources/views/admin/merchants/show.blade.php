@php
    use App\Models\Merchant as M;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
    $ACTIONS = ['merchant.created' => 'アカウント発行', 'merchant.updated' => '情報を変更', 'merchant.suspended' => '利用停止', 'merchant.resumed' => '利用再開', 'merchant.terminated' => '強制解約（未納）', 'merchant.invitation_resent' => '案内メールを再送', 'merchant.login_email_changed' => 'ログイン用メールアドレスを変更', 'terminal.key_issued' => 'アクティベートキーを発行', 'terminal.app_downloaded' => '端末アプリをダウンロード'];
    $FIELD = ['business_type' => '法人／個人', 'company' => '会社名', 'store_name' => '店舗名', 'industry' => '業種', 'usage' => 'ご利用方法', 'representative' => '代表者', 'email' => 'メール', 'phone' => '電話', 'postal_code' => '郵便番号', 'address' => '住所', 'website' => 'Web', 'agent_id' => '紹介代理店', 'payment_mode' => '決済モード', 'fee_payer' => '利用料負担', 'enabled_currencies' => '通貨'];
@endphp
<x-app :portal="$portal" :title="'加盟店詳細：'.$m->store_name" :crumbs="[['加盟店管理', route('admin.merchants.index')]]">
  <div class="row" style="margin-bottom:14px;align-items:center;flex-wrap:wrap">
    {!! $m->statusBadge() !!}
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
  @if ($m->status === 'suspended')<div class="alert r">利用停止中：{{ $m->suspend_reason }}（ログイン・決済・端末は使えません）@if ($m->nonpayment_suspended_at)<br><span class="hint">未納による自動停止（{{ $m->nonpayment_suspended_at->format('Y-m-d') }}）。未納の請求書がお支払期限から2か月以内になれば（入金・取消）、自動で再開します。お支払期限から3か月で強制解約になります。</span>@endif</div>@endif
  @if ($m->status === 'terminated')<div class="alert r">解約（{{ $m->terminated_at?->format('Y-m-d') }}）：{{ $m->suspend_reason }}（ログイン・決済・端末は使えません。未納の利用料は引き続き請求の対象です。「利用再開」で稼働中に戻せます）</div>@endif
  @error('reason')<div class="alert err">{{ $message }}</div>@enderror

  @php($pendingChanges = $changes->where('status', 'pending')->count())
  <div data-tabs>
  <nav class="tabs" role="tablist" aria-label="加盟店詳細">
    <a class="on" href="#t-overview" role="tab">概要</a><a href="#t-payments" role="tab">取引</a><a href="#t-terminals" role="tab">端末・ウォレット</a>
    <a href="#t-invoices" role="tab">利用料・請求<span class="cnt">{{ $feeInvoices->count() }}</span></a><a href="#t-cashback" role="tab">キャッシュバック</a>
    <a href="#t-changes" role="tab">変更申請@if ($pendingChanges)<span class="cnt">{{ $pendingChanges }}</span>@endif</a><a href="#t-logs" role="tab">操作ログ</a>
  </nav>
  <section class="pane on" id="t-overview" role="tabpanel">
  <div class="sec">
    <div class="card"><h3>基本情報</h3><dl class="kv">
      <dt>店舗名</dt><dd>{{ $m->store_name }}</dd>
      <dt>{{ M::BUSINESS_TYPES[$m->business_type] ?? '' }}</dt><dd>{{ $m->company }}</dd>
      <dt>代表者</dt><dd>{{ $m->representative }}</dd>
      <dt>連絡先メール</dt><dd>{{ $m->email }}</dd>
      <dt>電話番号</dt><dd>{{ $m->phone }}</dd>
      <dt>住所</dt><dd>@if ($m->postal_code)〒{{ $m->postal_code }} @endif{{ $m->address }}</dd>
      <dt>位置</dt><dd>@if ($m->latitude !== null){{ $m->latitude }}, {{ $m->longitude }}（{{ $m->location_source === 'manual' ? '加盟店が設定' : '住所から自動取得' }}） <a href="https://www.google.com/maps/search/?api=1&query={{ $m->latitude }},{{ $m->longitude }}" target="_blank" rel="noopener">地図</a>@else 未取得 @endif
        ・地図掲載：{{ $m->map_listed ? '掲載する' : '掲載しない' }}</dd>
      @if ($m->website)<dt>Webサイト</dt><dd>{{ $m->website }}</dd>@endif
      <dt>業種</dt><dd>{{ M::INDUSTRIES[$m->industry] ?? $m->industry }}</dd>
      <dt>ご利用方法</dt><dd>{{ M::USAGES[$m->usage] ?? $m->usage }}@if ($m->liveBlocked()) <span class="b w">初期費用の入金待ち（本番決済は停止中）</span>@endif</dd>
      <dt>オンライン月額費用</dt><dd>@if ($m->online_fees_from){{ $m->online_fees_from->format('Y年n月') }}分から{{ $m->online_fees_until ? $m->online_fees_until->format('Y年n月').'分まで' : '' }}請求@else請求しない@endif <a href="#t-invoices">設定</a></dd>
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
            @if ($canEdit)
              <tr><td colspan="4" style="border-top:0;padding-top:0">
                <details @if ($errors->any() && (int) old('user_id') === $u->id) open @endif><summary class="hint" style="cursor:pointer">ログイン用メールアドレスを変更</summary>
                  <form method="post" action="{{ route('admin.merchants.users.email', [$m, $u]) }}" data-confirm="{{ $u->name }} さんのログイン用メールアドレスを変更する" style="margin-top:8px">@csrf @method('put')
                    <input type="hidden" name="user_id" value="{{ $u->id }}">
                    <x-field name="email" label="新しいメールアドレス" type="email" :value="(int) old('user_id') === $u->id ? old('email') : ''" :required="true" maxlength="255" hint="他の加盟店ユーザーや審査中の申込で使われているアドレスは指定できません。パスワードは変わりません。" />
                    <x-field name="reason" label="変更の理由" :value="(int) old('user_id') === $u->id ? old('reason') : ''" :required="true" maxlength="255" hint="操作ログに残ります。例：本人から電話で依頼（元のアドレスが使えなくなったため）" />
                    <button class="btn p s" type="submit">変更して新旧のアドレスに通知</button>
                  </form>
                </details>
              </td></tr>
            @endif
          @endforeach
        </tbody></table></div>
      </div>
    </div>
  </div>

  @include('partials.registration-documents', ['canView' => $canEdit, 'uploadUrl' => $canEdit ? route('admin.merchants.documents.store', $m) : null])
  </section>
  <section class="pane" id="t-terminals" role="tabpanel">
  <div class="sec">
    <div class="card"><h3>受取ウォレット</h3>
      <div class="tw"><table><thead><tr><th>通貨</th><th>アドレス</th></tr></thead><tbody>
        @foreach ((array) $m->enabled_currencies as $c)
          @php($w = $wallets[$c] ?? null)
          @php($ex = $w ? \App\Models\ExchangeAddress::match($c, $w->address) : null)
          <tr><td>{!! PV::coinIcon($c) !!}{{ $c }}</td><td>@if ($w)<code style="word-break:break-all">{{ $w->address }}</code>@if ($w->destination_tag !== null)<br><span class="hint">宛先タグ {{ $w->destination_tag }}</span>@endif
            @if ($ex)<br><span class="b w">要確認</span> <span class="hint">取引所アドレス一覧に該当（{{ $ex->exchange }}）</span>@endif @else<span class="b w">未登録</span>@endif</td></tr>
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

  </section>
  <section class="pane" id="t-payments" role="tabpanel">
  <div class="row" style="margin-bottom:8px"><span class="hint">最近の10件</span><span class="sp" style="flex:1"></span><a class="btn s" href="{{ route('admin.payments.index', ['merchant' => $m->code]) }}">すべて見る</a></div>
  <div class="tw"><table><thead><tr><th>日時</th><th>決済ID</th><th class="n">請求額</th><th>受取数量</th><th>状態</th></tr></thead><tbody>
    @forelse ($payments as $p)
      <tr><td>{{ $p->created_at->format('Y-m-d H:i') }}</td><td><a href="{{ route('admin.payments.show', $p) }}"><code>{{ $p->public_id }}</code></a></td><td class="n">{{ PV::yen($p->total_jpy) }}</td>
        <td>@if ($p->currency){!! PV::coinIcon($p->currency) !!}{{ PV::amount($p->crypto_amount, $p->currency) }} {{ $p->currency }}@else—@endif</td><td>{!! PV::badge($p->status) !!}</td></tr>
    @empty<tr><td colspan="5" class="hint" style="text-align:center;padding:16px">まだ取引はありません。</td></tr>@endforelse
  </tbody></table></div>

  </section>
  <section class="pane" id="t-invoices" role="tabpanel">
  <div class="card" data-online-fees><h3>オンラインのみプランの費用</h3>
    <dl class="kv">
      <dt>本番の決済</dt><dd>@if ($m->liveBlocked())<span class="b w">停止中（オンライン初期費用の入金待ち）</span>@else<span class="b ok">利用可</span>@endif</dd>
      <dt>オンライン月額費用</dt><dd>@if ($m->online_fees_from){{ $m->online_fees_from->format('Y-m-d') }}（{{ $m->online_fees_from->format('Y年n月') }}分）から{{ $m->online_fees_until ? ' '.$m->online_fees_until->format('Y-m-d').'（'.$m->online_fees_until->format('Y年n月').'分）まで' : '' }}・毎月の利用料の請求書に含めます@else請求しない（未設定）@endif</dd>
    </dl>
    <div class="tw"><table><thead><tr><th>請求番号</th><th>発行日</th><th class="n">請求額（税込）</th><th>支払期限</th><th>入金日</th><th>状態</th></tr></thead><tbody>
      @forelse ($initialFees as $ifee)
        <tr><td><a href="{{ route('admin.initial-fees.show', $ifee) }}">{{ $ifee->number }}</a></td><td>{{ $ifee->issued_on->format('Y-m-d') }}</td><td class="n">{{ PV::yen($ifee->amount_jpy) }}</td>
          <td>{{ $ifee->due_on->format('Y-m-d') }}</td><td>{{ $ifee->paid_on?->format('Y-m-d') ?? '—' }}</td><td>{!! $ifee->badge() !!}</td></tr>
      @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:12px">オンライン初期費用の請求書はありません。</td></tr>@endforelse
    </tbody></table></div>
    @if ($canBill)
      <div class="row" style="margin-top:12px">
        @if ($m->usage === 'online' && ! $initialFees->whereIn('status', ['unpaid', 'paid'])->count())
          <form method="post" action="{{ route('admin.initial-fees.issue', $m) }}" data-confirm="オンライン初期費用の請求書を発行し、加盟店にメールで送りますか？入金を確認するまで本番の決済は止まります。">@csrf<button class="btn s" type="submit">初期費用の請求書を発行</button></form>
        @endif
        @if ($m->liveBlocked() && ! $initialFees->where('status', 'unpaid')->count())
          <form method="post" action="{{ route('admin.initial-fees.waive', $m) }}" data-confirm="オンライン初期費用を免除し、本番の決済を使えるようにする" data-reason>@csrf<button class="btn s o" type="submit">初期費用を免除して本番を開始</button></form>
        @endif
      </div>
      <form class="row" method="post" action="{{ route('admin.initial-fees.months', $m) }}" style="align-items:flex-end;flex-wrap:wrap;margin-top:12px">@csrf
        <div class="f"><label for="ofm-from">月額費用の開始月（空欄＝請求しない）</label><input id="ofm-from" type="month" name="online_fees_from" value="{{ old('online_fees_from', $m->online_fees_from?->format('Y-m')) }}">@error('online_fees_from')<div class="err">{{ $message }}</div>@enderror</div>
        <div class="f"><label for="ofm-until">最終月（空欄＝継続）</label><input id="ofm-until" type="month" name="online_fees_until" value="{{ old('online_fees_until', $m->online_fees_until?->format('Y-m')) }}">@error('online_fees_until')<div class="err">{{ $message }}</div>@enderror</div>
        <x-field name="reason" label="理由（記録に残ります）" maxlength="255" :required="true" />
        <button class="btn s" type="submit" style="margin-bottom:16px">月額費用の適用を保存</button>
      </form>
      <p class="hint" style="margin:0">設定した月から、月末の締めで「オンライン月額費用」を利用料の請求書に含めます（利用停止中の月も含む）。締めの済んだ月の請求書は変わりません。登録済みの加盟店は、運営が決めるまで空欄のままにしてください。</p>
    @endif
  </div>
  <div class="tw"><table><thead><tr><th>請求番号</th><th>対象月</th><th class="n">請求額（税込）</th><th>支払期限</th><th>入金日</th><th>状態</th></tr></thead><tbody>
    @forelse ($feeInvoices as $i)
      <tr><td><a href="{{ route('admin.fee-invoices.show', $i) }}">{{ $i->number }}</a></td><td>{{ \App\Models\MonthClose::label($i->period) }}</td><td class="n">{{ PV::yen($i->total_jpy) }}</td>
        <td>{{ $i->due_on?->format('Y-m-d') }}</td><td>{{ $i->paid_on?->format('Y-m-d') ?? '—' }}</td><td>{!! $i->badge() !!}</td></tr>
    @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:16px">利用料の請求書はまだありません。</td></tr>@endforelse
  </tbody></table></div>
  </section>
  <section class="pane" id="t-cashback" role="tabpanel">
  <div class="tw"><table><thead><tr><th>明細番号</th><th>対象月</th><th class="n">決済回数</th><th class="n">当月分</th><th class="n">繰越分</th><th class="n">支払額</th><th>状態</th></tr></thead><tbody>
    @forelse ($cashbacks as $c)
      <tr><td><a href="{{ route('admin.cashback.show', $c) }}">{{ $c->number }}</a></td><td>{{ \App\Models\MonthClose::label($c->period) }}</td><td class="n">{{ number_format($c->payment_count) }}</td>
        <td class="n">{{ PV::yen($c->amount_jpy) }}</td><td class="n">{{ PV::yen($c->carried_in_jpy) }}</td><td class="n">{{ $c->status === 'paid' || $c->status === 'unpaid' ? PV::yen($c->total_jpy) : '—' }}</td><td>{!! $c->badge() !!}</td></tr>
    @empty<tr><td colspan="7" class="hint" style="text-align:center;padding:16px">キャッシュバックの明細はまだありません。</td></tr>@endforelse
  </tbody></table></div>
  </section>
  <section class="pane" id="t-changes" role="tabpanel">
  <div class="tw"><table><thead><tr><th>申請日</th><th>項目</th><th>状態</th><th>処理日</th></tr></thead><tbody>
    @forelse ($changes as $ch)
      <tr><td><a href="{{ route('admin.reviews.changes.show', $ch) }}">{{ $ch->created_at->format('Y-m-d H:i') }}</a></td><td>{{ $ch->summary() }}</td><td>{!! $ch->badge() !!}</td><td>{{ $ch->decided_at?->format('Y-m-d') ?? '—' }}</td></tr>
    @empty<tr><td colspan="4" class="hint" style="text-align:center;padding:16px">変更申請はありません。</td></tr>@endforelse
  </tbody></table></div>
  <p class="hint">変更後の値は申請の詳細で確認できます（振込口座は伏せ字で表示します）。</p>
  </section>
  <section class="pane" id="t-logs" role="tabpanel">
  <div class="tw"><table><thead><tr><th>日時</th><th>操作者</th><th>内容</th></tr></thead><tbody>
    @forelse ($logs as $l)
      <tr><td>{{ $l->created_at->format('Y-m-d H:i') }}</td>
        <td>{{ match ($l->actor_type) { 'admin' => '運営：'.($admins[$l->actor_id] ?? ''), 'merchant' => '加盟店', default => 'システム' } }}</td>
        <td>{{ $ACTIONS[$l->action] ?? $l->action }}@if ($l->action === 'merchant.updated' && is_array($l->after))（{{ implode('・', array_map(fn ($k) => $FIELD[$k] ?? $k, array_keys($l->after))) }}）@endif @if ($l->reason)<span class="hint">理由：{{ $l->reason }}</span>@endif</td></tr>
    @empty<tr><td colspan="3" class="hint" style="text-align:center">記録はありません。</td></tr>@endforelse
  </tbody></table></div>
  </section>
  </div>
</x-app>
