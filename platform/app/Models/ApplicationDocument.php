<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApplicationDocument extends Model
{
    public const KINDS = ['identity' => '本人確認書類', 'registration' => '開業届・登記事項証明書'];

    public const STATUS = ['pending' => ['未確認', 'w'], 'accepted' => ['確認済', 'ok'], 'returned' => ['再提出依頼', 'r']];

    protected $guarded = [];
}
