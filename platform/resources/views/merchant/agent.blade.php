@php
    use App\Models\AgentApplication as A;
    use App\Support\MerchantAgent;
    $yen = fn ($n) => '¥'.number_format($n);
@endphp
<x-app :portal="$portal" title="代理店">
  @error('agent')<div class="alert err" role="alert">{{ $message }}</div>@enderror

  @if ($agent)
    <div class="card"><h3>代理店 {{ $agent->code }}</h3>
      <dl class="kv"><dt>ランク</dt><dd>{{ $agent->rank->code }} {{ $agent->rank->name }}</dd><dt>状態</dt><dd>{!! $agent->badge() !!}</dd></dl>
      @if ($agent->status === 'active')
        <p>代理店の機能は、左のメニュー「代理店」から開けます（加盟店管理画面と同じログインのまま使えます）。</p>
        <div class="row" style="flex-wrap:wrap">@foreach (MerchantAgent::TARGETS as $route => [$label]) @if (Route::has($route))<a class="btn s" href="{{ route('merchant.agent.open', ['to' => $route]) }}">{{ $label }}</a>@endif @endforeach</div>
      @elseif ($agent->status === 'awaiting_fee')
        @php($fee = $agent->joinFees()->where('status', 'unpaid')->latest('id')->first())
        <div class="alert i" style="margin:0">加盟金のお支払いを確認すると、代理店の機能をご利用いただけます。請求書はメールでお送りしています。</div>
        @if ($fee)
          <dl class="kv" style="margin-top:12px"><dt>請求番号</dt><dd>{{ $fee->number }}</dd><dt>ご請求金額（税込）</dt><dd>{{ $yen($fee->amount_jpy) }}（うち消費税 {{ $yen($fee->tax_jpy) }}）</dd>
            <dt>支払期限</dt><dd>{{ $fee->due_on->format('Y-m-d') }} {!! $fee->badge() !!}</dd><dt>お振込先</dt><dd style="white-space:pre-wrap">{{ $fee->issuer['bank'] ?? '' }}</dd>
            <dt>お振込名義</dt><dd>名義の前に「{{ str_replace('-', '', $fee->number) }}」を入れてください（振込手数料はご負担ください）。</dd></dl>
          <a class="btn s" href="{{ URL::temporarySignedRoute('agent.join-fees.signed', now()->addDay(), ['fee' => $fee]) }}" target="_blank" rel="noopener">請求書を見る</a>
        @endif
      @else
        <div class="alert w" style="margin:0">代理店の機能は、現在ご利用いただけません。運営までお問い合わせください。</div>
      @endif
    </div>
  @elseif ($application)
    <div class="card"><h3>代理店のお申込み（{{ $application->public_id }}）</h3>
      <dl class="kv"><dt>状態</dt><dd>{!! $application->badge() !!}</dd><dt>申込日時</dt><dd>{{ $application->submitted_at->format('Y-m-d H:i') }}</dd><dt>希望ランク</dt><dd>{{ $application->rank->code }} {{ $application->rank->name }}</dd></dl>
      <p class="hint" style="margin:0">審査結果はメールでお知らせします。</p>
    </div>
  @elseif (! $terms)
    <div class="alert i">代理店のお申込みの受付は準備中です。</div>
  @else
    <form class="card form" method="post" action="{{ route('merchant.agent.store') }}">@csrf
      <h3 style="margin:0">代理店に申し込む</h3>
      <p class="hint" style="margin:0">ご登録済みの加盟店情報（{{ $merchant->company }}・代表者 {{ $merchant->representative }}・{{ $merchant->address }}）でお申し込みいただけます。本人確認書類は加盟店審査で確認済みのため、再提出は不要です。代理店の審査（事業内容の確認）の後、代理店コードを発行し、この画面から代理店の機能をご利用いただけます。</p>
      <input type="hidden" name="terms_version" value="{{ $terms->id }}">
      @include('partials.join-fee-info', ['ranks' => $ranks])
      <x-select name="agent_rank_id" label="希望ランク" :required="true"
        :options="$ranks->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name.'（加盟金 '.$yen($r->termsOn()?->join_fee ?? 0).'・月額 '.$yen($r->termsOn()?->monthly_fee ?? 0).'・税込）'])->all()" />
      <x-field name="referrer_code" label="紹介者コード" placeholder="例：A-001" maxlength="16" hint="代理店の紹介を受けた方は入力してください（任意）。" />
      @include('partials.terms-box', ['terms' => $terms, 'label' => '代理店規約', 'name' => 'consent', 'url' => route('terms.agent'), 'text' => '代理店規約（'.$terms->version.'）に同意します'])
      @error('terms_version')<div class="err">{{ $message }}</div>@enderror
      <p class="hint" style="margin:0">同意した規約の版と日時を記録します。ランクは審査で決定します。</p>
      <div><button class="btn p" type="submit">申し込む</button></div>
    </form>
  @endif
</x-app>
