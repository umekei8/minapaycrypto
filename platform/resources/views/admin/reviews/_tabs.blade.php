@php($pending = \App\Models\MerchantChangeRequest::where('status', 'pending')->count())
@php($open = \App\Models\MerchantApplication::whereIn('status', \App\Models\MerchantApplication::OPEN)->count())
<nav class="tabs" aria-label="審査の種類">
  <a href="{{ route('admin.reviews.index') }}" @class(['on' => $tab === 'new'])>新規審査<span class="cnt">{{ $open }}</span></a>
  <a href="{{ route('admin.reviews.changes.index') }}" @class(['on' => $tab === 'changes'])>変更申請<span class="cnt">{{ $pending }}</span></a>
</nav>
