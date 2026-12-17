@php
    use App\Models\Agent as A;
    use App\Models\Merchant as M;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 2), '0'), '.').'%';
    $ACTIONS = ['agent.created' => 'アカウント発行', 'agent.updated' => '情報を変更', 'agent.suspended' => '利用停止', 'agent.resumed' => '利用再開', 'agent.invitation_resent' => '案内メールを再送'];
@endphp
<x-app :portal="$portal" :title="'代理店詳細：'.$a->company" :crumbs="[['代理店管理', route('admin.agents.index')]]">
  <div class="row" style="margin-bottom:14px;align-items:center;flex-wrap:wrap">
    {!! $a->badge() !!}<span class="hint">{{ $a->code }} ／ {{ $a->rank->code }} {{ $a->rank->name }} ／ 紹介元 {{ $a->referrer?->code ?? 'なし' }} ／ 登録 {{ $a->created_at->format('Y-m-d') }}</span>
    <span class="sp" style="flex:1"></span>
    @if ($canEdit)
      <a class="btn" href="{{ route('admin.agents.edit', $a) }}">編集・ランク変更</a>
      @if ($a->status === 'active')
        <form method="post" action="{{ route('admin.agents.suspend', $a) }}" data-confirm="{{ $a->company }} の利用を停止する" data-danger data-reason>@csrf<button class="btn o" type="submit">利用停止</button></form>
      @elseif ($a->status === 'awaiting_fee')
        <form method="post" action="{{ route('admin.agents.resume', $a) }}" data-confirm="{{ $a->company }} を加盟金の入金前に利用開始する（{{ $a->merchant_id ? '利用開始のお知らせメール' : 'パスワード設定の案内メール' }}を送ります）" data-reason>@csrf<button class="btn" type="submit">入金前に利用開始</button></form>
      @else
        <form method="post" action="{{ route('admin.agents.resume', $a) }}" data-confirm="{{ $a->company }} の利用を再開する" data-reason>@csrf<button class="btn" type="submit">利用再開</button></form>
      @endif
    @endif
  </div>
  @if ($a->status === 'awaiting_fee')<div class="alert w">加盟金の入金待ちです。入金を確認（加盟金の請求書 →「入金済みにする」）すると利用可能になり、オーナーに{{ $a->merchant_id ? '利用開始のお知らせメール' : 'パスワード設定の案内メール' }}を送ります。それまで代理店管理画面にはログインできず、月額費用もかかりません。</div>@endif
  @if ($a->status === 'suspended')<div class="alert r">利用停止中：{{ $a->suspend_reason }}（代理店管理画面にログインできません）</div>@endif
  @error('reason')<div class="alert err">{{ $message }}</div>@enderror

  @php($pendingChanges = $changes->where('status', 'pending')->count())
  @php($openShipments = $shipments->where('status', 'requested')->count())
  <div data-tabs>
  <nav class="tabs" role="tablist" aria-label="代理店詳細">
    <a class="on" href="#t-overview" role="tab">概要</a><a href="#t-merchants" role="tab">紹介加盟店<span class="cnt">{{ $merchants->count() }}</span></a>
    <a href="#t-orders" role="tab">注文・加盟金</a><a href="#t-shipments" role="tab">出荷指示@if ($openShipments)<span class="cnt">{{ $openShipments }}</span>@endif</a>
    <a href="#t-settlements" role="tab">報酬・精算</a><a href="#t-changes" role="tab">変更申請@if ($pendingChanges)<span class="cnt">{{ $pendingChanges }}</span>@endif</a><a href="#t-logs" role="tab">履歴</a>
  </nav>
  <section class="pane on" id="t-overview" role="tabpanel">
  <div class="sec">
    <div class="card"><h3>基本情報</h3><dl class="kv">
      <dt>{{ A::BUSINESS_TYPES[$a->business_type] ?? '' }}</dt><dd>{{ $a->company }}</dd>
      <dt>代表者</dt><dd>{{ $a->representative }}</dd>
      <dt>連絡先メール</dt><dd>{{ $a->email }}</dd>
      <dt>電話番号</dt><dd>{{ $a->phone }}</dd>
      <dt>住所</dt><dd>@if ($a->postal_code)〒{{ $a->postal_code }} @endif{{ $a->address }}</dd>
      <dt>インボイス登録番号</dt><dd>{{ $a->invoice_registration_number ?? '未登録' }}</dd>
      <dt>報酬の振込先</dt><dd>{!! $a->bankText() ? e($a->bankText()) : '<span class="b w">未登録</span>' !!}</dd>
    </dl></div>
    <div class="card"><h3>ランクの条件（現在）</h3>
      @if ($term)<dl class="kv"><dt>加盟金</dt><dd>{{ PV::yen($term->join_fee) }}（税込）</dd><dt>月額費用</dt><dd>{{ PV::yen($term->monthly_fee) }}（税込）</dd><dt>端末販売報酬</dt><dd>{{ PV::yen($term->terminal_reward) }}／台（税込）</dd><dt>継続報酬</dt><dd>{{ $pct($term->continuing_rate) }}</dd><dt>紹介報酬</dt><dd>{{ $pct($term->referral_rate) }}</dd></dl>
      @else<p class="hint">このランクの条件が未設定です。</p>@endif
      <p class="hint" style="margin-bottom:0">報酬の見込みは<a href="{{ route('admin.agent-rewards.show', $a) }}">代理店精算</a>、確定した精算書は「報酬・精算」タブで確認できます。</p>
    </div>
  </div>
  <div class="sec" style="margin-top:16px">
    @include('partials.registration-documents', ['canView' => $canViewDocs, 'uploadUrl' => $canEdit ? route('admin.agents.documents.store', $a) : null])
    <div class="card"><h3>ログインユーザー</h3>
      <div class="tw"><table><thead><tr><th>名前・メール</th><th>最終ログイン</th><th></th></tr></thead><tbody>
        @foreach ($users as $u)
          <tr><td>{{ $u->name }}<br><span class="hint">{{ $u->email }}</span></td><td>{{ $u->last_login_at?->format('Y-m-d H:i') ?? '未ログイン' }}</td>
            <td class="act">@if ($canEdit && ! $u->last_login_at)<form method="post" action="{{ route('admin.agents.invitation', [$a, $u]) }}" data-confirm="{{ $u->email }} に案内メールを再送する">@csrf<button class="btn s" type="submit">案内を再送</button></form>@endif</td></tr>
        @endforeach
      </tbody></table></div>
    </div>
    <div class="card"><h3>紹介した代理店</h3>
      @forelse ($referred as $r)<p style="margin:4px 0"><a href="{{ route('admin.agents.show', $r) }}">{{ $r->code }}</a> {{ $r->company }} {!! $r->badge() !!}</p>
      @empty<p class="hint" style="margin:0">ありません。</p>@endforelse
    </div>
  </div>
  </section>

  <section class="pane" id="t-merchants" role="tabpanel">
  <div class="tw"><table><thead><tr><th>加盟店</th><th>ご利用方法</th><th>状態</th><th class="n">今月の完了件数</th><th class="n">今月の決済額</th></tr></thead><tbody>
    @forelse ($merchants as $m)
      @php($mo = $month[$m->id] ?? null)
      <tr><td><a href="{{ route('admin.merchants.show', $m) }}">{{ $m->code }}</a> {{ $m->store_name }}</td><td>{{ M::USAGES[$m->usage] ?? $m->usage }}</td><td>@if ($m->status === 'active')<span class="b ok">稼働中</span>@else<span class="b r">停止中</span>@endif</td>
        <td class="n">{{ number_format($mo->n ?? 0) }}</td><td class="n">{{ PV::yen((int) ($mo->yen ?? 0)) }}</td></tr>
    @empty<tr><td colspan="5" class="hint" style="text-align:center">紹介加盟店はまだありません。</td></tr>@endforelse
  </tbody></table></div>
  @if ($applications->isNotEmpty())
    <p class="hint">審査中の申込：@foreach ($applications as $ap)<a href="{{ route('admin.reviews.show', $ap) }}">{{ $ap->public_id }} {{ $ap->store_name }}</a>（{{ \App\Models\MerchantApplication::STATUS[$ap->status][0] }}）@if (! $loop->last)、@endif @endforeach</p>
  @endif

  </section>

  <section class="pane" id="t-orders" role="tabpanel">
  <h3>端末の注文（保有端末 {{ $terminalCount }}台）</h3>
  <div class="tw"><table><thead><tr><th>注文日</th><th>注文番号</th><th class="n">台数</th><th class="n">金額（税込）</th><th>状態</th></tr></thead><tbody>
    @forelse ($orders as $o)<tr><td>{{ $o->created_at->format('Y-m-d') }}</td><td><a href="{{ route('admin.terminal-orders.show', $o) }}"><code>{{ $o->number }}</code></a></td>
      <td class="n">{{ $o->quantity }}</td><td class="n">{{ PV::yen($o->total_jpy) }}</td><td>{!! $o->badge() !!}</td></tr>
    @empty<tr><td colspan="5" class="hint" style="text-align:center;padding:16px">端末の注文はありません。</td></tr>@endforelse
  </tbody></table></div>
  <h3 style="margin-top:20px">加盟金</h3>
  <div class="card">
    @forelse ($joinFees as $f)
      <p style="margin:4px 0"><a href="{{ route('admin.join-fees.show', $f) }}"><code>{{ $f->number }}</code></a> {{ PV::yen($f->amount_jpy) }}（{{ $f->rank['code'] }}・支払期限 {{ $f->due_on->format('Y-m-d') }}） {!! $f->badge() !!}</p>
    @empty
      <p class="hint" style="margin:0">加盟金の請求書はありません（現在のランクの加盟金 {{ PV::yen($term?->join_fee ?? 0) }}）。</p>
    @endforelse
    @if ($canIssueJoinFee)
      <form method="post" action="{{ route('admin.join-fees.issue', $a) }}" data-confirm="加盟金の請求書を発行して代理店にメールしますか？" style="margin-top:8px">@csrf<button class="btn s" type="submit">加盟金の請求書を発行</button></form>
    @endif
  </div>

  </section>

  <section class="pane" id="t-shipments" role="tabpanel">
  <div class="tw"><table><thead><tr><th>指示日</th><th>出荷指示番号</th><th>加盟店</th><th class="n">台数</th><th>期限</th><th>発送日</th><th>状態</th></tr></thead><tbody>
    @forelse ($shipments as $sh)
      <tr><td>{{ $sh->created_at->format('Y-m-d') }}</td><td><a href="{{ route('admin.shipping.show', $sh) }}"><code>{{ $sh->number }}</code></a></td>
        <td>@if ($sh->merchant)<a href="{{ route('admin.merchants.show', $sh->merchant) }}">{{ $sh->merchant->code }}</a> {{ $sh->merchant->store_name }}@endif</td>
        <td class="n">{{ $sh->quantity }}</td><td>{{ $sh->due_on?->format('Y-m-d') }}</td><td>{{ $sh->shipped_on?->format('Y-m-d') ?? '—' }}</td><td>{!! $sh->badge() !!}</td></tr>
    @empty<tr><td colspan="7" class="hint" style="text-align:center;padding:16px">出荷指示はありません。</td></tr>@endforelse
  </tbody></table></div>
  </section>

  <section class="pane" id="t-settlements" role="tabpanel">
  <div class="tw"><table><thead><tr><th>精算書番号</th><th>対象月</th><th class="n">報酬</th><th class="n">月額費用</th><th class="n">差引</th><th>種類</th><th>支払・入金日</th><th>状態</th></tr></thead><tbody>
    @forelse ($settlements as $st)
      <tr><td><a href="{{ route('admin.agent-settlements.show', $st) }}"><code>{{ $st->number }}</code></a></td><td>{{ \App\Models\MonthClose::label($st->period) }}</td>
        <td class="n">{{ PV::yen($st->rewards()) }}</td><td class="n">{{ PV::yen($st->monthly_fee) }}</td><td class="n">{{ $st->netText() }}</td>
        <td>{{ \App\Models\AgentSettlement::KIND[$st->kind] ?? $st->kind }}</td><td>{{ $st->paid_on?->format('Y-m-d') ?? '—' }}</td><td>{!! $st->badge() !!}</td></tr>
    @empty<tr><td colspan="8" class="hint" style="text-align:center;padding:16px">確定した精算書はまだありません。</td></tr>@endforelse
  </tbody></table></div>
  <p class="hint"><a href="{{ route('admin.agent-rewards.show', $a) }}">今月以降の報酬の見込み（代理店精算）</a></p>
  </section>

  <section class="pane" id="t-changes" role="tabpanel">
  <div class="tw"><table><thead><tr><th>申請日</th><th>項目</th><th>状態</th><th>処理日</th></tr></thead><tbody>
    @forelse ($changes as $ch)
      <tr><td><a href="{{ route('admin.agent-changes.show', $ch) }}">{{ $ch->created_at->format('Y-m-d H:i') }}</a></td><td>{{ $ch->summary() }}</td><td>{!! $ch->badge() !!}</td><td>{{ $ch->decided_at?->format('Y-m-d') ?? '—' }}</td></tr>
    @empty<tr><td colspan="4" class="hint" style="text-align:center;padding:16px">変更申請はありません。</td></tr>@endforelse
  </tbody></table></div>
  </section>

  <section class="pane" id="t-logs" role="tabpanel">
  <ul class="tl">
    @forelse ($logs as $l)
      <li><span class="hint">{{ $l->created_at->format('Y-m-d H:i') }}</span>　{{ $admins[$l->actor_id] ?? '' }}：{{ $ACTIONS[$l->action] ?? $l->action }}@if ($l->reason)（{{ $l->reason }}）@endif</li>
    @empty<li class="todo">履歴はありません。</li>@endforelse
  </ul>
  </section>
  </div>
</x-app>
