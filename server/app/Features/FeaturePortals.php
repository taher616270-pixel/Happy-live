<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The vocabulary of the panel's manifest fields that name a PORTAL or a POSITION: the base knows its own panels (admin) and its own
 * role type (admin); a feature that brings a panel of its own declares it in its feature.json
 *
 *   "provides": {"portals": ["staff"], "positions": ["staff"]}
 *
 * and any manifest may then name that portal (panel_screens scope / portals) or position (panel_permissions default_positions).
 * Only a feature of the signed first-party catalogue can provide a name: the declaration is read from the catalogue's module folders,
 * so an outside manifest cannot invent a panel by declaring one (its `provides` is simply not read).
 */
final class FeaturePortals
{
    public const BASE_PORTALS = ['admin'];

    public const BASE_POSITIONS = ['admin'];

    /** @var array{portals: array<string,string>, positions: array<string,string>}|null name => the slug that provides it */
    private ?array $declared = null;

    public function __construct(private readonly ?FirstPartyCatalogue $catalogue = null, private readonly ?string $modulesDir = null)
    {
    }

    /** every panel name a manifest may use: the base's and the catalogue features' @return list<string> */
    public function portals(): array
    {
        return array_values(array_unique(array_merge(self::BASE_PORTALS, array_keys($this->declared()['portals']))));
    }

    /** the panels that belong to features (a screen of one of them is portal_only-able) @return list<string> */
    public function featurePortals(): array
    {
        return array_keys($this->declared()['portals']);
    }

    /** the scope a panel screen may have: global, or a panel of a feature @return list<string> */
    public function scopes(): array
    {
        return array_merge(['global'], $this->featurePortals());
    }

    /** whether the catalogue feature $slug provides a portal or a position */
    public function providesAny(string $slug): bool
    {
        return in_array($slug, array_merge(array_values($this->declared()['portals']), array_values($this->declared()['positions'])), true);
    }

    /** a well-formed portal / position name (the shape provides.* names have) */
    public static function isName(mixed $name): bool
    {
        return is_string($name) && preg_match('/^[a-z][a-z0-9_]*$/D', $name) === 1;
    }

    /** a scope a manifest may write: global, a known portal, or a well-formed name of a portal no installed feature provides (yet) */
    public function isScope(mixed $scope): bool
    {
        return $scope === 'global' || self::isName($scope);
    }

    /** a screen of a portal no installed feature provides: it is not registered (no route, no menu row) until one does */
    public function awaitsPortal(array $item): bool
    {
        $scope = $item['scope'] ?? null;
        if (self::isName($scope) && ! in_array($scope, $this->scopes(), true)) {
            return true;
        }
        $known = $this->portals();
        foreach (is_array($item['portals'] ?? null) ? array_keys($item['portals']) : [] as $portal) {
            if (self::isName($portal) && ! in_array($portal, $known, true)) {
                return true;
            }
        }

        return false;
    }

    /** the positions a manifest names that no installed feature provides yet @return list<string> */
    public function awaitingPositions(array $names): array
    {
        $known = $this->positions();

        return array_values(array_filter($names, fn ($n) => self::isName($n) && ! in_array($n, $known, true)));
    }

    /** @return list<string> */
    public function positions(): array
    {
        return array_values(array_unique(array_merge(self::BASE_POSITIONS, array_keys($this->declared()['positions']))));
    }


    /**
     * Static checks of one manifest's own `provides`.
     *
     * @return list<string>
     */
    public function problems(mixed $provides, string $slug): array
    {
        if ($provides === null) {
            return [];
        }
        if (! is_array($provides) || ($provides !== [] && array_is_list($provides))) {
            return ['provides must be an object'];
        }
        $p = [];
        foreach (array_diff(array_keys($provides), ['portals', 'positions']) as $extra) {
            $p[] = "provides: unknown key '{$extra}'";
        }
        $base = ['portals' => self::BASE_PORTALS, 'positions' => self::BASE_POSITIONS];
        foreach (['portals', 'positions'] as $kind) {
            if (! array_key_exists($kind, $provides)) {
                continue;
            }
            $names = $provides[$kind];
            if (! is_array($names) || ! array_is_list($names)) {
                $p[] = "provides.{$kind}: a list of names";

                continue;
            }
            foreach ($names as $name) {
                if (! is_string($name) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $name)) {
                    $p[] = "provides.{$kind}: names are lowercase letters, digits and _";
                } elseif (in_array($name, $base[$kind], true)) {
                    $p[] = "provides.{$kind}: '{$name}' belongs to the base";
                } elseif (($other = $this->declared()[$kind][$name] ?? null) !== null && $other !== $slug) {
                    $p[] = "provides.{$kind}: '{$name}' is already provided by '{$other}'";
                }
            }
        }

        return $p;
    }

    /**
     * Read from the module FOLDERS that are on this server, not from the registry on purpose: a buyer's install (or a development server) that does not
     * carry the feature that owns a portal simply does not know that portal, and a screen of it waits (awaitsPortal) instead of refusing the install.
     *
     * @return array{portals: array<string,string>, positions: array<string,string>}
     */
    private function declared(): array
    {
        if ($this->declared !== null) {
            return $this->declared;
        }
        $catalogue = $this->catalogue ?? FirstPartyCatalogue::default();
        $dir = $this->modulesDir ?? dirname(__DIR__, 2) . '/Modules';
        $out = ['portals' => [], 'positions' => []];

        foreach ($catalogue->names() as $slug) {
            $module = $catalogue->entry($slug)['module'] ?? null;
            if ($module === null || ! preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $module)) {
                continue;
            }
            $raw = @file_get_contents("{$dir}/{$module}/feature.json");
            $m = is_string($raw) ? json_decode($raw, true) : null;
            $provides = is_array($m) ? ($m['provides'] ?? null) : null;
            if (! is_array($provides)) {
                continue;
            }
            foreach (['portals', 'positions'] as $kind) {
                foreach (is_array($provides[$kind] ?? null) ? $provides[$kind] : [] as $name) {
                    if (is_string($name) && preg_match('/^[a-z][a-z0-9_]*$/D', $name)) {
                        $out[$kind][$name] ??= $slug;
                    }
                }
            }
        }

        return $this->declared = $out;
    }
}
