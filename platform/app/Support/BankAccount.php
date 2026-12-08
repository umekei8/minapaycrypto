<?php

namespace App\Support;

use App\Models\Agent;
use Illuminate\Validation\Rule;

/** Payout account form fields (all or none), shared by the merchant and agent forms. */
final class BankAccount
{
    public const LABELS = ['bank_name' => '金融機関名', 'bank_code' => '金融機関コード', 'bank_branch' => '支店名', 'branch_code' => '支店コード',
        'bank_type' => '口座種別', 'bank_number' => '口座番号', 'bank_holder' => '口座名義'];

    public static function rules(): array
    {
        return [
            'bank_name' => ['nullable', 'required_with:bank_branch,bank_number,bank_holder,bank_code,branch_code', 'string', 'max:50'],
            'bank_code' => ['nullable', 'required_with:bank_name', 'regex:/^\d{4}$/'],
            'bank_branch' => ['nullable', 'required_with:bank_name', 'string', 'max:50'],
            'branch_code' => ['nullable', 'required_with:bank_name', 'regex:/^\d{3}$/'],
            'bank_type' => ['nullable', 'required_with:bank_name', Rule::in(array_keys(Agent::BANK_TYPES))],
            'bank_number' => ['nullable', 'required_with:bank_name', 'regex:/^\d{7}$/'],
            'bank_holder' => ['nullable', 'required_with:bank_name', 'string', 'max:60', function ($a, $v, $fail) {
                if (Zengin::kana($v) === null || mb_strlen((string) Zengin::kana($v)) > 30) {
                    $fail('口座名義は、カナ・英数字と ( ) . - / , で30文字以内（半角換算）で入力してください。');
                }
            }],
        ];
    }

    /** The stored array, or null when no account was entered. */
    public static function fromInput(array $data): ?array
    {
        return ! empty($data['bank_name']) ? [
            'bank' => $data['bank_name'], 'bank_code' => $data['bank_code'], 'branch' => $data['bank_branch'], 'branch_code' => $data['branch_code'],
            'type' => $data['bank_type'], 'number' => $data['bank_number'], 'holder' => $data['bank_holder'],
        ] : null;
    }

    /** Usable in a 全銀 file. */
    public static function ready(?array $b): bool
    {
        return $b && ! empty($b['bank_code']) && ! empty($b['branch_code']) && ! empty($b['number']) && Zengin::kana((string) ($b['holder'] ?? '')) !== null;
    }

    /** "みなと銀行 本店 普通 ****567" (for screens shown to the account holder). */
    public static function masked(?array $b): ?string
    {
        return $b ? "{$b['bank']} {$b['branch']} ".(Agent::BANK_TYPES[$b['type']] ?? $b['type']).' ****'.substr((string) $b['number'], -3) : null;
    }

    public static function text(?array $b): ?string
    {
        return $b ? "{$b['bank']} {$b['branch']} ".(Agent::BANK_TYPES[$b['type']] ?? $b['type'])." {$b['number']} {$b['holder']}" : null;
    }
}
