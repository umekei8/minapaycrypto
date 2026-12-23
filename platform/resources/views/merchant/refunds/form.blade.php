@php
    use App\Models\Refund as R;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Merchant;
    $new = ! $r->exists;
@endphp
<x-app :portal="$portal" :title="$new ? '返金を記録：'.$p->public_id : '返金の記録を編集：'.$r->public_id" :crumbs="[['取引管理', route('merchant.payments.index')], [$p->public_id, route('merchant.payments.show', $p)]]">
  <div class="alert i">暗号資産の決済は取り消せません。返金はお店からお客様へ個別に行い（現金・振込・お店のウォレットからの送金など）、その内容をここに記録します。このシステムが送金することはありません。</div>
  <div class="card" style="margin-top:12px"><h3>元の決済</h3><dl class="kv">
    <dt>決済ID</dt><dd><a href="{{ route('merchant.payments.show', $p) }}"><code>{{ $p->public_id }}</code></a>（{{ $p->created_at->format('Y-m-d H:i') }}・{{ PV::STATUS[$p->status][0] ?? $p->status }}）</dd>
    <dt>請求額</dt><dd>{{ PV::yen($p->total_jpy) }}</dd>
    <dt>受け取った数量</dt><dd>{!! PV::coinIcon($p->currency) !!}{{ PV::amount($p->received_amount, $p->currency) }} {{ $p->currency }}</dd>
    @if ($p->rate_jpy)<dt>決済時レート</dt><dd>1 {{ $p->currency }} = {{ PV::yen($p->rate_jpy) }}</dd>@endif
    <dt>これまでの返金</dt><dd>@forelse ($others as $o)<a href="{{ route('merchant.refunds.show', $o) }}">{{ $o->public_id }}</a> {{ PV::yen($o->amount_jpy) }} {!! $o->badge() !!}<br>@empty なし @endforelse</dd>
  </dl></div>
  <form method="post" action="{{ $new ? route('merchant.refunds.store', $p) : route('merchant.refunds.update', $r) }}">@csrf @unless ($new) @method('PUT') @endunless
    <div class="card form" style="margin-top:16px"><h3>返金の内容</h3>
      <div class="sec">
        <x-select name="scope" label="返金の範囲" :options="['full' => '全額', 'partial' => '一部']" :value="$r->scope" :required="true" />
        <x-field name="amount_jpy" label="返金額（円・記録用）" type="number" min="1" :value="$r->amount_jpy" :required="true" hint="帳簿・レポート用の円の金額です。" />
      </div>
      <x-select name="reason" label="理由" :options="R::REASONS" :value="$r->reason" :required="true" />
      <x-select name="method" label="返金方法" :options="R::METHODS" :value="$r->method" :required="true" />
      <div data-show-when="method:crypto_same,crypto_other">
        <div class="sec">
          <x-select name="currency" label="返金した通貨" :options="array_combine(PV::coins(), PV::coins())" :value="$r->currency" />
          <x-field name="crypto_amount" label="返金した数量" :value="$r->crypto_amount !== null ? PV::amount($r->crypto_amount, $r->currency) : null" inputmode="decimal" hint="送金手数料（ガス代など）はお店の負担です。" />
        </div>
        <x-field name="to_address" label="返金先アドレス（お客様）" :value="$r->to_address" spellcheck="false" hint="元の決済の送金元アドレスを初期値にしています。お客様に指定された返金先が違う場合は書き換えてください。" />
        <x-field name="tx_hash" label="返金のトランザクションID（送金後に入力）" hint="入力すると、返金先アドレスと数量をチェーン上の送金と自動で照合します（{{ \App\Models\Currency::where('enabled', true)->where('code', 'USDC')->exists() ? 'ETH・JPYC・USDC' : 'ETH・JPYC' }} は照合用のキー設定後）。" :value="$r->tx_hash" spellcheck="false" />
      </div>
    </div>
    <div class="card form" style="margin-top:16px"><h3>状態・メモ</h3>
      <div class="sec">
        <x-select name="status" label="状態" :options="['done' => '返金済', 'pending' => '対応中（これから返金する）']" :value="$r->status" :required="true" />
        <x-field name="refunded_at" label="返金日" type="date" :value="$r->refunded_at?->toDateString() ?? now()->toDateString()" hint="返金済のときに記録します。" />
      </div>
      @if ($p->customer_email)
        <div class="f"><label><input type="checkbox" name="notify_customer" value="1" @checked(old('notify_customer', $r->notify_customer)) @disabled($r->customer_notified_at)>
          返金済にしたとき、お客様に返金のお知らせメールを送る</label>
          <div class="hint">@if ($r->customer_notified_at){{ $r->customer_notified_at->format('Y-m-d H:i') }} に送信済みです（1回だけ送ります）。@else送り先は決済時のメールアドレスです。アドレスやトランザクションIDはメールに載せません。@endif</div></div>
      @endif
      <div class="f"><label for="f-memo">メモ（社内用）</label><textarea id="f-memo" name="memo" maxlength="2000">{{ old('memo', $r->memo) }}</textarea>@error('memo')<div class="err">{{ $message }}</div>@enderror</div>
      <div class="row"><button class="btn p" type="submit">{{ $new ? '返金を記録する' : '保存する' }}</button><a class="btn" href="{{ $new ? route('merchant.payments.show', $p) : route('merchant.refunds.show', $r) }}">戻る</a></div>
      <p class="hint" style="margin:0">記録は削除できません。誤りは編集するか「記録を取消」で無効にします（履歴はすべて残ります）。返金した決済も、プラットフォーム利用料・キャッシュバックの対象のままです。</p>
    </div>
  </form>
</x-app>
