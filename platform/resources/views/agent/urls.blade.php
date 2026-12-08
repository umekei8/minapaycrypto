@php($portal = \App\Support\Portal::Agent)
<x-app :portal="$portal" title="紹介URL">
  <p>この URL から申し込んだ加盟店・代理店は、自動で {{ $code }} の紹介として登録されます。</p>
  <div class="tw"><table><thead><tr><th>種類</th><th>URL</th><th></th></tr></thead><tbody>
    @foreach ($urls as $label => $url)
      <tr><td>{{ $label }}</td><td><code style="word-break:break-all">{{ $url }}</code></td>
        <td class="act"><button class="btn s" type="button" data-copy="{{ $url }}">コピー</button></td></tr>
    @endforeach
  </tbody></table></div>
  <div class="card" style="margin-top:16px"><h3>紹介者コード</h3>
    <p style="margin:0">URL を使わない場合は、申込フォームの「紹介者コード」欄に <b>{{ $code }}</b> を入力してもらえば紐付きます。紹介の紐付けを後から変更できるのは運営だけです。</p></div>
  <h2>申込の状況</h2>
  <div class="stat">
    @foreach (\App\Models\MerchantApplication::STATUS as $k => [$l])<div><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></div>@endforeach
  </div>
  <script>
    document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', async () => {
      try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = 'コピーしました'; } catch (e) { b.textContent = 'コピーできません'; }
      setTimeout(() => { b.textContent = 'コピー'; }, 2000);
    }));
  </script>
</x-app>
