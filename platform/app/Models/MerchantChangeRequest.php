<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A merchant's request to change its registered details; applied when an operator approves it. */
class MerchantChangeRequest extends Model
{
    /** Fields a merchant can ask to change => label. */
    public const FIELDS = [
        'store_name' => '店舗名', 'phone' => '電話番号', 'postal_code' => '郵便番号', 'address' => '住所', 'website' => 'ウェブサイト',
        'email' => '連絡先メール', 'company' => '会社名・屋号', 'representative' => '代表者', 'bank_account' => '振込先口座',
        'usage' => 'ご利用方法', 'industry' => '業種',
    ];

    /** A stored value as people read it (codes of ご利用方法・業種 become their labels). */
    public static function display(string $field, ?string $value): ?string
    {
        return match ($field) {
            'usage' => $value === null ? null : (Merchant::USAGES[$value] ?? $value),
            'industry' => $value === null ? null : (Merchant::INDUSTRIES[$value] ?? $value),
            default => $value,
        };
    }

    /** Changes to these need a supporting document (登記事項証明書・本人確認書類・通帳の写しなど). */
    public const NEEDS_DOCUMENT = ['company', 'representative', 'bank_account'];

    public const STATUS = ['pending' => ['申請中', 'w'], 'approved' => ['承認済', 'ok'], 'rejected' => ['却下', 'r'], 'canceled' => ['取消', '']];

    protected $guarded = [];

    protected $casts = ['fields' => 'array', 'bank_account' => 'encrypted:array', 'decided_at' => 'datetime'];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(MerchantUser::class, 'requested_by');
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
