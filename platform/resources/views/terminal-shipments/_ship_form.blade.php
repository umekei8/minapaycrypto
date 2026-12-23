{{-- Shipment registration: pick exactly $s->quantity terminals from $stock. --}}
@php($C = \App\Models\TerminalOrder::CARRIERS)
@php($one = (int) $s->quantity === 1)
<form class="card form" method="post" action="{{ $action }}" data-confirm="{{ $s->merchant->store_name }} への出荷登録（加盟店に発送のお知らせメールを送ります）">@csrf<h3>出荷登録</h3>
  @if ($stock->count() < $s->quantity)
    <div class="alert w">出荷できる在庫が足りません（在庫 {{ $stock->count() }}台／必要 {{ $s->quantity }}台）。{{ $shortHint }}</div>
  @endif
  <div class="f"><label>出荷する端末（{{ $one ? '1台を選ぶ' : $s->quantity.'台を選ぶ' }}）<span class="req">*</span></label>
    @forelse ($stock as $i => $t)
      <label style="font-weight:400"><input type="{{ $one ? 'radio' : 'checkbox' }}" name="terminal_ids[]" value="{{ $t->id }}" @checked(in_array($t->id, old('terminal_ids', $stock->take($s->quantity)->pluck('id')->all())))>
        <code>{{ $t->device_no }}</code> {{ $t->serial }}</label>
    @empty<p class="hint" style="margin:0">在庫がありません。</p>@endforelse
    @error('terminal_ids')<div class="err">{{ $message }}</div>@enderror</div>
  <div class="sec"><x-field name="shipped_on" label="発送日" type="date" :value="today()->toDateString()" :required="true" />
    <x-select name="carrier" label="配送業者" :options="array_combine($C, $C)" :required="true" /></div>
  <x-field name="tracking_no" label="追跡番号（送り状番号）" />
  <div class="row"><button class="btn p" type="submit" @disabled($stock->count() < $s->quantity)>出荷登録する（加盟店へメール）</button></div>
</form>
