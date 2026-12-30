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
        <td>{!! $m->statusBadge() !!}@if ($u = $unpaid[$m->id] ?? null)<br><span class="b r">利用料未納</span> <span class="hint">{{ $u->n }}件・{{ PV::yen((int) $u->yen) }}・期限 {{ \Illuminate\Support\Carbon::parse($u->due_on)->format('Y-m-d') }}〜</span>@endif</td>
        <td class="n">{{ number_format($mo->n ?? 0) }}</td><td class="n">{{ PV::yen((int) ($mo->yen ?? 0)) }}</td></tr>
    @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:20px">紹介加盟店はまだありません。</td></tr>@endforelse
  </tbody></table></div>
  @if ($applications->isNotEmpty())
    <h2>申込（審査中・却下）</h2>
    <div class="tw"><table><thead><tr><th>申込日</th><th>店舗名</th><th>状態</th></tr></thead><tbody>
      @foreach ($applications as $ap)<tr><td>{{ $ap->submitted_at?->format('Y-m-d') }}</td><td>{{ $ap->store_name }}</td><td>{!! $ap->badge() !!}</td></tr>@endforeach
    </tbody></table></div>
  @endif
  <p class="hint">「利用料未納」は、お支払期限を過ぎても入金を確認できていない利用料の請求です。加盟店へお支払いの督促をお願いします（未納がお支払期限から2か月続くと利用停止、3か月続くと強制解約になります）。決済額は完了した決済の請求額（円）の合計です。取引ごとの内訳と継続報酬は「取引・継続報酬」で確認できます。</p>
</x-app>
