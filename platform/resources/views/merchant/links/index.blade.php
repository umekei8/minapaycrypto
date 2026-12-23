@php
    use App\Models\PaymentLink as L;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Merchant;
    $q = fn (array $p) => route('merchant.links.index', $p);
@endphp
<x-app :portal="$portal" title="メールリンク決済">
  <div class="sec">
    <div class="card"><h3>新しい決済リンクを作成</h3>
      @if ($blocker)
        <div class="alert w">{{ $blocker }}</div>
      @else
        <form class="form" method="post" action="{{ route('merchant.links.store') }}">@csrf
          <x-field name="amount_jpy" type="number" label="金額（円）" :required="true" min="1" max="{{ \App\Services\Payments\PaymentService::MAX_AMOUNT_JPY }}" inputmode="numeric"
            :hint="$merchant->fee_payer === 'customer' ? 'プラットフォーム利用料はお客様負担の設定です。お客様にはこの金額に利用料（税込）を加えた額が表示されます。' : null" />
          <x-field name="title" label="件名・商品名" :required="true" maxlength="100" placeholder="例：コーヒー豆 定期便（12月分）" />
          <x-field name="customer_email" type="email" label="お客様のメールアドレス" maxlength="254" hint="空欄ならリンクだけ発行してコピーできます。" />
          <x-select name="locale" label="メールの言語" :options="['ja' => '日本語', 'en' => 'English']" value="ja" :required="true" hint="お客様に届くメールと、開いたときの支払いページの言語です。" />
          <div class="row">
            <x-field name="customer_name" label="お客様のお名前（宛名）" maxlength="100" placeholder="例：山田 太郎" hint="メールの書き出しが「山田 太郎 様」になります。空欄なら「お客様」。" />
            <x-select name="honorific" label="敬称" :options="['様' => '様', '御中' => '御中']" value="様" :required="true" />
          </div>
          <x-select name="expires" label="有効期限" :options="collect(L::EXPIRES)->map(fn ($e) => $e[0])->all()" value="7d" :required="true" />
          <x-select name="reusable" label="利用回数" :options="['0' => '1回のみ', '1' => '何度でも（定額商品向け）']" value="0" :required="true" />
          <div class="f"><label for="f-message">お客様へのメッセージ（任意）</label>
            <textarea id="f-message" name="message" maxlength="1000">{{ old('message') }}</textarea>
            @error('message')<div class="err">{{ $message }}</div>@enderror</div>
          <div class="row">
            <button class="btn p" type="submit" name="action" value="send">作成してメール送信</button>
            <button class="btn" type="submit" name="action" value="link">リンクだけ作成</button>
          </div>
        </form>
      @endif
    </div>
    <div class="card"><h3>お客様に届くメール</h3>
      <p>件名・金額・有効期限と「お支払いはこちら」ボタンだけの、分かりやすい HTML メールで届きます。送信元は みなペイ Crypto の送信専用アドレスです。</p>
      <p class="hint">お客様はリンク先で通貨（{{ implode('・', $merchant->enabled_currencies ?? []) ?: '—' }}）を選び、表示された数量を送金します。入金はブロックチェーンで自動確認され、「取引管理」に記録されます。</p>
      <p class="hint">1回のみのリンクは、お支払いが完了すると自動で使えなくなります。「何度でも」は期限まで何人でも支払えます。</p>
    </div>
  </div>

  <h2>発行済みのリンク</h2>
  <div class="stat">
    <a href="{{ $q([]) }}" @class(['on' => ! $status])><b>{{ $total }}</b><span>すべて</span></a>
    @foreach (['sent', 'issued', 'paying', 'completed', 'expired', 'disabled'] as $k)
      <a href="{{ $q(['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ L::STATUS[$k][0] }}</span></a>
    @endforeach
  </div>
  <div class="tw"><table>
    <thead><tr><th>作成日</th><th>リンクID</th><th>件名</th><th class="n">金額</th><th>送信先</th><th>期限</th><th>利用</th><th>状態</th><th class="n">操作</th></tr></thead>
    <tbody>
    @forelse ($links as $l)
      <tr><td>{{ $l->created_at->format('Y-m-d') }}</td><td><a href="{{ route('merchant.links.show', $l) }}">{{ $l->number }}</a></td>
        <td>{{ $l->title }}</td><td class="n">{{ PV::yen($l->amount_jpy) }}</td><td>{{ $l->customer_email ?: '—' }}</td>
        <td>{{ $l->expires_at->format('m-d H:i') }}</td><td>{{ $l->usage() }}</td><td>{!! $l->badge() !!}</td>
        <td class="act"><a class="btn s" href="{{ route('merchant.links.show', $l) }}">詳細</a>
          <button type="button" class="btn s" data-copy="{{ $l->url() }}">コピー</button></td></tr>
    @empty
      <tr><td colspan="9" class="hint" style="text-align:center;padding:20px">まだリンクはありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($links->hasPages())<div style="margin-top:12px">{{ $links->links() }}</div>@endif
</x-app>
