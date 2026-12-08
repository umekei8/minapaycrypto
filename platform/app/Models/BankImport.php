<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One uploaded 入出金取引明細 file (the file itself is not kept). */
class BankImport extends Model
{
    protected $guarded = [];

    protected $casts = ['account' => 'array', 'period_from' => 'date', 'period_to' => 'date'];

    public function deposits(): HasMany
    {
        return $this->hasMany(BankDeposit::class);
    }

    public function admin()
    {
        return $this->belongsTo(AdminUser::class, 'imported_by');
    }
}
