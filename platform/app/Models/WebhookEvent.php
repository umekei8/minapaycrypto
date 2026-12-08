<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something that happened (evt_…), kept 30 days; the payload is the exact JSON body sent. */
class WebhookEvent extends Model
{
    public const KEEP_DAYS = 30;

    public const UPDATED_AT = null;

    protected $table = 'events';

    protected $guarded = [];

    protected $casts = ['livemode' => 'boolean', 'created_at' => 'datetime'];

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'event_id');
    }

    public function body(): array
    {
        return json_decode($this->payload, true);
    }
}
