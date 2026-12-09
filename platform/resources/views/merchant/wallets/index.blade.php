@php use App\Support\PaymentView as PV; $portal = \App\Support\Portal::Merchant; @endphp
<x-app :portal="$portal" title="ウォレット管理">
  <div class="alert r">取引所のアドレスは登録しないでください。入金が反映されない、宛先タグが必要、などの理由で受け取れないことがあります。ご自身で秘密鍵を管理するウォレット（プライベートウォレット）をおすすめします。</div>
  @unless ($canEdit)<div class="alert i">受取アドレスの登録・変更は、オーナー権限のユーザーだけが行えます。</div>@endunless
  <div class="grid g5" style="margin-top:12px">
    @foreach ($currencies as $c)
      @php $w = $wallets[$c->code] ?? null; @endphp
      <div class="ccard">
        <div class="hd">{!! PV::coinIcon($c->code, 28) !!}<span>{{ $c->name }}</span></div>
        <div class="c">{{ $c->code }}</div>
        <div><code style="word-break:break-all">{{ $w ? PV::shortAddress($w->address) : '未登録' }}</code>@if ($w?->destination_tag !== null)<br><span class="hint">宛先タグ {{ $w->destination_tag }}</span>@endif</div>
        <div>@if ($w)<span class="b ok">有効</span>@else<span class="b w">未登録</span>@endif</div>
        <div class="y">@if ($w)<a class="btn s" href="{{ route('merchant.wallets.show', $c->code) }}">詳細</a> @endif
          @if ($canEdit)<a class="btn s {{ $w ? '' : 'p' }}" href="{{ route('merchant.wallets.edit', $c->code) }}">{{ $w ? '変更' : '登録' }}</a>@endif</div>
      </div>
    @endforeach
  </div>
  @if ($wallets->isNotEmpty())
    <h2>登録中のアドレス</h2>
    <div class="tw"><table><thead><tr><th>通貨</th><th>アドレス</th><th>登録日時</th></tr></thead><tbody>
      @foreach ($wallets as $w)<tr><td>{!! PV::coinIcon($w->currency) !!}{{ $w->currency }}</td><td><code style="word-break:break-all">{{ $w->address }}</code>@if ($w->destination_tag !== null) <span class="hint">／ 宛先タグ {{ $w->destination_tag }}</span>@endif</td><td>{{ $w->created_at->format('Y-m-d H:i') }}</td></tr>@endforeach
    </tbody></table></div>
  @endif
  <h2>変更履歴</h2>
  <div class="tw"><table><thead><tr><th>日時</th><th>通貨</th><th>変更前</th><th>変更後</th><th>操作者</th><th>確認方法</th></tr></thead><tbody>
    @forelse ($history as $h)
      <tr><td>{{ $h->created_at->format('Y-m-d H:i') }}</td><td>{{ $h->after['currency'] ?? '' }}</td>
        <td><code>{{ PV::shortAddress($h->before['address'] ?? null) ?: '—' }}</code></td><td><code>{{ PV::shortAddress($h->after['address'] ?? null) }}</code></td>
        <td>{{ $h->actor_type === 'merchant' ? ($users[$h->actor_id] ?? '') : '運営' }}</td><td>メール確認コード</td></tr>
    @empty
      <tr><td colspan="6" class="hint" style="text-align:center;padding:16px">まだ変更はありません。</td></tr>
    @endforelse
  </tbody></table></div>
  <p class="hint">アドレスを変更すると次の決済から新しいアドレスが使われます。変更前に作成された決済は、作成時のアドレスのまま確認を続けます。変更のたびに、加盟店のすべてのユーザーへ通知メールを送ります。</p>
</x-app>
