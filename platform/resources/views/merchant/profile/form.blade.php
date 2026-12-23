@php($portal = \App\Support\Portal::Merchant)
<x-app :portal="$portal" title="加盟店情報の変更申請" :crumbs="[['加盟店情報', route('merchant.profile')]]">
  <div class="alert i">変更したい項目だけを書き換えて申請してください。運営の確認後に反映し、メールでお知らせします。</div>
  @error('change')<div class="alert err">{{ $message }}</div>@enderror
  <form class="card form" method="post" action="{{ route('merchant.profile.change.store') }}" enctype="multipart/form-data">@csrf
    <h3 style="margin:0">店舗情報</h3>
    <x-field name="store_name" label="店舗名" :value="$m->store_name" :required="true" maxlength="255" />
    <x-field name="postal_code" label="郵便番号" :value="$m->postal_code" placeholder="例：100-0001" maxlength="10" />
    <x-field name="address" label="住所" :value="$m->address" :required="true" maxlength="255" />
    <x-field name="phone" label="電話番号" type="tel" :value="$m->phone" :required="true" maxlength="32" />
    <x-field name="website" label="ウェブサイト" type="url" :value="$m->website" maxlength="255" />
    <x-select name="industry" label="業種" :options="\App\Models\Merchant::INDUSTRIES" :value="$m->industry" :required="true" />
    <h3 style="margin:8px 0 0">ご利用方法（プラン）</h3>
    <x-select name="usage" label="ご利用方法" :options="\App\Models\Merchant::USAGES" :value="$m->usage" :required="true"
      hint="端末の利用をやめる・オンライン決済を始めるなど、契約はそのまま（紹介代理店も変わりません）ご利用方法だけを変えられます。端末をやめる場合、端末の停止・返却は運営からご案内します。" />
    @php([$onlineInitial, $onlineMonthly] = \App\Services\Merchants\OnlineFees::priceTexts())
    @if ($m->usage !== 'online')
      <div class="alert i" data-show-when="usage:online" hidden data-usage-online-fee>
        <b>「オンラインのみ」は月額 {{ $onlineMonthly }}（税込）の費用がかかります。</b>変更が承認された月から、毎月のプラットフォーム利用料の請求書に含めてご請求します（承認された月も1か月分）。
        プランの変更では、初期費用（{{ $onlineInitial }}）はかかりません。「端末＋オンライン」「端末のみ」は月額0円です。</div>
    @else
      <div class="alert i" data-show-when="usage:both,terminal" hidden data-usage-online-stop>「オンラインのみ」の月額費用（{{ $onlineMonthly }}）は、変更が承認された月の分までご請求し、翌月からはかかりません。</div>
    @endif
    @if ($activeTerminals > 0 && $m->usage !== 'online')
      <div class="alert w" data-show-when="usage:online" hidden data-usage-online-warning>
        <b>ご利用中の端末が{{ $activeTerminals }}台あります。</b>「オンラインのみ」に変更しても、承認と同時に端末が止まることはありません。
        運営から端末の停止・返却の方法をご案内し、停止するまでは端末での決済もこれまでどおり使えます。
        端末を引き続き使う場合は「端末＋オンライン」を選んでください。</div>
    @endif
    <h3 style="margin:8px 0 0">事業者情報</h3>
    <x-field name="company" label="会社名・屋号" :value="$m->company" :required="true" maxlength="255" />
    <x-field name="representative" label="代表者" :value="$m->representative" :required="true" maxlength="100" />
    <x-field name="email" label="連絡先メール" type="email" :value="$m->email" :required="true" maxlength="255" hint="請求書・お知らせの送信先です。ログインに使うメールアドレスは変わりません。" />
    <h3 style="margin:8px 0 0">キャッシュバックの振込先口座</h3>
    <p class="hint" style="margin:0">現在：{{ \App\Support\BankAccount::masked($m->bank_account) ?? '未登録' }}</p>
    <label class="chk"><input type="checkbox" name="change_bank" value="1" @checked(old('change_bank'))> 振込先口座を登録・変更する</label>
    <div data-show-when="change_bank:1">@include('partials.bank-fields', ['bank' => []])</div>
    <div class="f"><label for="f-reason">変更の理由</label><textarea id="f-reason" name="reason" rows="3" maxlength="500" style="height:auto;padding:12px 16px">{{ old('reason') }}</textarea></div>
    <x-field name="document" label="確認書類" type="file" accept=".pdf,.jpg,.jpeg,.png" hint="会社名・屋号・代表者・振込先口座を変更するときは必須です（登記事項証明書・本人確認書類、口座は通帳またはキャッシュカードの写しなど）。PDF・JPG・PNG、10MBまで。" />
    <div class="row"><button class="btn p" type="submit">申請する</button><a class="btn" href="{{ route('merchant.profile') }}">キャンセル</a></div>
  </form>
</x-app>
