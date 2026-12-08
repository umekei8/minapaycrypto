@php
    use App\Models\Merchant as M;
    use App\Models\MerchantApplication as AP;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
@endphp
<x-app :portal="$portal" title="紹介加盟店">
  <div class="tw"><table><thead><tr><th>加盟店</th><th>ご利用方法</th><th>登録日</th><th>状態</th><th class="n">今月の完了件数</th><th class="n">今月の決済額</th></tr></thead><tbody>
    @forelse ($merchants as $m)
      @php($mo = $month[$m->id] ?? null)
      <tr><td>{{ $m->store_name }}<br><span class="hint">{{ $m->code }}</span></td><td>{{ M::USAGES[$m->usage] ?? $m->usage }}</td><td>{{ $m->created_at->format('Y-m-d') }}</td>
        <td>@if ($m->status === 'active')<span class="b ok">稼働中</span>@else<span class="b r">停止中</span>@endif</td>
        <td class="n">{{ number_format($mo->n ?? 0) }}</td><td class="n">{{ PV::yen((int) ($mo->yen ?? 0)) }}</td></tr>
    @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:20px">紹介加盟店はまだありません。</td></tr>@endforelse
  </tbody></table></div>
  @if ($applications->isNotEmpty())
    <h2>申込（審査中・却下）</h2>
    <div class="tw"><table><thead><tr><th>申込日</th><th>店舗名</th><th>状態</th></tr></thead><tbody>
      @foreach ($applications as $ap)<tr><td>{{ $ap->submitted_at?->format('Y-m-d') }}</td><td>{{ $ap->store_name }}</td><td>{!! $ap->badge() !!}</td></tr>@endforeach
    </tbody></table></div>
  @endif
  <p class="hint">決済額は完了した決済の請求額（円）の合計です。取引ごとの内訳と継続報酬は「取引・継続報酬」で確認できます。</p>
</x-app>
