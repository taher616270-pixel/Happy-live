<?php

namespace Modules\VoiceRooms\Admin\Controllers\Concerns;

use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;

/**
 * A screen of the rooms whose rights are the rooms' own keys (voice_rooms.<verb>-<screen>). The base reads a right as
 * "<verb>-<permission_name>" (MainController, EnforceResourcePermission, extendGrid), which a key that starts with "voice_rooms." can
 * never be: such a screen checks its key itself in every action and draws its grid buttons from the same keys.
 *
 * The row's delete button of a grid (Grid\Actions\Delete) is the base's generic delete, which HandleActionPolicy allows by
 * "delete-<name>" only: with a voice_rooms. key it works for a platform admin alone, so it is drawn for him alone (accepted
 * until the base keeps a feature's prefix there). The resource's own destroy route checks the key like every action.
 */
trait ChecksRoomPermissionKeys
{
    /** @return array<string, string> verb (browse, show, create, edit, delete) => the rooms' permission key */
    abstract protected function permissionKeys(): array;

    protected function allows(string $verb): bool
    {
        $user = Admin::user();
        $key = $this->permissionKeys()[$verb] ?? null;

        return $user !== null && ($user->can('*') || ($key !== null && $user->can($key)));
    }

    protected function gate(string $verb): void
    {
        if (! $this->allows($verb)) {
            abort(403, __('Unauthorized access'));
        }
    }

    /** MainController::extendGrid with the rooms' keys: a button whose key the person does not hold is not drawn */
    protected function gateGrid(Grid $grid): void
    {
        [$create, $edit, $delete, $show] = [$this->allows('create'), $this->allows('edit'), $this->allows('delete'), $this->allows('show')];
        $rowDelete = $delete && (bool) Admin::user()?->isPlatformAdmin();

        $grid->disableRowSelector();
        if (! $create) {
            $grid->disableCreateButton();
        }
        // the grid runs this callback bound to its actions column, not to the controller: it reads the answers, not $this
        $grid->actions(function ($actions) use ($edit, $rowDelete, $show) {
            if (! $rowDelete) {
                $actions->disableDelete();
            }
            if (! $edit) {
                $actions->disableEdit();
            }
            if (! $show) {
                $actions->disableView();
            }
        });
        if (! $edit && ! $delete && ! $create) {
            $grid->disableActions();
        }
    }
}
