<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeInvoice extends Model
{
    public const STATUS = ['unpaid' => ['未入金', 'w'], 'paid' => ['入金済', 'ok'], 'void' => ['取消', '']];

    protected $guarded = [];

    protected $casts = ['lines' => 'array', 'issuer' => 'array', 'tax_rate' => 'decimal:4', 'issued_on' => 'date', 'due_on' => 'date',
        'paid_on' => 'date', 'mailed_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function monthClose(): BelongsTo
    {
        return $this->belongsTo(MonthClose::class);
    }

    public function isOverdue(): bool
    {
        return $this->status === 'unpaid' && $this->due_on->lt(today());
    }

    public function badge(): string
    {
        if ($this->isOverdue()) {
            return '<span class="b r">期限超過</span>';
        }
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }
}
