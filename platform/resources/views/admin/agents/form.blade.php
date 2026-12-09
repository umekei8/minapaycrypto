@php
    use App\Models\Agent as A;
    $portal = \App\Support\Portal::Admin;
    $new = ! $a->exists;
@endphp
<x-app :portal="$portal" :title="$new ? '代理店の代理登録' : '代理店情報の編集：'.$a->code" :crumbs="$new ? [['代理店管理', route('admin.agents.index')]] : [['代理店管理', route('admin.agents.index')], [$a->code, route('admin.agents.show', $a)]]">
  @if ($new)<div class="alert i">契約済みの代理店を、運営が代わりに登録します。登録するとすぐに利用できる状態になり、入力したメールアドレスにパスワード設定の案内メールが届きます。</div>@endif
  <form method="post" @if ($new) enctype="multipart/form-data" @endif action="{{ $new ? route('admin.agents.store') : route('admin.agents.update', $a) }}">@csrf @unless ($new) @method('PUT') @endunless
    <div class="sec">
      <div class="card form"><h3>事業者</h3>
        <x-select name="business_type" label="法人／個人" :options="A::BUSINESS_TYPES" :value="$a->business_type" :required="true" />
        <x-field name="company" label="会社名・屋号" :value="$a->company" :required="true" maxlength="255" />
        <x-field name="representative" label="代表者名" :value="$a->representative" :required="true" maxlength="100" :hint="$new ? '最初のログインユーザー（オーナー）の名前になります。' : null" />
        <x-field name="email" label="メールアドレス" type="email" :value="$a->email" :required="true" maxlength="255" :hint="$new ? 'オーナーのログインIDになり、パスワード設定の案内を送ります。' : '代理店への連絡先です（ログインIDは変わりません）。'" />
        <x-field name="phone" label="電話番号" type="tel" :value="$a->phone" :required="true" maxlength="32" />
        <x-field name="postal_code" label="郵便番号" :value="$a->postal_code" placeholder="例：100-0001" maxlength="8" />
        <x-field name="address" label="住所" :value="$a->address" :required="true" maxlength="255" />
        <x-field name="invoice_registration_number" label="インボイス登録番号" :value="$a->invoice_registration_number" placeholder="例：T1234567890123" maxlength="14" hint="適格請求書発行事業者の場合。支払通知書に記載します。" />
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
        <x-field name="bank_number" label="口座番号（7桁）" :value="$bank['number'] ?? null" inputmode="numeric" maxlength="7" />
        <x-field name="bank_holder" label="口座名義（カナ）" :value="$bank['holder'] ?? null" maxlength="60" placeholder="例：カ）リンクパートナーズ" />
      </div>
    </div>
    @if ($new)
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
