<?php

namespace App\Admin\Controllers\Screens;

use App\Admin\Controllers\Concerns\NotificationScreenTrait;
use App\Admin\Support\NotificationPortal;
use App\Admin\Support\NotificationPortals;
use App\Http\Controllers\Controller;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Grid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The notification list of the platform admin and of the scoped portal: one class. The screen itself is
 * NotificationScreenTrait; what differed per portal - the table, the link enum, the tenant boundary, how a stored message
 * reads, whether rows keep their actions - is chosen here by ONE property each portal's class sets.
 *
 * The portal is a property of the CLASS, not read from the request or the signed-in account: a screen keeps listing its own portal's
 * table even when something reaches it through the wrong door. A subclass that forgets it fails on first use.
 */
abstract class NotificationScreenController extends Controller
{
    use HasResourceActions;
    use NotificationScreenTrait;

    /** 'admin' or the key of a registered panel */
    protected string $portalKey;

    /** the portal's list, from the registry (the platform admin's is the base's own) */
    private function portal(): NotificationPortal
    {
        return NotificationPortals::for($this->portalKey);
    }

    protected function notificationModel(): Model
    {
        return $this->portal()->model();
    }

    protected function notificationLinkEnum(): string
    {
        return $this->portal()->linkEnum();
    }

    protected function scopeNotificationGrid(Grid $grid): void
    {
        $this->portal()->scopeGrid($grid);
    }

    /** detail() takes the same boundary as the grid, so a record the list never shows is not reachable by id either */
    protected function scopeNotificationQuery(Builder $query): void
    {
        $this->portal()->scopeQuery($query);
    }

    protected function notificationMessageText(string $message, ?array $data): string
    {
        return $this->portal()->messageText($message, $data);
    }

    protected function notificationRowActions(): bool
    {
        return $this->portal()->rowActions();
    }
}
