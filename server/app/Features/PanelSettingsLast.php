<?php

declare(strict_types=1);

namespace App\Features;

use App\Support\SchemaProbe;
use Illuminate\Support\Facades\DB;

/**
 * The owner's rule (2026-11-05): in every section of the sidebar the settings page is the LAST item ("you do not open Chat and find its
 * settings on top"). A section with several settings pages keeps them together at the end, in the order they had.
 *
 * The base names no feature. A page is a settings page when the word "setting" is in its title or its uri ("Chat Settings", "Box Settings",
 * "account-switch/settings", "settings?tab=workSettings"); the uri covers a title in another language. A page whose title and uri say nothing
 * (a "Chat Settings" at uri chat-limits reads by its title; a "Game Conditions" at games-access-settings reads by its uri) is read by whichever says it.
 * The section called Settings is all settings: it keeps its own order.
 *
 * Only `order` is written. A row the owner arranged in Menu Order (admin_menu.arranged) is never moved: the others take, among the places
 * the movable rows hold, the order "pages first, settings pages last". Run by appgo:sync-menu-order (--apply) and by PanelSlotsApplier
 * after it plants rows, so an old server (the upgrade) and a new install end the same.
 */
final class PanelSettingsLast
{
    public static function isSettings(?string $title, ?string $uri): bool
    {
        return preg_match('/setting/i', (string) $title . ' ' . (string) $uri) === 1;
    }

    /**
     * @return array<int,array{id:int,order:int,section:string,title:string}> the rows whose order changes so that each section ends with its settings
     */
    public static function plan(): array
    {
        $columns = ['id', 'parent_id', 'order', 'title', 'uri'] + (SchemaProbe::hasColumn('admin_menu', 'arranged') ? [5 => 'arranged'] : []);
        $rows = DB::table('admin_menu')->orderBy('order')->orderBy('id')->get($columns);

        $sections = [];
        foreach ($rows as $row) {
            if ((int) $row->parent_id === 0 && trim((string) $row->uri) === '') {
                $sections[(int) $row->id] = $row;
            }
        }

        $byParent = [];
        foreach ($rows as $row) {
            if (isset($sections[(int) $row->parent_id])) {
                $byParent[(int) $row->parent_id][] = $row;
            }
        }

        $changes = [];
        foreach ($byParent as $parentId => $children) {
            $section = $sections[$parentId];
            if (self::isSettings((string) $section->title, null)) {
                continue;
            }
            $movable = array_values(array_filter($children, fn ($r) => empty($r->arranged ?? 0)));
            $pages = array_values(array_filter($movable, fn ($r) => ! self::isSettings((string) $r->title, (string) $r->uri)));
            $settings = array_values(array_filter($movable, fn ($r) => self::isSettings((string) $r->title, (string) $r->uri)));
            if ($settings === [] || $pages === []) {
                continue;
            }
            $places = array_map(fn ($r) => (int) $r->order, $movable);
            sort($places);
            foreach (array_merge($pages, $settings) as $i => $row) {
                if ((int) $row->order !== $places[$i]) {
                    $changes[] = ['id' => (int) $row->id, 'order' => $places[$i], 'section' => (string) $section->title, 'title' => (string) $row->title];
                }
            }
        }

        return $changes;
    }

    /** @return int how many rows were moved */
    public static function apply(): int
    {
        $plan = self::plan();
        foreach ($plan as $change) {
            DB::table('admin_menu')->where('id', $change['id'])->update(['order' => $change['order']]);
        }

        return count($plan);
    }
}
