<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MerchantApplication extends Model
{
    /** status => [label, badge, step (1-3, 0 = finished)] */
    public const STATUS = [
        'documents' => ['書類確認', 'i', 1], 'incomplete' => ['書類不備', 'r', 1], 'review' => ['審査中', 'w', 2],
        'contract' => ['契約・発行', 'w', 3], 'approved' => ['完了', 'ok', 0], 'rejected' => ['却下', '', 0],
    ];

    public const OPEN = ['documents', 'incomplete', 'review', 'contract'];

    public const VOLUMES = ['lt10' => '〜10万円', '10to50' => '10〜50万円', '50to100' => '50〜100万円', 'gte100' => '100万円以上'];

    public const SCREENING = ['ok' => '問題なし', 'more' => '要追加確認', 'ng' => 'NG'];

    public const INDUSTRY_CHECK = ['ok' => '取扱可', 'ng' => '取扱不可'];

    protected $guarded = [];

    protected $casts = ['proxy_settings' => 'encrypted:array', 'terms_agreed_at' => 'datetime', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function termsVersion(): BelongsTo
    {
        return $this->belongsTo(TermsVersion::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    /** Next R-1001… (call inside a transaction). */
    public static function nextId(): string
    {
        $max = static::lockForUpdate()->max('id') ?? 0;

        return 'R-'.(1001 + $max);
    }
}
