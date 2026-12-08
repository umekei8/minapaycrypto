<?php

namespace App\Services\Webhooks;

/** DNS lookup for webhook hosts (bound in the container so tests can replace it). */
class HostResolver
{
    /** @return list<string> IP addresses, IPv4 first */
    public function resolve(string $host): array
    {
        $host = trim($host, '[]');
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $ips = @gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $r) {
            if (isset($r['ipv6'])) {
                $ips[] = $r['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    /** Why this https URL cannot receive webhooks (null: it can): its host must resolve, to public addresses only. */
    public function urlError(string $url): ?string
    {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $ips = $host !== '' ? $this->resolve($host) : [];
        if (! $ips) {
            return 'この URL のホスト名を確認できませんでした（DNS に登録されているか確認してください）。';
        }
        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                return '社内ネットワーク・ループバックなど、インターネット上にない宛先には送信できません。';
            }
        }

        return null;
    }

    /** Public unicast only: no private, loopback, link-local or reserved ranges. */
    public static function isPublic(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false;
    }
}
