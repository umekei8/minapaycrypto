<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppRelease extends Model
{
    protected $guarded = [];

    /** The version terminals should be on: the newest one not withdrawn. */
    public static function latest(): ?self
    {
        return static::where('status', 'active')->orderByDesc('version_code')->first();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'uploaded_by');
    }
}
