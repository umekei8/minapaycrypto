@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 2), '0'), '.').'%';
@endphp
<x-app :portal="$portal" title="代理店情報">
  @error('change')<div class="alert err">{{ $message }}</div>@enderror
  @if ($pending)
    <div class="alert w">{{ $pending->created_at->format('Y-m-d H:i') }} に申請した変更（{{ $pending->summary() }}）を運営が確認中です。反映されるとメールでお知らせします。
      @if ($isOwner)<form method="post" action="{{ route('agent.profile.change.cancel', $pending) }}" data-confirm="この変更申請を取り消す" style="display:inline">@csrf<button class="btn s" type="submit">申請を取り消す</button></form>@endif</div>
  @else
    <div class="row" style="margin-bottom:12px;align-items:center"><span class="hint">登録内容の変更は「変更を申請」から行い、運営の確認後に反映されます。</span><span class="sp" style="flex:1"></span>
      @if ($isOwner)<a class="btn p" href="{{ route('agent.profile.change') }}">変更を申請</a>@else<span class="hint">変更の申請はオーナーのユーザーが行えます。</span>@endif</div>
  @endif
  <div class="sec">
    <div class="card"><h3>代理店情報</h3><dl class="kv">
      <dt>代理店コード</dt><dd>{{ $a->code }}</dd><dt>ランク</dt><dd>{{ $a->rank->code }} {{ $a->rank->name }}</dd>
      <dt>会社名・屋号</dt><dd>{{ $a->company }}</dd><dt>代表者</dt><dd>{{ $a->representative }}</dd>
      <dt>連絡先メール</dt><dd>{{ $a->email }}</dd><dt>電話番号</dt><dd>{{ $a->phone }}</dd>
      <dt>住所</dt><dd>@if ($a->postal_code)〒{{ $a->postal_code }} @endif{{ $a->address }}</dd>
      <dt>インボイス登録番号</dt><dd>{{ $a->invoice_registration_number ?? '未登録' }}</dd>
      <dt>報酬の振込先</dt><dd>{{ \App\Support\BankAccount::masked($a->bank_account) ?? '未登録（「変更を申請」から登録してください）' }}</dd>
      <dt>紹介元</dt><dd>{{ $a->referrer?->code ?? 'なし' }}</dd><dt>登録日</dt><dd>{{ $a->created_at->format('Y-m-d') }}</dd>
    </dl></div>
    <div class="card"><h3>ランクの条件</h3>
      @if ($term)<dl class="kv"><dt>月額費用</dt><dd>{{ PV::yen($term->monthly_fee) }}（税込）</dd><dt>端末販売報酬</dt><dd>{{ PV::yen($term->terminal_reward) }}／台（税込）</dd><dt>継続報酬</dt><dd>紹介加盟店の決済額の {{ $pct($term->continuing_rate) }}</dd><dt>紹介報酬</dt><dd>紹介した代理店の加盟金、紹介した加盟店のオンライン初期費用・オンライン月額費用（いずれも税込）の {{ $pct($term->referral_rate) }}</dd></dl>
      @else<p class="hint">未設定です。</p>@endif
    </div>
  </div>
  @if ($history->isNotEmpty())
    <h2>申請履歴</h2>
    <div class="card"><div class="tw"><table><thead><tr><th>申請日時</th><th>項目</th><th>状態</th><th>運営からのコメント</th></tr></thead><tbody>
      @foreach ($history as $h)<tr><td>{{ $h->created_at->format('Y-m-d H:i') }}</td><td style="white-space:normal">{{ $h->summary() }}</td><td>{!! $h->badge() !!}</td><td style="white-space:normal">{{ $h->comment }}</td></tr>@endforeach
    </tbody></table></div></div>
  @endif
</x-app>
