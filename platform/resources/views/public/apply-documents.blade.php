<x-guest :portal="$portal" title="書類の再提出">
  <p>申込ID <b>{{ $app->public_id }}</b>（{{ $app->store_name }}）について、次の書類をもう一度アップロードしてください。</p>
  @if ($app->decision_reason)<div class="alert i">理由：{{ $app->decision_reason }}</div>@endif
  <form class="form" method="post" action="{{ URL::temporarySignedRoute('merchant.apply.resubmit', now()->addHour(), ['application' => $app]) }}" enctype="multipart/form-data">@csrf
    @foreach ($returned as $d)
      <x-field :name="'doc_'.$d->id" :label="\App\Models\ApplicationDocument::KINDS[$d->kind] ?? $d->kind" type="file" :required="true" accept=".pdf,.jpg,.jpeg,.png" hint="PDF・JPG・PNG、10MBまで。" />
    @endforeach
    <button class="btn p w" type="submit">提出する</button>
  </form>
</x-guest>
