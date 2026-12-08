<?php

namespace App\Models;

use App\Services\Banking\Receivables;
use Illuminate\Database\Eloquent\Model;

/** An incoming bank transfer from an imported statement, and the invoice it paid. */
class BankDeposit extends Model
{
    public const STATUS = ['matched' => ['消込済', 'ok'], 'review' => ['要確認', 'w'], 'unmatched' => ['未照合', 'r'], 'ignored' => ['対象外', '']];

    protected $guarded = [];

    protected $casts = ['booked_on' => 'date', 'value_on' => 'date', 'decided_at' => 'datetime', 'amount' => 'integer'];

    public function bankImport()
    {
        return $this->belongsTo(BankImport::class);
    }

    /** The matched (or suggested) document, or null. */
    public function target(): ?Model
    {
        return $this->target_type ? Receivables::find($this->target_type, (int) $this->target_id) : null;
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }
}
