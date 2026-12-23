@php
    use App\Models\AgentChangeRequest as C;
    $m = $c->agent;
@endphp
<x-app :portal="$portal" :title="'変更申請：'.$m->company" :crumbs="[['代理店審査', route('admin.agent-reviews.index')], ['変更申請', route('admin.agent-changes.index')]]">
  @if ($c->status === 'pending')<div class="alert i">申請中も代理店はこれまでの登録内容で利用できます。</div>@endif
  @error('comment')<div class="alert err">{{ $message }}</div>@enderror
  <div class="card"><h3>申請内容 {!! $c->badge() !!}</h3>
    <div class="tw"><table><thead><tr><th>項目</th><th>申請時の値</th><th>申請された値</th></tr></thead><tbody>
      @foreach ($c->fields as $f => [$old, $new])
        @if ($f === 'bank_account')
          <tr><td>{{ C::FIELDS[$f] }}</td><td>{{ $old ?? '（なし）' }}</td>
            <td><b>{{ $c->status === 'pending' ? \App\Support\BankAccount::text($c->bank_account) : $new }}</b>@if ($c->status === 'pending')<br><span class="hint">確認書類（通帳の写しなど）と名義・番号が一致するか確かめてください。</span>@endif</td></tr>
        @else
        <tr><td>{{ C::FIELDS[$f] ?? $f }}</td><td>{{ $old ?? '（なし）' }}
          @if ($c->status === 'pending' && $m->{$f} !== $old)<br><span class="b w">現在の値：{{ $m->{$f} ?? '（なし）' }}</span>@endif</td>
          <td><b>{{ $new ?? '（削除）' }}</b></td></tr>
        @endif
      @endforeach
    </tbody></table></div>
    @if ($c->reason)<p><span class="hint">変更の理由：</span>{{ $c->reason }}</p>@endif
  </div>
  <div class="sec" style="margin-top:16px">
    <div class="card"><h3>申請者</h3><dl class="kv">
      <dt>代理店</dt><dd><a href="{{ route('admin.agents.show', $m) }}">{{ $m->code }} {{ $m->company }}</a></dd>
      <dt>申請日時</dt><dd>{{ $c->created_at->format('Y-m-d H:i') }}</dd>
      <dt>申請者</dt><dd>{{ $c->requester?->name }}（{{ $c->requester?->email }}）</dd>
      <dt>確認書類</dt><dd>@if ($c->document_path)@if (auth('admin')->user()?->hasRole('super', 'admin', 'reviewer'))<a href="{{ route('admin.agent-changes.document', $c) }}" target="_blank" rel="noopener">{{ $c->document_name }}</a>@else{{ $c->document_name }} <span class="hint">（表示はスーパー管理者・管理者・審査担当のみ）</span>@endif@else なし @endif</dd>
      @if ($c->decided_at && $c->status !== 'canceled')<dt>処理</dt><dd>{{ $admins[$c->decided_by] ?? '—' }}（{{ $c->decided_at->format('Y-m-d H:i') }}）</dd>@endif
      @if ($c->comment)<dt>コメント</dt><dd>{{ $c->comment }}</dd>@endif
    </dl></div>
    @if ($c->status === 'pending' && $canAct)
      <div class="card"><h3>審査</h3>
        <form method="post" class="form" action="{{ route('admin.agent-changes.approve', $c) }}" id="f-approve">@csrf
          <div class="f"><label for="f-comment">コメント（却下時は必須・代理店にメールで通知）</label>
            <textarea id="f-comment" name="comment" rows="3" maxlength="500" style="height:auto;padding:12px 16px">{{ old('comment') }}</textarea></div>
          <div class="row">
            <button class="btn p" type="submit" data-confirm="この変更申請を承認し、代理店情報に反映（代理店にメールで通知）">承認して反映</button>
            <button class="btn o" type="submit" data-confirm="この変更申請を却下（コメントを代理店にメールで通知）" formaction="{{ route('admin.agent-changes.reject', $c) }}">却下</button>
          </div>
        </form>
      </div>
    @endif
  </div>
</x-app>
