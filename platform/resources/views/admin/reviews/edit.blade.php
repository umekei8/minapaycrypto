@php
    use App\Models\Merchant as M;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" :title="'申込内容の修正：'.$a->public_id" :crumbs="[['加盟店審査・変更申請', route('admin.reviews.index')], [$a->public_id, route('admin.reviews.show', $a)]]">
  <div class="alert i">申込者からの連絡（メールアドレスの誤り・既存ユーザーとの重複、店舗名の訂正など）に基づいて修正します。提出書類と規約への同意は変更できません。修正した項目名と理由が審査履歴に残ります。</div>
  <form method="post" action="{{ route('admin.reviews.update', $a) }}">@csrf @method('PUT')
    <div class="sec">
      <div class="card form"><h3>事業者</h3>
        <x-select name="business_type" label="法人／個人" :options="M::BUSINESS_TYPES" :value="$a->business_type" :required="true" />
        <x-field name="company" label="会社名・屋号" :value="$a->company" :required="true" maxlength="100" />
        <x-field name="representative" label="代表者名" :value="$a->representative" :required="true" maxlength="100" hint="発行時、最初のログインユーザー（オーナー）の名前になります。" />
        <x-field name="email" label="メールアドレス" type="email" :value="$a->email" :required="true" maxlength="255" hint="発行時、オーナーのログインIDになり、パスワード設定の案内を送ります。" />
        <x-field name="phone" label="電話番号" type="tel" :value="$a->phone" :required="true" maxlength="20" />
        <x-field name="postal_code" label="郵便番号" :value="$a->postal_code" placeholder="例：100-0001" maxlength="10" />
        <x-field name="address" label="店舗住所" :value="$a->address" :required="true" maxlength="200" />
      </div>
      <div class="card form"><h3>店舗・ご利用内容</h3>
        <x-field name="store_name" label="店舗名" :value="$a->store_name" :required="true" maxlength="100" />
        <x-select name="industry" label="業種" :options="M::INDUSTRIES" :value="$a->industry" :required="true" />
        <x-select name="usage" label="ご利用方法" :options="M::USAGES" :value="$a->usage" :required="true" />
        <x-field name="terminal_count" label="端末の台数" type="number" :value="$a->terminal_count" min="1" max="50" hint="端末を使う場合に入力します。発行時に出荷指示を出します。" />
        <x-select name="monthly_volume" label="月間の想定決済額" :options="\App\Models\MerchantApplication::VOLUMES" :value="$a->monthly_volume" />
        <x-field name="website" label="WebサイトURL" type="url" :value="$a->website" maxlength="255" />
      </div>
    </div>
    <div class="card form" style="margin-top:16px">
      <x-field name="reason" label="修正の理由（社内用）" :required="true" maxlength="255" placeholder="例：申込者からメールアドレス誤りの連絡（12/10 電話）" />
      <div class="row"><button class="btn p" type="submit">修正を保存する</button>
        <a class="btn" href="{{ route('admin.reviews.show', $a) }}">キャンセル</a></div>
    </div>
  </form>
</x-app>
