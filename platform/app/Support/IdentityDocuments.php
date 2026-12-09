<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * Documents collected at every registration route (merchant / agent, web application or admin proxy):
 * the representative's photo ID (required; driver's licence, passport or My Number card), its back
 * side (optional) and a 履歴事項全部証明書 (optional). One rule set so the four routes stay identical.
 */
final class IdentityDocuments
{
    public const FILE_RULE = ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'];

    public const ID_TYPES = ['license' => '運転免許証', 'passport' => 'パスポート', 'mynumber' => 'マイナンバーカード'];

    /** Document kinds, in display order. */
    public const KINDS = ['identity' => '本人確認書類（代表者）', 'identity_back' => '本人確認書類の裏面', 'registration' => '履歴事項全部証明書'];

    public const LABELS = ['id_type' => '本人確認書類の種類', 'identity' => '本人確認書類', 'identity_back' => '本人確認書類の裏面', 'registration' => '履歴事項全部証明書'];

    public static function rules(): array
    {
        return [
            'id_type' => ['required', Rule::in(array_keys(self::ID_TYPES))],
            'identity' => ['required', ...self::FILE_RULE],
            'identity_back' => ['nullable', ...self::FILE_RULE],
            'registration' => ['nullable', ...self::FILE_RULE],
        ];
    }

    /** "本人確認書類（代表者）：運転免許証" etc. */
    public static function label(string $kind, ?string $idType = null): string
    {
        $label = self::KINDS[$kind] ?? $kind;

        return $idType && isset(self::ID_TYPES[$idType]) && $kind !== 'registration' ? $label.'：'.self::ID_TYPES[$idType] : $label;
    }
}
