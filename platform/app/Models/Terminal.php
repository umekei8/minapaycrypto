<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Terminal extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'stock'];

    protected $casts = ['activated_at' => 'datetime', 'last_heartbeat_at' => 'datetime', 'last_status' => 'array'];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** Next free number: T-00001, T-00002, … */
    public static function nextDeviceNo(): string
    {
        $last = static::where('device_no', 'like', 'T-%')->orderByDesc('device_no')->value('device_no');

        return sprintf('T-%05d', $last ? (int) substr($last, 2) + 1 : 1);
    }
}
