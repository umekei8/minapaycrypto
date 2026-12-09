{{-- Agent registration includes the merchant review: notice and required consent (web form and admin proxy entry). --}}
<div class="alert i" style="margin:0">代理店のご登録には、<b>加盟店審査</b>（代表者の本人確認書類の確認・反社会的勢力に該当しないことの確認・事業内容の確認）が同時に必要です。審査は、書類確認 → 審査 → 契約・アカウント発行の順に行います。</div>
<div class="agree"><label class="chk"><input type="checkbox" name="merchant_review" value="1" @checked(old('merchant_review'))> {{ $label ?? '代理店のご登録にあたり、加盟店審査をあわせて受けることに同意します' }} <span class="req">*</span></label>
  @error('merchant_review')<div class="err">{{ $message }}</div>@enderror</div>
