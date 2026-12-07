<x-app :portal="$portal" title="請求書の発行元" :crumbs="[['利用料の月次請求', route('admin.fee-invoices.index')]]">
  <form class="card form" method="post" action="{{ route('admin.fee-invoices.issuer.update') }}" style="max-width:720px">@csrf @method('PUT')
    <x-field name="company" label="会社名" :value="$issuer['company']" :required="true" />
    <div class="sec"><x-field name="postal" label="郵便番号" :value="$issuer['postal']" :required="true" placeholder="123-4567" /><x-field name="registration_number" label="登録番号（適格請求書発行事業者）" :value="$issuer['registration_number']" :required="true" placeholder="T1234567890123" /></div>
    <x-field name="address" label="住所" :value="$issuer['address']" :required="true" />
    <div class="f"><label for="f-bank">振込先口座 <span class="req">*</span></label><textarea id="f-bank" name="bank" maxlength="200" required placeholder="○○銀行 ○○支店 普通 1234567 カ）○○">{{ old('bank', $issuer['bank']) }}</textarea>@error('bank')<div class="err">{{ $message }}</div>@enderror</div>
    <div class="row"><button class="btn p" type="submit">保存する</button><a class="btn" href="{{ route('admin.fee-invoices.index') }}">戻る</a></div>
    <p class="hint" style="margin:0">ここで変えた内容は、これから発行する請求書に使います。発行済みの請求書は発行時の内容のままです。</p>
  </form>
</x-app>
