@php
    use App\Models\MerchantInvoice as I;
    $portal = \App\Support\Portal::Merchant;
    $editing = $invoice->exists;
    $lines = old('lines', $invoice->lines ?: []);
    if (! $lines) $lines = [['description' => '', 'quantity' => 1, 'unit_price' => '', 'tax_rate' => '10']];
    $rateSelect = fn ($i, $v) => collect(I::TAX_RATES)->map(fn ($l, $k) => '<option value="'.$k.'"'.((string) $v === (string) $k ? ' selected' : '').'>'.e($l).'</option>')->implode('');
@endphp
<x-app :portal="$portal" :title="$editing ? '請求書の編集（下書き）' : '請求書の作成'" :crumbs="[['請求書決済', route('merchant.invoices.index')]]">
  <link rel="stylesheet" href="{{ asset('css/portal-extra.css') }}?v={{ filemtime(public_path('css/portal-extra.css')) }}">
  <form method="post" action="{{ $editing ? route('merchant.invoices.update', $invoice) : route('merchant.invoices.store') }}" data-inv-form>@csrf
    @if ($editing) @method('PUT') @endif
    <div class="sec">
      <div class="card"><h3>宛先</h3><div class="form">
        <x-field name="customer_name" label="会社名・氏名" :required="true" maxlength="100" :value="$invoice->customer_name" />
        <x-select name="honorific" label="敬称" :options="array_combine(I::HONORIFICS, I::HONORIFICS)" :value="$invoice->honorific" :required="true" />
        <x-field name="customer_contact" label="ご担当者（任意）" maxlength="60" :value="$invoice->customer_contact" />
        <x-field name="customer_email" type="email" label="メールアドレス（請求書の送付先）" :required="true" maxlength="254" :value="$invoice->customer_email" />
        <x-select name="locale" label="メールの言語" :options="['ja' => '日本語', 'en' => 'English']" :value="$invoice->locale ?: 'ja'" :required="true" hint="お客様に届くメールと、開いたときの請求書ページの言語です。" />
        <x-field name="customer_address" label="住所（任意）" maxlength="200" :value="$invoice->customer_address" />
      </div></div>
      <div class="card"><h3>条件</h3><div class="form">
        <x-field name="title" label="件名" :required="true" maxlength="100" :value="$invoice->title" placeholder="例：ケータリング（12/20 忘年会）" />
        <x-field name="issued_on" type="date" label="発行日" :value="$invoice->issued_on?->format('Y-m-d')" hint="空欄なら発行した日になります。" />
        <x-field name="due_on" type="date" label="支払期限" :required="true" :value="$invoice->due_on?->format('Y-m-d')" />
        <x-field name="registration_number" label="インボイス登録番号（任意）" maxlength="20" :value="$invoice->registration_number" placeholder="T + 13桁" hint="適格請求書発行事業者の場合に入力してください（ハイフンや「T」は省略できます）。次回から自動で入ります。" />
        <div class="f"><label for="f-notes">備考（任意）</label><textarea id="f-notes" name="notes" maxlength="1000">{{ old('notes', $invoice->notes) }}</textarea>
          @error('notes')<div class="err">{{ $message }}</div>@enderror</div>
      </div></div>
    </div>
    <div class="card"><h3>明細</h3>
      <div class="row" style="margin-bottom:8px">
        <x-select name="price_mode" label="単価の入力" :options="I::PRICE_MODES" :value="$invoice->price_mode" :required="true" />
      </div>
      @error('lines')<div class="alert err">{{ $message }}</div>@enderror
      @if ($errors->has('lines.*'))<div class="alert err">明細の入力内容を確認してください。@foreach (collect($errors->get('lines.*'))->flatten()->unique()->take(3) as $m)<br>{{ $m }}@endforeach</div>@endif
      <div class="tw inv-tw"><table class="inv-lines">
        <thead><tr><th style="width:44%">品目</th><th class="n">数量</th><th class="n">単価（円）</th><th>税率</th><th class="n">金額</th><th></th></tr></thead>
        <tbody data-lines>
        @foreach ($lines as $i => $l)
          <tr data-line><td class="c-desc" data-label="品目"><input aria-label="品目" name="lines[{{ $i }}][description]" value="{{ $l['description'] ?? '' }}" maxlength="100" style="width:100%"></td>
            <td class="n c-qty" data-label="数量"><input aria-label="数量" name="lines[{{ $i }}][quantity]" value="{{ $l['quantity'] ?? 1 }}" inputmode="numeric" style="width:70px;text-align:right"></td>
            <td class="n c-price" data-label="単価（円）"><input aria-label="単価" name="lines[{{ $i }}][unit_price]" value="{{ $l['unit_price'] ?? '' }}" inputmode="numeric" style="width:110px;text-align:right"></td>
            <td class="c-rate" data-label="税率"><select aria-label="税率" name="lines[{{ $i }}][tax_rate]">{!! $rateSelect($i, $l['tax_rate'] ?? '10') !!}</select></td>
            <td class="n c-amt" data-label="金額" data-amount>—</td><td class="c-del"><button type="button" class="btn s" data-remove-line aria-label="この行を削除"><span aria-hidden="true">×</span><span class="inv-del-label"> 削除</span></button></td></tr>
        @endforeach
        </tbody>
      </table></div>
      <div class="row" style="margin-top:8px;align-items:flex-start">
        <button type="button" class="btn s" data-add-line>＋ 行を追加</button>
        <span class="sp"></span>
        <dl class="kv" style="grid-template-columns:auto auto;min-width:260px;margin:0" data-totals>
          <dt>小計（税抜）</dt><dd class="n" data-subtotal>—</dd>
          <dt>消費税</dt><dd class="n" data-tax>—</dd>
          <dt><b>合計（税込）</b></dt><dd class="n"><b data-total>—</b></dd>
        </dl>
      </div>
      <p class="hint">消費税は税率ごとに合計してから計算し、円未満は切り捨てます（インボイス制度の計算方法）。8% の品目には「※ 軽減税率対象」と表示します。</p>
    </div>
    <div class="row">
      <button class="btn" type="submit" name="action" value="draft">下書き保存</button>
      <button class="btn p" type="submit" name="action" value="issue" data-confirm="請求書を発行し、お客様にメールで送りますか？発行後は内容を変更できません。">発行してメール送信</button>
    </div>
  </form>
</x-app>
