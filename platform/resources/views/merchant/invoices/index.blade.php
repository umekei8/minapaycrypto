@php
    use App\Models\MerchantInvoice as I;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Merchant;
    $q = fn (array $p) => route('merchant.invoices.index', $p);
@endphp
<x-app :portal="$portal" title="請求書決済">
  @if ($blocker)<div class="alert w">{{ $blocker }}</div>@endif
  <div class="row" style="margin-bottom:10px">
    <p class="hint" style="margin:0">お客様は、メールで届く請求書ページから暗号資産で支払えます。支払われると状態が「完了」になり、「取引管理」に記録されます。</p>
    <span class="sp"></span>
    @unless ($blocker)<a class="btn p" href="{{ route('merchant.invoices.create') }}">＋ 請求書を作成</a>@endunless
  </div>
  <div class="stat">
    <a href="{{ $q([]) }}" @class(['on' => ! $status])><b>{{ $total }}</b><span>すべて</span></a>
    @foreach (array_keys(I::STATUS) as $k)
      <a href="{{ $q(['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ I::STATUS[$k][0] }}</span></a>
    @endforeach
  </div>
  <div class="tw"><table>
    <thead><tr><th>発行日</th><th>請求番号</th><th>宛先</th><th>件名</th><th class="n">金額（税込）</th><th>支払期限</th><th>状態</th><th class="n">操作</th></tr></thead>
    <tbody>
    @forelse ($invoices as $i)
      <tr><td>{{ $i->issued_on?->format('Y-m-d') ?? '—' }}</td><td><a href="{{ route('merchant.invoices.show', $i) }}">{{ $i->label() }}</a></td>
        <td>{{ $i->addressee() }}</td><td>{{ $i->title }}</td><td class="n">{{ PV::yen($i->total_jpy) }}</td>
        <td>{{ $i->due_on->format('Y-m-d') }}</td><td>{!! $i->badge() !!}</td>
        <td class="act">@if ($i->state === 'draft')<a class="btn s" href="{{ route('merchant.invoices.edit', $i) }}">編集</a>@endif
          <a class="btn s" href="{{ route('merchant.invoices.show', $i) }}">詳細</a></td></tr>
    @empty
      <tr><td colspan="8" class="hint" style="text-align:center;padding:20px">まだ請求書はありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($invoices->hasPages())<div style="margin-top:12px">{{ $invoices->links() }}</div>@endif
</x-app>
