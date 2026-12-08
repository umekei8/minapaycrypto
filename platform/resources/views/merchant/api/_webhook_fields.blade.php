@php
    use App\Models\WebhookEndpoint;
    $chosen = old('events', $endpoint?->enabled_events ?? []);
    $scope = old('scope', $endpoint && $endpoint->enabled_events !== null ? 'selected' : 'all');
@endphp
<x-field name="url" type="url" label="送信先 URL（https）" :required="true" maxlength="2000" :value="$endpoint?->url" placeholder="https://shop.example.com/webhooks/minapay"
  hint="インターネットから届く https の URL にしてください（社内ネットワークの宛先には送れません）。ローカル開発では ngrok などのトンネルを使ってください。" />
<x-field name="description" label="メモ（任意）" maxlength="100" :value="$endpoint?->description" placeholder="例：本番 EC サイト" />
@unless ($endpoint)
  <x-select name="mode" label="モード" :options="['test' => 'テスト（sk_test_ の決済を通知）', 'live' => '本番（実際の決済を通知）']" value="test" :required="true" />
@endunless
<div class="f"><label>通知するイベント</label>
  <label style="font-weight:400"><input type="radio" name="scope" value="all" @checked($scope === 'all')> すべて（今後増えるイベントも含む）</label>
  <label style="font-weight:400"><input type="radio" name="scope" value="selected" @checked($scope === 'selected')> 選んだものだけ</label>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:2px 12px;margin:6px 0 0 22px">
    @foreach (WebhookEndpoint::EVENTS as $type => $label)
      <label style="font-weight:400;font-size:13px"><input type="checkbox" name="events[]" value="{{ $type }}" @checked(in_array($type, (array) $chosen, true))> <code>{{ $type }}</code> <span class="hint">{{ $label }}</span></label>
    @endforeach
  </div>
  @error('events')<div class="err">{{ $message }}</div>@enderror
</div>
