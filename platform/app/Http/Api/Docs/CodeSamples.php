<?php

namespace App\Http\Api\Docs;

/** Turns a request example of ApiReference into curl, PHP SDK and Node SDK code. */
class CodeSamples
{
    public const DEFAULT_BASE = 'https://api.minapay-crypto.com';

    /** @return array{curl: string, php: string, node: string} */
    public static function for(array $s, string $base): array
    {
        $path = preg_replace_callback('/\{(\w+)\}/', fn ($m) => $s['path'][$m[1]] ?? $m[0], $s['route']);

        return ['curl' => self::curl($s, $base, $path), 'php' => self::php($s, $base), 'node' => self::node($s, $base)];
    }

    private static function curl(array $s, string $base, string $path): string
    {
        $url = rtrim($base, '/').$path;
        if (! empty($s['query'])) {
            $url .= '?'.http_build_query($s['query'], '', '&', PHP_QUERY_RFC3986);
        }
        $lines = [($s['method'] === 'GET' ? 'curl ' : 'curl -X '.$s['method'].' ').(str_contains($url, '?') ? '"'.$url.'"' : $url),
            '  -H "Authorization: Bearer $MINAPAY_SECRET_KEY"'];
        if (isset($s['idem'])) {
            $lines[] = '  -H "Idempotency-Key: '.$s['idem'].'"';
        }
        if (array_key_exists('body', $s) && $s['body'] !== []) {
            $lines[] = '  -H "Content-Type: application/json"';
            $json = json_encode($s['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $lines[] = "  -d '".str_replace("'", "'\\''", $json)."'";
        }

        return implode(" \\\n", $lines);
    }

    private static function php(array $s, string $base): string
    {
        [$call, $args, $var] = $s['sdk'];
        $opts = $base !== self::DEFAULT_BASE ? ", ['base_url' => ".self::phpValue($base, 0).']' : '';
        $out = "use MinaPay\\MinaPay;\n\n\$mp = new MinaPay(getenv('MINAPAY_SECRET_KEY'){$opts});\n\n";
        $parts = array_map(fn ($a) => self::arg($a, $s, fn ($v) => self::phpValue($v, 0), fn ($k) => "['idempotency_key' => '{$k}']"), $args);
        $expr = '$mp->'.str_replace('.', '->', $call).'('.implode(', ', $parts).')';

        return $out.'$'.$var.' = '.$expr.';';
    }

    private static function node(array $s, string $base): string
    {
        [$call, $args, $var] = $s['sdk'];
        $opts = $base !== self::DEFAULT_BASE ? ", { baseUrl: '{$base}' }" : '';
        $out = "import { MinaPay } from '@minapay/minapay';\n\nconst mp = new MinaPay(process.env.MINAPAY_SECRET_KEY{$opts});\n\n";
        $parts = array_map(fn ($a) => self::arg($a, $s, fn ($v) => self::jsValue($v, 0), fn ($k) => "{ idempotencyKey: '{$k}' }"), $args);

        return $out.'const '.$var.' = await mp.'.$call.'('.implode(', ', $parts).');';
    }

    private static function arg(mixed $a, array $s, callable $value, callable $idem): string
    {
        return match (true) {
            $a === '{body}' => $value($s['body'] ?? []),
            $a === '{query}' => $value($s['query'] ?? []),
            $a === '{id}' => $value($s['path']['id']),
            $a === '{idem}' => $idem($s['idem']),
            default => $value($a),
        };
    }

    private static function phpValue(mixed $v, int $depth): string
    {
        if (is_array($v)) {
            if ($v === []) {
                return '[]';
            }
            $pad = str_repeat('    ', $depth + 1);
            $items = array_is_list($v)
                ? array_map(fn ($x) => $pad.self::phpValue($x, $depth + 1), $v)
                : array_map(fn ($k, $x) => $pad.self::phpValue((string) $k, 0).' => '.self::phpValue($x, $depth + 1), array_keys($v), $v);

            return "[\n".implode(",\n", $items).",\n".str_repeat('    ', $depth).']';
        }

        return match (true) {
            is_bool($v) => $v ? 'true' : 'false',
            $v === null => 'null',
            is_int($v), is_float($v) => (string) $v,
            default => "'".str_replace(['\\', "'"], ['\\\\', "\\'"], (string) $v)."'",
        };
    }

    private static function jsValue(mixed $v, int $depth): string
    {
        if (is_array($v)) {
            $pad = str_repeat('  ', $depth + 1);
            if (array_is_list($v)) {
                return $v === [] ? '[]' : "[\n".implode(",\n", array_map(fn ($x) => $pad.self::jsValue($x, $depth + 1), $v)).",\n".str_repeat('  ', $depth).']';
            }
            $items = array_map(fn ($k, $x) => $pad.(preg_match('/^[A-Za-z_$][\w$]*$/', (string) $k) ? $k : self::jsValue((string) $k, 0)).': '.self::jsValue($x, $depth + 1), array_keys($v), $v);

            return "{\n".implode(",\n", $items).",\n".str_repeat('  ', $depth).'}';
        }

        return match (true) {
            is_bool($v) => $v ? 'true' : 'false',
            $v === null => 'null',
            is_int($v), is_float($v) => (string) $v,
            default => "'".str_replace(['\\', "'"], ['\\\\', "\\'"], (string) $v)."'",
        };
    }

    /**
     * Minimal syntax colouring for the dark code blocks: strings, numbers, keywords, comments.
     * Input is plain text; the output is escaped HTML.
     */
    public static function highlight(string $code, string $lang): string
    {
        $re = match ($lang) {
            'json' => '/("(?:[^"\\\\]|\\\\.)*")(\s*:)?|(-?\b\d+(?:\.\d+)?\b)|\b(true|false|null)\b/u',
            default => '/(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")()|((?<=[\s(\[,=>])\d+(?:\.\d+)?\b)|\b(use|new|const|await|import|from|true|false|null|curl)\b/u',
        };
        $out = '';
        $pos = 0;
        preg_match_all($re, $code, $ms, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($ms as $m) {
            [$text, $at] = $m[0];
            $out .= e(substr($code, $pos, $at - $pos));
            $cls = match (true) {
                ($m[1][1] ?? -1) >= 0 && $m[1][0] !== '' => ($lang === 'json' && ($m[2][0] ?? '') !== '') ? 'k' : 's',
                ($m[3][1] ?? -1) >= 0 && $m[3][0] !== '' => 'n',
                ($m[4][1] ?? -1) >= 0 && $m[4][0] !== '' => 'w',
                default => 'c',
            };
            if ($cls === 'k') {
                $out .= '<span class="k">'.e($m[1][0]).'</span>'.e($m[2][0]);
            } else {
                $out .= '<span class="'.$cls.'">'.e($text).'</span>';
            }
            $pos = $at + strlen($text);
        }

        return $out.e(substr($code, $pos));
    }
}
