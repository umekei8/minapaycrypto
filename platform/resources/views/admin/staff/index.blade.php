@php $portal = \App\Support\Portal::Admin; @endphp
<x-app :portal="$portal" title="担当者管理">
  <div class="row" style="margin-bottom:10px"><span class="sp" style="flex:1"></span><a class="btn p" href="{{ route('admin.staff.create') }}">＋ 担当者を追加</a></div>
  <div class="tw"><table>
    <thead><tr><th>氏名</th><th>メール</th><th>権限</th><th>2段階認証</th><th>最終ログイン</th><th>状態</th><th class="n">操作</th></tr></thead>
    <tbody>
    @foreach ($staff as $s)
      <tr>
        <td>{{ $s->name }}@if ($s->is(auth('admin')->user())) <span class="hint">（自分）</span>@endif</td>
        <td>{{ $s->email }}</td>
        <td>{{ $s->roleLabel() }}</td>
        <td>{{ in_array($s->id, $totp) ? '認証アプリ' : (in_array($s->id, $off) ? 'オフ' : 'メール') }}</td>
        <td>{{ $s->last_login_at?->format('Y-m-d H:i') ?? '未ログイン' }}</td>
        <td><span class="b {{ $s->status === 'active' ? 'ok' : 'r' }}">{{ $s->status === 'active' ? '有効' : '停止中' }}</span></td>
        <td class="act"><a class="btn s" href="{{ route('admin.staff.edit', $s) }}">編集</a></td>
      </tr>
    @endforeach
    </tbody>
  </table></div>
  <div class="card" style="margin-top:16px">
    <h3>権限一覧</h3>
    <div class="tw"><table><thead><tr><th>権限</th><th>できること</th></tr></thead><tbody>
      @foreach (\App\Models\AdminUser::ROLES as [$label, $desc])<tr><td>{{ $label }}</td><td>{{ $desc }}</td></tr>@endforeach
    </tbody></table></div>
    <p class="hint" style="margin-bottom:0">担当者管理はスーパー管理者だけが使えます。各画面の権限は、画面の公開に合わせて適用します。</p>
  </div>
</x-app>
