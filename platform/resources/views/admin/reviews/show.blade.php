@php
    use App\Models\MerchantApplication as A;
    use App\Models\ApplicationDocument as Doc;
    use App\Models\Merchant as M;
    $portal = \App\Support\Portal::Admin;
    $step = A::STATUS[$a->status][2] ?? 0;
    $ACTIONS = ['application.submitted' => 'Web フォームから申込', 'application.proxy_submitted' => '管理画面で代理入力', 'application.assigned' => '担当者になった', 'application.document_viewed' => '書類を表示',
        'application.documents_ok' => '書類確認 完了 → ステップ2へ', 'application.documents_returned' => '書類の再提出を依頼（メール）', 'application.resubmitted' => '申込者が書類を再提出',
        'application.screening_saved' => '審査結果を保存', 'application.screened' => '審査 完了 → ステップ3へ', 'application.approved' => '加盟店コード発行・アカウント通知', 'application.edited' => '申込内容を修正', 'application.rejected' => '却下（メール）'];
    $FIELDS = ['usage' => 'ご利用方法', 'business_type' => '事業形態', 'company' => '法人名・屋号', 'store_name' => '店舗名', 'industry' => '業種', 'representative' => '代表者',
        'email' => 'メール', 'phone' => '電話番号', 'postal_code' => '郵便番号', 'address' => '店舗住所', 'website' => 'ウェブサイト', 'monthly_volume' => '月間想定決済額', 'terminal_count' => '端末台数'];
