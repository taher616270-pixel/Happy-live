<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Encore\Admin\Form;
use Encore\Admin\Grid;

/**
 * A part a feature adds to the panel-account (admin_users) screen: fields under the roles field, a check before the save, a step after
 * it and after a delete, and a grid column. Registered in AdminAccountParts; the screen runs every part in registration order.
 */
interface AdminAccountPart
{
    /** adds its fields to the form, right after the roles field */
    public function fields(Form $form): void;

    /**
     * Runs BEFORE any write; a failure aborts the save.
     *
     * @param  list<int|string>  $roleIds  the submitted role ids
     * @return list<string> error messages ([] = ok)
     */
    public function validate(?int $adminId, array $roleIds): array;

    /** @param \App\Models\Admin $admin the saved account, roles loaded */
    public function saved($admin, array $roleIds): void;

    /** frees everything a deleted account held */
    public function deleted(int $adminId): void;

    /** adds its column to the accounts grid */
    public function gridColumn(Grid $grid): void;
}
