<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Illuminate\Http\Request;

/**
 * The narrowing of the panel's user lists a FEATURE brings (the lists the request asks to be cut by what the feature knows: who sent
 * messages, ...) without the grid naming the feature: the empty place PanelSlots 'users.scope'. A feature registers an entry from its
 * provider; a feature that is not installed registers nothing, so the list is left whole.
 *
 *   PanelSlots::register('users.scope', 'some_rows', 'some', [
 *       'apply' => function (object $model, Request $request, string $screen): void { ... $model->whereHas(...) },
 *       'screens' => ['users', 'portal-users'],
 *   ]);
 *
 * and the grid asks with one line: `app(UserGridScopes::class)->apply($grid->model(), request(), 'users');`
 *
 * Entry data: apply(model, request, screen) reads the request's own query keys and narrows the grid's model (anything that forwards
 * whereHas / has / where to the query); screens lists the lists that take it (an entry for no list is not applied). Entries are applied
 * in registration order.
 */
final class UserGridScopes
{
    public const PLACE = 'users.scope';

    public function apply(object $model, Request $request, string $screen): void
    {
        foreach (PanelSlots::all(self::PLACE) as $entry) {
            if (in_array($screen, (array) ($entry['screens'] ?? []), true)) {
                ($entry['apply'])($model, $request, $screen);
            }
        }
    }
}
