<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Encore\Admin\Grid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One portal's notification list, as the unified notification screen (Screens\NotificationScreenController) needs it: which table's rows,
 * how a stored link becomes a real link, the tenant boundary, how a stored message reads, whether rows keep their actions. The platform
 * admin's is AdminNotificationPortal (base); another portal's feature registers its own in NotificationPortals.
 */
interface NotificationPortal
{
    /** which table's rows are listed */
    public function model(): Model;

    /** @return class-string a class with a static tryFrom(key): ?object (url(array $data): string) how a stored preview_url becomes a real link */
    public function linkEnum(): string;

    /** the tenant boundary on the list */
    public function scopeGrid(Grid $grid): void;

    /** the same boundary for a single-record lookup (detail): a record the list never shows is not reachable by id either */
    public function scopeQuery(Builder $query): void;

    /** @param array<string,mixed>|null $data the row's decoded data column */
    public function messageText(string $message, ?array $data): string;

    /** whether the grid keeps its per-row actions */
    public function rowActions(): bool;
}
