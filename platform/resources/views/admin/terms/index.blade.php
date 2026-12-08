@php
    use App\Models\TermsVersion as T;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" title="規約の管理">
  <div class="alert i">規約は版ごとに登録します。施行日を過ぎた版は変更できません（申込者が同意した版を記録しているため）。改定するときは新しい版を登録してください。加盟店規約が登録されるまで、加盟店申込フォームは「準備中」と表示されます。</div>
  @foreach (T::KINDS as $kind => $label)
    <h2>{{ $label }}
      @if (in_array($kind, ['merchant', 'agent', 'user'], true))<a class="btn s" href="{{ route('terms.'.$kind) }}" target="_blank" rel="noopener" style="margin-left:8px">公開ページ</a>@endif
      @if ($canEdit)<a class="btn s" href="{{ route('admin.terms.create', ['kind' => $kind]) }}" style="margin-left:4px">＋ 新しい版</a>@endif</h2>
    <div class="tw"><table><thead><tr><th>版</th><th>施行日時</th><th>状態</th><th>登録</th><th class="n">操作</th></tr></thead><tbody>
      @forelse ($versions[$kind] ?? [] as $t)
        <tr><td><a href="{{ route('admin.terms.show', $t) }}">{{ $t->version }}</a></td><td>{{ $t->effective_at->format('Y-m-d H:i') }}</td>
          <td>@if ($current[$kind] === $t->id)<span class="b ok">施行中</span>@elseif ($t->effective_at->isFuture())<span class="b i">施行前</span>@else<span class="b">旧版</span>@endif</td>
          <td>{{ $t->created_at?->format('Y-m-d') }}</td>
          <td class="act">@if ($canEdit && $t->effective_at->isFuture())<a class="btn s" href="{{ route('admin.terms.edit', $t) }}">編集</a>@endif</td></tr>
      @empty<tr><td colspan="5" class="hint" style="text-align:center">まだ登録されていません。</td></tr>@endforelse
    </tbody></table></div>
  @endforeach
</x-app>
