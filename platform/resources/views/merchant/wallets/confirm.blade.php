@php use App\Support\PaymentView as PV; $portal = \App\Support\Portal::Merchant; @endphp
<x-app :portal="$portal" :title="'ウォレットの登録・変更：'.$c->code" :crumbs="[['ウォレット管理', route('merchant.wallets.index')]]">
  <div class="steps"><div class="done">通貨を選ぶ</div><div class="done">アドレスを入力</div><div class="done">自動チェック・確認コード</div><div class="cur">確認・登録</div></div>
  <div class="sec">
    <div class="card"><h3>自動チェックの結果</h3>
      <dl class="kv"><dt>通貨</dt><dd>{!! PV::coinIcon($c->code) !!}{{ $c->code }}</dd><dt>アドレス</dt><dd><code style="word-break:break-all;font-size:15px">{{ $pending['address'] }}</code></dd>
        @if ($pending['tag'] !== null)<dt>宛先タグ</dt><dd>{{ $pending['tag'] }}</dd>@endif</dl>
      <div class="tw" style="margin-top:12px"><table><thead><tr><th>チェック</th><th>結果</th></tr></thead><tbody>
        @foreach ($pending['checks'] as [$label, $cls, $text])<tr><td>{{ $label }}</td><td><span class="b {{ $cls }}">{{ ['ok' => '完了', 'w' => '要確認'][$cls] ?? '参考' }}</span> {{ $text }}</td></tr>@endforeach
      </tbody></table></div>
      <p class="hint">取引所のアドレスかどうかを完全に判定する方法はありません。下の確認にチェックしてください。</p>
    </div>
    <div class="card"><h3>確認</h3>
      <form class="form" method="post" action="{{ route('merchant.wallets.store', $c->code) }}">@csrf
        <label><input type="checkbox" name="own_wallet" value="1" @checked(old('own_wallet'))> 取引所のアドレスではなく、自分で秘密鍵を管理するウォレットです <span class="req">*</span></label>
        @error('own_wallet')<div class="err">{{ $message }}</div>@enderror
        <label><input type="checkbox" name="understood" value="1" @checked(old('understood'))> アドレスを誤ると受け取れないこと、ノンカストディのため運営は返金できないことを理解しました <span class="req">*</span></label>
        @error('understood')<div class="err">{{ $message }}</div>@enderror
        <x-field name="code" label="メールに届いた確認コード（6桁）" required inputmode="numeric" autocomplete="one-time-code" maxlength="7" :hint="$email.' に送りました。有効期限は15分です。'" />
        <div class="row"><button class="btn p" type="submit">登録する</button><a class="btn" href="{{ route('merchant.wallets.edit', $c->code) }}">アドレスを入力し直す</a></div>
      </form>
    </div>
  </div>
</x-app>
