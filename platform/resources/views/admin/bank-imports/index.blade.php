@php
    use App\Models\BankDeposit as BD;
    use App\Services\Banking\Receivables as RV;
    use App\Support\PaymentView as PV;
    $opt = fn ($r) => RV::TYPES[$r['type']].' '.$r['number'].'　'.$r['code'].' '.$r['name'].'　'.PV::yen($r['amount']).($r['due_on'] ? '（期限 '.$r['due_on'].'）' : '');
@endphp
<x-app :portal="$portal" title="入金消込（全銀協フォーマット）">
  <div class="sec">
    <form class="card form" method="post" action="{{ route('admin.bank-imports.store') }}" enctype="multipart/form-data">@csrf<h3>入出金明細ファイルを取り込む</h3>
      <div class="f"><label for="f-file">入出金取引明細ファイル（全銀協形式・200バイト固定長） <span class="req">*</span></label><input id="f-file" type="file" name="file" required>
        @error('file')<div class="err">{{ $message }}</div>@enderror
        <div class="hint">インターネットバンキングからダウンロードした「入出金取引明細（全銀協フォーマット）」をそのまま選びます。入金の行だけを取り込み、ファイル自体は保存しません。期間が重なるファイルを取り込んでも、同じ入金は二重に取り込みません。</div></div>
      <div class="row"><button class="btn p" type="submit">読み込んで照合</button></div>
    </form>
    <div class="card"><h3>照合のしかた</h3><ul class="hint" style="margin:0;padding-left:18px;line-height:1.8">
      <li>振込名義の<b>先頭の番号</b>（加盟店コード・注文番号・請求番号・代理店コード。ハイフンなし）と<b>金額</b>が1件だけ一致したものを自動で入金済にします（入金日＝勘定日）。</li>
      <li>金額の違い（振込手数料の差し引きなど）・番号なし・候補が複数のものは「要確認」になります。内容を確かめて紐付けてください。</li>
      <li>照合の対象：利用料の請求書・端末注文・名刺注文（例：BC0001）・代理店加盟金・代理店精算書（月額費用が報酬を上回る月）。</li>
      <li>振込先口座（{{ config('operator.receiving_account.bank_name') }} {{ config('operator.receiving_account.branch_name') }} {{ config('operator.receiving_account.type') }} {{ config('operator.receiving_account.number') }}）以外の明細は取り込みません。</li>
      <li>代理店加盟金は、請求番号（例：JF0001）または代理店コード（例：A001）が名義の先頭にあれば照合します。</li>
      <li>紐付けると、各書類の「入金を記録」と同じ処理をします（端末・名刺の注文は代理店へメール、加盟金は代理店の利用開始など）。</li>
      <li>誤って紐付けたときは、「消込済」の一覧で「照合を取り消す」を押します。書類を未入金に戻し、入金を「未照合」に戻します（出荷・手配が進んだ注文や、利用開始・紹介報酬の確定につながった加盟金は戻せません）。</li>
    </ul></div>
  </div>

  <div class="stat" style="margin-top:16px">
    <a href="{{ route('admin.bank-imports.index') }}" @class(['on' => ! $status])><b>{{ ($counts['review'] ?? 0) + ($counts['unmatched'] ?? 0) }}</b><span>対応が必要</span></a>
    @foreach (BD::STATUS as $k => [$l])<a href="{{ route('admin.bank-imports.index', ['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></a>@endforeach
  </div>
  @error('target')<div class="alert err">{{ $message }}</div>@enderror
  @error('reason')<div class="alert err">{{ $message }}</div>@enderror
  <div class="card"><div class="tw"><table><thead><tr><th>勘定日</th><th>振込名義</th><th class="n">金額</th><th>状態</th><th>紐付け先・候補</th><th></th></tr></thead><tbody>
    @forelse ($deposits as $d)
      @php($t = $targets[$d->id] ?? null)
      <tr>
        <td>{{ $d->booked_on->format('Y-m-d') }}<br><span class="hint">照会 {{ $d->ref }}</span></td>
        <td>{{ $d->payer_name }}@if ($d->payer_bank)<br><span class="hint">{{ $d->payer_bank }} {{ $d->payer_branch }}</span>@endif</td>
        <td class="n">{{ PV::yen($d->amount) }}</td>
        <td>{!! $d->badge() !!}@if ($d->matched_by === 'auto')<br><span class="hint">自動</span>@endif</td>
        <td>@if ($t){{ RV::TYPES[$d->target_type] }} {{ $t->number }}（{{ PV::yen($d->target_type === 'settlement' ? $t->amount() : ($t->total_jpy ?? $t->amount_jpy)) }}）@else — @endif
          @if ($d->reason)<br><span class="hint">{{ $d->reason }}</span>@endif</td>
        <td class="act">
          @if (in_array($d->status, ['review', 'unmatched'], true))
            <form method="post" action="{{ route('admin.bank-imports.link', $d) }}" data-confirm="この入金を選んだ書類に紐付け、{{ $d->booked_on->format('Y-m-d') }} 付で入金済にする" style="display:flex;gap:6px;align-items:center;margin-bottom:6px">@csrf
              <select name="target" aria-label="紐付け先" style="max-width:340px"><option value="">紐付け先を選ぶ</option>
                @foreach ($open as $r)<option value="{{ $r['type'] }}:{{ $r['id'] }}" @selected($d->target_type === $r['type'] && (int) $d->target_id === $r['id'])>{{ $opt($r) }}</option>@endforeach</select>
              <button class="btn s p" type="submit">紐付け</button></form>
            <form method="post" action="{{ route('admin.bank-imports.ignore', $d) }}" data-confirm="この入金を対象外にする（請求とは関係のない入金など）" data-reason>@csrf<button class="btn s" type="submit">対象外</button></form>
          @elseif ($d->status === 'matched' && $t)
            <form method="post" action="{{ route('admin.bank-imports.unmatch', $d) }}" data-confirm="照合を取り消し、{{ RV::TYPES[$d->target_type] }} {{ $t->number }} を未入金に戻す" data-danger data-reason>@csrf<button class="btn s o" type="submit">照合を取り消す</button></form>
          @elseif ($d->status === 'ignored')
            <form method="post" action="{{ route('admin.bank-imports.restore', $d) }}">@csrf<button class="btn s" type="submit">未照合に戻す</button></form>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="6" class="hint">{{ $status ? '該当する入金はありません。' : '対応が必要な入金はありません。' }}</td></tr>
    @endforelse
  </tbody></table></div>{{ $deposits->links() }}
  <p class="hint" style="margin:8px 0 0">誤って紐付けた入金は、「消込済」の一覧で「照合を取り消す」を押すと、書類が未入金に、入金が「未照合」に戻ります。戻せない書類のときは、理由と対応のしかたを表示します。</p></div>

  <h2>入金待ちの書類（{{ $open->count() }}件）</h2>
  <div class="card"><div class="tw"><table><thead><tr><th>種類</th><th>番号</th><th>支払者</th><th class="n">金額</th><th>支払期限</th><th>振込名義の先頭</th></tr></thead><tbody>
    @forelse ($open as $r)
      @php($late = $r['due_on'] && $r['due_on'] < today()->toDateString())
      <tr><td>{{ RV::TYPES[$r['type']] }}</td><td><a href="{{ $r['url'] }}">{{ $r['number'] }}</a></td><td>{{ $r['code'] }} {{ $r['name'] }}</td>
        <td class="n">{{ PV::yen($r['amount']) }}</td><td>{{ $r['due_on'] ?? '—' }} @if ($late)<span class="b r">期限超過</span>@endif</td><td class="hint">{{ implode(' / ', $r['keys']) }}</td></tr>
    @empty
      <tr><td colspan="6" class="hint">入金待ちの書類はありません。</td></tr>
    @endforelse
  </tbody></table></div>
  <p class="hint" style="margin:8px 0 0">未入金の利用料・加盟金・端末と名刺の注文には、お支払いのお知らせメールを自動で送ります（期限の前・翌日・7日後）。</p></div>

  <h2>取り込み履歴</h2>
  <div class="card"><div class="tw"><table><thead><tr><th>取込日時</th><th>ファイル</th><th>口座</th><th>期間</th><th class="n">入金</th><th class="n">新規</th><th class="n">自動消込</th><th>担当</th></tr></thead><tbody>
    @forelse ($imports as $i)
      <tr><td>{{ $i->created_at->format('Y-m-d H:i') }}</td><td>{{ $i->file_name }}</td>
        <td>{{ $i->account['bank_name'] ?? '' }} {{ $i->account['branch_name'] ?? '' }}（…{{ $i->account['account_last4'] ?? '' }}）</td>
        <td>{{ $i->period_from?->format('Y-m-d') }}〜{{ $i->period_to?->format('Y-m-d') }}</td>
        <td class="n">{{ $i->deposit_count }}件<br><span class="hint">{{ PV::yen($i->deposit_total) }}</span></td><td class="n">{{ $i->new_count }}</td><td class="n">{{ $i->matched_count }}</td><td>{{ $i->admin?->name }}</td></tr>
    @empty
      <tr><td colspan="8" class="hint">まだ取り込んでいません。</td></tr>
    @endforelse
  </tbody></table></div></div>
</x-app>
