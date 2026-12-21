<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

use App\Admin\Support\PanelSlots;

/**
 * The numbers on Games > Games Settings. A feature that reads a number registers it in `games.settings_field`:
 *
 *   SettingFields::register('game_bar', 'games_utd', [
 *       'config' => 'game_map_win_coins', 'default' => 10000, 'min' => 1,   // the configs row it is stored in
 *       'label' => 'Games bar: the smallest win shown',   // translation keys
 *       'hint'  => 'When a player wins ...',
 *       'order' => 100,
 *   ]);
 */
final class SettingFields
{
    public const PLACE = 'games.settings_field';

    /** @param array<string,mixed> $data */
    public static function register(string $key, string $owner, array $data): void
    {
        PanelSlots::register(self::PLACE, $key, $owner, $data);
    }

    /** @return array<string,array{key:string,config:string,default:int,min:int,label:string,hint:string,order:int}> */
    public static function all(): array
    {
        $out = [];
        foreach (PanelSlots::all(self::PLACE) as $key => $d) {
            if (! is_string($d['config'] ?? null)) {
                continue;
            }
            $out[(string) $key] = [
                'key' => (string) $key,
                'config' => $d['config'],
                'default' => (int) ($d['default'] ?? 0),
                'min' => (int) ($d['min'] ?? 0),
                'label' => (string) ($d['label'] ?? $key),
                'hint' => (string) ($d['hint'] ?? ''),
                'order' => (int) ($d['order'] ?? 100),
            ];
        }
        uasort($out, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return $out;
    }

    public static function value(array $field): int
    {
        $raw = \App\Helpers\Common::getConfig($field['config']);

        return $raw === null || trim((string) $raw) === '' ? $field['default'] : max($field['min'], (int) $raw);
    }
}
