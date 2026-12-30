@php
    use App\Models\FeeInvoice as F;
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $label = MonthClose::label($period);
    $step = ! $close ? 1 : ($close->isConfirmed() ? 4 : 2);
    $tab = fn (?string $s) => route('admin.fee-invoices.index', array_filter(['status' => $s, 'merchant' => $merchant]));
    $SRC = ['coingecko' => 'CoinGecko', 'coinmarketcap' => 'CoinMarketCap', 'bitflyer' => 'bitFlyer', 'fixed' => '固定'];
    $srcCols = $close ? collect($close->rates)->flatMap(fn ($r) => array_keys($r['sources']))->unique()->sortBy(fn ($s) => array_search($s, array_keys($SRC)))->values() : collect();
@endphp
<x-app :portal="$portal" title="プラットフォーム利用料（月次請求）">
  <div class="steps">@foreach (['月末締め', '月末レートの取得', '確定（請求額の確定）', '請求書発行・メール配信', '入金の確認'] as $i => $n)<div @class(['done' => $i < $step, 'cur' => $i === $step])>{{ $i + 1 }}. {{ $n }}</div>@endforeach</div>
  @error('close')<div class="alert err" style="margin-bottom:12px">{{ $message }}</div>@enderror

  <div class="card"><h3>{{ $label }}分の月末レート確定</h3>
    @if (! $close)
      <p>{{ $label }}分のレートはまだ取得していません（月末日の 23:59 に自動で取得します）。</p>
      @if ($canClose)<form method="post" action="{{ route('admin.fee-invoices.prepare') }}">@csrf<button class="btn p" type="submit">今のレートを取得する</button></form>
        <p class="hint">月末の自動取得ができなかったときに使います。取得した時刻が記録され、確定前に確認できます。</p>@endif
    @elseif ($close->isConfirmed())
      <p>{{ $close->confirmed_at->format('Y-m-d H:i') }} に確定済みです（{{ $close->invoices()->count() }}件発行）。確定したレートと請求額は変更できません。</p>
    @else
      <div class="tw"><table><thead><tr><th>通貨</th>@foreach ($srcCols as $s)<th class="n">{{ $SRC[$s] ?? $s }}</th>@endforeach<th class="n">確定レート（平均）</th></tr></thead><tbody>
        @foreach (array_unique([...PV::coins(), ...array_keys($close->rates ?? [])]) as $c)
          <tr><td>{!! PV::coinIcon($c) !!}{{ $c }}</td>@foreach ($srcCols as $s)<td class="n">{{ isset($close->rates[$c]['sources'][$s]) ? PV::yen($close->rates[$c]['sources'][$s]) : '—' }}</td>@endforeach
            <td class="n"><b>{{ isset($close->rates[$c]) ? \App\Services\Billing\FeeBilling::rateText($close->rates[$c]['rate']) : '取得できず' }}</b></td></tr>
        @endforeach
      </tbody></table></div>
      <p class="hint">{{ $close->rates_fetched_at->format('Y-m-d H:i:s') }} に取得した値です（確定レートは各取得元の平均を銭未満で四捨五入した値で、この値のまま計算します）。確定すると{{ $label }}分の請求額が決まり、変更できません。</p>
      <dl class="kv"><dt>発行される請求書</dt><dd>{{ $preview['count'] }}件・合計 {{ PV::yen($preview['total']) }}（税込）</dd><dt>支払期限</dt><dd>{{ MonthClose::range($period)[1]->endOfMonth()->format('Y-m-d') }}</dd></dl>
      @foreach ($blockers as $b)<div class="alert w" style="margin-top:8px">{{ $b }}</div>@endforeach
      @if ($canClose)
        <div class="row" style="margin-top:12px">
          <form method="post" action="{{ route('admin.fee-invoices.confirm', $close) }}" data-confirm="{{ $label }}分のレートを確定し、請求書を{{ $preview['count'] }}件発行する">@csrf<button class="btn p" type="submit" @disabled($blockers)>このレートで確定する</button></form>
          <form method="post" action="{{ route('admin.fee-invoices.prepare') }}" data-confirm="レートを今の値で取り直す">@csrf<button class="btn" type="submit">再取得</button></form>
        </div>
      @endif
    @endif
  </div>

  <div class="card" style="margin-top:16px"><h3>請求書の発行元</h3>
    @if (array_filter($issuer) === $issuer)
      <dl class="kv"><dt>会社名</dt><dd>{{ $issuer['company'] }}</dd><dt>住所</dt><dd>〒{{ $issuer['postal'] }} {{ $issuer['address'] }}</dd><dt>登録番号</dt><dd>{{ $issuer['registration_number'] }}</dd><dt>振込先</dt><dd style="white-space:pre-wrap">{{ $issuer['bank'] }}</dd></dl>
    @else
      <div class="alert w">会社名・住所・適格請求書の登録番号・振込先口座がそろうまで、請求書は発行できません。</div>
    @endif
    @if ($canIssuer)<div class="row" style="margin-top:8px"><a class="btn" href="{{ route('admin.fee-invoices.issuer') }}">発行元を設定</a></div>@endif
  </div>

  <h2>請求書</h2>
  <p class="hint">未入金の請求には自動で入金のお願いを送ります：支払期限の7日前（お知らせ）・期限の翌日（未入金のお知らせ）・期限+7日（督促、ここに「督促中」と表示）。期限+30日を過ぎたものは「期限+30日以上」に表示します。期限から2か月で加盟店の利用を自動で停止し（入金・取消で自動再開）、3か月で強制解約します。紹介代理店には、督促（2回目）の送信後に、加盟店への督促をお願いするメールを送ります。</p>
  <div class="stat">
    @foreach ([null => ['すべて', 'all'], 'unpaid' => ['未入金', 'unpaid'], 'overdue' => ['期限超過', 'overdue'], 'dunning' => ['督促中', 'dunning'], 'suspend' => ['期限+30日以上', 'suspend'], 'paid' => ['入金済', 'paid']] as $k => [$l, $ck])
      <a href="{{ $tab($k ?: null) }}" @class(['on' => $status === ($k ?: null)])><b>{{ $counts[$ck] }}</b><span>{{ $l }}</span></a>
    @endforeach
  </div>
  <form class="filters" method="get">@if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    <input name="merchant" autocapitalize="characters" autocorrect="off" spellcheck="false" value="{{ $merchant }}" placeholder="加盟店コード" aria-label="加盟店コード" style="width:160px"><button class="btn" type="submit">絞り込む</button></form>
  <div class="tw"><table>
    <thead><tr><th>請求番号・状態</th><th>加盟店</th><th>対象月</th><th class="n">請求額（税込）</th><th>支払期限</th><th>入金日</th></tr></thead>
    <tbody>
    @forelse ($invoices as $i)
      <tr><td><a href="{{ route('admin.fee-invoices.show', $i) }}">{{ $i->number }}</a><br>{!! $i->badge() !!}</td><td>{{ $i->merchant->code }} {{ $i->merchant->store_name }}</td>
        <td>{{ $i->period }}</td><td class="n">{{ PV::yen($i->total_jpy) }}</td><td>{{ $i->due_on->format('Y-m-d') }}</td><td>{{ $i->paid_on?->format('Y-m-d') ?? '—' }}</td></tr>
    @empty
      <tr><td colspan="6" class="hint" style="text-align:center;padding:20px">請求書はまだありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($invoices->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $invoices->onFirstPage())<a class="btn s" href="{{ $invoices->previousPageUrl() }}">← 前へ</a>@endif
      @if ($invoices->hasMorePages())<a class="btn s" href="{{ $invoices->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
  <p class="hint">入金は、請求書を開いて「入金済にする」で記録するか、「入金消込」で全銀CSVから一括で記録します。支払期限の前のお知らせと、期限後の督促メールは自動で送ります。</p>
</x-app>
