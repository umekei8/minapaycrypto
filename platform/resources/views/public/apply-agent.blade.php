@php
    use App\Models\Agent as AG;
    $yen = fn ($n) => '¥'.number_format($n);
@endphp
<x-layouts.base :portal="$portal" title="代理店お申込み">
<div style="padding:24px 16px">
  <div class="login" style="max-width:760px">
    <img class="lg" src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto">
    <h2 style="border:0;padding:0;text-align:center;margin:8px 0 18px">代理店お申込み</h2>
    @if (! $terms)
      <div class="alert i">お申込みの受付は準備中です。開始までしばらくお待ちください。</div>
    @else
      @if ($errors->any())<div class="alert err" role="alert">入力内容を確認してください（{{ $errors->count() }}件）。書類のファイルは、もう一度選び直してください。</div>@endif
      <form class="form" style="margin:0 auto" method="post" action="{{ route('agent.apply.store') }}" enctype="multipart/form-data">@csrf
        <input type="hidden" name="terms_version" value="{{ $terms->id }}">
        <div style="position:absolute;left:-9999px" aria-hidden="true"><label>確認用（入力しないでください）<input type="text" name="website_confirm" tabindex="-1" autocomplete="off"></label></div>
        <x-field name="referrer_code" label="紹介者コード" :value="$ref" placeholder="例：A-001" maxlength="16" hint="紹介URLからお越しの場合は自動で入ります。紹介を受けた方はコードを入力してください（任意）。" />
        <x-select name="agent_rank_id" label="希望ランク" :required="true"
          :options="$ranks->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name.'（加盟金 '.$yen($r->termsOn()?->join_fee ?? 0).'・月額 '.$yen($r->termsOn()?->monthly_fee ?? 0).'・税込）'])->all()" />
        <x-select name="business_type" label="法人／個人" :options="AG::BUSINESS_TYPES" :required="true" />
        <x-field name="company" label="会社名・屋号" :required="true" maxlength="100" />
        <x-field name="representative" label="代表者名" :required="true" maxlength="100" />
        <x-field name="email" label="メールアドレス" type="email" :required="true" maxlength="255" autocomplete="email" hint="審査結果のお知らせと、ログイン用のご案内をお送りします。" />
        <x-field name="phone" label="電話番号" type="tel" :required="true" maxlength="20" autocomplete="tel" />
        <x-field name="postal_code" label="郵便番号" placeholder="例：100-0001" maxlength="8" autocomplete="postal-code" />
        <x-field name="address" label="住所" :required="true" maxlength="200" />
        <x-field name="identity" label="本人確認書類" type="file" :required="true" accept=".pdf,.jpg,.jpeg,.png" hint="代表者の運転免許証・マイナンバーカード（表面）など。PDF・JPG・PNG、10MBまで。" />
        <x-field name="registration" label="登記事項証明書（法人）" type="file" accept=".pdf,.jpg,.jpeg,.png" hint="法人の場合は必須です。PDF・JPG・PNG、10MBまで。" />
        <div class="agree"><label class="chk"><input type="checkbox" name="consent" value="1" @checked(old('consent'))> <a href="{{ route('terms.agent') }}" target="_blank" rel="noopener">代理店規約</a>（{{ $terms->version }}）に同意します <span class="req">*</span></label>
          @error('consent')<div class="err">{{ $message }}</div>@enderror @error('terms_version')<div class="err">{{ $message }}</div>@enderror</div>
        <p class="hint" style="margin:0">同意した規約の版と日時を記録します。ランクは審査で決定します。</p>
        <button class="btn p w" style="height:46px" type="submit">申し込む</button>
      </form>
    @endif
  </div>
</div>
</x-layouts.base>
