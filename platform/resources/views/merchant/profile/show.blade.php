@php
    use App\Models\Merchant as M;
    use App\Models\MerchantChangeRequest as C;
    $portal = \App\Support\Portal::Merchant;
    $req = $pending ? $pending->fields : [];
    $tag = fn ($f) => isset($req[$f]) ? ' <span class="b w">申請中</span>' : '';
@endphp
<x-app :portal="$portal" title="加盟店情報">
  <div class="alert i">審査で登録された内容です。変更は「変更を申請」から行い、運営の確認後に反映されます。申請中も決済はこれまでどおり使えます。</div>
  @error('change')<div class="alert err">{{ $message }}</div>@enderror
  @if ($isOwner && ! $pending)<div class="row" style="margin-bottom:12px"><span class="sp" style="flex:1"></span><a class="btn p" href="{{ route('merchant.profile.change') }}">変更を申請</a></div>@endif
  @if ($pending)
    <div class="alert w">{{ $pending->created_at->format('Y-m-d H:i') }} に申請した変更（{{ $pending->summary() }}）を運営が確認しています。
      @if ($isOwner)<form method="post" action="{{ route('merchant.profile.change.cancel', $pending) }}" data-confirm="変更申請を取り消す" style="display:inline">@csrf<button class="btn s" type="submit">申請を取り消す</button></form>@endif</div>
  @endif
  <div class="sec">
    <div class="card"><h3>事業者情報</h3><dl class="kv">
      <dt>加盟店コード</dt><dd>{{ $m->code }}</dd>
      <dt>法人／個人</dt><dd>{{ M::BUSINESS_TYPES[$m->business_type] ?? $m->business_type }}</dd>
      <dt>会社名・屋号</dt><dd>{{ $m->company }}{!! $tag('company') !!}</dd>
      <dt>代表者</dt><dd>{{ $m->representative }}{!! $tag('representative') !!}</dd>
      <dt>連絡先メール</dt><dd>{{ $m->email }}{!! $tag('email') !!}<br><span class="hint">請求書・お知らせの送信先です（ログインIDとは別です）。</span></dd>
      <dt>契約開始日</dt><dd>{{ $m->created_at->format('Y-m-d') }}</dd>
      <dt>紹介代理店</dt><dd>{{ $m->agent?->code ?? 'なし' }}</dd>
      <dt>振込先口座</dt><dd>{{ \App\Support\BankAccount::masked($m->bank_account) ?? '未登録' }}{!! $tag('bank_account') !!}<br><span class="hint">キャッシュバックの振込先です。</span></dd>
    </dl></div>
    <div class="card"><h3>店舗情報</h3><dl class="kv">
      <dt>店舗名</dt><dd>{{ $m->store_name }}{!! $tag('store_name') !!}</dd>
      <dt>業種</dt><dd>{{ M::INDUSTRIES[$m->industry] ?? $m->industry }}{!! $tag('industry') !!}</dd>
      <dt>ご利用方法</dt><dd>{{ M::USAGES[$m->usage] ?? $m->usage }}{!! $tag('usage') !!}</dd>
      <dt>住所</dt><dd>@if ($m->postal_code)〒{{ $m->postal_code }} @endif{{ $m->address }}{!! $tag('address') ?: $tag('postal_code') !!}</dd>
      <dt>電話番号</dt><dd>{{ $m->phone }}{!! $tag('phone') !!}</dd>
      <dt>ウェブサイト</dt><dd>{{ $m->website ?: '—' }}{!! $tag('website') !!}</dd>
    </dl>
    <p class="hint" style="margin-bottom:0">業種・ご利用方法（端末のみ／オンラインのみ／両方）も「変更を申請」から変えられます。</p></div>
  </div>
  @if ($history->isNotEmpty())
    <h2>申請履歴</h2>
    <div class="tw"><table><thead><tr><th>申請日</th><th>項目</th><th>状態</th><th>運営からのコメント</th></tr></thead><tbody>
      @foreach ($history as $h)
        <tr><td>{{ $h->created_at->format('Y-m-d') }}</td><td style="white-space:normal">{{ $h->summary() }}</td><td>{!! $h->badge() !!}</td><td style="white-space:normal">{{ $h->comment ?: '—' }}</td></tr>
      @endforeach
    </tbody></table></div>
  @endif
</x-app>
