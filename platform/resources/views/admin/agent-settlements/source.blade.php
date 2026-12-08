@php
    use App\Http\Controllers\Admin\AgentSettlementController as C;
    use App\Models\Agent;
@endphp
<x-app :portal="$portal" title="振込元口座（代理店報酬）" :crumbs="[['代理店精算', route('admin.agent-rewards.index')]]">
  <div class="alert i">代理店報酬の振込データ（全銀協フォーマット・総合振込）に入れる、振込元の口座です。委託者コードは、総合振込の契約時に金融機関から指定されます。カナ項目は通帳・契約書の表記どおりに入力してください（半角カナに変換して保存します）。</div>
  <form class="card form" method="post" action="{{ route('admin.agent-settlements.source.update') }}" style="max-width:720px">@csrf @method('PUT')
    <div class="sec">
      <x-field name="requester_code" :label="C::SOURCE_FIELDS['requester_code']" :value="$source['requester_code']" :required="true" inputmode="numeric" maxlength="10" />
      <x-field name="requester_name" :label="C::SOURCE_FIELDS['requester_name']" :value="$source['requester_name']" :required="true" placeholder="例：ｶﾞﾈﾂﾁ(ｶ" />
    </div>
    <div class="sec">
      <x-field name="bank_code" :label="C::SOURCE_FIELDS['bank_code']" :value="$source['bank_code']" :required="true" inputmode="numeric" maxlength="4" />
      <x-field name="bank_name" :label="C::SOURCE_FIELDS['bank_name']" :value="$source['bank_name']" :required="true" />
    </div>
    <div class="sec">
      <x-field name="branch_code" :label="C::SOURCE_FIELDS['branch_code']" :value="$source['branch_code']" :required="true" inputmode="numeric" maxlength="3" />
      <x-field name="branch_name" :label="C::SOURCE_FIELDS['branch_name']" :value="$source['branch_name']" :required="true" />
    </div>
    <div class="sec">
      <x-select name="type" :label="C::SOURCE_FIELDS['type']" :options="Agent::BANK_TYPES" :value="$source['type'] ?: 'ordinary'" :required="true" />
      <x-field name="number" :label="C::SOURCE_FIELDS['number']" :value="$source['number']" :required="true" inputmode="numeric" maxlength="7" />
    </div>
    <div class="row"><button class="btn p" type="submit">保存する</button><a class="btn" href="{{ route('admin.agent-rewards.index') }}">戻る</a></div>
  </form>
</x-app>
