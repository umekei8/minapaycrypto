<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A version of the merchant / agent / user terms. The one in force is the latest effective one. */
class TermsVersion extends Model
{
    public const KINDS = ['merchant' => '加盟店規約', 'agent' => '代理店規約', 'user' => '利用規約（お客様）'];

    protected $guarded = [];

    protected $casts = ['effective_at' => 'datetime'];

    public static function current(string $kind): ?self
    {
        return static::where('kind', $kind)->where('effective_at', '<=', now())->orderByDesc('effective_at')->orderByDesc('id')->first();
    }
}
