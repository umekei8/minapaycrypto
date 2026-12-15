<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailTemplate extends Model
{
    protected $guarded = [];

    public function editor()
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }
}
