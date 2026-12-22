<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An inquiry from the corporate site's contact form (www → POST /inquiry). */
class Inquiry extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime', 'mailed_at' => 'datetime'];

    public const KINDS = ['merchant' => '加盟店として導入したい', 'agent' => '代理店になりたい', 'other' => 'その他'];

    public const LOCALES = ['ja' => '日本語', 'en' => '英語', 'zh' => '中国語', 'ko' => '韓国語'];

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
