@php
    use App\Models\Merchant as M;
    use App\Models\MerchantChangeRequest as C;
    $portal = \App\Support\Portal::Merchant;
    $req = $pending ? $pending->fields : [];
    // A field with a pending change: the badge and the requested new value under the current one.
    $tag = fn ($f) => isset($req[$f]) ? ' <span class="b w">申請中</span><span class="req-new">申請中の新しい値：'
        .e(C::display($f, $req[$f][1]) ?? '（空欄）').'</span>' : '';
@endphp
<x-app :portal="$portal" title="加盟店情報">
  <link rel="stylesheet" href="{{ asset('css/portal-extra.css') }}?v={{ filemtime(public_path('css/portal-extra.css')) }}">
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
      <dt>ご利用方法</dt><dd>{{ M::USAGES[$m->usage] ?? $m->usage }}{!! $tag('usage') !!}
        @php([$onlineInitial, $onlineMonthly] = \App\Services\Merchants\OnlineFees::priceTexts())
        <br><span class="hint" data-plan-fees>@if ($m->usage === 'online')
          初期費用 {{ $onlineInitial }}・月額 {{ $onlineMonthly }}（税込）@if ($m->online_fees_from)・月額は{{ $m->online_fees_from->format('Y年n月') }}分から@else・月額は運営からのご案内後にご請求します@endif
          @if ($m->liveBlocked())<br><b>初期費用のお支払い待ちです（本番の決済はご入金の確認後に使えます）。</b>@endif
        @else初期費用 0円・月額 0円（端末代金は別途）@if ($m->online_fees_until && $m->online_fees_until->gte(today()->startOfMonth()))・オンラインのみの月額は{{ $m->online_fees_until->format('Y年n月') }}分まで@endif @endif</span></dd>
      <dt>住所</dt><dd>@if ($m->postal_code)〒{{ $m->postal_code }} @endif{{ $m->address }}{!! $tag('postal_code') !!}{!! $tag('address') !!}</dd>
      <dt>電話番号</dt><dd>{{ $m->phone }}{!! $tag('phone') !!}</dd>
      <dt>ウェブサイト</dt><dd>{{ $m->website ?: '—' }}{!! $tag('website') !!}</dd>
    </dl>
    <p class="hint" style="margin-bottom:0">業種・ご利用方法（端末のみ／オンラインのみ／両方）も「変更を申請」から変えられます。</p></div>
  </div>
  <div class="card" id="map"><h3>地図への掲載・店舗の位置</h3>
    <p class="hint">今後公開する「みなペイ Crypto が使えるお店マップ」のための情報です。掲載するかどうかは選べます（初期設定は掲載しない）。</p>
    <dl class="kv">
      <dt>位置（緯度・経度）</dt><dd>
        @if ($m->latitude !== null)
          {{ $m->latitude }}, {{ $m->longitude }}（{{ $m->location_source === 'manual' ? '手動で設定' : '住所から自動取得' }}）
          <a href="https://www.google.com/maps/search/?api=1&query={{ $m->latitude }},{{ $m->longitude }}" target="_blank" rel="noopener">地図で確認</a>
        @else
          住所から自動で取得します（取得まで数十分かかることがあります）。
        @endif</dd>
    </dl>
    @if ($isOwner)
      <form class="form" method="post" action="{{ route('merchant.profile.map') }}">@csrf
        <label class="chk"><input type="checkbox" name="map_listed" value="1" @checked(old('map_listed', $m->map_listed))> お店マップに掲載する（店舗名・住所・業種・紹介文・営業時間・位置）</label>
        <x-field name="map_description" label="紹介文（任意）" :value="$m->map_description" maxlength="200" placeholder="例：駅前のカフェです。全メニュー暗号資産でお支払いいただけます。" />
        <x-field name="map_hours" label="営業時間（任意）" :value="$m->map_hours" maxlength="100" placeholder="例：10:00〜19:00（水曜定休）" />
        <div class="row">
          <x-field name="latitude" label="緯度（位置がずれている場合だけ）" :value="$m->latitude" inputmode="decimal" placeholder="例：35.6812362" />
          <x-field name="longitude" label="経度" :value="$m->longitude" inputmode="decimal" placeholder="例：139.7671248" />
        </div>
        <p class="hint">Googleマップで店舗の場所を長押しすると、緯度・経度が表示されます。住所を変更すると、位置は新しい住所から取り直します。</p>
        <button class="btn p" type="submit">保存する</button>
      </form>
    @endif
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
