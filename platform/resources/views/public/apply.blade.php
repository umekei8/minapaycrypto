@php
    use App\Models\Merchant as M;
    use App\Models\MerchantApplication as A;
    $usage = old('usage', $type === 'online' ? 'online' : 'both');
@endphp
<x-layouts.base :portal="$portal" title="加盟店お申込み">
<div style="padding:24px 16px">
  <div class="login" style="max-width:760px">
    <img class="lg" src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto">
    <h2 style="border:0;padding:0;text-align:center;margin:8px 0 18px">加盟店お申込み</h2>
    @if (! $terms)
      <div class="alert i">お申込みの受付は準備中です。開始までしばらくお待ちください。</div>
    @else
      @if ($errors->any())<div class="alert err" role="alert">入力内容を確認してください（{{ $errors->count() }}件）。書類のファイルは、もう一度選び直してください。</div>@endif
      <form class="form" style="margin:0 auto" method="post" action="{{ route('merchant.apply.store') }}" enctype="multipart/form-data">@csrf
        <input type="hidden" name="terms_version" value="{{ $terms->id }}">
        <div style="position:absolute;left:-9999px" aria-hidden="true"><label>確認用（入力しないでください）<input type="text" name="website_confirm" tabindex="-1" autocomplete="off"></label></div>
        <x-field name="agent_code" label="紹介者コード" :value="$ref" placeholder="例：A-001" maxlength="16" hint="紹介URLからお越しの場合は自動で入ります。紹介を受けた方はコードを入力してください（任意）。" />
        <div class="f"><label>ご利用方法 <span class="req">*</span></label>
          <div class="grid g2">
            <label class="card" style="margin:0;cursor:pointer"><input type="radio" name="usage" value="both" @checked($usage === 'both') data-usage> <b>端末あり</b><br><span class="hint">店頭で決済端末＋オンライン決済</span></label>
            <label class="card" style="margin:0;cursor:pointer"><input type="radio" name="usage" value="online" @checked($usage === 'online') data-usage> <b>オンラインのみ</b><br><span class="hint">メールリンク・請求書・HTMLタグ・API</span></label>
          </div>
          @error('usage')<div class="err">{{ $message }}</div>@enderror
        </div>
        <x-select name="business_type" label="法人／個人" :options="M::BUSINESS_TYPES" :required="true" />
        <x-field name="company" label="会社名・屋号" :required="true" maxlength="100" />
        <x-field name="store_name" label="店舗名" :required="true" maxlength="100" />
        <x-select name="industry" label="業種" :options="M::INDUSTRIES" :required="true" />
        <x-field name="representative" label="代表者名" :required="true" maxlength="100" />
        <x-field name="email" label="メールアドレス" type="email" :required="true" maxlength="255" autocomplete="email" hint="審査結果のお知らせと、ログイン用のご案内をお送りします。" />
        <x-field name="phone" label="電話番号" type="tel" :required="true" maxlength="20" autocomplete="tel" />
        <x-field name="postal_code" label="郵便番号" placeholder="例：100-0001" maxlength="8" autocomplete="postal-code" />
        <x-field name="address" label="店舗住所" :required="true" maxlength="200" />
        <x-field name="website" label="ウェブサイト" type="url" maxlength="255" placeholder="https://" />
        <x-select name="monthly_volume" label="月間の想定決済額" :options="A::VOLUMES" />
        <div data-terminal-count @if ($usage === 'online') hidden @endif>
          <x-field name="terminal_count" label="端末の台数" type="number" :value="1" min="1" max="50" hint="端末ありの場合に入力してください。" />
        </div>
        <x-field name="identity" label="本人確認書類" type="file" :required="true" accept=".pdf,.jpg,.jpeg,.png" hint="運転免許証・マイナンバーカード（表面）など。PDF・JPG・PNG、10MBまで。" />
        <x-field name="registration" label="開業届・登記事項証明書" type="file" :required="true" accept=".pdf,.jpg,.jpeg,.png" hint="法人は登記事項証明書、個人事業主は開業届の控え。PDF・JPG・PNG、10MBまで。" />
        <div class="agree"><label class="chk"><input type="checkbox" name="consent" value="1" @checked(old('consent'))> <a href="{{ route('terms.merchant') }}" target="_blank" rel="noopener">加盟店規約</a>（{{ $terms->version }}）に同意します <span class="req">*</span></label>
          @error('consent')<div class="err">{{ $message }}</div>@enderror @error('terms_version')<div class="err">{{ $message }}</div>@enderror</div>
        <p class="hint" style="margin:0">同意した規約の版と日時を記録します。</p>
        <button class="btn p w" style="height:46px" type="submit">申し込む</button>
      </form>
      <script>
        document.querySelectorAll('[data-usage]').forEach(r => r.addEventListener('change', () => {
          document.querySelector('[data-terminal-count]').hidden = document.querySelector('[data-usage]:checked').value === 'online';
        }));
      </script>
    @endif
  </div>
</div>
</x-layouts.base>
