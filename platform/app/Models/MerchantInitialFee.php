<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** オンライン初期費用の請求書 (see App\Services\Merchants\OnlineFees). */
class MerchantInitialFee extends Model
{
    public const STATUS = ['unpaid' => ['未入金', 'w'], 'paid' => ['入金済', 'ok'], 'void' => ['取消', '']];

    public const LABEL = 'オンライン初期費用';

    protected $guarded = [];

    protected $casts = ['issuer' => 'array', 'issued_on' => 'date', 'due_on' => 'date', 'paid_on' => 'date', 'voided_at' => 'datetime',
        'mailed_at' => 'datetime', 'reminders' => 'array', 'tax_rate' => 'decimal:4'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function isOverdue(): bool
    {
        return $this->status === 'unpaid' && $this->due_on->lt(today());
    }

    /** The last reminder went out (due date + 7 days): shown to the operator as 督促中. */
    public function isDunned(): bool
    {
        return $this->status === 'unpaid' && isset(($this->reminders ?? [])['final']);
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];
        if ($this->isOverdue()) {
            [$l, $c] = [$this->isDunned() ? '督促中' : '期限超過', 'r'];
        }

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    /** What the payer puts before the transfer name (the number without the hyphen). */
    public function transferRef(): string
    {
        return str_replace('-', '', $this->number);
    }
}
