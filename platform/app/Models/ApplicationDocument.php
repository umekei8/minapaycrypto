<?php

namespace App\Models;

use App\Support\IdentityDocuments;
use Illuminate\Database\Eloquent\Model;

class ApplicationDocument extends Model
{
    public const KINDS = IdentityDocuments::KINDS;

    public function label(): string
    {
        return IdentityDocuments::label($this->kind, $this->id_type);
    }

    public const STATUS = ['pending' => ['未確認', 'w'], 'accepted' => ['確認済', 'ok'], 'returned' => ['再提出依頼', 'r']];

    protected $guarded = [];
}
