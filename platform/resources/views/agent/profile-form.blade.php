<x-app :portal="$portal" title="代理店情報の変更申請" :crumbs="[['代理店情報', route('agent.profile')]]">
  <div class="alert i">変更したい項目だけを書き換えて申請してください。運営の確認後に反映し、メールでお知らせします。</div>
  @error('change')<div class="alert err">{{ $message }}</div>@enderror
  <form class="card form" method="post" action="{{ route('agent.profile.change.store') }}" enctype="multipart/form-data">@csrf
    <h3 style="margin:0">代理店情報</h3>
    <x-field name="company" label="会社名・屋号" :value="$a->company" :required="true" maxlength="255" />
    <x-field name="representative" label="代表者" :value="$a->representative" :required="true" maxlength="100" />
    <x-field name="email" label="連絡先メール" type="email" :value="$a->email" :required="true" maxlength="255" hint="精算書・お知らせの送信先です。ログインに使うメールアドレスは変わりません。" />
    <x-field name="phone" label="電話番号" type="tel" :value="$a->phone" :required="true" maxlength="32" />
    <x-field name="postal_code" label="郵便番号" :value="$a->postal_code" placeholder="例：100-0001" maxlength="10" />
    <x-field name="address" label="住所" :value="$a->address" :required="true" maxlength="255" />
    <x-field name="invoice_registration_number" label="インボイス登録番号" :value="$a->invoice_registration_number" placeholder="例：T1234567890123" maxlength="20" hint="適格請求書発行事業者の場合に入力します（ハイフンや「T」は省略できます）。支払通知書に記載します。" />
    <h3 style="margin:8px 0 0">報酬の振込口座</h3>
    <p class="hint" style="margin:0">現在：{{ \App\Support\BankAccount::masked($a->bank_account) ?? '未登録' }}</p>
    <label class="chk"><input type="checkbox" name="change_bank" value="1" @checked(old('change_bank'))> 振込口座を登録・変更する</label>
    <div data-show-when="change_bank:1">@include('partials.bank-fields', ['bank' => []])</div>
    <div class="f"><label for="f-reason">変更の理由</label><textarea id="f-reason" name="reason" rows="3" maxlength="500" style="height:auto;padding:12px 16px">{{ old('reason') }}</textarea></div>
    <x-field name="document" label="確認書類" type="file" accept=".pdf,.jpg,.jpeg,.png" hint="会社名・屋号・代表者・振込口座を変更するときは必須です（登記事項証明書・本人確認書類、口座は通帳またはキャッシュカードの写しなど）。PDF・JPG・PNG、10MBまで。" />
    <div class="row"><button class="btn p" type="submit">申請する</button><a class="btn" href="{{ route('agent.profile') }}">キャンセル</a></div>
  </form>
</x-app>
