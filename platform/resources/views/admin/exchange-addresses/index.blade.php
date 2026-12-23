@php use App\Support\PaymentView as PV; $portal = \App\Support\Portal::Admin; @endphp
<x-app :portal="$portal" title="取引所アドレス一覧">
  <div class="alert i">加盟店が受取ウォレットを登録するとき、この一覧と照合し、該当すれば「要確認」として警告します（登録は止めません）。アドレスが取引所のものかを完全に判定する方法はないため、確認できたものだけを登録してください。ETH・JPYC・USDC など 0x で始まるアドレスは、通貨によらず同じアドレスとして照合します。</div>

  <div class="card"><h3>登録済みウォレットで該当するもの（{{ $matches->count() }}件）</h3>
    @if ($matches->isEmpty())
      <p class="hint" style="margin:0">{{ $total ? '該当する加盟店のウォレットはありません。' : '一覧が未登録のため、照合していません。' }}</p>
    @else
      <div class="tw"><table><thead><tr><th>加盟店</th><th>通貨</th><th>アドレス</th><th>取引所</th><th>登録日</th></tr></thead><tbody>
        @foreach ($matches as $mt)
          <tr><td><a href="{{ route('admin.merchants.show', $mt['wallet']->merchant) }}#t-terminals">{{ $mt['wallet']->merchant->code }}</a> {{ $mt['wallet']->merchant->store_name }}</td><td>{{ $mt['wallet']->currency }}</td>
            <td><code style="word-break:break-all">{{ $mt['wallet']->address }}</code></td><td>{{ $mt['exchange']->exchange }}</td><td>{{ $mt['wallet']->created_at->format('Y-m-d') }}</td></tr>
        @endforeach
      </tbody></table></div>
    @endif
  </div>

  <h2>一覧（{{ number_format($total) }}件）</h2>
  <form class="filters" method="get"><input type="search" name="q" value="{{ $q }}" placeholder="アドレス・取引所名" aria-label="検索"><button class="btn" type="submit">検索</button></form>
  <div class="tw"><table><thead><tr><th>通貨</th><th>アドレス</th><th>取引所</th><th>メモ</th><th>登録日</th><th></th></tr></thead><tbody>
    @forelse ($list as $e)
      <tr><td>{{ $e->currency ?? (str_starts_with($e->address_key, '0x') ? 'EVM共通' : 'すべて') }}</td><td><code style="word-break:break-all">{{ $e->address }}</code></td><td>{{ $e->exchange }}</td><td>{{ $e->memo }}</td><td>{{ $e->created_at->format('Y-m-d') }}</td>
        <td class="act">@if ($canEdit)<form method="post" action="{{ route('admin.exchange-addresses.destroy', $e) }}" data-confirm="この取引所アドレスを一覧から削除する">@csrf @method('DELETE')<button class="btn s" type="submit">削除</button></form>@endif</td></tr>
    @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:16px">まだ登録されていません。</td></tr>@endforelse
  </tbody></table></div>
  @if ($list->hasPages())<div class="row" style="margin-top:12px;justify-content:flex-end">
    @if (! $list->onFirstPage())<a class="btn s" href="{{ $list->previousPageUrl() }}">← 前へ</a>@endif
    @if ($list->hasMorePages())<a class="btn s" href="{{ $list->nextPageUrl() }}">次へ →</a>@endif</div>@endif

  @if ($canEdit)
    <div class="sec" style="margin-top:16px">
      <form class="card form" method="post" action="{{ route('admin.exchange-addresses.store') }}">@csrf
        <h3 style="margin:0">1件ずつ登録</h3>
        <x-select name="currency" label="通貨（空欄＝すべて）" :options="['' => 'すべて'] + $currencies" />
        <x-field name="address" label="アドレス" required maxlength="128" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" />
        <x-field name="exchange" label="取引所名" required maxlength="80" />
        <x-field name="memo" label="メモ（出典など）" maxlength="255" />
        <div><button class="btn p" type="submit">登録する</button></div>
      </form>
      <form class="card form" method="post" action="{{ route('admin.exchange-addresses.import') }}">@csrf
        <h3 style="margin:0">まとめて登録</h3>
        <div class="f"><label for="f-lines">1行に1件：通貨,アドレス,取引所名[,メモ] <span class="req">*</span></label>
          <textarea id="f-lines" name="lines" rows="8" style="height:auto;font-family:monospace" placeholder="BTC,bc1q…,取引所A,公開情報 2027-01&#10;,0xabc…,取引所B">{{ old('lines') }}</textarea>
          @error('lines')<div class="err">{{ $message }}</div>@enderror
          <div class="hint">通貨は空欄にするとすべての通貨で照合します。# で始まる行は無視します。同じアドレスは上書きします。1行でも形式が違うと、何も登録しません。</div></div>
        <div><button class="btn p" type="submit">まとめて登録する</button></div>
      </form>
    </div>
  @endif
</x-app>
