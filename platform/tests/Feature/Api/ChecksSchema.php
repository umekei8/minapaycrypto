<?php

namespace Tests\Feature\Api;

/** A small JSON Schema check against openapi.json ($this->spec): types, enums, required keys, no undeclared keys. */
trait ChecksSchema
{
    protected function check(array $s, mixed $v, string $at): array
    {
        if (isset($s['$ref'])) {
            return $this->check($this->spec['components']['schemas'][substr($s['$ref'], strlen('#/components/schemas/'))], $v, $at);
        }
        if (isset($s['oneOf'])) {
            foreach ($s['oneOf'] as $alt) {
                if (! $this->check($alt, $v, $at)) {
                    return [];
                }
            }

            return ["{$at}: matches none of oneOf (".implode('; ', array_map(fn ($alt) => implode(', ', $this->check($alt, $v, '')), $s['oneOf'])).')'];
        }
        if (array_key_exists('const', $s)) {
            return $v === $s['const'] ? [] : ["{$at}: expected ".json_encode($s['const'])];
        }
        if (isset($s['enum']) && ! in_array($v, $s['enum'], true)) {
            return ["{$at}: ".json_encode($v).' is not in the enum'];
        }
        $types = (array) ($s['type'] ?? []);
        if ($types && ! in_array($this->typeOf($v), $types, true) && ! ($this->typeOf($v) === 'integer' && in_array('number', $types, true))
            && ! ($v === [] && in_array('object', $types, true))) {
            return ["{$at}: is ".$this->typeOf($v).', expected '.implode('|', $types)];
        }
        $errors = [];
        if (is_array($v) && array_is_list($v) && $v !== [] && isset($s['items'])) {
            foreach ($v as $i => $item) {
                $errors = [...$errors, ...$this->check($s['items'], $item, "{$at}[{$i}]")];
            }
        } elseif (is_array($v) && ! array_is_list($v)) {
            foreach ($s['required'] ?? [] as $k) {
                if (! array_key_exists($k, $v)) {
                    $errors[] = "{$at}.{$k}: required but missing";
                }
            }
            foreach ($v as $k => $item) {
                if (isset($s['properties'][$k])) {
                    $errors = [...$errors, ...$this->check($s['properties'][$k], $item, "{$at}.{$k}")];
                } elseif (isset($s['additionalProperties']) && is_array($s['additionalProperties'])) {
                    $errors = [...$errors, ...$this->check($s['additionalProperties'], $item, "{$at}.{$k}")];
                } elseif (isset($s['properties'])) {
                    $errors[] = "{$at}.{$k}: not described";
                }
            }
        }

        return $errors;
    }

    private function typeOf(mixed $v): string
    {
        return match (true) {
            $v === null => 'null', is_bool($v) => 'boolean', is_int($v) => 'integer', is_float($v) => 'number', is_string($v) => 'string',
            is_array($v) && array_is_list($v) => 'array', default => 'object',
        };
    }
}
