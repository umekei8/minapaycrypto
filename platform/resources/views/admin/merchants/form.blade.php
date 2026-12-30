@php
    use App\Models\Merchant as M;
    $portal = \App\Support\Portal::Admin;
    $new = ! $m->exists;
    $enabled = old('enabled_currencies', $m->enabled_currencies ?? []);
@endphp
<x-app :portal="$portal" :title="$new ? '加盟店の代理登録' : '加盟店情報の編集：'.$m->code" :crumbs="$new ? [['加盟店管理', route('admin.merchants.index')]] : [['加盟店管理', route('admin.merchants.index')], [$m->code, route('admin.merchants.show', $m)]]">
  @if ($new)<div class="alert i">申込者に代わって申込内容を入力します。送信すると申込として受け付け、新規審査に回ります（入力したメールアドレスに申込受付のメールが届きます）。書類確認・審査を経て承認したときに、アカウントを発行します。</div>@endif
  <form method="post" @if ($new) enctype="multipart/form-data" @endif action="{{ $new ? route('admin.merchants.store') : route('admin.merchants.update', $m) }}">@csrf @unless ($new) @method('PUT') @endunless
    <div class="sec">
      <div class="card form"><h3>事業者</h3>
        <x-select name="business_type" label="法人／個人" :options="M::BUSINESS_TYPES" :value="$m->business_type" :required="true" />
        <x-field name="company" label="会社名・屋号" :value="$m->company" :required="true" maxlength="255" />
        <x-field name="representative" label="代表者名" :value="$m->representative" :required="true" maxlength="100" :hint="$new ? '最初のログインユーザー（オーナー）の名前になります。' : null" />
        <x-field name="email" label="メールアドレス" type="email" :value="$m->email" :required="true" maxlength="255" :hint="$new ? 'オーナーのログインIDになり、パスワード設定の案内を送ります。' : '加盟店への連絡先です（ログインIDは変わりません）。'" />
        <x-field name="phone" label="電話番号" type="tel" :value="$m->phone" :required="true" maxlength="32" />
        <x-field name="postal_code" label="郵便番号" :value="$m->postal_code" placeholder="例：100-0001" maxlength="10" />
        <x-field name="address" label="住所" :value="$m->address" :required="true" maxlength="255" />
      </div>
      <div class="card form"><h3>店舗・ご利用内容</h3>
        <x-field name="store_name" label="店舗名" :value="$m->store_name" :required="true" maxlength="255" hint="管理画面・端末・お客様向けの画面に表示されます。" />
        <x-select name="industry" label="業種" :options="M::INDUSTRIES" :value="$m->industry" :required="true" />
        <x-select name="usage" label="ご利用方法" :options="M::USAGES" :value="$m->usage ?? 'both'" :required="true" />
        @if ($new)
          <x-field name="terminal_count" label="端末の台数" type="number" :value="1" min="1" max="50" hint="端末を使う場合。承認時に出荷指示を出します。" />
          <x-select name="monthly_volume" label="月間の想定決済額" :options="\App\Models\MerchantApplication::VOLUMES" />
        @endif
        <x-field name="website" label="WebサイトURL" type="url" :value="$m->website" maxlength="255" />
        <x-field name="agent_code" label="紹介代理店コード" :value="old('agent_code', $m->agent?->code)" placeholder="例：A-001" hint="紹介した代理店がいれば入力します。" />
        <x-select name="payment_mode" label="決済モード" :options="M::PAYMENT_MODES" :value="$m->payment_mode ?? 'normal'" :required="true" hint="完了とみなす承認数の基準です（スピード：検知で完了／ノーマル／セキュリティ：承認数が多い）。" />
        <x-select name="fee_payer" label="利用料の負担" :options="M::FEE_PAYERS" :value="$m->fee_payer ?? 'merchant'" :required="true" />
        <div class="f"><label>利用する通貨 <span class="req">*</span></label>
          <div class="row" style="flex-wrap:wrap;gap:14px">@foreach ($currencies as $c)<label class="chk"><input type="checkbox" name="enabled_currencies[]" value="{{ $c->code }}" @checked(in_array($c->code, $enabled, true))> {!! \App\Support\PaymentView::coinIcon($c->code) !!}{{ $c->code }}</label>@endforeach</div>
          @error('enabled_currencies')<div class="err">{{ $message }}</div>@enderror
        </div>
        @if ($restricted->isNotEmpty())
          @php($allowed = old('allowed_currencies', (array) $m->allowed_currencies))
          <div class="f"><label>個別に許可する通貨</label>
            <div class="row" style="flex-wrap:wrap;gap:14px">@foreach ($restricted as $c)<label class="chk"><input type="checkbox" name="allowed_currencies[]" value="{{ $c->code }}" @checked(in_array($c->code, $allowed, true))> {!! \App\Support\PaymentView::coinIcon($c->code) !!}{{ $c->code }}（{{ $c->name }}）を使えるようにする</label>@endforeach</div>
            <div class="hint">日本国外の加盟店で、希望があった場合だけ許可します。許可すると、この加盟店の利用する通貨に加わり、加盟店の設定画面でも選べるようになります。受取ウォレットの登録は加盟店が行います。サイトや公開資料には表示しません。</div>
            @error('allowed_currencies')<div class="err">{{ $message }}</div>@enderror
          </div>
        @endif
      </div>
    </div>
    <div class="card form" style="margin-top:16px"><h3>キャッシュバックの振込先口座</h3>
      <p class="hint" style="margin-top:0">キャッシュバックの振込に使います。未登録の加盟店には振り込めません（振込データに入りません）。</p>
      @include('partials.bank-fields', ['bank' => $m->bank_account])
    </div>
    @if ($new)
      <div class="card form" style="margin-top:16px"><h3>本人確認・登記書類</h3>
        <p class="hint" style="margin-top:0">代理入力した内容は、Webからの申込と同じく審査（書類確認・審査・承認）に回ります。アカウントは承認時に発行されます。</p>
        @include('partials.identity-fields')
      </div>
    @endif
    <div class="card form" style="margin-top:16px">
      @if ($new)
        <label class="chk"><input type="checkbox" name="consent" value="1" @checked(old('consent'))> 申込者から加盟店規約への同意を取得済みです（同意書・メール等の記録を保管してください） <span class="req">*</span></label>
        @error('consent')<div class="err">{{ $message }}</div>@enderror
      @endif
      <div class="row"><button class="btn p" type="submit">{{ $new ? '代理入力して審査へ回す' : '保存する' }}</button>
        <a class="btn" href="{{ $new ? route('admin.merchants.index') : route('admin.merchants.show', $m) }}">キャンセル</a></div>
    </div>
  </form>
</x-app>
