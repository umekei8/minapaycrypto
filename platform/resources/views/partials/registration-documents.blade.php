{{-- Admin: identity / registry documents of a merchant or agent, from its web application and added by admins. --}}
@php($ID = \App\Support\IdentityDocuments::class)
<div class="card"><h3>本人確認・登記書類</h3>
  @if (! $canView)
    <p class="hint" style="margin:0">書類の表示は、スーパー管理者・管理者・審査担当だけが行えます（{{ $documents->count() + $applicationDocs->count() }} 件）。</p>
  @else
    @if ($documents->isEmpty() && $applicationDocs->isEmpty())
      <div class="alert w" style="margin:0 0 10px">代表者の本人確認書類が登録されていません。</div>
    @else
      <ul style="margin:0;padding-left:18px">
        @foreach ($applicationDocs as $d)
          <li><a href="{{ $d['url'] }}" target="_blank" rel="noopener">{{ $d['label'] }}</a> <span class="hint">{{ $d['name'] }}（申込 {{ $d['source'] }}）</span></li>
        @endforeach
        @foreach ($documents as $d)
          <li><a href="{{ route('admin.registration-documents.show', $d) }}" target="_blank" rel="noopener">{{ $d->label() }}</a> <span class="hint">{{ $d->original_name }}（{{ $d->created_at->format('Y-m-d') }} 登録）</span></li>
        @endforeach
      </ul>
    @endif
    @if ($uploadUrl)
      <details style="margin-top:10px" @if ($errors->hasAny(['kind', 'file'])) open @endif><summary class="btn s">書類を追加</summary>
        <form class="form" method="post" action="{{ $uploadUrl }}" enctype="multipart/form-data" style="margin-top:8px">@csrf
          <x-select name="kind" label="書類" :options="$ID::KINDS" :required="true" />
          <x-select name="id_type" label="本人確認書類の種類（履歴事項全部証明書のときは不要）" :options="$ID::ID_TYPES" />
          <x-field name="file" label="ファイル" type="file" :required="true" accept=".pdf,.jpg,.jpeg,.png" hint="PDF・JPG・PNG、10MBまで。" />
          <button class="btn" type="submit">登録する</button>
        </form></details>
    @endif
    <p class="hint" style="margin-bottom:0">書類を開いた記録が残ります。</p>
  @endif
</div>
