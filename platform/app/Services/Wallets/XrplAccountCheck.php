<?php

namespace App\Services\Wallets;

use App\Services\Chain\ChainUnavailable;
use App\Services\Chain\Http;

/** Reads an XRP Ledger account's state at registration (exists, destination tag required). */
class XrplAccountCheck
{
    use Http;

    private const LSF_REQUIRE_DEST_TAG = 0x00020000;

    /** ['exists' => bool, 'require_dest_tag' => bool], or null when no server answered. */
    public function check(string $address): ?array
    {
        foreach (config('chains.xrpl.urls') as $url) {
            try {
                $r = $this->rpc($url, 'account_info', [['account' => $address, 'ledger_index' => 'validated']]);
            } catch (ChainUnavailable) {
                continue;
            }
            if (($r['error'] ?? null) === 'actNotFound') {
                return ['exists' => false, 'require_dest_tag' => false];
            }
            if (isset($r['account_data']['Flags'])) {
                return ['exists' => true, 'require_dest_tag' => (bool) ($r['account_data']['Flags'] & self::LSF_REQUIRE_DEST_TAG)];
            }
        }

        return null;
    }
}
