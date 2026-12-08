<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A version of the merchant / agent / user terms. The one in force is the latest effective one. */
class TermsVersion extends Model
{
    public const KINDS = ['merchant' => '加盟店規約', 'agent' => '代理店規約', 'user' => '決済サービス利用規約（お客様向け）'];

    protected $guarded = [];

    protected $casts = ['effective_at' => 'datetime'];

    public static function current(string $kind): ?self
    {
        return static::where('kind', $kind)->where('effective_at', '<=', now())->orderByDesc('effective_at')->orderByDesc('id')->first();
    }
}
