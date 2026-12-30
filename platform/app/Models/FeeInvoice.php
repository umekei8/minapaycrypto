<?php

namespace App\Models;

use App\Services\Billing\Dunning;
use App\Services\Billing\Nonpayment;
use App\Services\Agents\OnlineFeeReferrals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FeeInvoice extends Model
{
    public const STATUS = ['unpaid' => ['未入金', 'w'], 'paid' => ['入金済', 'ok'], 'void' => ['取消', '']];

    protected $guarded = [];

    protected $casts = ['lines' => 'array', 'issuer' => 'array', 'tax_rate' => 'decimal:4', 'issued_on' => 'date', 'due_on' => 'date',
        'paid_on' => 'date', 'mailed_at' => 'datetime', 'reminders' => 'array', 'referral_rate' => 'decimal:6'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    protected static function booted(): void
    {
        // Referral reward on online-only plan fees, fixed when paid (see OnlineFeeReferrals).
        static::saving(fn (self $doc) => OnlineFeeReferrals::track($doc));
    }

    public function referralAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'referral_agent_id');
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function monthClose(): BelongsTo
    {
        return $this->belongsTo(MonthClose::class);
    }

    /** The voided invoice this one replaces. */
    public function reissuedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reissued_from_id');
    }

    /** The invoice issued in place of this voided one, if any. */
    public function reissue(): HasOne
    {
        return $this->hasOne(self::class, 'reissued_from_id');
    }

    public function isOverdue(): bool
    {
        return $this->status === 'unpaid' && $this->due_on->lt(today());
    }

    /** The second reminder went out (due date + 7 days): shown to the operator as 督促中. */
    public function isDunning(): bool
    {
        return $this->status === 'unpaid' && isset(($this->reminders ?? [])['final']);
    }

    /** Due date + 30 days and still unpaid: shown as the warning before the automatic suspension (Billing\Nonpayment). */
    public function needsSuspensionReview(): bool
    {
        return $this->status === 'unpaid' && $this->due_on->copy()->addDays(Dunning::SUSPEND_REVIEW_DAYS)->lte(today());
    }

    public static function filterDunning($q)
    {
        return $q->where('status', 'unpaid')->whereNotNull('reminders->final');
    }

    public static function filterSuspensionReview($q)
    {
        return $q->where('status', 'unpaid')->where('due_on', '<=', today()->subDays(Dunning::SUSPEND_REVIEW_DAYS));
    }

    public function badge(): string
    {
        if ($this->needsSuspensionReview()) {
            $due = $this->due_on->copy();

            return match (true) {
                today()->gte($due->copy()->addMonthsNoOverflow(Nonpayment::TERMINATE_MONTHS)) => '<span class="b r">期限+3か月・強制解約</span>',
                today()->gte($due->copy()->addMonthsNoOverflow(Nonpayment::SUSPEND_MONTHS)) => '<span class="b r">期限+2か月・利用停止</span>',
                default => '<span class="b r">期限+30日・2か月で利用停止</span>',
            };
        }
        if ($this->isDunning()) {
            return '<span class="b r">督促中</span>';
        }
        if ($this->isOverdue()) {
            return '<span class="b r">期限超過</span>';
        }
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }
}
