<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgentRank extends Model
{
    protected $guarded = [];

    protected $casts = ['accepts_applications' => 'boolean'];

    /** Ranks a new agent can apply for or be given (L1 is for existing agents only). */
    public function scopeOpen(Builder $q): void
    {
        $q->where('accepts_applications', true);
    }

    /** Validation: the rank must take new agents; $keep is the agent's current rank, which stays allowed. */
    public static function openRule(?int $keep = null): \Closure
    {
        return function (string $attr, $value, \Closure $fail) use ($keep) {
            if ((int) $value !== (int) $keep && ! static::open()->whereKey($value)->exists()) {
                $fail('このランクは新規の受付を終了しています。別のランクを選んでください。');
            }
        };
    }

    public function terms(): HasMany
    {
        return $this->hasMany(AgentRankTerm::class);
    }

    public function termsOn($date = null): ?AgentRankTerm
    {
        return $this->terms()->inForceOn($date)->first();
    }
}
