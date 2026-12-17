@php
    use App\Models\PaymentButton as B;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Merchant;
@endphp
<x-app :portal="$portal" title="HTMLタグ決済">
  <div class="sec">
    <div class="card"><h3>新しいボタンを作成</h3>
      @if ($blocker)
        <div class="alert w">{{ $blocker }}</div>
      @else
        <form class="form" method="post" action="{{ route('merchant.buttons.store') }}">@csrf
          @include('merchant.buttons._fields')
          <button class="btn p" type="submit">ボタンを作成</button>
        </form>
      @endif
    </div>
    <div class="card"><h3>しくみ</h3>
      <p>ご自身のサイトに2行のコードを貼ると「暗号資産で支払う」ボタンが置けます。押したお客様は、ページ上に重なる決済画面（または決済ページ）で通貨を選んで支払います。</p>
      <p class="hint">金額や商品名はコードに書かず、ボタンID（btn_…）でこちらに保存した内容を使います。サイト上でコードを書き換えられても金額は変わりません。ボタンを押すたびに新しい決済になるので、金額が決まっている商品・サービス向けです。</p>
      <p class="hint" style="margin-bottom:0">カートの合計など金額が毎回変わる場合は、<a href="{{ route('docs.api') }}" target="_blank" rel="noopener">加盟店API</a>を使います。</p>
    </div>
  </div>
  <h2>作成したボタン</h2>
  <div class="tw"><table>
    <thead><tr><th>作成日</th><th>ボタンID</th><th>商品名</th><th class="n">金額</th><th>表示方法</th><th class="n">今月の決済</th><th>状態</th><th class="n">操作</th></tr></thead>
    <tbody>
    @forelse ($buttons as $b)
      <tr><td>{{ $b->created_at->format('Y-m-d') }}</td><td><a href="{{ route('merchant.buttons.show', $b) }}"><code>{{ $b->number }}</code></a></td><td>{{ $b->title }}</td>
        <td class="n">{{ PV::yen($b->amount_jpy) }}</td><td>{{ $b->display === 'modal' ? 'モーダル' : 'ページ移動' }}</td><td class="n">{{ number_format($b->month_count) }}</td><td>{!! $b->badge() !!}</td>
        <td class="act"><a class="btn s" href="{{ route('merchant.buttons.show', $b) }}">編集・コード</a></td></tr>
    @empty
      <tr><td colspan="8" class="hint" style="text-align:center;padding:20px">まだボタンはありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($buttons->hasPages())<div style="margin-top:12px">{{ $buttons->links() }}</div>@endif
</x-app>
