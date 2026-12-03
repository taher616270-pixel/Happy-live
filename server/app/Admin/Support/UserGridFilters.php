<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Encore\Admin\Grid\Filter;

/**
 * The filters a FEATURE adds to the panel's user grids (users, portal users, free users) without the grid naming the feature: the empty
 * place PanelSlots 'users.filter'. A feature registers an entry from its provider, a feature that is not installed registers nothing,
 * so the grid has exactly the base's filters.
 *
 *   PanelSlots::register('users.filter', 'tier', 'tiers', [
 *       'kind' => 'select', 'column' => 'Relation.column_id', 'label' => 'tier', 'options' => fn (): array => [...],
 *       'grids' => ['users', 'portal-users', 'free-users'],
 *   ]);
 *   PanelSlots::register('users.filter', 'group', 'groups', [
 *       'kind' => 'where', 'label' => 'Group ID or Name', 'apply' => fn ($query, string $input) => $query->where(...),
 *       'grids' => ['users', 'portal-users'],
 *   ]);
 *
 * and the grid draws them with one line: `app(UserGridFilters::class)->apply($filter, 'users');`
 *
 * Entry data: kind 'select' (column, options(): array) draws a dropdown that filters by equality on the column; kind 'where' (apply(query,
 * input)) draws a text box whose input the feature turns into its own condition; label is a translation key; grids lists the grids that
 * show it (an entry for no grid is not drawn). Entries are drawn in registration order.
 */
final class UserGridFilters
{
    public const PLACE = 'users.filter';

    public function apply(Filter $filter, string $grid): void
    {
        foreach (PanelSlots::all(self::PLACE) as $entry) {
            if (! in_array($grid, (array) ($entry['grids'] ?? []), true)) {
                continue;
            }

            if (($entry['kind'] ?? null) === 'select') {
                $filter->equal((string) $entry['column'], __((string) $entry['label']))->select(($entry['options'])());
            } elseif (($entry['kind'] ?? null) === 'where') {
                $apply = $entry['apply'];
                $filter->where(function ($query) use ($apply) {
                    $apply($query, (string) $this->input);
                }, __((string) $entry['label']));
            }
        }
    }
}
