<?php

namespace App\Models;

use App\Support\IdentityDocuments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/** A document of a merchant or agent registered by an admin (or added later); stored on the private disk. */
class RegistrationDocument extends Model
{
    protected $guarded = [];

    /** Stores every document of the request (identity required, the others optional). */
    public static function storeFrom(Merchant|Agent $owner, array $files, string $idType, ?object $by): void
    {
        foreach (array_keys(IdentityDocuments::KINDS) as $kind) {
            if (($file = $files[$kind] ?? null) instanceof UploadedFile) {
                self::storeOne($owner, $kind, $file, $kind === 'registration' ? null : $idType, $by);
            }
        }
    }

    public static function storeOne(Merchant|Agent $owner, string $kind, UploadedFile $file, ?string $idType, ?object $by): self
    {
        $isMerchant = $owner instanceof Merchant;
        $path = $file->store(($isMerchant ? 'merchants/' : 'agents/').$owner->code, 'local');

        return static::create([$isMerchant ? 'merchant_id' : 'agent_id' => $owner->id, 'kind' => $kind, 'id_type' => $idType, 'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'mime' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(), 'uploaded_by' => $by?->id]);
    }

    public function label(): string
    {
        return IdentityDocuments::label($this->kind, $this->id_type);
    }
}
