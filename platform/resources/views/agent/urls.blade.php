@php($portal = \App\Support\Portal::Agent)
<x-app :portal="$portal" title="紹介URL">
  <p>この URL から申し込んだ加盟店・代理店は、自動で {{ $code }} の紹介として登録されます。</p>
  <link rel="stylesheet" href="{{ asset('css/portal-extra.css') }}?v={{ filemtime(public_path('css/portal-extra.css')) }}">
  <div class="urlcards">
    @foreach ($urls as $label => $url)
      <div class="card urlcard" style="margin:0" data-urlcard>
        <h3 style="margin:0">{{ $label }}</h3>
        <div class="u">{{ $url }}</div>
        <div class="acts">
          <button class="btn p" type="button" data-copy="{{ $url }}">コピー</button>
          <button class="btn" type="button" data-share="{{ $url }}" data-share-title="みなペイ Crypto {{ $label }}">共有</button>
        </div>
        <div class="qr" role="img" aria-label="{{ $label }}のQRコード">{!! $qrs[$label] !!}</div>
        <a class="hint" style="text-align:center" download="minapay-{{ $code }}-{{ $loop->iteration }}.svg" href="data:image/svg+xml;base64,{{ base64_encode($qrs[$label]) }}">QRコードを画像で保存</a>
      </div>
    @endforeach
  </div>
  <div class="card" style="margin-top:16px"><h3>紹介者コード</h3>
    <p style="margin:0">URL を使わない場合は、申込フォームの「紹介者コード」欄に <b>{{ $code }}</b> を入力してもらえば紐付きます。紹介の紐付けを後から変更できるのは運営だけです。</p></div>
  <h2>申込の状況</h2>
  <div class="stat">
    @foreach (\App\Models\MerchantApplication::STATUS as $k => [$l])<div><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></div>@endforeach
  </div>
  <script>
    // 共有: the phone's share sheet (LINE, mail, …); without one, the URL is copied instead.
    document.querySelectorAll('[data-share]').forEach(b => b.addEventListener('click', async () => {
      const url = b.dataset.share;
      if (navigator.share) {
        try { await navigator.share({title: b.dataset.shareTitle, url}); } catch (e) { /* closed by the user */ }
        return;
      }
      try { await navigator.clipboard.writeText(url); b.textContent = 'URLをコピーしました'; } catch (e) { b.textContent = 'コピーできません'; }
      setTimeout(() => { b.textContent = '共有'; }, 2000);
    }));
  </script>
</x-app>