@endphp
<x-app :portal="$portal" :title="'加盟店審査：'.$a->store_name" :crumbs="[['加盟店審査・変更申請', route('admin.reviews.index')]]">
  <div class="row" style="margin-bottom:10px;align-items:center;flex-wrap:wrap">
    {!! $a->badge() !!}<span class="hint">{{ $a->public_id }} ／ 申込 {{ $a->submitted_at?->format('Y-m-d H:i') }} ／ 担当 {{ $admins[$a->assignee_id] ?? '未割当' }}</span>
    <span class="sp" style="flex:1"></span>
    @if ($canAct && $a->isOpen() && $a->assignee_id !== auth('admin')->id())<form method="post" action="{{ route('admin.reviews.assign', $a) }}">@csrf<button class="btn s" type="submit">担当になる</button></form>@endif
    @if ($canAct && $a->isOpen())<form method="post" action="{{ route('admin.reviews.reject', $a) }}" data-confirm="{{ $a->public_id }} を却下し、申込者にお知らせのメールを送る" data-danger data-reason>@csrf<button class="btn o s" type="submit">却下</button></form>@endif
  </div>
  @if ($a->status === 'approved' && $a->merchant)<div class="alert ok">発行済み：<a href="{{ route('admin.merchants.show', $a->merchant) }}">{{ $a->merchant->code }} {{ $a->merchant->store_name }}</a></div>@endif
  @if ($a->status === 'incomplete')<div class="alert w">申込者の書類再提出を待っています（理由：{{ $a->decision_reason }}）。再提出用のリンクは14日間有効です。</div>@endif
  @foreach (['approve', 'reason', 'doc'] as $k) @error($k)<div class="alert err">{{ $message }}</div>@enderror @endforeach

  <div class="steps">
    @foreach (['書類確認', '審査（反社・業種）', '契約・アカウント発行'] as $i => $l)
      <div @class(['done' => $step === 0 ? $a->status === 'approved' : $i + 1 < $step, 'cur' => $i + 1 === $step])>{{ $i + 1 }}. {{ $l }}</div>
    @endforeach
  </div>

  <div class="sec">
    <div class="card"><h3>申込内容@if ($canAct && $a->isOpen())<a class="btn s" style="float:right" href="{{ route('admin.reviews.edit', $a) }}">修正</a>@endif</h3><dl class="kv">
      <dt>申込経路</dt><dd>@if ($a->source === 'proxy')管理画面で代理入力（{{ $admins[$a->created_by] ?? '—' }}）@elseif ($a->source === 'agent')代理店のお申込み（{{ $a->created_by ? '管理画面で代理入力：'.($admins[$a->created_by] ?? '—') : 'Webフォーム' }}）@else Webフォーム{{ $a->agent ? '（紹介者コード）' : '' }}@endif</dd>
      @if ($agentApp)<dt>代理店審査</dt><dd><a href="{{ route('admin.agent-reviews.show', $agentApp) }}">{{ $agentApp->public_id }} {{ $agentApp->company }}</a> {!! $agentApp->badge() !!}<br><span class="hint">この加盟店審査を承認すると代理店審査はステップ3へ進み、却下すると代理店の申込も却下になります。</span></dd>@endif
      @if ($ps = $a->proxy_settings)<dt>代理入力の設定</dt><dd>{{ M::PAYMENT_MODES[$ps['payment_mode'] ?? ''] ?? '' }}モード ／ 利用料 {{ M::FEE_PAYERS[$ps['fee_payer'] ?? ''] ?? '' }} ／ 通貨 {{ implode('・', $ps['enabled_currencies'] ?? []) }}<br><span class="hint">キャッシュバック口座：{{ ! empty($ps['bank_account']) ? '登録あり（発行後に加盟店詳細で確認）' : 'なし' }}</span></dd>@endif
      <dt>ご利用方法</dt><dd>{{ M::USAGES[$a->usage] ?? $a->usage }}@if ($a->terminal_count)（端末 {{ $a->terminal_count }}台）@endif</dd>
      <dt>{{ M::BUSINESS_TYPES[$a->business_type] ?? '' }}</dt><dd>{{ $a->company }}</dd>
      <dt>店舗名</dt><dd>{{ $a->store_name }}</dd>
      <dt>業種</dt><dd>{{ M::INDUSTRIES[$a->industry] ?? $a->industry }}</dd>
      <dt>代表者</dt><dd>{{ $a->representative }}</dd>
      <dt>メール</dt><dd>{{ $a->email }}@if ($emailTaken && $a->isOpen()) <span class="b r">既存ユーザーと重複</span>@endif</dd>
      <dt>電話番号</dt><dd>{{ $a->phone }}</dd>
      <dt>店舗住所</dt><dd>@if ($a->postal_code)〒{{ $a->postal_code }} @endif{{ $a->address }}</dd>
      @if ($a->website)<dt>ウェブサイト</dt><dd>{{ $a->website }}</dd>@endif
      <dt>月間想定決済額</dt><dd>{{ A::VOLUMES[$a->monthly_volume] ?? '—' }}</dd>
      <dt>紹介代理店</dt><dd>{{ $a->agent ? $a->agent->code.' '.$a->agent->company : 'なし' }}</dd>
      <dt>規約への同意</dt><dd>{{ $a->termsVersion?->version }}（{{ $a->terms_agreed_at?->format('Y-m-d H:i') }}・{{ $a->ip }}）</dd>
    </dl></div>
    <div class="card"><h3>提出書類</h3>
      @php($canCheck = $canAct && $a->status === 'documents')
      <form method="post" action="{{ route('admin.reviews.documents', $a) }}">@csrf
        <div class="tw"><table><thead><tr><th>書類</th><th>状態</th>@if ($canCheck)<th>確認結果</th>@endif</tr></thead><tbody>
          @foreach ($docs as $d)
            <tr><td>@if (auth('admin')->user()?->hasRole('super', 'admin', 'reviewer'))<a href="{{ route('admin.reviews.document', [$a, $d]) }}" target="_blank" rel="noopener">{{ $d->label() }}</a>@else{{ $d->label() }}@endif<br><span class="hint">{{ $d->original_name }}（{{ number_format(max(1, ceil($d->size / 1024))) }}KB）</span></td>
              <td>@php([$dl, $dc] = Doc::STATUS[$d->status] ?? [$d->status, ''])<span class="b {{ $dc }}">{{ $dl }}</span></td>
              @if ($canCheck)<td style="white-space:nowrap"><label class="chk"><input type="radio" name="doc[{{ $d->id }}]" value="accepted" @checked(old('doc.'.$d->id) === 'accepted')> 確認済</label>
                <label class="chk"><input type="radio" name="doc[{{ $d->id }}]" value="returned" @checked(old('doc.'.$d->id) === 'returned')> 再提出</label></td>@endif</tr>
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
    <div class="card" style="margin-top:16px"><h3>ステップ2：審査</h3>
      @if ($canAct && $a->status === 'review')
        <form class="form" method="post" action="{{ route('admin.reviews.screen', $a) }}">@csrf
          {{-- No preset answer: each judgement is chosen on purpose (an untouched select would pass as 問題なし／取扱可). --}}
          @foreach (['screening' => ['反社チェック結果', A::SCREENING], 'industry_check' => ['業種判定', A::INDUSTRY_CHECK]] as $fname => [$flabel, $fopts])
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
        <dl class="kv"><dt>反社チェック</dt><dd>{{ A::SCREENING[$a->screening] ?? '—' }}</dd><dt>業種判定</dt><dd>{{ A::INDUSTRY_CHECK[$a->industry_check] ?? '—' }}</dd><dt>審査メモ</dt><dd style="white-space:pre-wrap">{{ $a->review_memo ?: '—' }}</dd></dl>
      @endif
    </div>
  @endif

  @if ($a->status === 'contract')
    <div class="card" style="margin-top:16px"><h3>ステップ3：契約・アカウント発行</h3>
      <p>加盟店コードを発行し、加盟店を「稼働中」で登録します。オーナー（{{ $a->representative }}・{{ $a->email }}）にパスワード設定の案内メールを送ります。利用する通貨は、いま有効なすべての通貨で登録します（加盟店詳細で変更できます）。</p>
      @if (in_array($a->usage, ['terminal', 'both'], true))<div class="alert i">端末ありのお申込みです。アカウントを発行すると出荷指示が作られます（「出荷指示」で手配してください）。</div>@endif
      @if ($canAct)<form method="post" action="{{ route('admin.reviews.approve', $a) }}" data-confirm="{{ $a->store_name }} の加盟店アカウントを発行する">@csrf<button class="btn p" type="submit" @disabled($emailTaken)>加盟店コードを発行する</button></form>@endif
    </div>
  @endif

  <div class="card" style="margin-top:16px"><h3>審査履歴</h3>
    <ul class="tl">
      @foreach ($logs->where('action', '!=', 'application.document_viewed') as $l)
        <li><span class="hint">{{ $l->created_at->format('Y-m-d H:i') }}</span>　{{ $l->actor_id ? ($admins[$l->actor_id] ?? '運営').'：' : '' }}{{ $ACTIONS[$l->action] ?? $l->action }}@if ($l->action === 'application.edited' && ! empty($l->after['fields']))［{{ collect($l->after['fields'])->map(fn ($f) => $FIELDS[$f] ?? $f)->implode('・') }}］@endif @if ($l->reason)（{{ $l->reason }}）@endif</li>
      @endforeach
    </ul>
  </div>
</x-app>
