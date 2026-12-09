<?php

namespace App\Models;

use App\Support\IdentityDocuments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentApplication extends Model
{
    public const STATUS = ['review' => ['審査中', 'w'], 'approved' => ['承認済', 'ok'], 'rejected' => ['却下', '']];

    public const DOCUMENTS = IdentityDocuments::KINDS;

    protected $guarded = [];

    protected $casts = ['documents' => 'array', 'proxy_settings' => 'encrypted:array', 'terms_agreed_at' => 'datetime', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];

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

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function termsVersion(): BelongsTo
    {
        return $this->belongsTo(TermsVersion::class);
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
