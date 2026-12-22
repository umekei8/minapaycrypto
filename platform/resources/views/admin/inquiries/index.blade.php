@php $portal = \App\Support\Portal::Admin; @endphp
<x-app :portal="$portal" title="お問い合わせ">
  <div class="alert i">Webサイト（www.minapay-crypto.com）の加盟店募集・代理店募集ページのお問い合わせフォームから届いた内容です。
    届いたときに {{ config('operator.support_email') }} へメールでもお知らせしています（そのメールに返信すると、お問い合わせいただいた方へ届きます）。</div>
  <form class="card form" method="get"><h3>絞り込み</h3>
    <x-select name="kind" label="種別" :options="['' => 'すべて'] + \App\Models\Inquiry::KINDS" :value="$kind ?? ''" />
    <x-field name="q" label="会社名・お名前・メール・内容" :value="$q" />
    <button class="btn" type="submit">表示</button></form>
  <div class="tw"><table><thead><tr><th>受付日時</th><th>種別</th><th>会社・店舗名 / お名前</th><th>連絡先</th><th>お問い合わせ内容</th><th>メール</th></tr></thead><tbody>
    @forelse ($items as $i)
      <tr><td>{{ $i->created_at?->format('Y-m-d H:i') }}<div class="hint">No.{{ $i->id }}・{{ \App\Models\Inquiry::LOCALES[$i->locale] ?? $i->locale }}</div></td>
        <td>{{ $i->kindLabel() }}</td>
        <td>{{ $i->company }}<div>{{ $i->name }}</div></td>
        <td><a href="mailto:{{ $i->email }}">{{ $i->email }}</a>@if ($i->phone)<div>{{ $i->phone }}</div>@endif</td>
        <td style="white-space:pre-wrap;min-width:300px;max-width:460px;word-break:break-word">{{ $i->message }}</td>
        <td>{!! $i->mailed_at ? '<span class="b ok">送信済</span>' : '<span class="b r">未送信</span>' !!}</td></tr>
    @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:16px">まだお問い合わせはありません。</td></tr>@endforelse
  </tbody></table></div>
  {{ $items->links() }}
</x-app>
