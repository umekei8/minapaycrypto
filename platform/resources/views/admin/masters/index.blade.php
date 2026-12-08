@php
    use App\Http\Controllers\Admin\MasterController as MC;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
    $pct = fn ($r, $d = 2) => rtrim(rtrim(number_format((float) $r * 100, $d), '0'), '.').'%';
    $state = fn ($row, $now) => $now && $row->id === $now->id ? '<span class="b ok">適用中</span>' : ($row->effective_from->isFuture() ? '<span class="b i">適用前</span>' : '<span class="b">過去</span>');
    $tomorrow = today()->addDay()->toDateString();
    $del = fn ($kind, $row) => $canEdit && $row->effective_from->isFuture()
        ? '<form method="post" action="'.route('admin.masters.destroy', [$kind, $row->id]).'" data-confirm="この適用前の値を削除する">'.csrf_field().method_field('DELETE').'<button class="btn s" type="submit">削除</button></form>' : '';
@endphp
<x-app :portal="$portal" title="料率・ランクマスタ">
  <div class="alert i">料率・価格は「適用開始日」付きで管理します。変更は明日以降の日付で新しい値を登録します（すでに計算した決済・請求は変わりません）。適用前の値は削除できます。</div>

  <h2>プラットフォーム利用料率（税抜）</h2>
  <div class="sec">
    <div class="tw"><table><thead><tr><th>適用開始日</th><th class="n">料率</th><th>状態</th><th></th></tr></thead><tbody>
      @foreach ($fees as $r)<tr><td>{{ $r->effective_from->toDateString() }}</td><td class="n">{{ $pct($r->rate, 4) }}</td><td>{!! $state($r, $feeNow) !!}</td><td class="act">{!! $del('fee', $r) !!}</td></tr>@endforeach
    </tbody></table></div>
    @if ($canEdit)
      <form class="card form" method="post" action="{{ route('admin.masters.store', 'fee') }}">@csrf
        <h3 style="margin:0">料率を変更する</h3>
        <div class="f"><label for="fee-from">適用開始日 <span class="req">*</span></label><input id="fee-from" type="date" name="effective_from" min="{{ $tomorrow }}" value="{{ old('effective_from', $tomorrow) }}" required>@error('effective_from', 'fee')<div class="err">{{ $message }}</div>@enderror</div>
        <div class="f"><label for="fee-pct">料率（%・税抜） <span class="req">*</span></label><input id="fee-pct" name="percent" inputmode="decimal" value="{{ old('percent') }}" placeholder="例：6.5" required>@error('percent', 'fee')<div class="err">{{ $message }}</div>@enderror</div>
        <p class="hint" style="margin:0">決済ごとに、作成した日の料率を記録して使います。</p>
        <div><button class="btn p" type="submit">登録する</button></div>
      </form>
    @endif
  </div>

  <h2>消費税率</h2>
  <div class="sec">
    <div class="tw"><table><thead><tr><th>適用開始日</th><th class="n">税率</th><th>状態</th><th></th></tr></thead><tbody>
      @foreach ($taxes as $r)<tr><td>{{ $r->effective_from->toDateString() }}</td><td class="n">{{ $pct($r->rate) }}</td><td>{!! $state($r, $taxNow) !!}</td><td class="act">{!! $del('tax', $r) !!}</td></tr>@endforeach
    </tbody></table></div>
    @if ($canEdit)
      <form class="card form" method="post" action="{{ route('admin.masters.store', 'tax') }}">@csrf
        <h3 style="margin:0">税率を変更する</h3>
        <div class="f"><label for="tax-from">適用開始日 <span class="req">*</span></label><input id="tax-from" type="date" name="effective_from" min="{{ $tomorrow }}" value="{{ $tomorrow }}" required>@error('effective_from', 'tax')<div class="err">{{ $message }}</div>@enderror</div>
        <div class="f"><label for="tax-pct">税率（%） <span class="req">*</span></label><input id="tax-pct" name="percent" inputmode="decimal" placeholder="例：10" required>@error('percent', 'tax')<div class="err">{{ $message }}</div>@enderror</div>
        <div><button class="btn p" type="submit">登録する</button></div>
      </form>
    @endif
  </div>

  <h2>端末の価格・原価（税抜で登録）</h2>
  <div>
    <div class="tw"><table><thead><tr><th>項目</th><th>適用開始日</th><th class="n">税抜</th><th class="n">税込</th><th>状態</th><th></th></tr></thead><tbody>
      @foreach (MC::PRICE_ITEMS as $item => $label)
        @php($list = $prices[$item] ?? collect())
        @php($now = \App\Models\ProductPrice::for($item))
        @forelse ($list as $r)
          <tr><td>{{ $label }}</td><td>{{ $r->effective_from->toDateString() }}</td><td class="n">{{ PV::yen($r->amount_excl_tax) }}</td><td class="n">{{ PV::yen($r->amountInclTax()) }}<br><span class="hint">税 {{ $pct($r->tax_rate) }}</span></td><td>{!! $state($r, $now) !!}</td><td class="act">{!! $del('price', $r) !!}</td></tr>
        @empty
          <tr><td>{{ $label }}</td><td colspan="5" class="hint">未設定</td></tr>
        @endforelse
      @endforeach
    </tbody></table></div>
    @if ($canEdit)
      <form class="card form" style="margin-top:16px" method="post" action="{{ route('admin.masters.store', 'price') }}">@csrf
        <h3 style="margin:0">価格を変更する</h3>
        <x-select name="item" label="項目" :options="MC::PRICE_ITEMS" :required="true" />
        <div class="f"><label for="price-from">適用開始日 <span class="req">*</span></label><input id="price-from" type="date" name="effective_from" min="{{ $tomorrow }}" value="{{ $tomorrow }}" required>@error('effective_from', 'price')<div class="err">{{ $message }}</div>@enderror</div>
        <div class="f"><label for="price-amt">金額（円・税抜） <span class="req">*</span></label><input id="price-amt" name="amount" type="number" min="0" step="1" required>@error('amount', 'price')<div class="err">{{ $message }}</div>@enderror</div>
        <x-select name="tax_percent" label="消費税率" :options="['10' => '10%', '8' => '8%', '0' => '0%（非課税）']" :required="true" />
        <div><button class="btn p" type="submit">登録する</button></div>
      </form>
    @endif
  </div>

  <h2>送料の地域設定（国内のみ・1回の配送あたり）</h2>
  <div class="card">
    <p class="hint" style="margin-top:0">空欄の都道府県は全国一律の送料（上の表「送料（全国一律・1配送あたり）」：@if ($shipBase){{ PV::yen($shipBase->amount_excl_tax) }}（税込 {{ PV::yen($shipBase->amountInclTax()) }}）@else未設定@endif）を使います。金額は税抜で、税率は全国一律の送料と同じです。保存するとこれからの注文に適用します（注文済みの請求書は変わりません）。お届け先は国内（都道府県名から始まる住所）のみ受け付けます。</p>
    <form method="post" action="{{ route('admin.masters.shipping') }}">@csrf @method('PUT')
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:6px 14px">
        @foreach (\App\Support\Prefectures::LIST as $i => $p)
          <label style="display:flex;align-items:center;gap:6px;font-size:13px"><span style="width:5em">{{ $p }}</span>
            <input name="ship[{{ $i }}]" type="number" min="0" step="1" value="{{ old('ship.'.$i, $shipOwn[$p] ?? '') }}" placeholder="一律" style="width:90px" @disabled(! $canEdit) aria-label="{{ $p }}の送料（税抜）"></label>
        @endforeach
      </div>
      @error('ship.*')<div class="err">{{ $message }}</div>@enderror
      @if ($canEdit)<div class="row" style="margin-top:12px"><button class="btn p" type="submit">地域設定を保存する</button></div>@endif
    </form>
  </div>

  <h2>代理店ランク（金額はすべて税込）</h2>
  <div>
    <div class="tw"><table><thead><tr><th>ランク・適用開始日</th><th class="n">加盟金<br><span class="hint">税込</span></th><th class="n">月額費用<br><span class="hint">税込</span></th><th class="n">端末販売報酬<br><span class="hint">1台・税込</span></th><th class="n">継続報酬</th><th class="n">紹介報酬</th><th>状態</th><th></th></tr></thead><tbody>
      @foreach ($ranks as $rank)
        @php($now = $rank->termsOn())
        @foreach ($rankTerms[$rank->id] ?? [] as $t)
          <tr><td>{{ $rank->code }} {{ $rank->name }}<br><span class="hint">{{ $t->effective_from->toDateString() }}〜</span></td><td class="n">{{ PV::yen($t->join_fee) }}</td><td class="n">{{ PV::yen($t->monthly_fee) }}</td>
            <td class="n">{{ PV::yen($t->terminal_reward) }}</td><td class="n">{{ $pct($t->continuing_rate, 4) }}</td><td class="n">{{ $pct($t->referral_rate, 4) }}</td><td>{!! $state($t, $now) !!}</td><td class="act">{!! $del('rank', $t) !!}</td></tr>
        @endforeach
      @endforeach
    </tbody></table></div>
    @if ($canEdit)
      <form class="card form" method="post" action="{{ route('admin.masters.store', 'rank') }}" style="margin-top:16px;max-width:560px">@csrf
        <h3 style="margin:0">ランクの条件を変更する</h3>
        <x-select name="agent_rank_id" label="ランク" :options="$ranks->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name])->all()" :required="true" />
        <div class="f"><label for="rank-from">適用開始日 <span class="req">*</span></label><input id="rank-from" type="date" name="effective_from" min="{{ $tomorrow }}" value="{{ old('effective_from', $tomorrow) }}" required>@error('effective_from', 'rank')<div class="err">{{ $message }}</div>@enderror</div>
        @foreach ([['join_fee', '加盟金（円・税込）', null], ['monthly_fee', '月額費用（円・税込）', null], ['terminal_reward', '端末販売報酬（円／台・税込）', null], ['continuing_percent', '継続報酬（%）', '例：0.2'], ['referral_percent', '紹介報酬（%）', '例：5']] as [$n, $l, $h])
          <div class="f"><label for="rank-{{ $n }}">{{ $l }} <span class="req">*</span></label><input id="rank-{{ $n }}" name="{{ $n }}" inputmode="decimal" value="{{ old($n) }}" required>@error($n, 'rank')<div class="err">{{ $message }}</div>@enderror @if ($h)<div class="hint">{{ $h }}</div>@endif</div>
        @endforeach
        <p class="hint" style="margin:0">金額はすべて消費税込みで入力してください（報酬・月額費用・加盟金を税込で統一しています）。変更しない項目も、現在の値を入力してください。月額費用は各月の1日時点の値、報酬は出荷日・決済完了日時点の値を使います。</p>
        <div><button class="btn p" type="submit">登録する</button></div>
      </form>
    @endif
  </div>
  <h2>加盟店キャッシュバック（参照のみ）</h2>
  <div class="tw"><table><thead><tr><th>月内の決済回数目</th><th class="n">料率</th></tr></thead><tbody>
    @foreach ($tiers as $t)<tr><td>{{ $t->nth }}回目{{ $loop->last ? '以降' : '' }}</td><td class="n">{{ $pct($t->rate) }}</td></tr>@endforeach
  </tbody></table></div>
  <p class="hint">キャッシュバックの最低支払額：{{ PV::yen($minPayout) }}。代理店ランクとキャッシュバックは、代理店・キャッシュバックの機能と合わせて編集できるようにします。</p>
</x-app>
