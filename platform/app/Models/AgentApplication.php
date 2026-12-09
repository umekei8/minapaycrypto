<?php

namespace App\Models;

use App\Support\IdentityDocuments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentApplication extends Model
{
    /** Same three steps as the merchant review. status => [label, badge, step (1-3, 0 = finished)] */
    public const STATUS = ['merchant_review' => ['加盟店審査中', 'i', 1]] + MerchantApplication::STATUS;

    public const OPEN = ['merchant_review', ...MerchantApplication::OPEN];

    public const SCREENING = MerchantApplication::SCREENING;

    /** Step 2 for agents checks the business instead of the store's industry. */
    public const INDUSTRY_CHECK = MerchantApplication::INDUSTRY_CHECK;

    /** Before the agent steps: the linked merchant application is in the merchant review. */
    public const MERCHANT_REVIEW = 'merchant_review';

    public const DOC_STATUS = ['pending' => ['未確認', 'w'], 'accepted' => ['確認済', 'ok'], 'returned' => ['再提出依頼', 'r']];

    public const DOCUMENTS = IdentityDocuments::KINDS;

    protected $guarded = [];

    protected $casts = ['documents' => 'array', 'proxy_settings' => 'encrypted:array', 'terms_agreed_at' => 'datetime', 'merchant_review_agreed_at' => 'datetime', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function rank(): BelongsTo
    {
        return $this->belongsTo(AgentRank::class, 'agent_rank_id');
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'referrer_agent_id');
    }

    public function merchantApplication(): BelongsTo
    {
        return $this->belongsTo(MerchantApplication::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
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

    /** Next AR-1001… (call inside a transaction). */
    public static function nextId(): string
    {
        $max = static::lockForUpdate()->max('id') ?? 0;

        return 'AR-'.(1001 + $max);
    }
}
