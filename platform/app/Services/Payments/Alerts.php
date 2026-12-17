<?php

namespace App\Services\Payments;

use App\Mail\PaymentAlertMail;
use App\Models\Currency;
use App\Models\Payment;
use App\Models\PaymentAlert;
use App\Models\WebhookEvent;
use App\Services\Webhooks\Events;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Raises alerts (one open alert per payment and type), mails the merchant about its
 * payments, and resolves alerts whose cause went away. Monitoring errors are raised
 * when a chain data source has failed for MONITOR_GRACE seconds and resolve themselves.
 */
class Alerts
{
    public const MONITOR_GRACE = 300;

    public function raise(string $type, ?Payment $payment, string $message, ?string $currency = null, ?int $merchantId = null): PaymentAlert
    {
        $open = PaymentAlert::open()->where('type', $type)
            ->when($payment, fn ($q) => $q->where('payment_id', $payment->id), fn ($q) => $q->whereNull('payment_id')->where('currency', $currency)
                ->when($merchantId, fn ($q) => $q->where('merchant_id', $merchantId), fn ($q) => $q->whereNull('merchant_id')))
            ->first();
        if ($open) {
            return $open;
        }
        $alert = PaymentAlert::create([
            'type' => $type, 'payment_id' => $payment?->id, 'merchant_id' => $payment?->merchant_id ?? $merchantId,
            'currency' => $payment?->currency ?? $currency, 'message' => mb_substr($message, 0, 255), 'raised_at' => now(),
        ]);
        if ($payment && PaymentAlert::TYPES[$type][2]) {
            DB::afterCommit(fn () => $this->notify($alert));
        }

        return $alert;
    }

    public function resolve(Payment $payment, array $types, string $note): void
    {
        PaymentAlert::open()->where('payment_id', $payment->id)->whereIn('type', $types)
            ->update(['status' => 'resolved', 'resolved_at' => now(), 'resolution' => $note]);
    }

    /**
     * Raises a delay alert for each payment waiting for confirmations longer than its currency's alert time,
     * counted from when it last became detected (a payment that was underpaid first waits from the top-up).
     * One delay alert per payment: once staff close it, it is not raised again.
     */
    public function scanDelays(): int
    {
        $limits = Currency::pluck('delay_alert_minutes', 'code')->map(fn ($m) => (int) $m);
        if ($limits->isEmpty()) {
            return 0;
        }
        $raised = 0;
        Payment::where('status', 'detected')->whereNotNull('detected_at')->where('detected_at', '<', now()->subMinutes($limits->min()))
            ->whereDoesntHave('alerts', fn ($q) => $q->where('type', 'delay')->where('status', '!=', 'open'))->get()
            ->each(function (Payment $p) use ($limits, &$raised) {
                $since = $p->statusLogs()->where('to', 'detected')->max('at');
                $minutes = (int) ($since ? Carbon::parse($since) : $p->detected_at)->diffInMinutes(now());
                if ($minutes >= ($limits[$p->currency] ?? 120)) {
                    $this->raise('delay', $p, "受付から{$minutes}分経過（{$p->current_confirmations} / {$p->required_confirmations} 承認）");
                    $this->delayed($p);
                    $raised++;
                }
            });

        return $raised;
    }

    /** payment.confirmation_delayed, once per payment. */
    public function delayed(Payment $p): void
    {
        if (! WebhookEvent::where('payment_id', $p->id)->where('type', 'payment.confirmation_delayed')->exists()) {
            app(Events::class)->payment($p, 'payment.confirmation_delayed');
        }
    }

    public function chainFailed(string $currency): void
    {
        $since = Cache::get("chain-fail:{$currency}");
        if (! $since) {
            Cache::put("chain-fail:{$currency}", now()->timestamp, 86400);

            return;
        }
        if (now()->timestamp - $since >= self::MONITOR_GRACE) {
            $minutes = intdiv(now()->timestamp - $since, 60);
            $this->raise('monitor_error', null, "{$currency} の監視データ元に{$minutes}分以上接続できません（入金の反映が遅れます）", $currency);
        }
    }

    public function chainOk(string $currency): void
    {
        if (Cache::pull("chain-fail:{$currency}")) {
            PaymentAlert::open()->where('type', 'monitor_error')->where('currency', $currency)
                ->update(['status' => 'resolved', 'resolved_at' => now(), 'resolution' => '自動復旧']);
        }
    }

    private function notify(PaymentAlert $alert): void
    {
        $email = $alert->merchant?->notifyEmail();
        if (! $email) {
            return;
        }
        try {
            Mail::to($email)->send(new PaymentAlertMail($alert));
            $alert->forceFill(['notified_at' => now()])->save();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
