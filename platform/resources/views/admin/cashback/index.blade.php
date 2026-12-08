@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    [$ready, $missing] = $transfer;
    $payout = $statements->where('status', 'unpaid')->concat($statements->where('status', 'paid'));
@endphp
<x-app :portal="$portal" title="キャッシュバック">
  <div class="alert i">月末締め・翌月末払いです。月内の n 回目の決済に n 回目の料率をかけ、決済ごとに円未満を切り捨てます（返金した決済も対象）。合計が {{ PV::yen($min) }} 未満の月は翌月へ繰り越します。</div>
  <form class="filters" method="get"><select name="period" aria-label="対象月" onchange="this.form.submit()">
    @foreach ($periods as $p)<option value="{{ $p }}" @selected($p === $period)>{{ MonthClose::label($p) }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">表示</button></noscript></form>
  <div class="grid g4">
    <div class="card kpi" style="margin:0"><div class="l">対象月</div><div class="v">{{ MonthClose::label($period) }}</div><div class="d">支払日 {{ $dueOn }}</div></div>
    <div class="card kpi" style="margin:0"><div class="l">支払対象（{{ PV::yen($min) }}以上）</div><div class="v">{{ $payout->count() }}件</div><div class="d">確定済みの明細</div></div>
    <div class="card kpi" style="margin:0"><div class="l">支払総額</div><div class="v">{{ PV::yen($payout->sum('total_jpy')) }}</div><div class="d">うち振込済 {{ PV::yen($statements->where('status', 'paid')->sum('total_jpy')) }}</div></div>
    <div class="card kpi" style="margin:0"><div class="l">繰越</div><div class="v">{{ PV::yen($statements->where('status', 'carried')->sum('total_jpy')) }}</div><div class="d">{{ $statements->where('status', 'carried')->count() }}件</div></div>
  </div>
  <div class="card" style="margin:16px 0">
    <h3>{{ MonthClose::label($period) }}分の確定</h3>
    <p class="hint" style="margin-top:0">確定済み {{ $statements->count() }}件 ／ 未確定の加盟店 {{ $estimates->count() }}件</p>
    @if ($blockers)
      <ul class="hint" style="margin:0">@foreach ($blockers as $b)<li>{{ $b }}</li>@endforeach</ul>
    @elseif ($estimates->isNotEmpty() && $canConfirm)
      <form method="post" action="{{ route('admin.cashback.confirm') }}" data-confirm="{{ MonthClose::label($period) }}分のキャッシュバックを確定しますか？振込予定の加盟店にはメールで通知します。確定した金額は変わりません。">@csrf
        <input type="hidden" name="period" value="{{ $period }}"><button class="btn p" type="submit">{{ MonthClose::label($period) }}分を確定する</button></form>
    @elseif ($estimates->isEmpty())
      <p style="margin:0">{{ $statements->isEmpty() ? '対象の加盟店（完了した決済または繰越のある加盟店）はありません。' : 'すべての加盟店を確定済みです。' }}</p>
    @endif
  </div>
  @if ($ready->isNotEmpty() || $missing->isNotEmpty())
    <div class="card" style="margin-bottom:16px">
      <h3>振込データ（全銀形式・総合振込）</h3>
      <p class="hint" style="margin-top:0">支払予定 {{ $ready->count() }}件・{{ PV::yen($ready->sum('total_jpy')) }}。振込元口座は代理店精算と共通です。</p>
      @if ($missing->isNotEmpty())<div class="alert w">振込先口座が未登録のため入らない加盟店：{{ $missing->map(fn ($c) => $c->merchant->code)->implode('、') }}。加盟店情報の編集で登録してください。</div>@endif
      @if (! $sourceReady)
        <div class="alert w">振込元口座が未登録です。<a href="{{ route('admin.agent-settlements.source') }}">振込元口座を登録する</a></div>
      @elseif ($ready->isNotEmpty() && $canConfirm)
        <form class="row" method="post" action="{{ route('admin.cashback.transfer') }}" style="align-items:flex-end">@csrf
          <input type="hidden" name="period" value="{{ $period }}">
          <x-field name="transfer_on" type="date" label="振込指定日" :value="max($dueOn, today()->toDateString())" :required="true" />
          <button class="btn p" type="submit" style="margin-bottom:16px">振込データをダウンロード</button>
        </form>
      @endif
      @if ($canConfirm)
        <h4 style="margin:16px 0 6px">振込後：まとめて「振込済み」にする</h4>
        <form method="post" action="{{ route('admin.cashback.paid-bulk') }}" data-confirm="選んだ明細を振込済みにしますか？">@csrf
          <input type="hidden" name="period" value="{{ $period }}">
          <div class="tw"><table>
            <thead><tr><th style="width:36px"></th><th>明細</th><th>加盟店</th><th class="n">支払額</th><th>振込データ</th></tr></thead>
            <tbody>@foreach ($ready->concat($missing) as $c)
              <tr><td><input type="checkbox" name="ids[]" value="{{ $c->id }}" aria-label="{{ $c->number }}" @checked($ready->contains($c))></td>
                <td><a href="{{ route('admin.cashback.show', $c) }}">{{ $c->number }}</a></td><td><code>{{ $c->merchant->code }}</code> {{ $c->merchant->store_name }}</td>
                <td class="n">{{ PV::yen($c->total_jpy) }}</td><td>{!! $ready->contains($c) ? '<span class="b ok">含む</span>' : '<span class="b w">口座未登録</span>' !!}</td></tr>
            @endforeach</tbody>
          </table></div>
          @error('ids')<div class="err">{{ $message }}</div>@enderror
          <div class="row" style="align-items:flex-end;margin-top:8px;flex-wrap:wrap">
            <x-field name="paid_on" type="date" label="振込日" :value="today()->toDateString()" :required="true" />
            <x-field name="payment_note" label="メモ（任意）" maxlength="255" />
            <button class="btn p" type="submit" style="margin-bottom:16px">選んだ明細を振込済みにする</button>
          </div>
        </form>
      @endif
    </div>
  @endif
  <div class="tw"><table>
    <thead><tr><th>加盟店</th><th class="n">決済回数</th><th class="n">対象決済額（円換算）</th><th class="n">キャッシュバック</th><th class="n">繰越分</th><th class="n">支払額</th><th>状態</th></tr></thead>
    <tbody>
    @foreach ($statements as $c)
      <tr><td><code>{{ $c->merchant->code }}</code> {{ $c->merchant->store_name }}</td><td class="n">{{ $c->payment_count }}</td><td class="n">{{ PV::yen($c->base_jpy) }}</td>
        <td class="n">{{ PV::yen($c->amount_jpy) }}</td><td class="n">{{ $c->carried_in_jpy ? PV::yen($c->carried_in_jpy) : '—' }}</td>
        <td class="n"><b>{{ in_array($c->status, ['unpaid', 'paid'], true) ? PV::yen($c->total_jpy) : '—' }}</b></td>
        <td><a href="{{ route('admin.cashback.show', $c) }}">{{ $c->number }}</a><br>{!! $c->badge() !!}</td></tr>
    @endforeach
    @foreach ($estimates as $e)
      <tr><td><code>{{ $e['merchant']->code }}</code> {{ $e['merchant']->store_name }}</td><td class="n">{{ $e['count'] }}</td><td class="n">{{ PV::yen($e['base']) }}</td>
        <td class="n">{{ PV::yen($e['amount']) }}</td><td class="n">{{ $e['carried_in'] ? PV::yen($e['carried_in']) : '—' }}</td>
        <td class="n">{{ $e['total'] >= $min ? PV::yen($e['total']) : '—' }}</td><td><span class="hint">見込み</span></td></tr>
    @endforeach
    @if ($statements->isEmpty() && $estimates->isEmpty())
      <tr><td colspan="7" class="hint" style="text-align:center;padding:20px">この月の対象はありません。</td></tr>
    @endif
    </tbody>
  </table></div>
</x-app>
