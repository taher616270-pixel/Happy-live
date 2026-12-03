<?php

namespace App\Admin\Controllers;


use Encore\Admin\Auth\Permission;
use App\Models\AccountDeletionRequest;
use App\Models\Ip;
use App\Models\User;
use App\Support\Account\DeletedAccount;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Encore\Admin\Layout\Content;
use App\Admin\Actions\RestoreUserAccount;
use App\Admin\Controllers\MainController;
use App\Helpers\Common;
use App\Admin\Actions\SoftDeleteUserAccount;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Facades\Admin;

class TrashedUserAccountController extends  MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    /**
     * Title for current resource.
     *
     * @var string
     */
    public $permission_name = 'deleted-accounts';
    use HasResourceActions;


    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Deleted Accounts'))
            ->body($this->grid()));
    }

    /**
     * The page of one deleted account: who it was, when and why it was deleted, until when it can come back, the addresses and the device
     * it used, and the button that brings it back. (The users page answers 404 for a deleted account: the row is soft-deleted.)
     */
    public function show($id, Content $content)
    {
        Permission::check('show-' . $this->permission_name);

        $user = $this->trashedUser($id);
        $request = AccountDeletionRequest::query()->where('user_id', $user->id)->orderByDesc('id')->first();
        $until = DeletedAccount::restoreUntil($user);

        return $content
            ->title(trans('Deleted Accounts'))
            ->body(view('admin.users.deleted_account', [
                'user' => $user,
                'request' => $request,
                'until' => $until,
                'restorable' => $until !== null && $until->isFuture(),
                'ips' => Ip::query()->where('uid', $user->id)->orderByDesc('updated_at')->limit(20)->get(['ip', 'user_type', 'updated_at']),
                'sameDevice' => $user->device_token ? User::withTrashed()->where('device_token', $user->device_token)->where('id', '!=', $user->id)->count() : 0,
                'canRestore' => $this->canRestore(),
            ]));
    }

    /** brings the deleted account back (the panel may do so after the restore period too) */
    public function restore($id)
    {
        if (! $this->canRestore()) {
            abort(403);
        }

        $this->trashedUser($id)->restore();
        admin_toastr(__('The account was restored.'), 'success');

        return redirect(admin_url('trashed-users'));
    }

    private function canRestore(): bool
    {
        return Admin::user()->can('restore-user-account-switch-' . $this->permission_name) || Admin::user()->can('*');
    }

    /** a deleted account inside the areas this admin sees, as the list shows them */
    private function trashedUser($id): User
    {
        return User::onlyTrashed()
            ->tap(fn ($q) => app(\App\Contracts\AdminRecordScope::class)->constrainUsers($q))
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))
            ->findOrFail($id);
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new User());

        // the last reason and note the person gave when deleting the account (account_deletion_requests, by user id)
        $lastRequest = fn (string $column) => AccountDeletionRequest::query()->select($column)->whereColumn('account_deletion_requests.user_id', 'users.id')->orderByDesc('id')->limit(1);

        $grid->model()->select('users.*')->addSelect(['deletion_reason' => $lastRequest('reason_title'), 'deletion_note' => $lastRequest('note'), 'deletion_user_name' => $lastRequest('user_name')])->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))
            ->tap(fn ($q) => app(\App\Contracts\AdminRecordScope::class)->constrainUsers($q))
            ->onlyTrashed()->orderByDesc('deleted_at');

        $grid->filter(fn (Grid\Filter $filter) => $filter->between('deleted_at', __('Deleted at'))->date());
        \App\Admin\Support\GridSearch::over($grid, [\App\Support\Identity\UserNumber::hasUid() ? 'uid' : 'id', 'name'], __('Search by name or ID'), true);
        $grid->column('id', __('Id'));
        $grid->column('name', __('user'))->display(function () {
            // the name of the deleted account: its own, or the one saved when it was deleted
            if (trim((string) $this->name) === '') {
                $this->name = (string) $this->deletion_user_name;
            }
            // the row opens the deleted account's own page (the users page has no deleted accounts)
            $profileUrl = admin_url('trashed-users/' . $this->id);
            $cell = \Illuminate\Support\Facades\Blade::render('<x-panel.user-cell :user="$user" :href="$href" />', ['user' => $this, 'href' => $profileUrl]);
            // what the installed features know of the user's contact (the number...), one line each; none installed: none
            $contacts = '';
            foreach (\App\Admin\Support\UserPeerCells::lines($this) as $line) {
                $contacts .= '<div class="pnl-hint">' . e($line['emoji']) . ' ' . e($line['value'] !== '' ? $line['value'] : '-') . '</div>';
            }

            return $cell . $contacts;
        });

        $grid->column('deleted_at', __('Deleted at'));
        $grid->column('deletion_reason', __('Reason'))->display(fn ($v) => $v ? e($v) : '<span class="pnl-text-muted">—</span>');
        $grid->column('deletion_note', __('Note'))->display(fn ($v) => $v ? e($v) : '<span class="pnl-text-muted">—</span>');
        $permission = $this->permission_name;
        $grid->actions(function ($actions) use ($permission) {
            $model = $actions->row;
            if ((Admin::user()->can('restore-user-account-switch-' . $permission) || Admin::user()->can('*'))) {
                $actions->add(new RestoreUserAccount($model->id));
            }
            if ((Admin::user()->can('delete-user-account-switch-' . $permission) || Admin::user()->can('*'))) {
                $actions->add(new SoftDeleteUserAccount($model->id));
            }
            $actions->disableEdit();
            $actions->disableView();
            $actions->disableDelete();
        });

        $grid->disableCreateButton();

        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(User::findOrFail($id));


        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new User());


        return $form;
    }
}
