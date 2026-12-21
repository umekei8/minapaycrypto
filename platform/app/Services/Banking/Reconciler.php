<?php

namespace App\Services\Banking;

use App\Models\AuditLog;
use App\Models\BankDeposit;
use App\Models\BankImport;
use App\Support\PaymentView;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 入金消込: imports a statement's incoming transfers and matches each to an unpaid document by the code at the
 * start of the transfer name (merchant code, order / invoice number, agent code) and the amount. Only a single
 * exact match (code first, same amount) is reconciled automatically; anything else waits for an operator.
 */
class Reconciler
{
    public function __construct(private ZenginStatement $parser, private Receivables $receivables) {}

    /** @return BankImport the new import (deposit counts and how many were reconciled) */
    public function import(string $bytes, string $fileName, object $by): BankImport
    {
        $sha = hash('sha256', $bytes);
        if (BankImport::where('sha256', $sha)->exists()) {
            throw new RuntimeException('このファイルはすでに取り込み済みです。');
        }
        $s = $this->parser->parse($bytes);
        $acct = $s['account'];
        $this->checkAccount($acct);

        [$import, $new] = DB::transaction(function () use ($s, $sha, $fileName, $by, $acct) {
            $import = BankImport::create(['file_name' => mb_substr($fileName, 0, 200), 'sha256' => $sha, 'account' => $acct,
                'period_from' => $s['from'], 'period_to' => $s['to'], 'deposit_count' => $s['in_count'], 'deposit_total' => $s['in_total'],
                'new_count' => 0, 'matched_count' => 0, 'imported_by' => $by->id]);
            $new = [];
            foreach ($s['deposits'] as $d) {
                $fp = hash('sha256', implode('|', [$acct['bank_code'], $acct['branch_code'], $acct['account_last4'], $d['ref'], $d['booked_on'], $d['amount'], $d['payer_name']]));
                if (BankDeposit::where('fingerprint', $fp)->exists()) {
                    continue;   // already imported from an overlapping statement
                }
                $new[] = BankDeposit::create(['bank_import_id' => $import->id, 'fingerprint' => $fp, 'ref' => $d['ref'], 'booked_on' => $d['booked_on'],
                    'value_on' => $d['value_on'], 'txn_type' => $d['txn_type'], 'amount' => $d['amount'], 'payer_name' => mb_substr($d['payer_name'], 0, 100),
                    'payer_bank' => $d['payer_bank'] ?: null, 'payer_branch' => $d['payer_branch'] ?: null, 'summary' => $d['summary'] ?: null,
                    'edi' => $d['edi'] ?: null, 'status' => 'unmatched']);
            }
            AuditLog::record('bank_import.created', $by, $import, null, ['file' => $import->file_name, 'deposits' => $s['in_count'], 'new' => count($new)]);

            return [$import, $new];
        });

        $open = $this->receivables->open();
        $matched = 0;
        foreach ($new as $deposit) {
            [$status, $doc, $reason] = $this->suggest($deposit, $open);
            if ($status === 'matched' && $this->settle($deposit, $doc, $by, 'auto')) {
                $matched++;
                $open = $open->reject(fn ($r) => $r['type'] === $doc['type'] && $r['id'] === $doc['id'])->values();

                continue;
            }
            $deposit->update(['status' => $doc ? 'review' : 'unmatched', 'reason' => $status === 'matched' ? 'すでに入金済みの書類です。' : $reason,
                'target_type' => $doc['type'] ?? null, 'target_id' => $doc['id'] ?? null]);
        }
        $import->update(['new_count' => count($new), 'matched_count' => $matched]);

        return $import;
    }

