@php
    use App\Models\Agent as AG;
    use App\Models\AgentApplication as A;
    use App\Support\IdentityDocuments as ID;
    $yen = fn ($n) => '¥'.number_format($n);
    $step = A::STATUS[$a->status][2] ?? 0;
    $ACTIONS = ['agent_application.submitted' => 'Web フォームから申込', 'agent_application.proxy_submitted' => '管理画面で代理入力', 'agent_application.assigned' => '担当者になった',
        'agent_application.documents_ok' => '書類確認 完了 → ステップ2へ', 'agent_application.documents_returned' => '書類の再提出を依頼（メール）', 'agent_application.resubmitted' => '申込者が書類を再提出',
        'agent_application.screening_saved' => '審査結果を保存', 'agent_application.screened' => '審査 完了 → ステップ3へ', 'agent_application.approved' => '代理店コード発行・アカウント通知',
        'agent_application.rejected' => '却下（メール）', 'agent_application.merchant_approved' => '加盟店審査 承認 → ステップ3へ', 'agent_application.merchant_submitted' => '加盟店管理画面から申込'];
@endphp
<x-app :portal="$portal" :title="'代理店審査：'.$a->company" :crumbs="[['代理店審査', route('admin.agent-reviews.index')]]">
  <div class="row" style="margin-bottom:10px;align-items:center;flex-wrap:wrap">
    {!! $a->badge() !!}<span class="hint">{{ $a->public_id }} ／ 申込 {{ $a->submitted_at->format('Y-m-d H:i') }} ／ 担当 {{ $admins[$a->assignee_id] ?? '未割当' }}</span>
    <span class="sp" style="flex:1"></span>
    @if ($canAct && $canAssign)<form method="post" action="{{ route('admin.agent-reviews.assign', $a) }}">@csrf<button class="btn s" type="submit">担当になる</button></form>@endif
    @if ($canAct && $a->isOpen())<form method="post" action="{{ route('admin.agent-reviews.reject', $a) }}" data-confirm="{{ $a->public_id }} を却下し、申込者にお知らせのメールを送る" data-danger data-reason>@csrf<button class="btn o s" type="submit">却下</button></form>@endif
  </div>
  @if ($a->status === 'approved' && $a->agent)<div class="alert ok">発行済み：<a href="{{ route('admin.agents.show', $a->agent) }}">{{ $a->agent->code }} {{ $a->agent->company }}</a></div>@endif
  @if ($a->status === A::MERCHANT_REVIEW && $a->merchantApplication)<div class="alert i">加盟店審査（<a href="{{ route('admin.reviews.show', $a->merchantApplication) }}">{{ $a->merchantApplication->public_id }}</a>）の結果を待っています。書類確認と審査（反社・事業内容）は加盟店審査で行い、承認されるとこの申込はステップ3（契約・アカウント発行）へ進みます。加盟店審査で却下すると、この申込も却下になります。</div>@endif
  @if ($a->status === 'incomplete')<div class="alert w">申込者の書類再提出を待っています（理由：{{ $a->decision_reason }}）。再提出用のリンクは14日間有効です。</div>@endif
  @foreach (['approve', 'reason', 'doc'] as $k) @error($k)<div class="alert err">{{ $message }}</div>@enderror @endforeach

  <div class="steps">
    @foreach (['書類確認', '審査（反社・事業内容）', '契約・アカウント発行'] as $i => $l)
      <div @class(['done' => $step === 0 ? $a->status === 'approved' : $i + 1 < $step, 'cur' => $i + 1 === $step])>{{ $i + 1 }}. {{ $l }}</div>
    @endforeach
  </div>

  <div class="sec">
    <div class="card"><h3>申込内容</h3><dl class="kv">
      <dt>申込経路</dt><dd>@if ($a->source === 'proxy')管理画面で代理入力（{{ $admins[$a->created_by] ?? '—' }}）@elseif ($a->source === 'merchant')加盟店管理画面から（既存の加盟店）@else Webフォーム@endif</dd>
      @if ($a->merchantApplication)<dt>加盟店審査</dt><dd><a href="{{ route('admin.reviews.show', $a->merchantApplication) }}">{{ $a->merchantApplication->public_id }} {{ $a->merchantApplication->store_name }}</a> {!! $a->merchantApplication->badge() !!}</dd>@endif
      @if ($a->merchant)<dt>加盟店</dt><dd><a href="{{ route('admin.merchants.show', $a->merchant) }}">{{ $a->merchant->code }} {{ $a->merchant->store_name }}</a><br><span class="hint">代理店の機能は加盟店管理画面から使います（同じログイン）。</span></dd>@endif
      <dt>希望ランク</dt><dd>{{ $a->rank->code }} {{ $a->rank->name }}（加盟金 {{ $yen($a->rank->termsOn()?->join_fee ?? 0) }}）</dd>
      <dt>{{ AG::BUSINESS_TYPES[$a->business_type] ?? $a->business_type }}</dt><dd>{{ $a->company }}</dd>
      <dt>代表者</dt><dd>{{ $a->representative }}</dd>
      <dt>メール</dt><dd>{{ $a->email }}@if ($emailTaken && $a->isOpen())<br><span class="b r">別の代理店のユーザーで使用中</span>@endif</dd>
      <dt>電話番号</dt><dd>{{ $a->phone }}</dd>
      <dt>住所</dt><dd>@if ($a->postal_code)〒{{ $a->postal_code }} @endif{{ $a->address }}</dd>
      <dt>紹介者</dt><dd>@if ($a->referrer)<a href="{{ route('admin.agents.show', $a->referrer) }}">{{ $a->referrer->code }} {{ $a->referrer->company }}</a>@else—@endif</dd>
      @if ($ps = $a->proxy_settings)<dt>代理入力の設定</dt><dd>登録番号 {{ $ps['invoice_registration_number'] ?? 'なし' }}<br><span class="hint">報酬の振込口座：{{ ! empty($ps['bank_account']) ? '登録あり（発行後に代理店詳細で確認）' : 'なし' }}</span></dd>@endif
      <dt>規約への同意</dt><dd>{{ $a->termsVersion?->version }}（{{ $a->terms_agreed_at->format('Y-m-d H:i') }}・{{ $a->ip }}）</dd>
      <dt>加盟店審査への同意</dt><dd>{{ $a->merchant_review_agreed_at?->format('Y-m-d H:i') ?? ($a->source === 'merchant' ? '不要（加盟店審査済みの加盟店）' : '記録なし（この機能の導入前の申込）') }}</dd>
    </dl></div>
    <div class="card"><h3>提出書類</h3>
      @php($canCheck = $canAct && $a->status === 'documents')
      @if (! $a->documents && ($a->merchantApplication || $a->merchant))<p class="hint">書類は加盟店審査で確認します（@if ($a->merchantApplication)<a href="{{ route('admin.reviews.show', $a->merchantApplication) }}">{{ $a->merchantApplication->public_id }}</a>@else加盟店 {{ $a->merchant->code }} の登録書類@endif）。</p>@endif
      <form method="post" action="{{ route('admin.agent-reviews.documents', $a) }}">@csrf
        <div class="tw"><table><thead><tr><th>書類</th><th>状態</th>@if ($canCheck)<th>確認結果</th>@endif</tr></thead><tbody>
          @foreach ($a->documents as $d)
            <tr><td>@if (auth('admin')->user()?->hasRole('super', 'admin', 'reviewer'))<a href="{{ route('admin.agent-reviews.document', [$a, $d['kind']]) }}" target="_blank" rel="noopener">{{ ID::label($d['kind'], $d['id_type'] ?? null) }}</a>@else{{ ID::label($d['kind'], $d['id_type'] ?? null) }}@endif<br><span class="hint">{{ $d['name'] }}（{{ number_format(max(1, ceil($d['size'] / 1024))) }}KB）</span></td>
              <td>@php([$dl, $dc] = A::DOC_STATUS[$d['status'] ?? 'pending'] ?? ['—', ''])<span class="b {{ $dc }}">{{ $dl }}</span></td>
              @if ($canCheck)<td style="white-space:nowrap"><label class="chk"><input type="radio" name="doc[{{ $d['kind'] }}]" value="accepted" @checked(old('doc.'.$d['kind']) === 'accepted')> 確認済</label>
                <label class="chk"><input type="radio" name="doc[{{ $d['kind'] }}]" value="returned" @checked(old('doc.'.$d['kind']) === 'returned')> 再提出</label></td>@endif</tr>
          @endforeach
        </tbody></table></div>
        @if ($canCheck)
          <div class="f" style="margin-top:12px"><label for="f-reason">再提出の理由（申込者へのメールに載ります）</label><input id="f-reason" name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="例：本人確認書類の文字が読み取れないため"></div>
          <button class="btn p" type="submit">ステップ1を確定</button>
          <p class="hint">すべて「確認済」ならステップ2へ進みます。「再提出」があれば、申込者に再提出用リンク（14日間有効）をメールで送ります。</p>
        @endif
      </form>
      <p class="hint" style="margin-bottom:0">書類はログインした運営担当者だけが表示でき、表示した記録が残ります。</p>
    </div>
  </div>

  @if ($a->status === 'review' || $a->screening)
    <div class="card" style="margin-top:16px"><h3>ステップ2：審査（加盟店審査と同じ基準）</h3>
      @if ($canAct && $a->status === 'review')
        <form class="form" method="post" action="{{ route('admin.agent-reviews.screen', $a) }}">@csrf
          {{-- No preset answer: each judgement is chosen on purpose (an untouched select would pass as 問題なし／取扱可). --}}
          @foreach (['screening' => ['反社チェック結果', A::SCREENING], 'industry_check' => ['事業内容の判定', A::INDUSTRY_CHECK]] as $fname => [$flabel, $fopts])
            <div class="f"><label for="f-{{ $fname }}">{{ $flabel }} <span class="req">*</span></label>
              <select id="f-{{ $fname }}" name="{{ $fname }}" required @if ($errors->has($fname)) aria-invalid="true" @endif>
                <option value="" @selected((string) old($fname, $a->{$fname}) === '')>選択してください</option>
                @foreach ($fopts as $k => $l)<option value="{{ $k }}" @selected((string) old($fname, $a->{$fname}) === (string) $k)>{{ $l }}</option>@endforeach
              </select>
              @error($fname)<div class="err">{{ $message }}</div>@enderror</div>
          @endforeach
          <div class="f"><label for="f-memo">審査メモ（社内用）</label><textarea id="f-memo" name="review_memo" rows="4" maxlength="2000" style="height:auto;padding:12px 16px">{{ old('review_memo', $a->review_memo) }}</textarea></div>
          <div><button class="btn p" type="submit">保存してステップ3へ進める</button></div>
          <p class="hint" style="margin:0">「問題なし」「取扱可」のときだけステップ3へ進みます。それ以外は保存のみで、必要なら却下してください。</p>
        </form>
      @else
        <dl class="kv"><dt>反社チェック</dt><dd>{{ A::SCREENING[$a->screening] ?? '—' }}</dd><dt>事業内容の判定</dt><dd>{{ A::INDUSTRY_CHECK[$a->industry_check] ?? '—' }}</dd><dt>審査メモ</dt><dd style="white-space:pre-wrap">{{ $a->review_memo ?: '—' }}</dd></dl>
      @endif
    </div>
  @endif

  @if ($a->status === 'contract' && $canAct)
    <form class="card form" style="margin-top:16px" method="post" action="{{ route('admin.agent-reviews.approve', $a) }}" data-confirm="{{ $a->merchant_id ? '承認して代理店コードを発行し、加盟店管理画面で代理店機能が使えることをメールで知らせますか？' : '承認して代理店コードを発行し、パスワード設定のメールを送りますか？' }}">@csrf
      <h3 style="margin:0">ステップ3：契約・アカウント発行</h3>
      <x-select name="agent_rank_id" label="ランク" :options="$ranks->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name])->all()" :value="$a->agent_rank_id" :required="true"
        :hint="$a->rank->accepts_applications ? null : '希望ランク（'.$a->rank->code.'）は新規申込を終了しています。別のランクを選んで承認してください。'" />
      <button class="btn p" type="submit" @disabled($emailTaken)>代理店コードを発行する</button>
      <p class="hint" style="margin:0">承認すると代理店コードを発行します。加盟金のあるランクは請求書を発行してメールし、入金確認後に利用開始・パスワード設定のメールを送ります（紹介元への紹介報酬は入金確認後に計上）。</p>
    </form>
  @endif

  <div class="card" style="margin-top:16px"><h3>審査履歴</h3>
    <ul class="tl">
      @foreach ($logs->where('action', '!=', 'agent_application.document_viewed') as $l)
        <li><span class="hint">{{ $l->created_at->format('Y-m-d H:i') }}</span>　{{ $l->actor_id ? ($admins[$l->actor_id] ?? '運営').'：' : '' }}{{ $ACTIONS[$l->action] ?? $l->action }}@if ($l->reason)（{{ $l->reason }}）@endif</li>
      @endforeach
    </ul>
  </div>
</x-app>
