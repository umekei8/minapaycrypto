<?php

namespace App\Services\Locations;

use App\Models\Merchant;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Coordinates of a Japanese address from the GSI (国土地理院) address search, which needs no key.
 * Used in the background only; a store whose address is not found keeps no coordinates and is tried again later.
 */
class Geocoder
{
    public const URL = 'https://msearch.gsi.go.jp/address-search/AddressSearch';

    public const PREFECTURES = ['北海道', '青森県', '岩手県', '宮城県', '秋田県', '山形県', '福島県', '茨城県', '栃木県', '群馬県', '埼玉県', '千葉県',
        '東京都', '神奈川県', '新潟県', '富山県', '石川県', '福井県', '山梨県', '長野県', '岐阜県', '静岡県', '愛知県', '三重県', '滋賀県', '京都府',
        '大阪府', '兵庫県', '奈良県', '和歌山県', '鳥取県', '島根県', '岡山県', '広島県', '山口県', '徳島県', '香川県', '愛媛県', '高知県', '福岡県',
        '佐賀県', '長崎県', '熊本県', '大分県', '宮崎県', '鹿児島県', '沖縄県'];

    public static function prefecture(?string $address): ?string
    {
        $a = trim((string) $address);
        foreach (self::PREFECTURES as $p) {
            if (str_starts_with($a, $p)) {
                return $p;
            }
        }

        return null;
    }

    /** @return array{0: float, 1: float}|null [latitude, longitude] */
    public function find(string $address): ?array
    {
        try {
            $res = Http::timeout(8)->retry(2, 500, throw: false)->get(self::URL, ['q' => $address]);
            $hit = $res->successful() ? ($res->json()[0]['geometry']['coordinates'] ?? null) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
        if (! is_array($hit) || count($hit) < 2) {
            return null;
        }
        [$lng, $lat] = [(float) $hit[0], (float) $hit[1]];

        // Inside Japan's bounding box, or nothing.
        return $lat >= 20 && $lat <= 46 && $lng >= 122 && $lng <= 154 ? [$lat, $lng] : null;
    }

    /** Fills the coordinates of stores that have none (not set by hand), at most $limit per run. */
    public function fillMissing(int $limit = 30): int
    {
        $done = 0;
        $todo = Merchant::whereNull('latitude')->where(fn ($q) => $q->whereNull('location_source')->orWhere('location_source', 'geocode'))
            ->whereNotNull('address')->where(fn ($q) => $q->whereNull('location_checked_at')->orWhere('location_checked_at', '<', now()->subDay()))
            ->orderBy('id')->limit($limit)->get();
        foreach ($todo as $m) {
            $hit = $this->find($m->address);
            $m->forceFill(['location_checked_at' => now()] + ($hit ? ['latitude' => $hit[0], 'longitude' => $hit[1], 'location_source' => 'geocode'] : []))->saveQuietly();
            $done += $hit ? 1 : 0;
        }

        return $done;
    }
}
