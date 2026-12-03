<?php

namespace App\Traits\AdminTraits;

use App\Models\User;
use Encore\Admin\Form;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The mobile-app "users" resource form of the scoped portals, used by ONE class,
 * App\Admin\Controllers\Screens\PortalUsersController, whose two portal classes are data-only aliases. The
 * grid, the profile, the modal and the writes are on that class and judge every record and every write through PortalScope; this
 * trait is the form only.
 */
trait ManagesPortalUserForm
{
    // $permission_name, $hiddenColumns and $title are declared on the class
    // using this trait, not here: MainController (the portal controllers' parent)
    // and Encore's own AdminController already declare these properties with
    // their own defaults, and a trait redeclaring one with a different
    // default is a fatal "incompatible property" error at class-load time -
    // not something `php -l` catches, only actually booting the class does.

    public function __construct()
    {
        $this->title = 'Users';
    }

    protected function form()
    {
        $form = new Form(new User());
        $this->disableFormTools($form);

        $form->display('id', __('ID'));
        if (!$form->isEditing()) {
            $form->text('uid', __('uid'))->creationRules([
                'required',
                Rule::unique('users', 'uid'),
                function ($attribute, $value, $fail) {
                    if (app(\App\Contracts\DisplayId::class)->isSoldNumber((string) $value)) {
                        return $fail(__('You cannot use this special ID'));
                    }
                }
            ])
                ->updateRules([
                    'required',
                    Rule::unique('users', 'uid')->ignore(request()->route('id')),
                    function ($attribute, $value, $fail) {
                        if (app(\App\Contracts\DisplayId::class)->isSoldNumber((string) $value)) {
                            return $fail(__('This value already exists.'));
                        }
                    }
                ]);
        }


        $form->text('name', __('Name'));
        // a create already drew `uid` above, with its own rules: a second input of the same name was posted too
        if ($form->isEditing()) {
            $form->text('uid', __('uid'))->updateRules(['required', "unique:users,uid,{{id}}"]);
        }

        $form->email('email', __('Email'))->attribute('onfocus', "this.removeAttribute('readonly');")->attribute('readonly');
        $form->password('password', __('Password'))->attribute('onfocus', "this.removeAttribute('readonly');")->attribute('readonly')->creationRules('required');
        // the fields the installed features add to this form (none installed: none)
        app(\App\Admin\Support\UserFormFields::class)->apply($form, 'portal-users');
        // Two layers, and only the second one is a guard.
        //
        // The field has to exist or prepareInsert()/prepareUpdate() would drop
        // the column before the write. But default() seeds the rendered HTML
        // only: Form::prepare() merges the raw request OVER the fields, so
        // whatever the browser posts for the area column is what lands.
        //
        // The area column IS the scoping key of the portals (AdminRecordScope::territoryColumn()), and authorizeUserForPortal()
        // checks it on the way IN only. Nothing checked where the write put the row on the way OUT, so an edit of a
        // user this portal legitimately owns could carry another area and hand that account to another area - out of this
        // portal's grid, out of its authorize check, into someone else's. The default() is only a field default; the saving() below is the guard.
        //
        // The create value cannot be shared: this trait serves a single-area portal and a multi-area one, so pinning
        // the signed-in account's own area for both would stamp a manager's own (0) onto every user they create. Hence the hook.
        // It runs only on a create - on an edit it would reject a request that is not carrying an area at all.
        // A server with no areas has no such column: nothing to stamp.
        $areaColumn = app(\App\Contracts\AdminRecordScope::class)->territoryColumn();

        if ($areaColumn !== null) {
            $form->hidden($areaColumn)->default(app(\App\Contracts\AdminRecordScope::class)->ownAreaIds(auth()->user())[0] ?? 0);

            $form->saving(function (Form $form) use ($areaColumn) {
                $form->$areaColumn = $form->isCreating()
                    ? $this->portalUserCreationAreaId()
                    : $form->model()->getOriginal($areaColumn);
            });
        }

        return $form;
    }

    /**
     * The area a user created through THIS portal belongs to.
     *
     * Abstract on purpose: a concrete value in this body would make the form decide the tenancy by itself. PortalUsersController answers it
     * from the scope (PortalScope::validatedAreaId): an area-bound account writes into its own area, an account holding several areas into one of its own, an
     * account that owns none writes nowhere.
     *
     * Only ever called on a create - the POST of the users resource, reachable with `create-users` (a read-only portal gets a 403).
     */
    abstract protected function portalUserCreationAreaId();
}
