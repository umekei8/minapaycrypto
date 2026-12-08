<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An agent's request to change its registered details; applied when an operator approves it. */
class AgentChangeRequest extends Model
{
    /** Fields an agent can ask to change => label. */
    public const FIELDS = [
        'company' => '会社名・屋号', 'representative' => '代表者', 'email' => '連絡先メール', 'phone' => '電話番号', 'postal_code' => '郵便番号',
        'address' => '住所', 'invoice_registration_number' => 'インボイス登録番号', 'bank_account' => '報酬の振込口座',
    ];

    /** Changes to these need a supporting document (登記事項証明書・本人確認書類・通帳の写しなど). */
    public const NEEDS_DOCUMENT = ['company', 'representative', 'bank_account'];

    public const STATUS = MerchantChangeRequest::STATUS;

    protected $guarded = [];

    protected $casts = ['fields' => 'array', 'bank_account' => 'encrypted:array', 'decided_at' => 'datetime'];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(AgentUser::class, 'requested_by');
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    public function summary(): string
    {
        return implode('・', array_map(fn ($f) => self::FIELDS[$f] ?? $f, array_keys($this->fields)));
    }
}
