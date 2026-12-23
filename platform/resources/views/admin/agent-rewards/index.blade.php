@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
    $sum = fn ($k) => $rows->sum(fn ($r) => data_get($r, $k));
@endphp
<x-app :portal="$portal" title="代理店精算">
  <div class="alert i">確定済みの代理店は確定時の金額を表示します。月末締め・翌月末払いです。当月の月額費用（税込）を当月の報酬から差し引き、引き切れない分は請求書を発行します（源泉徴収なし）。月が終わったら「確定」で精算書を発行し、代理店にメールで通知します。</div>
  <form class="filters" method="get"><select name="period" aria-label="対象月" onchange="this.form.submit()">
    @foreach ($periods as $p)<option value="{{ $p }}" @selected($p === $period)>{{ MonthClose::label($p) }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">表示</button></noscript></form>
  <div class="card" style="margin-bottom:16px">
    <h3>{{ MonthClose::label($period) }}分の確定</h3>
    <p class="hint" style="margin-top:0">確定済み {{ $settled->count() }}件 ／ 未確定の代理店 {{ $pending }}件　支払日・請求の支払期限：{{ $dueOn }}</p>
    @if ($blockers)
      <ul class="hint" style="margin:0">@foreach ($blockers as $b)<li>{{ $b }}</li>@endforeach</ul>
    @elseif ($pending && $canConfirm)
      <form method="post" action="{{ route('admin.agent-settlements.confirm') }}" data-confirm="{{ MonthClose::label($period) }}分の報酬を確定し、精算書（支払通知書・請求書）を発行して代理店にメールしますか？確定した金額は変わりません。">@csrf
        <input type="hidden" name="period" value="{{ $period }}"><button class="btn p" type="submit">{{ MonthClose::label($period) }}分を確定する</button></form>
      <p class="hint">報酬・月額費用がともに0円の代理店には発行しません。</p>
    @elseif (! $pending)
      <p style="margin:0">{{ $settled->isEmpty() ? '精算の対象（報酬または月額費用のある代理店）はありません。' : 'すべての代理店を確定済みです。' }}</p>
    @endif
  </div>
  @php([$ready, $missing] = $transfer)
  @if ($ready->isNotEmpty() || $missing->isNotEmpty())
    <div class="card" style="margin-bottom:16px">
      <h3>振込データ（全銀形式・総合振込）</h3>
      <p class="hint" style="margin-top:0">{{ MonthClose::label($period) }}分の支払予定 {{ $ready->count() }}件・{{ PV::yen($ready->sum(fn ($s) => $s->amount())) }}。インターネットバンキングの総合振込に取り込んでください。振込後は各精算書で「振込済み」にします。</p>
      @if ($missing->isNotEmpty())<div class="alert w">振込先口座（金融機関コード・支店コード）が未登録のため入らない代理店：{{ $missing->map(fn ($s) => $s->agent->code)->implode('、') }}。代理店情報で登録してください。</div>@endif
      @if (! $sourceReady)
        <div class="alert w">振込元口座が未登録です。@if ($canEditSource)<a href="{{ route('admin.agent-settlements.source') }}">振込元口座を登録する</a>@endif</div>
      @elseif ($ready->isNotEmpty() && $canConfirm)
        <form class="row" method="post" action="{{ route('admin.agent-settlements.transfer') }}" style="align-items:flex-end">@csrf
          <input type="hidden" name="period" value="{{ $period }}">
          <x-field name="transfer_on" type="date" label="振込指定日" :value="max($dueOn, today()->toDateString())" :required="true" />
          <button class="btn p" type="submit" style="margin-bottom:16px">振込データをダウンロード</button>
        </form>
      @endif
      @if ($canEditSource && $sourceReady)<p class="hint" style="margin:0"><a href="{{ route('admin.agent-settlements.source') }}">振込元口座を変更</a></p>@endif
      @if ($canConfirm)
        <h4 style="margin:16px 0 6px">振込後：まとめて「振込済み」にする</h4>
        <form method="post" action="{{ route('admin.agent-settlements.paid-bulk') }}" data-confirm="選んだ精算書を振込済みにしますか？">@csrf
          <input type="hidden" name="period" value="{{ $period }}">
          <div class="tw"><table>
            <thead><tr><th style="width:36px"><input type="checkbox" aria-label="すべて選択" checked onclick="this.closest('table').querySelectorAll('tbody input[type=checkbox]').forEach(c => c.checked = this.checked)"></th><th>精算書</th><th>代理店</th><th class="n">支払額</th><th>振込データ</th></tr></thead>
            <tbody>@foreach ($ready->concat($missing) as $s)
              <tr><td><input type="checkbox" name="ids[]" value="{{ $s->id }}" aria-label="{{ $s->number }}" @checked($ready->contains($s))></td>
                <td><a href="{{ route('admin.agent-settlements.show', $s) }}">{{ $s->number }}</a></td><td><code>{{ $s->agent->code }}</code> {{ $s->agent->company }}</td>
                <td class="n">{{ PV::yen($s->amount()) }}</td><td>{!! $ready->contains($s) ? '<span class="b ok">含む</span>' : '<span class="b w">口座未登録</span>' !!}</td></tr>
            @endforeach</tbody>
          </table></div>
          @error('ids')<div class="err">{{ $message }}</div>@enderror
          <div class="row" style="align-items:flex-end;margin-top:8px;flex-wrap:wrap">
            <x-field name="paid_on" type="date" label="振込日" :value="today()->toDateString()" :required="true" />
            <x-field name="payment_note" label="メモ（任意）" maxlength="255" placeholder="例：総合振込 12/31 実行分" />
            <button class="btn p" type="submit" style="margin-bottom:16px">選んだ精算書を振込済みにする</button>
          </div>
          <p class="hint" style="margin:0">銀行で振込が完了したことを確かめてから記録してください。振込データに入らなかった精算書（口座未登録）は、別に振り込んだ場合だけ選んでください。</p>
        </form>
      @endif
    </div>
  @endif
  <div class="tw"><table>
    <thead><tr><th>代理店</th><th>ランク</th><th class="n">出荷台数</th><th class="n">端末販売報酬</th><th class="n">継続報酬</th><th class="n">紹介報酬</th><th class="n">月額費用</th><th class="n">差引（報酬）</th><th class="n">運営からのご請求<br><span class="hint">端末・名刺・加盟金</span></th><th>精算</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      <tr><td><a href="{{ route('admin.agent-rewards.show', [$r['agent'], 'period' => $period]) }}"><code>{{ $r['agent']->code }}</code></a> {{ $r['agent']->company }}@if ($r['agent']->status !== 'active') {!! $r['agent']->badge() !!}@endif</td>
        <td>{{ $r['rank']?->code }}</td><td class="n">{{ $r['terminal']['units'] }}</td><td class="n">{{ PV::yen($r['terminal']['amount']) }}</td>
        <td class="n">{{ PV::yen($r['continuing']['amount']) }}</td><td class="n">{{ PV::yen($r['referral']['amount']) }}</td><td class="n">{{ $r['monthly_fee'] ? PV::signedYen(-$r['monthly_fee']) : '—' }}</td>
        <td class="n"><b>{{ PV::signedYen($r['net']) }}</b>@if ($r['net'] < 0 && $r['total'] === 0)<br><span class="hint">報酬なし・月額費用の請求</span>@endif
          @if ($r['carried'])<br><span class="hint">前月以前の分 {{ PV::yen($r['carried']) }} を含む</span>@endif</td>
        <td class="n">@if (! $r['billing']['rows'])—@elseif ($r['billing']['only_earlier_cancellations'])<span class="hint">前月以前のご請求の取消のみ<br>取消 {{ PV::signedYen($r['billing']['canceled']) }}</span>@else{{ PV::signedYen($r['billing']['net']) }}@if ($r['billing']['canceled'])<br><span class="hint">請求 {{ PV::yen($r['billing']['billed']) }}／取消 {{ PV::signedYen($r['billing']['canceled']) }}</span>@endif @endif</td>
        <td>@if ($st = $r['settlement'])<a href="{{ route('admin.agent-settlements.show', $st) }}">{{ $st->number }}</a><br>{!! $st->badge() !!}@else<span class="hint">見込み</span>@endif
          @if ($r['later'])<br><span class="hint">確定後に変動あり：差額 {{ PV::signedYen($r['later']) }}（翌月以降の精算に含めます）</span>@endif</td></tr>
    @empty
      <tr><td colspan="10" class="hint" style="text-align:center;padding:20px">代理店はまだありません。</td></tr>
    @endforelse
    @if ($rows->isNotEmpty())
      <tr><td colspan="2"><b>合計</b></td><td class="n">{{ $sum('terminal.units') }}</td><td class="n">{{ PV::yen($sum('terminal.amount')) }}</td><td class="n">{{ PV::yen($sum('continuing.amount')) }}</td>
        <td class="n">{{ PV::yen($sum('referral.amount')) }}</td><td class="n">{{ $sum('monthly_fee') ? PV::signedYen(-$sum('monthly_fee')) : '—' }}</td><td class="n"><b>{{ PV::signedYen($sum('net')) }}</b></td><td class="n">{{ PV::signedYen($sum('billing.net')) }}</td><td></td></tr>
    @endif
    </tbody>
  </table></div>
</x-app>
