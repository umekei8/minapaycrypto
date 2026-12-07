<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TerminalToken extends Model
{
    protected $guarded = [];

    protected $casts = ['last_used_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    /** Returns the plain token (given to the terminal once). */
    public static function issue(Terminal $terminal): string
    {
        $plain = 'tt_'.Str::random(48);
        static::create(['terminal_id' => $terminal->id, 'token_hash' => hash('sha256', $plain)]);

        return $plain;
    }

    public static function findActive(string $plain): ?self
    {
        return static::where('token_hash', hash('sha256', $plain))->whereNull('revoked_at')->first();
    }
}
