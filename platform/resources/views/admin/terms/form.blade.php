@php
    use App\Models\TermsVersion as T;
    $portal = \App\Support\Portal::Admin;
    $new = ! $t->exists;
@endphp
<x-app :portal="$portal" :title="$new ? '規約の版を登録' : '規約の版を編集：'.(T::KINDS[$t->kind] ?? '').' '.$t->version" :crumbs="[['規約の管理', route('admin.terms.index')]]">
  <form class="card form" style="max-width:none" method="post" action="{{ $new ? route('admin.terms.store') : route('admin.terms.update', $t) }}">@csrf @unless ($new) @method('PUT') @endunless
    <x-select name="kind" label="種類" :options="T::KINDS" :value="$t->kind" :required="true" />
    <x-field name="version" label="版" :value="$t->version" :required="true" maxlength="16" placeholder="例：第1.0版" />
    <x-field name="effective_at" label="施行日" type="date" :value="$t->effective_at?->toDateString()" :required="true" hint="今日を選ぶと登録した時点から施行されます。施行日を過ぎると変更できません。" />
    <div class="f"><label for="f-body">本文 <span class="req">*</span></label>
      <textarea id="f-body" name="body" rows="24" required style="height:auto;padding:12px 16px;line-height:1.7">{{ old('body', $t->body) }}</textarea>
      @error('body')<div class="err">{{ $message }}</div>@enderror
      <div class="hint">入力したとおりの改行で公開ページに表示します（HTML は使えません）。</div></div>
    <div class="row"><button class="btn p" type="submit">{{ $new ? '登録する' : '保存する' }}</button><a class="btn" href="{{ route('admin.terms.index') }}">キャンセル</a></div>
  </form>
</x-app>
