@php($portal = \App\Support\Portal::Admin)
<x-app :portal="$portal" :title="(\App\Models\TermsVersion::KINDS[$t->kind] ?? '').' '.$t->version" :crumbs="[['規約の管理', route('admin.terms.index')]]">
  <p class="hint">施行 {{ $t->effective_at->format('Y-m-d H:i') }}</p>
  <div class="card doc" style="white-space:pre-wrap">{{ $t->body }}</div>
</x-app>
