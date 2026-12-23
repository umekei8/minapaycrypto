@php
    use App\Models\Agent as A;
    $portal = \App\Support\Portal::Admin;
    $new = ! $a->exists;
@endphp
<x-app :portal="$portal" :title="$new ? '代理店の代理登録' : '代理店情報の編集：'.$a->code" :crumbs="$new ? [['代理店管理', route('admin.agents.index')]] : [['代理店管理', route('admin.agents.index')], [$a->code, route('admin.agents.show', $a)]]">
  @if ($new)<div class="alert i">代理店の申込内容を、運営が代わりに入力します。送信すると申込として受け付け、代理店審査と加盟店審査に回ります（入力したメールアドレスに申込受付のメールが届きます）。加盟店審査の承認後、代理店審査のステップ3で代理店コードを発行します。</div>@endif
  <form method="post" @if ($new) enctype="multipart/form-data" @endif action="{{ $new ? route('admin.agents.store') : route('admin.agents.update', $a) }}">@csrf @unless ($new) @method('PUT') @endunless
    <div class="sec">
      <div class="card form"><h3>事業者</h3>
        <x-select name="business_type" label="法人／個人" :options="A::BUSINESS_TYPES" :value="$a->business_type" :required="true" />
        <x-field name="company" label="会社名・屋号" :value="$a->company" :required="true" maxlength="255" />
        <x-field name="representative" label="代表者名" :value="$a->representative" :required="true" maxlength="100" :hint="$new ? '最初のログインユーザー（オーナー）の名前になります。' : null" />
        <x-field name="email" label="メールアドレス" type="email" :value="$a->email" :required="true" maxlength="255" :hint="$new ? 'オーナーのログインIDになり、パスワード設定の案内を送ります。' : '代理店への連絡先です（ログインIDは変わりません）。'" />
        <x-field name="phone" label="電話番号" type="tel" :value="$a->phone" :required="true" maxlength="32" />
        <x-field name="postal_code" label="郵便番号" :value="$a->postal_code" placeholder="例：100-0001" maxlength="10" />
        <x-field name="address" label="住所" :value="$a->address" :required="true" maxlength="255" />
        <x-field name="invoice_registration_number" label="インボイス登録番号" :value="$a->invoice_registration_number" placeholder="例：T1234567890123" maxlength="20" hint="適格請求書発行事業者の場合。支払通知書に記載します。" />
      </div>
      <div class="card form"><h3>契約</h3>
        <x-select name="agent_rank_id" label="ランク" :options="$ranks->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name])->all()" :value="$a->agent_rank_id" :required="true" hint="報酬の料率・月額費用は「料率・ランクマスタ」のランクの値を使います。" />
        <x-field name="referrer_code" label="紹介元の代理店コード" :value="old('referrer_code', $a->referrer?->code)" placeholder="例：A-001" hint="この代理店を紹介した代理店がいれば入力します（紹介報酬の対象）。" />
        <h3 style="margin-top:8px">報酬の振込先口座</h3>
        @php($bank = $a->bank_account ?? [])
        <x-field name="bank_name" label="金融機関名" :value="$bank['bank'] ?? null" maxlength="50" placeholder="例：みなと銀行" hint="報酬の振込に使います。未登録の代理店には報酬を振り込めません。" />
        <x-field name="bank_code" label="金融機関コード（4桁）" :value="$bank['bank_code'] ?? null" inputmode="numeric" maxlength="4" />
        <x-field name="bank_branch" label="支店名" :value="$bank['branch'] ?? null" maxlength="50" />
        <x-field name="branch_code" label="支店コード（3桁）" :value="$bank['branch_code'] ?? null" inputmode="numeric" maxlength="3" />
        <x-select name="bank_type" label="口座種別" :options="A::BANK_TYPES" :value="$bank['type'] ?? null" />
        <x-field name="bank_number" label="口座番号（7桁）" :value="$bank['number'] ?? null" inputmode="numeric" maxlength="10" />
        <x-field name="bank_holder" label="口座名義（カナ）" :value="$bank['holder'] ?? null" maxlength="60" placeholder="例：カ）リンクパートナーズ" />
      </div>
    </div>
    @if ($new)
      @php($usage = old('usage', 'both'))
      <div class="card form" style="margin-top:16px"><h3>加盟店としての情報（加盟店審査）</h3>
        <p class="hint" style="margin-top:0">代理店は加盟店としても登録します。上の事業者情報とこの店舗情報で加盟店審査を作成し、承認後は加盟店管理画面から代理店の機能を使います。すでに加盟店の事業者は、加盟店管理画面の「代理店に申し込む」から申し込んでもらってください。</p>
        <x-select name="usage" label="ご利用方法" :options="['both' => '端末あり（店頭＋オンライン）', 'online' => 'オンラインのみ']" :value="$usage" :required="true" />
        <x-field name="store_name" label="店舗名" :required="true" maxlength="100" />
        <x-select name="industry" label="業種" :options="\App\Models\Merchant::INDUSTRIES" :required="true" />
        <x-field name="website" label="ウェブサイト" type="url" maxlength="255" placeholder="https://" />
        <x-select name="monthly_volume" label="月間の想定決済額" :options="\App\Models\MerchantApplication::VOLUMES" />
        <x-field name="terminal_count" label="端末の台数" type="number" :value="1" min="1" max="50" hint="端末ありの場合に入力します。" />
      </div>
      <div class="card form" style="margin-top:16px"><h3>本人確認・登記書類</h3>
        <p class="hint" style="margin-top:0">代理入力した内容は、Webからの申込と同じく審査（書類確認・審査・承認）に回ります。アカウントは承認時に発行されます。</p>
        @include('partials.identity-fields')
      </div>
    @endif
    <div class="card form" style="margin-top:16px">
      @if ($new)
        <label class="chk"><input type="checkbox" name="consent" value="1" @checked(old('consent'))> 代理店から代理店規約・契約への同意を取得済みです（契約書等の記録を保管してください） <span class="req">*</span></label>
        @error('consent')<div class="err">{{ $message }}</div>@enderror
        @include('partials.merchant-review-consent', ['label' => '代理店から、加盟店審査をあわせて受けることへの同意を取得済みです（同意の記録を保管してください）'])
      @endif
      <div class="row"><button class="btn p" type="submit">{{ $new ? '代理入力して審査へ回す' : '保存する' }}</button>
        <a class="btn" href="{{ $new ? route('admin.agents.index') : route('admin.agents.show', $a) }}">キャンセル</a></div>
    </div>
  </form>
</x-app>