    /**
     * A statement of another account (e.g. the operator's other bank account) must not settle invoices: payers are
     * told to pay into config('operator.receiving_account') only. Skipped when that account is not configured.
     */
    public function checkAccount(array $acct): void
    {
        $want = (array) config('operator.receiving_account', []);
        if (($want['bank_code'] ?? '') === '' || ($want['number'] ?? '') === '') {
            return;
        }
        $same = $acct['bank_code'] === $want['bank_code'] && ltrim($acct['branch_code'], '0') === ltrim($want['branch_code'], '0')
            && $acct['account_last4'] === substr($want['number'], -4);
        if (! $same) {
            throw new RuntimeException('この明細は振込先口座（'.$want['bank_name'].' '.$want['branch_name'].' '.$want['type'].' '.$want['number'].'）のものではありません。'
                .'明細の口座：金融機関コード '.$acct['bank_code'].'・支店コード '.$acct['branch_code'].'・口座番号の末尾 '.$acct['account_last4'].'。');
        }
    }

    /**
     * The best match for a deposit among unpaid documents.
     *
     * @return array{0: string, 1: ?array, 2: ?string} status (matched / review / unmatched), document row, reason
     */
    public function suggest(BankDeposit $deposit, Collection $open): array
    {
        $name = Receivables::normalize($deposit->payer_name);
        $at = fn (array $r, bool $start) => collect($r['keys'])->contains(fn ($k) => $k !== '' && preg_match(
            '/'.($start ? '^' : '(?<![A-Z0-9])').preg_quote($k, '/').'(?![0-9])/u', $name));
        $first = $open->filter(fn ($r) => $at($r, true))->values();
        $hits = $first->isNotEmpty() ? $first : $open->filter(fn ($r) => $at($r, false))->values();
        $amount = $deposit->amount;
        if ($hits->isNotEmpty()) {
            $exact = $hits->where('amount', $amount)->values();
            if ($exact->count() === 1) {
                return $first->isNotEmpty() ? ['matched', $exact[0], null] : ['review', $exact[0], '番号が振込名義の先頭にありません。内容を確認してください。'];
            }
            if ($exact->count() > 1) {
                return ['review', $exact[0], '同じ番号・金額の未入金が複数あります（'.$exact->pluck('number')->implode('、').'）。'];
            }
            $doc = $hits[0];
            if ($hits->count() > 1 && $hits->sum('amount') === $amount) {
                return ['review', $doc, '複数の請求（'.$hits->pluck('number')->implode('、').'）をまとめた入金の可能性があります。1件ずつ入金済にしてください。'];
            }
            $diff = $amount - $doc['amount'];

            return ['review', $doc, ($diff < 0 ? '不足入金' : '過入金').'：請求額との差 '.PaymentView::yen(abs($diff)).($diff < 0 ? '（振込手数料の差し引きの可能性があります）' : '').'。'];
        }
        $same = $open->where('amount', $amount)->values();
        if ($same->count() === 1) {
            return ['review', $same[0], '振込名義に番号がなく、金額だけが一致しています。'];
        }

        return ['unmatched', null, $same->count() > 1 ? '振込名義に番号がなく、同じ金額の未入金が複数あります。' : '一致する未入金の請求がありません。'];
    }

    /** Links a deposit to a document and records the document's payment on the booking date. */
    public function settle(BankDeposit $deposit, array|object $doc, object $by, string $how): bool
    {
        $type = is_array($doc) ? $doc['type'] : $doc->type;
        $id = is_array($doc) ? $doc['id'] : $doc->id;
        $model = Receivables::find($type, (int) $id);
        $note = mb_substr('入金消込：'.$deposit->payer_name.'（照会番号 '.$deposit->ref.'）', 0, 255);
        if (! $model || ! $this->receivables->pay($type, $model, $deposit->booked_on->toDateString(), $note, $by)) {
            return false;
        }
        $deposit->update(['status' => 'matched', 'reason' => null, 'target_type' => $type, 'target_id' => $id, 'matched_by' => $how,
            'decided_by' => $how === 'auto' ? null : $by->id, 'decided_at' => now()]);
        AuditLog::record('bank_deposit.matched', $by, $deposit, null, ['target' => $type.':'.$model->number, 'amount' => $deposit->amount, 'how' => $how]);

        return true;
    }
}
