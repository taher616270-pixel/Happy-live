<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Models\AdminNotification;
use Encore\Admin\Grid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The platform admin's notifications: one table, no tenant column, the message as stored, no row actions. */
final class AdminNotificationPortal implements NotificationPortal
{
    public function model(): Model
    {
        return new AdminNotification;
    }

    public function linkEnum(): string
    {
        return \App\Admin\Support\AdminNotificationLinks::class;
    }

    public function scopeGrid(Grid $grid): void
    {
        $grid->model()->addressedTo((int) \Encore\Admin\Facades\Admin::user()?->id);
    }

    public function scopeQuery(Builder $query): void
    {
        $query->addressedTo((int) \Encore\Admin\Facades\Admin::user()?->id);
    }

    public function messageText(string $message, ?array $data): string
    {
        return $message;
    }

    public function rowActions(): bool
    {
        return false;
    }
}
