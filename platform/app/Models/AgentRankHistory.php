<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** An agent's rank from a moment on (written by Agent's model events on registration and on every rank change). */
class AgentRankHistory extends Model
{
    protected $guarded = [];

    protected $casts = ['from' => 'datetime'];

    public function rank(): BelongsTo
    {
        return $this->belongsTo(AgentRank::class, 'agent_rank_id');
    }

    /** The agent's history, oldest first, with the ranks loaded (for many lookups in one calculation). */
    public static function of(Agent $agent): Collection
    {
        return static::with('rank')->where('agent_id', $agent->id)->orderBy('from')->orderBy('id')->get();
    }

    /**
     * The rank in force at a moment. A plain date (Y-m-d, or a date-only value) means that whole day: a change made
     * during the day applies to it. Before the first entry the first rank applies; without history, the current rank.
     */
    public static function rankAt(Agent $agent, CarbonInterface|string $at, ?Collection $history = null): ?AgentRank
    {
        $history ??= static::of($agent);
        $cut = self::cutoff($at);
        $row = $history->filter(fn ($h) => $h->from->lt($cut))->last() ?? $history->first();

        return $row?->rank ?? $agent->rank;
    }

    /** Exclusive cut-off for a lookup: the end of the day for dates, the moment itself for times. */
    public static function cutoff(CarbonInterface|string $at): Carbon
    {
        if (is_string($at) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $at)) {
            return Carbon::parse($at)->startOfDay()->addDay();
        }

        return Carbon::parse($at);
    }
}
