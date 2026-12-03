<?php

declare(strict_types=1);

namespace App\Features;

/**
 * C1 (App Go): the shared components a feature declares in `slots.components` ([{"id": "animation_player", "min": 1}]).
 *
 * A component (animation_player = the app's shared animation playback) is one copy,
 * installed once when any enabled feature asks for it; the base alone never installs one. The server only resolves
 * and reports the set (feature:install plan, the app-check manifest); the app's apply-features builds it in.
 *
 * The catalogue (app/Features/components.json) is {id: {version, requires: [ids]}}. compose() checks every
 * declaration against it (unknown id, min above the version on offer), follows `requires` transitively, refuses a
 * cycle, and returns the union with dependencies first.
 */
final class ComponentComposer
{
    public const ID_PATTERN = '/^[a-z][a-z0-9_]{1,40}$/D';

    /** @param array<string,array{version:int,requires:list<string>}> $catalogue */
    public function __construct(private readonly array $catalogue)
    {
        foreach ($catalogue as $id => $entry) {
            $requires = $entry['requires'] ?? null;
            if (! is_string($id) || ! preg_match(self::ID_PATTERN, $id) || ! is_array($entry)
                || ! is_int($entry['version'] ?? null) || $entry['version'] < 1
                || ! is_array($requires) || ! array_is_list($requires) || array_filter($requires, fn ($r) => ! is_string($r)) !== []) {
                throw new \InvalidArgumentException("components catalogue: '{$id}' must be {\"version\": <int >= 1>, \"requires\": [<ids>]}");
            }
        }
    }

    private static ?self $default = null;

    /** the shipped catalogue, read once per process */
    public static function default(): self
    {
        if (self::$default === null) {
            $data = json_decode((string) file_get_contents(__DIR__ . '/components.json'), true, 16, JSON_THROW_ON_ERROR);
            self::$default = new self(is_array($data) ? $data : []);
        }

        return self::$default;
    }

    /**
     * feature:validate rule for the shape of `slots.components`: a list of {id, min?}, nothing else.
     *
     * @return list<array{code:string,path:string,message:string}>
     */
    public static function shapeProblems(array $m): array
    {
        $list = $m['slots']['components'] ?? null;
        if (! is_array($list)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($list as $i => $c) {
            $path = "slots.components.{$i}";
            if (! is_array($c) || ! is_string($c['id'] ?? null) || ! preg_match(self::ID_PATTERN, $c['id'])) {
                $out[] = ['code' => 'component_shape', 'path' => $path, 'message' => 'a component is {"id": "<lowercase id>", "min": <positive int>?}'];
                continue;
            }
            if (array_diff(array_keys($c), ['id', 'min']) !== []) {
                $out[] = ['code' => 'component_shape', 'path' => $path, 'message' => 'a component has only id and min'];
            }
            if (array_key_exists('min', $c) && ! (is_int($c['min']) && $c['min'] > 0)) {
                $out[] = ['code' => 'component_shape', 'path' => "{$path}.min", 'message' => 'min must be a positive integer (the component version)'];
            }
            if (isset($seen[$c['id']])) {
                $out[] = ['code' => 'component_shape', 'path' => $path, 'message' => "component '{$c['id']}' is declared twice"];
            }
            $seen[$c['id']] = true;
        }

        return $out;
    }

    /**
     * @param array<string,array> $manifests slug => manifest
     * @return array{components:list<string>,by_feature:array<string,list<string>>,problems:list<string>}
     */
    public function compose(array $manifests): array
    {
        $problems = [];
        $byFeature = [];
        $union = [];

        foreach ($manifests as $slug => $m) {
            $declared = $m['slots']['components'] ?? [];
            if (! is_array($declared)) {
                continue;
            }
            $roots = [];
            foreach ($declared as $c) {
                $id = is_array($c) ? ($c['id'] ?? null) : null;
                if (! is_string($id)) {
                    continue; // shape is feature:validate's job
                }
                if (! isset($this->catalogue[$id])) {
                    $problems[] = "{$slug}: unknown component '{$id}' (known: " . implode(', ', array_keys($this->catalogue)) . ')';
                    continue;
                }
                $min = $c['min'] ?? 1;
                $version = $this->catalogue[$id]['version'];
                if (! is_int($min) || $min < 1) {
                    $problems[] = "{$slug}: component '{$id}' min must be a positive integer";
                    continue;
                }
                if ($min > $version) {
                    $problems[] = "{$slug}: component '{$id}' min {$min} is above the version on offer ({$version})";
                    continue;
                }
                $roots[] = $id;
            }
            $closure = $this->closure($roots, $problems);
            $byFeature[$slug] = $closure;
            foreach ($closure as $id) {
                $union[$id] = true;
            }
        }

        return [
            'components' => $this->closure(array_keys($union), $problems),
            'by_feature' => $byFeature,
            'problems' => array_values(array_unique($problems)),
        ];
    }

    /**
     * Depth-first over the catalogue's `requires`: dependencies before dependents, siblings alphabetical.
     *
     * @param list<string> $roots
     * @param list<string> $problems
     * @return list<string>
     */
    private function closure(array $roots, array &$problems): array
    {
        sort($roots, SORT_STRING);
        $done = [];
        $out = [];
        $visit = function (string $id, array $stack) use (&$visit, &$done, &$out, &$problems): void {
            if (isset($done[$id])) {
                return;
            }
            if (in_array($id, $stack, true)) {
                $problems[] = 'component cycle: ' . implode(' -> ', [...array_slice($stack, (int) array_search($id, $stack, true)), $id]);

                return;
            }
            if (! isset($this->catalogue[$id])) {
                $problems[] = 'component ' . (end($stack) ?: '?') . " requires unknown component '{$id}'";

                return;
            }
            $deps = array_values(array_filter((array) ($this->catalogue[$id]['requires'] ?? []), 'is_string'));
            sort($deps, SORT_STRING);
            foreach ($deps as $dep) {
                $visit($dep, [...$stack, $id]);
            }
            $done[$id] = true;
            $out[] = $id;
        };
        foreach ($roots as $id) {
            $visit($id, []);
        }

        return $out;
    }
}
