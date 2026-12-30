@php use App\Support\PaymentView as PV; $portal = \App\Support\Portal::Merchant; @endphp
<x-app :portal="$portal" :title="'ウォレットの登録・変更：'.$c->code" :crumbs="[['ウォレット管理', route('merchant.wallets.index')]]">
  <div class="steps"><div class="done">通貨を選ぶ</div><div class="cur">アドレスを入力</div><div>自動チェック・確認コード</div><div>確認・登録</div></div>
  <div class="sec">
    <div class="card"><h3>{!! PV::coinIcon($c->code, 22) !!}{{ $c->name }} の受取アドレス</h3>
      <form class="form" method="post" action="{{ route('merchant.wallets.check', $c->code) }}">@csrf
        <x-field name="address" :label="$c->code.' 受取アドレス'" required autocomplete="off" spellcheck="false" autocapitalize="none" autocorrect="off"
          :hint="match ($c->code) { 'BTC' => 'bc1… / 1… / 3… で始まるメインネットのアドレス', 'ETH', 'JPYC', 'USDC' => '0x で始まる42文字（Ethereum メインネット）', 'SOL' => 'Solana のウォレットアドレス', 'XRP' => 'r で始まるアドレス', 'USDT' => 'T で始まる34文字（TRON。USDT は TRC-20 で受け取ります）', default => null }" />
        <div class="f" data-wallet-scan="{{ $c->code }}">
          <div class="row" style="flex-wrap:wrap">
            <button type="button" class="btn" data-scan-start>カメラでQRコードを読み取る</button>
            <button type="button" class="btn" data-scan-stop hidden>読み取りをやめる</button>
            <label class="btn">QRコードの画像から読み取る<input type="file" accept="image/*" data-scan-file hidden></label>
          </div>
          <video hidden muted playsinline style="width:100%;max-width:360px;margin-top:8px;border-radius:8px;background:#000"></video>
          <div data-scan-msg class="hint" role="status" aria-live="polite">ウォレットアプリの「受け取る」画面のQRコードを読み取ると、アドレスが入ります。</div>
        </div>
        @if ($c->code === 'XRP')
          <x-field name="destination_tag" label="宛先タグ（取引所など、タグが必須のアドレスの場合だけ）" type="number" min="0" max="4294967295"
            hint="通常は空欄にしてください。空欄の場合、決済ごとに別の宛先タグを自動で割り当てます。" />
        @endif
        <button class="btn p" type="submit">チェックして確認コードを送る</button>
      </form>
    </div>
    <div class="card"><h3>現在の登録</h3>
      @if ($current)
        <dl class="kv"><dt>アドレス</dt><dd><code style="word-break:break-all">{{ $current->address }}</code></dd>
          @if ($current->destination_tag !== null)<dt>宛先タグ</dt><dd>{{ $current->destination_tag }}</dd>@endif
          <dt>登録日時</dt><dd>{{ $current->created_at->format('Y-m-d H:i') }}</dd></dl>
      @else
        <p class="hint" style="margin:0">未登録です。登録するまで、この通貨は決済に表示されません。</p>
      @endif
      <div class="alert w" style="margin-top:12px">アドレスを誤ると受け取れません。ノンカストディのため、運営は誤送金を取り戻せません。ウォレットアプリからコピーして貼り付けてください。</div>
    </div>
  </div>
  <script src="{{ asset('js/vendor/jsQR.min.js') }}" defer></script>
  <script src="{{ asset('js/wallet-scan.js') }}?v={{ filemtime(public_path('js/wallet-scan.js')) }}" defer></script>
</x-app>
