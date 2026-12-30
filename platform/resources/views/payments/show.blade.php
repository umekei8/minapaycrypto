@php
    use App\Support\PaymentView as PV;
    $admin = $portal === \App\Support\Portal::Admin;
    $cur = $p->currency;
    $txs = $p->transactions()->orderBy('id')->get();
    $logs = $p->statusLogs()->orderBy('id')->get();
    $alerts = \App\Models\PaymentAlert::where('payment_id', $p->id)->when(! $admin, fn ($q) => $q->forMerchants())->latest('id')->get();
    $refunds = \App\Models\Refund::where('payment_id', $p->id)->orderBy('id')->get();
    $owner = ! $admin && auth('merchant')->user()?->role === 'owner';
    $refundable = in_array($p->status, \App\Http\Controllers\Merchant\RefundController::REFUNDABLE, true) && \Brick\Math\BigDecimal::of($p->received_amount ?? 0)->isPositive();
@endphp
<x-app :portal="$portal" :title="'取引詳細：'.$p->public_id" :crumbs="[['取引管理', $portal->route('payments.index')]]">
  @foreach ($alerts->where('status', 'open') as $a)
    <div class="alert {{ $a->type === 'monitor_error' ? 'i' : 'w' }}" style="margin-bottom:12px">{!! $a->badge() !!} {{ $a->message }}<span class="hint">（{{ $a->raised_at->format('Y-m-d H:i') }}）</span></div>
  @endforeach
  <div class="card">
    <div class="hero">
      @if ($cur)<img src="{{ asset('img/coins/'.strtolower($cur).'.png') }}" alt="{{ $cur }}">@endif
      <div>
        <div class="q">@if ($cur){{ PV::amount($p->crypto_amount, $cur) }} {{ $cur }}@else{{ PV::yen($p->total_jpy) }}@endif</div>
        <div class="y">{{ PV::yen($p->total_jpy) }}@if ($p->rate_jpy)（決済時レート 1 {{ $cur }} = {{ PV::yen($p->rate_jpy) }}）@endif</div>
      </div>
      <span class="sp" style="flex:1"></span>{!! PV::badge($p->status) !!}
    </div>
    @if ($cur && in_array($p->status, ['detected', 'confirmed', 'overpaid', 'underpaid'], true))
      <div style="margin-top:14px">{!! PV::progress($p) !!}
        <p class="hint" style="margin:4px 0 0">{{ PV::MODE[$p->mode] ?? $p->mode }}モード：@if ((int) $p->required_confirmations === 0)送金の検知で完了します。@else{{ $p->required_confirmations }}承認で完了します。@endif</p>
      </div>
    @endif
    @error('cancel')<div class="alert err" style="margin-top:12px">{{ $message }}</div>@enderror
  </div>

  <div class="sec">
    <div class="card"><h3>決済内容</h3><dl class="kv">
      <dt>決済ID</dt><dd><code>{{ $p->public_id }}</code></dd>
      @if ($admin && isset($merchant))<dt>加盟店</dt><dd>{{ $merchant->code }} {{ $merchant->store_name }}</dd>@endif
      <dt>チャネル</dt><dd>{{ PV::CHANNEL[$p->channel] ?? $p->channel }}@if ($terminal)（<a href="{{ $portal->route('terminals.show', $terminal) }}">{{ $terminal->device_no }}</a>）@endif</dd>
      <dt>金額（円）</dt><dd>{{ PV::yen($p->amount_jpy) }}</dd>
      @if ($p->fee_payer === 'customer')<dt>利用料（お客様負担・税込）</dt><dd>{{ PV::yen($p->fee_jpy) }}</dd>@endif
      <dt>請求額（円）</dt><dd>{{ PV::yen($p->total_jpy) }}</dd>
      @if ($cur)
        <dt>請求数量</dt><dd>{{ PV::amount($p->crypto_amount, $cur) }} {{ $cur }}@if (in_array($cur, ['BTC', 'ETH', 'JPYC', 'USDC', 'USDT'], true))<br><span class="hint">識別用の端数（最小単位で数〜数千）を含みます</span>@endif</dd>
        @if ($p->market_rate_jpy)<dt>レート</dt><dd>市場平均 {{ PV::yen($p->market_rate_jpy) }} ／ 適用 {{ PV::yen($p->rate_jpy) }}</dd>@endif
      @endif
      <dt>利用料の負担</dt><dd>{{ $p->fee_payer === 'customer' ? 'お客様' : '加盟店（月末に円で請求）' }}</dd>
      @if ($p->description)<dt>内容</dt><dd>{{ $p->description }}</dd>@endif
      @if ($p->order_id)<dt>注文番号</dt><dd>{{ $p->order_id }}</dd>@endif
      <dt>作成</dt><dd>{{ $p->created_at->format('Y-m-d H:i:s') }}</dd>
      <dt>支払期限</dt><dd>{{ $p->expires_at->format('Y-m-d H:i:s') }}</dd>
      @if ($p->confirmed_at)<dt>完了</dt><dd>{{ $p->confirmed_at->format('Y-m-d H:i:s') }}</dd>@endif
    </dl></div>
    <div class="card"><h3>ブロックチェーン</h3>
      @if ($cur)
      <dl class="kv">
        <dt>ネットワーク</dt><dd>{{ PV::NETWORK[$p->network] ?? $p->network }}</dd>
        <dt>受取アドレス</dt><dd><code style="word-break:break-all">{{ $p->pay_to_address }}</code></dd>
        @if ($p->destination_tag !== null)<dt>宛先タグ</dt><dd><code>{{ $p->destination_tag }}</code></dd>@endif
        @if ($p->sol_reference)<dt>リファレンス</dt><dd><code style="word-break:break-all">{{ $p->sol_reference }}</code></dd>@endif
        <dt>受取数量</dt><dd>{{ PV::amount($p->received_amount, $cur) }} {{ $cur }}</dd>
        <dt>承認数</dt><dd>{{ $p->current_confirmations }}@if ($p->required_confirmations) / {{ $p->required_confirmations }}@endif</dd>
        @if ($p->last_checked_at)<dt>最終確認</dt><dd>{{ $p->last_checked_at->format('Y-m-d H:i:s') }}</dd>@endif
      </dl>
      @if ($txs->isNotEmpty())
        <div class="tw" style="margin-top:12px"><table><thead><tr><th>トランザクション</th><th class="n">数量</th><th>承認</th><th>検知</th></tr></thead><tbody>
          @foreach ($txs as $t)
            <tr><td>@if ($u = PV::explorer($cur, $t->tx_hash))<a href="{{ $u }}" target="_blank" rel="noopener noreferrer"><code>{{ PV::shortAddress($t->tx_hash) }}</code></a>@else<code>{{ PV::shortAddress($t->tx_hash) }}</code>@endif
              @if ($t->from_address)<br><span class="hint">送金元 {{ PV::shortAddress($t->from_address) }}</span>@endif</td>
              <td class="n">{{ PV::amount($t->amount, $cur) }}</td><td>@if ($t->status === 'dropped')<span class="b r">無効</span>@else{{ $t->confirmations }}@endif</td><td>{{ $t->detected_at->format('m-d H:i') }}</td></tr>
          @endforeach
        </tbody></table></div>
      @else
        <p class="hint" style="margin-bottom:0">まだ送金は検知されていません。</p>
      @endif
      @else
        <p class="hint" style="margin:0">お客様がまだ通貨を選んでいません。</p>
      @endif
    </div>
  </div>

  <div class="sec">
    <div class="card"><h3>経過</h3><ul class="tl">
      <li><time>{{ $p->created_at->format('Y-m-d H:i:s') }}</time>決済作成（{{ PV::CHANNEL[$p->channel] ?? $p->channel }}）</li>
      @foreach ($logs as $l)
        <li><time>{{ \Illuminate\Support\Carbon::parse($l->at)->format('Y-m-d H:i:s') }}</time>{{ PV::STATUS[$l->to][0] ?? $l->to }}<span class="hint">（{{ PV::SOURCE[$l->source] ?? $l->source }}）</span></li>
      @endforeach
    </ul></div>
    <div class="card"><h3>操作</h3>
      @if (! $admin && in_array($p->status, \App\Models\Payment::CANCELABLE, true))
        <form method="post" action="{{ $portal->route('payments.cancel', $p) }}" data-confirm="この決済を取り消す" data-danger>@csrf
          <button class="btn o" type="submit">この決済を取り消す</button>
        </form>
        <p class="hint">送金の検知前だけ取り消せます。取り消した後に届いた送金は自動では反映されません。</p>
      @elseif ($owner && $refundable)
        <a class="btn" href="{{ route('merchant.refunds.create', $p) }}">返金を記録</a>
        <p class="hint">暗号資産の決済は取り消せません。お客様へ返金したら、その内容をここから記録します。</p>
      @else
        <p class="hint" style="margin:0">@if ($admin)返金は加盟店とお客様の間で行うため、Admin は閲覧のみです。@elseif ($refundable)返金の記録は、オーナー権限のユーザーが行います。@else送金の検知後は取り消せません。@endif</p>
      @endif
      @if ($admin && ($canComplete ?? false))
        <form class="form" style="margin-top:12px" method="post" action="{{ route('admin.payments.complete', $p) }}" data-confirm="この決済を手動で完了にする（受取数量 {{ PV::amount($p->received_amount, $cur) }} {{ $cur }} で利用料を計算し、加盟店へ通知します）">@csrf
          <div class="f"><label for="f-complete">手動で完了にする理由（必須・操作ログに残ります）</label><input id="f-complete" name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="例：加盟店がお客様と不足分の精算を確認済み"></div>
          @error('reason')<div class="err">{{ $message }}</div>@enderror @error('complete')<div class="err">{{ $message }}</div>@enderror
          <div><button class="btn o" type="submit">手動で完了にする</button></div>
        </form>
      @endif
      @if (in_array($p->status, \App\Models\PaymentLink::COMPLETED, true) && in_array($p->channel, ['link', 'invoice', 'tag', 'api'], true))
        <p style="margin:10px 0 0"><a class="btn s" href="{{ route('pay.receipt.show', $p) }}" target="_blank" rel="noopener">お客様向けの領収書を表示</a></p>
      @endif
    </div>
  </div>
  @php($memoField = $admin ? 'admin_memo' : 'merchant_memo')
  @php($canMemo = $admin ? auth('admin')->user()->hasRole('super', 'admin', 'reviewer', 'accounting') : true)
  <div class="sec">
    <form class="card form" method="post" action="{{ $portal->route('payments.memo', $p) }}">@csrf @method('PUT')
      <h3 style="margin:0">メモ{{ $admin ? '（運営用・加盟店には表示されません）' : '' }}</h3>
      <textarea name="memo" rows="3" maxlength="2000" style="height:auto;padding:12px 16px" aria-label="メモ" @disabled(! $canMemo)>{{ old('memo', $p->$memoField) }}</textarea>
      @error('memo')<div class="err">{{ $message }}</div>@enderror
      @if ($canMemo)<div><button class="btn" type="submit">メモを保存</button></div>@endif
    </form>
    @if ($admin && ($opLogs ?? collect())->isNotEmpty())
      <div class="card"><h3>操作ログ</h3><ul class="tl">
        @foreach ($opLogs as $l)<li><time>{{ $l->created_at->format('Y-m-d H:i') }}</time>{{ $admins[$l->actor_id] ?? '運営' }}：{{ ['payment.completed_manually' => '手動で完了にした', 'payment.memo' => 'メモを更新'][$l->action] ?? $l->action }}@if ($l->reason)<span class="hint">（{{ $l->reason }}）</span>@endif</li>@endforeach
      </ul></div>
    @endif
  </div>
  @if ($refunds->isNotEmpty() || $alerts->isNotEmpty())
    <div class="sec">
      <div class="card"><h3>返金の記録</h3>
        @forelse ($refunds as $r)
          <p style="margin:0 0 6px"><a href="{{ $portal->route('refunds.show', $r) }}">{{ $r->public_id }}</a> {{ PV::yen($r->amount_jpy) }}（{{ \App\Models\Refund::METHODS[$r->method] ?? $r->method }}） {!! $r->badge() !!}</p>
        @empty
          <p class="hint" style="margin:0">なし</p>
        @endforelse
      </div>
      <div class="card"><h3>アラート</h3>
        @forelse ($alerts as $a)
          <p style="margin:0 0 6px">{!! $a->badge() !!} {{ $a->raised_at->format('Y-m-d H:i') }} @if ($a->status === 'open')<span class="b r">未処理</span>@else<span class="b ok">対応済</span><br><span class="hint">{{ $a->resolution }}</span>@endif</p>
        @empty
          <p class="hint" style="margin:0">なし</p>
        @endforelse
      </div>
    </div>
  @endif
</x-app>
