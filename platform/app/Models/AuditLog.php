<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Append-only record of who changed what. Never updated or deleted by the application. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];

    public static function record(string $action, ?object $actor = null, ?Model $subject = null, ?array $before = null, ?array $after = null, ?string $reason = null): self
    {
        return static::create([
            'actor_type' => $actor && defined($actor::class.'::USER_TYPE') ? $actor::USER_TYPE : ($actor ? 'api' : 'system'),
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'reason' => $reason,
            'ip' => request()?->ip(),
        ]);
    }
}
