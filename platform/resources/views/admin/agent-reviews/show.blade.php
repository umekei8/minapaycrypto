@php
    use App\Models\Agent as AG;
    use App\Models\AgentApplication as A;
    $yen = fn ($n) => '¥'.number_format($n);
@endphp
<x-app :portal="$portal" :title="'代理店審査：'.$a->company" :crumbs="[['代理店審査', route('admin.agent-reviews.index')]]">
  @error('approve')<div class="alert err">{{ $message }}</div>@enderror
  <div class="sec">
    <div class="card"><h3>申込内容 {!! $a->badge() !!}</h3><dl class="kv">
      <dt>申込ID</dt><dd><code>{{ $a->public_id }}</code>（{{ $a->submitted_at->format('Y-m-d H:i') }}）</dd>
      <dt>希望ランク</dt><dd>{{ $a->rank->code }} {{ $a->rank->name }}（加盟金 {{ $yen($a->rank->termsOn()?->join_fee ?? 0) }}）</dd>
      <dt>{{ AG::BUSINESS_TYPES[$a->business_type] ?? $a->business_type }}</dt><dd>{{ $a->company }}</dd>
      <dt>代表者</dt><dd>{{ $a->representative }}</dd>
      <dt>メール</dt><dd>{{ $a->email }}@if ($emailTaken && $a->status === 'review')<br><span class="b r">別の代理店のユーザーで使用中</span>@endif</dd>
      <dt>電話番号</dt><dd>{{ $a->phone }}</dd>
      <dt>住所</dt><dd>@if ($a->postal_code)〒{{ $a->postal_code }} @endif{{ $a->address }}</dd>
      <dt>紹介者</dt><dd>@if ($a->referrer)<a href="{{ route('admin.agents.show', $a->referrer) }}">{{ $a->referrer->code }} {{ $a->referrer->company }}</a>@else—@endif</dd>
      <dt>申込経路</dt><dd>@if ($a->source === 'proxy')管理画面で代理入力（{{ $admins[$a->created_by] ?? '—' }}）@else Webフォーム@endif</dd>
      @if ($ps = $a->proxy_settings)<dt>代理入力の設定</dt><dd>登録番号 {{ $ps['invoice_registration_number'] ?? 'なし' }}<br><span class="hint">報酬の振込口座：{{ ! empty($ps['bank_account']) ? '登録あり（発行後に代理店詳細で確認）' : 'なし' }}</span></dd>@endif
      <dt>規約への同意</dt><dd>{{ $a->termsVersion?->version }}（{{ $a->terms_agreed_at->format('Y-m-d H:i') }}・{{ $a->ip }}）</dd>
      @if ($a->agent)<dt>発行した代理店</dt><dd><a href="{{ route('admin.agents.show', $a->agent) }}">{{ $a->agent->code }}</a></dd>@endif
    </dl></div>
    <div class="card"><h3>提出書類</h3>
      <ul style="margin:0;padding-left:18px">@foreach ($a->documents as $d)
        <li><a href="{{ route('admin.agent-reviews.document', [$a, $d['kind']]) }}" target="_blank" rel="noopener">{{ \App\Support\IdentityDocuments::label($d['kind'], $d['id_type'] ?? null) }}</a> <span class="hint">{{ $d['name'] }}</span></li>
      @endforeach</ul>
      <p class="hint" style="margin-bottom:0">書類を開いた記録が残ります。</p>
    </div>
  </div>
  @if ($a->status === 'review' && $canAct)
    <div class="sec" style="margin-top:16px">
      <form class="card form" method="post" action="{{ route('admin.agent-reviews.approve', $a) }}" data-confirm="承認して代理店コードを発行し、パスワード設定のメールを送りますか？">@csrf
        <h3 style="margin:0">承認（代理店コードの発行）</h3>
        <x-select name="agent_rank_id" label="ランク" :options="$ranks->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name])->all()" :value="$a->agent_rank_id" :required="true" />
        <div class="f"><label for="f-memo">審査メモ（社内用）</label><textarea id="f-memo" name="review_memo" maxlength="2000" rows="3" style="height:auto">{{ old('review_memo', $a->review_memo) }}</textarea></div>
        <button class="btn p" type="submit">承認して発行</button>
        <p class="hint" style="margin:0">承認すると代理店は稼働中になります。加盟金のあるランクは請求書を発行してメールします（紹介元への紹介報酬は入金確認後に計上）。</p>
      </form>
      <form class="card form" method="post" action="{{ route('admin.agent-reviews.reject', $a) }}" data-confirm="却下して申込者にお知らせのメールを送りますか？">@csrf
        <h3 style="margin:0">却下</h3>
        <div class="f"><label for="f-reason">却下の理由（社内用） <span class="req">*</span></label><textarea id="f-reason" name="reason" maxlength="255" rows="3" style="height:auto">{{ old('reason') }}</textarea>@error('reason')<div class="err">{{ $message }}</div>@enderror</div>
        <button class="btn o" type="submit">却下する</button>
        <p class="hint" style="margin:0">申込者へのメールに理由は載りません。</p>
      </form>
    </div>
  @endif
  @if ($logs->isNotEmpty())
    <h2>履歴</h2>
    <div class="tw"><table><thead><tr><th>日時</th><th>操作</th><th>担当</th><th>理由</th></tr></thead><tbody>
      @foreach ($logs as $l)<tr><td>{{ $l->created_at->format('Y-m-d H:i') }}</td><td><code>{{ $l->action }}</code></td><td>{{ $l->actor_type === 'admin' ? ($admins[$l->actor_id] ?? '—') : '申込者' }}</td><td>{{ $l->reason ?? '' }}</td></tr>@endforeach
    </tbody></table></div>
  @endif
</x-app>
