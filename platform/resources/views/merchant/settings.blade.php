@php
    use App\Models\Merchant as M;
    $portal = \App\Support\Portal::Merchant;
    $mode = old('payment_mode', $m->payment_mode);
    $payer = old('fee_payer', $m->fee_payer);
    $enabled = old('enabled_currencies', (array) $m->enabled_currencies);
    $MODES = ['speed' => '送金を検知した時点で完了。最速ですが、BTC などでは送金が取り消されるリスクがあります。',
        'normal' => '1承認で完了。速度と安全性のバランス型です。',
        'security' => '通貨ごとに、取り消されないとされる承認数で完了します。'];
    $PAYERS = ['merchant' => 'お客様は商品代金ぶんの暗号資産を送ります。利用料は月末に締めて円で請求します。',
        'customer' => 'お客様は「商品代金＋利用料」ぶんの暗号資産を送ります。お客様の画面やレシートにはお支払い金額だけを表示し、利用料の内訳は表示しません。この場合も利用料は月末に円で請求します。'];
@endphp
<x-app :portal="$portal" title="設定">
  @unless ($isOwner)<div class="alert i">設定の変更は、オーナー権限のユーザーだけが行えます。</div>@endunless
  @if ($errors->any() && ! $errors->hasAny(['seal', 'notify_email']))<div class="alert err">{{ $errors->first() }}</div>@endif
  <form method="post" action="{{ route('merchant.settings.update') }}">@csrf @method('PUT')
    <fieldset @disabled(! $isOwner) style="border:0;padding:0;margin:0">
      <div class="card"><h3>決済モード</h3>
        @foreach (M::PAYMENT_MODES as $k => $l)
          <label style="display:flex;gap:10px;padding:12px;border:1px solid var(--line);border-radius:8px;margin-bottom:8px;cursor:pointer"><input type="radio" name="payment_mode" value="{{ $k }}" @checked($mode === $k)><span><b>{{ $l }}モード</b><br><span class="hint">{{ $MODES[$k] }}</span></span></label>
        @endforeach
        <p class="hint" style="margin-bottom:0">承認待ちの決済は取引管理で追跡できます。</p>
      </div>
      <div class="card" style="margin-top:16px"><h3>プラットフォーム利用料の負担</h3>
        @foreach (M::FEE_PAYERS as $k => $l)
          <label style="display:flex;gap:10px;padding:12px;border:1px solid var(--line);border-radius:8px;margin-bottom:8px;cursor:pointer"><input type="radio" name="fee_payer" value="{{ $k }}" @checked($payer === $k)><span><b>{{ $l }}が負担</b>{{ $k === 'merchant' ? '（初期値）' : '' }}<br><span class="hint">{{ $PAYERS[$k] }}</span></span></label>
        @endforeach
      </div>
      <div class="card" style="margin-top:16px"><h3>使う通貨</h3>
        <div class="row" style="flex-wrap:wrap;gap:16px">@foreach ($currencies as $c)<label class="chk"><input type="checkbox" name="enabled_currencies[]" value="{{ $c->code }}" @checked(in_array($c->code, $enabled, true))> {!! \App\Support\PaymentView::coinIcon($c->code) !!}{{ $c->code }}</label>@endforeach</div>
        <p class="hint" style="margin-bottom:0">お客様が選べる通貨です。受け取るには、ウォレット管理で受取アドレスの登録も必要です。</p>
      </div>
      @if ($isOwner)<div class="row" style="margin-top:16px"><button class="btn p" type="submit">保存</button><span class="hint">保存した設定は、これから作成する決済に適用されます。</span></div>@endif
    </fieldset>
  </form>
  <div class="card" style="margin-top:16px"><h3>メール通知</h3>
    <form method="post" action="{{ route('merchant.settings.notifications') }}">@csrf @method('PUT')
      <fieldset @disabled(! $isOwner) class="form" style="border:0;padding:0;margin:0">
        <div class="f"><label for="notify_email">通知メールの送信先</label>
          <input id="notify_email" type="text" name="notify_email" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false" value="{{ old('notify_email', $m->notify_email) }}" placeholder="{{ $m->email }}" maxlength="191">
          <span class="hint">空欄なら、登録メールアドレス（{{ $m->email }}）に送ります。</span>
          @error('notify_email')<div class="err">{{ $message }}</div>@enderror</div>
        <div class="f"><label for="notify_level">通知するイベント</label>
          <select id="notify_level" name="notify_level">@foreach (M::NOTIFY_LEVELS as $k => [$l])<option value="{{ $k }}" @selected(old('notify_level', $m->notify_level) === $k)>{{ $l }}</option>@endforeach</select>
          <span class="hint">アラート（不足・超過の入金など）は、どの設定でも送ります。メールに受取アドレスは記載しません。</span></div>
        @if ($isOwner)<div><button class="btn p" type="submit">保存</button></div>@endif
      </fieldset>
    </form>
  </div>
  <div class="card" style="margin-top:16px"><h3>請求書の店印</h3>
    <div class="row" style="align-items:flex-start;gap:20px;flex-wrap:wrap">
      <div style="width:96px;height:96px;border:1px dashed var(--line);border-radius:8px;display:flex;align-items:center;justify-content:center;flex:none">
        @if ($seal = $m->sealDataUri())<img src="{{ $seal }}" alt="登録済みの店印" style="max-width:88px;max-height:88px">@else<span class="hint">未登録</span>@endif
      </div>
      <div style="flex:1;min-width:240px">
        <p class="hint" style="margin-top:0">請求書決済の請求書に、発行者の欄に重ねて印字します。PNG（背景透過がおすすめ）または JPEG、512KB まで。</p>
        @if ($isOwner)
          <form method="post" action="{{ route('merchant.settings.seal') }}" enctype="multipart/form-data" class="row" style="flex-wrap:wrap">@csrf
            <input type="file" name="seal" accept="image/png,image/jpeg" required aria-label="店印の画像">
            <button class="btn" type="submit">{{ $m->seal_path ? '差し替える' : '登録する' }}</button>
          </form>
          @error('seal')<div class="err">{{ $message }}</div>@enderror
          @if ($m->seal_path)
            <form method="post" action="{{ route('merchant.settings.seal.destroy') }}" data-confirm="店印を削除しますか？" data-danger style="margin-top:8px">@csrf @method('DELETE')<button class="btn s o" type="submit">削除</button></form>
          @endif
        @endif
      </div>
    </div>
  </div>
</x-app>
