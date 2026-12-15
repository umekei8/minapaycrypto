{{--
  A terms document to read before agreeing: the body in a scroll box; the consent checkbox opens only once the
  box was scrolled to the end or the full text was opened. "{$name}_read" tells the server it was read.
  Needs: $terms (TermsVersion), $label (e.g. 加盟店規約), $name (checkbox name), $text (consent sentence), $url (full text).
--}}
<div class="terms-read" data-terms>
  <div class="row" style="justify-content:space-between;align-items:baseline;flex-wrap:wrap">
    <b>{{ $label }}（{{ $terms->version }}・{{ $terms->effective_at->format('Y年n月j日') }} 施行）</b>
    <a href="{{ $url }}" target="_blank" rel="noopener" data-terms-open>別のタブで全文を開く</a>
  </div>
  <div data-terms-box tabindex="0" role="document" aria-label="{{ $label }}"
    style="max-height:280px;overflow:auto;border:1px solid var(--line,#ddd);border-radius:8px;padding:12px 14px;margin:6px 0;white-space:pre-wrap;font-size:13px;line-height:1.7;background:#fff">{{ $terms->body }}</div>
  <div class="hint" data-terms-note>{{ $label }}を最後までスクロールする（または全文を開く）と、同意のチェックができるようになります。</div>
  <input type="hidden" name="{{ $name }}_read" value="{{ old($name.'_read') }}" data-terms-flag>
  <div class="agree"><label class="chk"><input type="checkbox" name="{{ $name }}" value="1" data-terms-consent @checked(old($name)) @disabled(! old($name.'_read'))> {{ $text }} <span class="req">*</span></label>
    @error($name)<div class="err">{{ $message }}</div>@enderror
    @error($name.'_read')<div class="err">{{ $message }}</div>@enderror</div>
  <noscript><div class="alert w">同意のチェックには JavaScript を有効にしてください。</div></noscript>
</div>
