@php $portal = \App\Support\Portal::Admin; @endphp
<x-app :portal="$portal" title="メールテンプレート" :crumbs="[['システム管理', route('admin.system')]]">
  <div class="alert i">システムが送るメールの件名・本文・結びの文を変更できます。表（決済IDや金額など）・ボタン・確認コードは自動で入るため変更できません。空欄にした項目は標準の文面を使います。ウォレットアドレスや口座情報はメールに書かないでください。</div>
  <div class="tw"><table><thead><tr><th>宛先</th><th>メール</th><th>種類</th><th>状態</th><th>最終変更</th><th class="n">操作</th></tr></thead><tbody>
    @foreach ($mails as $name => $class)
      @foreach ($class::texts() as $variant => $text)
        @php $t = $edited[$name.'/'.$variant] ?? null; @endphp
        <tr><td>{{ $class::RECIPIENT }}</td><td>{{ $class::LABEL }}</td><td>{{ $text['label'] ?? $variant }}</td>
          <td>@if ($t)<span class="b i">変更あり</span>@else<span class="b">標準</span>@endif</td>
          <td>{{ $t?->updated_at?->format('Y-m-d H:i') }}@if ($t?->editor) {{ $t->editor->name }}@endif</td>
          <td class="act"><a class="btn s" href="{{ route('admin.mail-templates.edit', [$name, $variant]) }}">{{ $canEdit ? '編集' : '表示' }}</a></td></tr>
      @endforeach
    @endforeach
  </tbody></table></div>
</x-app>
