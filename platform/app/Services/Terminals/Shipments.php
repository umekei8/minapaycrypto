<?php

namespace App\Services\Terminals;

use App\Mail\TerminalShipmentMail;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\Terminal;
use App\Models\TerminalShipment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 出荷指示: the referring agent (or the operator, for merchants without an agent) sends
 * terminals from stock to the merchant and registers the shipment with a tracking number.
 */
class Shipments
{
    /** Shown when a request lost a race with another one (the screen was out of date). */
    public const STALE = '状態が変わったため操作できませんでした。画面を更新してください。';

    public function request(Merchant $merchant, int $quantity, string $source, ?object $by = null, ?string $dueOn = null): TerminalShipment
    {
        // Numbers are shared by all merchants: the latest shipment row is locked while numbering, and a collision
        // that still slips through (the unique index) is retried with the next number.
        for ($attempt = 1; ; $attempt++) {
            try {
                $s = DB::transaction(function () use ($merchant, $quantity, $source, $by, $dueOn) {
                    Merchant::whereKey($merchant->id)->lockForUpdate()->first();
                    $s = TerminalShipment::create([
                        'number' => TerminalShipment::nextNumber(), 'merchant_id' => $merchant->id, 'agent_id' => $merchant->agent_id, 'quantity' => $quantity,
                        'ship_to' => ['name' => $merchant->store_name, 'company' => $merchant->company, 'postal' => (string) $merchant->postal_code,
                            'address' => (string) $merchant->address, 'phone' => (string) $merchant->phone],
                        'due_on' => $dueOn ?? today()->addDays(TerminalShipment::DUE_DAYS)->toDateString(), 'source' => $source,
                        'requested_by' => $by?->getKey(),
                    ]);
                    AuditLog::record('shipment.requested', $by, $s, null, ['merchant' => $merchant->code, 'agent' => $merchant->agent?->code, 'quantity' => $quantity]);

                    return $s;
                });
                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3 || DB::transactionLevel() > 0) {
                    throw $e;
                }
            }
        }
        $this->notify($s);

        return $s;
    }

    /** Mails the instruction to the agent. Operator shipments need no mail. */
    public function notify(TerminalShipment $s): bool
    {
        if (! $s->agent_id || ! $this->mail($s->agent->email, new TerminalShipmentMail($s, 'request'))) {
            return false;
        }
        $s->forceFill(['notified_at' => now()])->save();

        return true;
    }

    /**
     * Registers the shipment. Returns false, changing nothing, when the instruction is no longer waiting
     * (shipped or canceled meanwhile by someone else).
     *
     * @param  list<int>  $terminalIds
     *
     * @throws ValidationException
     */
    public function ship(TerminalShipment $s, array $terminalIds, array $data, object $by): bool
    {
        $done = DB::transaction(function () use ($s, $terminalIds, $data, $by) {
            $s = TerminalShipment::lockForUpdate()->find($s->id);
            if (! $s || $s->status !== 'requested') {
                return false;
            }
            $terminals = Terminal::query()->inStock($s->agent_id)->whereIn('id', $terminalIds)->lockForUpdate()->get();
            if (count(array_unique($terminalIds)) !== $s->quantity || $terminals->count() !== $s->quantity) {
                throw ValidationException::withMessages(['terminal_ids' => "出荷する端末を在庫から{$s->quantity}台選んでください。"]);
            }
            foreach ($terminals as $t) {
                $t->update(['merchant_id' => $s->merchant_id, 'terminal_shipment_id' => $s->id, 'status' => 'shipped']);
            }
            $s->update(['status' => 'shipped', 'shipped_on' => $data['shipped_on'], 'carrier' => $data['carrier'], 'tracking_no' => $data['tracking_no'] ?? null,
                'shipped_by_type' => $by::USER_TYPE, 'shipped_by' => $by->getKey()]);
            AuditLog::record('shipment.shipped', $by, $s, ['status' => 'requested'],
                ['status' => 'shipped', 'terminals' => $terminals->pluck('device_no')->all(), 'carrier' => $data['carrier'], 'tracking_no' => $data['tracking_no'] ?? null]);

            return true;
        });
        if (! $done) {
            return false;
        }
        $s->refresh();
        $this->mail($s->merchant->email, new TerminalShipmentMail($s, 'shipped'));

        return true;
    }

    /** Cancels a waiting instruction. Returns false, changing nothing, when it was shipped or canceled meanwhile. */
    public function cancel(TerminalShipment $s, string $reason, object $by): bool
    {
        $done = DB::transaction(function () use ($s, $reason, $by) {
            $locked = TerminalShipment::lockForUpdate()->find($s->id);
            if (! $locked || $locked->status !== 'requested') {
                return false;
            }
            $locked->update(['status' => 'canceled', 'canceled_at' => now(), 'cancel_reason' => $reason]);
            AuditLog::record('shipment.canceled', $by, $locked, ['status' => 'requested'], ['status' => 'canceled'], $reason);

            return true;
        });
        if (! $done) {
            return false;
        }
        $s->refresh();
        if ($s->agent_id) {
            $this->mail($s->agent->email, new TerminalShipmentMail($s, 'canceled'));
        }

        return true;
    }

    private function mail(string $to, TerminalShipmentMail $mail): bool
    {
        try {
            Mail::to($to)->send($mail);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
