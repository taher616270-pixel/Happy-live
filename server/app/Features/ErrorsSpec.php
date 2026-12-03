<?php

declare(strict_types=1);

namespace App\Features;

use App\Errors\ErrorCatalog;

/**
 * The `errors` slot of feature.json: the API errors a feature can answer with, each a stable code the app reads.
 *
 *   "errors": [{"code": "orders.out_of_stock", "message_key": "orders::errors.out_of_stock", "status": 409}]
 *
 * What is refused, and why:
 *  - a code that does not start with the feature's own slug: a feature cannot speak in another feature's or the base's name, and the
 *    prefix is what keeps two features from ever declaring the same code;
 *  - a code that is one of the base's, or written other than lowercase `segment.segment` (the app matches on it);
 *  - a message_key outside the feature's own lang namespace (`<slug>::...`): the text of a feature's error lives with the feature, the
 *    base never carries it, and an install without the feature has nothing of it left behind;
 *  - a status that is not an HTTP error status (400-599), and any other key in an item.
 * The same code declared twice in one manifest is refused here; across features it is caught by duplicates() (feature:validate).
 */
final class ErrorsSpec
{
    private const CODE = '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/D';

    /**
     * @param mixed $errors the slot's value
     * @return list<array{code:string,path:string,message:string}>
     */
    public static function problems(mixed $errors, string $slug): array
    {
        $v = [];
        $seen = [];
        foreach (is_array($errors) ? $errors : [] as $i => $item) {
            $path = "slots.errors.{$i}";
            if (! is_array($item)) {
                $v[] = self::v('error_shape', $path, 'an error is an object {code, message_key, status?}');
                continue;
            }
            foreach (array_keys($item) as $k) {
                if (! in_array($k, ['code', 'message_key', 'status'], true)) {
                    $v[] = self::v('error_unknown_key', "{$path}.{$k}", "unknown key '{$k}' in an error");
                }
            }
            $code = $item['code'] ?? null;
            if (! is_string($code) || ! preg_match(self::CODE, $code)) {
                $v[] = self::v('error_code', "{$path}.code", 'code must be lowercase segments joined by dots, e.g. orders.out_of_stock');
            } else {
                if (! str_starts_with($code, $slug . '.')) {
                    $v[] = self::v('error_code_not_own', "{$path}.code", "code '{$code}' must start with the feature's slug '{$slug}.'");
                }
                if (ErrorCatalog::isBase($code)) {
                    $v[] = self::v('error_code_is_base', "{$path}.code", "'{$code}' is a base code");
                }
                if (isset($seen[$code])) {
                    $v[] = self::v('error_code_duplicate', "{$path}.code", "'{$code}' is declared twice");
                }
                $seen[$code] = true;
            }
            $key = $item['message_key'] ?? null;
            if (! is_string($key) || $slug === '' || ! str_starts_with($key, $slug . '::') || strlen($key) <= strlen($slug) + 2) {
                $v[] = self::v('error_text_not_a_key', "{$path}.message_key", "message_key must be a key of the feature's own lang namespace: \"{$slug}::errors.<name>\"");
            }
            if (array_key_exists('status', $item) && (! is_int($item['status']) || $item['status'] < 400 || $item['status'] > 599)) {
                $v[] = self::v('error_status', "{$path}.status", 'status must be an HTTP error status (400-599)');
            }
        }

        return $v;
    }

    /**
     * Codes declared by more than one feature (sub-add-ons share their parent's slug prefix, so the prefix rule alone does not settle it).
     *
     * @param array<string, array> $manifests module folder => manifest
     * @return array<string, list<string>> code => the module folders that declare it, only those with two or more
     */
    public static function duplicates(array $manifests): array
    {
        $by = [];
        foreach ($manifests as $dir => $m) {
            foreach ((array) ($m['slots']['errors'] ?? []) as $item) {
                if (is_array($item) && is_string($item['code'] ?? null)) {
                    $by[$item['code']][$dir] = true;
                }
            }
        }

        return array_map('array_keys', array_filter($by, fn ($dirs) => count($dirs) > 1));
    }

    /** @return array{code:string,path:string,message:string} */
    private static function v(string $code, string $path, string $message): array
    {
        return ['code' => $code, 'path' => $path, 'message' => $message];
    }
}
