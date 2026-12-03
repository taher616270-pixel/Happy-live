<?php

namespace App\Admin\Controllers;

use App\Models\Role;
use App\Helpers\Common;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use App\Models\Permission;
use Illuminate\Support\Str;
use App\Enums\PermissionType;
use Encore\Admin\Layout\Content;
use App\Admin\Controllers\MainController;
use App\Admin\Actions\DeleteRole;
use App\Admin\Support\PortalRoles;
use App\Admin\Support\RoleGridColumns;

class RoleControllerNew extends MainController
{
    public $permission_name = 'roles';

    private function guardPortalRole($id): void
    {
        $role = Role::whereKey($id)->first(['id', 'slug']);

        abort_if($role === null, 404);

        if (PortalRoles::isSystem($role->slug)) {
            abort(403, __('This role is a portal system role and is managed automatically'));
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function title()
    {
        return trans('Roles');
    }

    public function index(Content $content)
    {
        return parent::index($content
            ->title(__('Roles'))
            ->body($this->grid()));
    }

    public function edit($id, Content $content)
    {
        $this->guardPortalRole($id);

        return parent::edit($id, $content
            ->title($this->title())
            ->description($this->description['edit'] ?? trans('admin.edit'))
            ->body($this->form($id)->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title($this->title())
            ->description($this->description['create'] ?? trans('admin.create'))
            ->body($this->form()));
    }

    public function store()
    {
        if (!Admin::user()->can('*')) {
            abort(403);
        }

        return $this->form()->store();
    }

    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(trans(__('Roles')))
            ->body($this->detail($id)));
    }

    public function update($id)
    {
        if (!Admin::user()->can('*')) {
            abort(403);
        }

        $this->guardPortalRole($id);

        return $this->form()->update($id);
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $roleModel = config('admin.database.roles_model');
        // Identity resolved centrally: tenant preview honoured, real
        // managers pinned to their own id (no raw request/session override).
        $roleAuthId = app(\App\Contracts\AdminRecordScope::class)->resolveScopeAccountId();

        $grid = new Grid(new $roleModel());
        \App\Admin\Support\GridSearch::over($grid, ['slug', 'name']);

        if ($roleAuthId) {
            $grid->model()->where('admin_id', $roleAuthId);
        } else {
            $grid->model()->where('admin_id', null);
        }
        $grid->model()->whereNotIn('slug', PortalRoles::hiddenSlugs());
        // System roles first, then staff roles — stable, predictable list.
        $visibleSystem = PortalRoles::visibleSlugs();
        if ($visibleSystem !== []) {
            $grid->model()->orderByRaw(
                'CASE WHEN slug IN (' . implode(',', array_fill(0, count($visibleSystem), '?')) . ') THEN 0 ELSE 1 END',
                $visibleSystem
            );
        }
        $grid->model()->orderBy('id');
        $grid->column('id', __('ID'))->sortable();
        $grid->column('slug', trans('admin.slug'));

        $grid->column('name', trans('admin.name'))->display(function ($name) {
            if (PortalRoles::isSystem($this->slug) && ! in_array($this->slug, PortalRoles::hiddenSlugs(), true)) {
                $badge = __('System Role');
                return "<span>" . e(__($name)) . "</span>&nbsp;"
                    . "<span title='" . e(__('Linked to portal accounts — cannot be edited or deleted')) . "'>" . \App\Admin\Grid\KitCell::badge($badge, 'warning') . "</span>";
            }
            return e($name);
        });

        // the permissions as translated badges (the first few, then how many more)
        $grid->column('permissions', trans('admin.permission'))->display(function ($permissions) {
            $names = collect($permissions)->pluck('name')->map(fn ($name) => (string) __($name));
            $html = $names->take(6)->map(fn ($name) => \Illuminate\Support\Facades\Blade::render('<x-panel.badge>{{ $name }}</x-panel.badge>', ['name' => $name]))->implode(' ');
            if ($names->count() > 6) {
                $html .= ' ' . \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="info">+{{ $more }}</x-panel.badge>', ['more' => $names->count() - 6]);
            }

            return $html;
        });
        // columns a feature adds (the rewards a role gives ...)
        RoleGridColumns::apply($grid, Admin::user());
        $grid->column('created_at', trans('admin.created_at'));
        $grid->column('updated_at', trans('admin.updated_at'));


        $grid->actions(function (Grid\Displayers\Actions $actions) {

            $actions->disableDelete();
            $actions->disableView();

            // System portal roles: no edit, no delete — for ANY panel rank.
            // UI only; guardPortalRole()/destroy() enforce it server-side.
            if (PortalRoles::isSystem($actions->row->slug)) {
                $actions->disableEdit();
                return;
            }

            $actions->add(new DeleteRole());
        });


        $grid->disableExport();
        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     *
     * @return Show
     */
    protected function detail($id)
    {
        $roleModel = config('admin.database.roles_model');

        $show = new Show($roleModel::findOrFail($id));

        $show->field('id', __('ID'));
        $show->field('slug', trans('admin.slug'));
        $show->field('name', trans('admin.name'));
        $show->field('permissions', trans('admin.permissions'))->as(function ($permission) {
            return $permission->pluck('name');
        })->label();
        $show->field('created_at', trans('admin.created_at'));
        $show->field('updated_at', trans('admin.updated_at'));

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */

    public function form($id = null)
    {
        $permissionModel = config('admin.database.permissions_model');
        $permissions = Permission::where(function ($q) {
            $q->whereHas('permissionTypes', function ($q) {
                $q->where('type', 'admin');
            })
                ->orWhere('category', 'general');
        })->get();

        // Resilience: the admin permission-type taxonomy (permission_types pivot)
        // is not seeded on every white-label instance. When it is empty the filter
        // above collapses to ~1 row and the role form shows only "select all" — you
        // can't build a granular (e.g. view-only) role. Fall back to ALL permissions
        // so the full tree always renders; they group by their own `category` column.
        if ($permissions->count() <= 1) {
            $permissions = Permission::all();
        }
        // a feature's permissions only while it is installed: a base alone offers the base's groups
        $permissions = \App\Admin\Support\BasePermissions::offered($permissions);
        $roleModel = config('admin.database.roles_model');

        $form = new Form(new $roleModel());
        $this->disableFormTools($form);

        // Captured OUTSIDE the rules closure on purpose. Encore rebinds that
        // closure's scope to the Field object, so `self::` inside it resolves
        // to Encore\Admin\Form\Field\Text — which has no such constant, and
        // every role save died with "Undefined constant ...Text::PORTAL_ROLE_SLUGS".
        // A captured variable carries the value across the rebind.
        $reservedRoleSlugs = PortalRoles::slugs();

        $form->text('name', trans('role name'))->rules(function ($form) use ($reservedRoleSlugs) {
            // Get the record ID if editing, otherwise null
            $id = $form->model()?->id ?? null;

            // Get the type from request or from existing model when editing
            $type = PermissionType::ADMIN->value ?? $form->model()?->type;

            // Default to empty string if not found (avoids SQL issues)
            $type = $type ?? '';
            // Encore's Field::getRules() only explodes a pipe-joined rule
            // string by '|' when the closure returns a plain STRING. Here it
            // returns an ARRAY (string rule + closure), so that auto-split is
            // skipped and "required|unique:..." reached Laravel's Validator as
            // ONE unsplit rule name — it tried to call the nonexistent method
            // validateRequired|unique() and 500'd on every save. Each rule
            // must be its own array element, same as EncorUsersController's
            // working ->rules() closure a few files over.
            return [
                'bail',
                'required',
                'string',
                'max:50',
                'unique:admin_roles,name,' . ($id ?? 'NULL') . ',id,type,' . $type,
                function ($attribute, $value, $fail) use ($reservedRoleSlugs) {
                    if (in_array(Str::slug($value), $reservedRoleSlugs, true)) {
                        $fail(__('This role name is reserved for portal system roles'));
                    }
                },
            ];
        });

        // one description, saved as the default language's copy (no field per language; the others come from the translations)
        $form->text(\App\Support\I18n\DefaultLanguageText::column('admin_roles', 'desc'), __('Description'))->rules('nullable|string|max:5000');

        // the permission tree (kit tabs + kit checkboxes), a full-width cell of the form's grid
        $form->html(view('admin.permissions-tabs', [
            'permissions' => $permissions,
            'selectedPermissions' => $id != null ? Role::where('id', $id)->first()->permissions->pluck('id')->toArray() : [],
        ])->render());


        $form->saving(function (Form $form) {
            $form->ignore('permissions');

            // Automatically generate slug from name *before saving*
            $form->model()->slug = Str::slug($form->name);
        });
        $form->saving(function (Form $form) {
            $form->ignore('permissions'); // handled manually
            request()->validate(['permissions_all' => ['nullable', 'string', 'max:50000']]);
        });

        $form->saved(function (Form $form) {
            $form->slug = Str::slug(request('name'));

            $all = request('permissions_all');
            $selectedPermissionIds = array_filter(explode(',', $all));

            $permissionModel = config('admin.database.permissions_model');
            $allPermissions = $permissionModel::all();

            $slugToId = $allPermissions->pluck('id', 'slug')->toArray();
            $idToSlug = $allPermissions->pluck('slug', 'id')->toArray();

            $resourceActions = [];
            foreach ($selectedPermissionIds as $pid) {
                $slug = $idToSlug[$pid] ?? '';
                if (preg_match('/^(browse|create|edit|delete)\-(.+)$/', $slug, $m)) {
                    $action = $m[1];
                    $resource = $m[2];
                    $resourceActions[$resource][$action] = true;
                }
            }

            $finalPermissionIds = [];

            foreach ($resourceActions as $resource => $actions) {
                $hasBrowse = !empty($actions['browse']);
                $hasCrud = !empty($actions['create']) || !empty($actions['edit']) || !empty($actions['delete']);

                if ($hasBrowse) {
                    if (isset($slugToId["browse-$resource"])) $finalPermissionIds[] = $slugToId["browse-$resource"];
                    foreach (['create', 'edit', 'delete'] as $act) {
                        if (!empty($actions[$act]) && isset($slugToId["$act-$resource"])) {
                            $finalPermissionIds[] = $slugToId["$act-$resource"];
                        }
                    }
                } elseif ($hasCrud) {
                    if (isset($slugToId["browse-$resource"])) $finalPermissionIds[] = $slugToId["browse-$resource"];
                    foreach (['create', 'edit', 'delete'] as $act) {
                        if (!empty($actions[$act]) && isset($slugToId["$act-$resource"])) {
                            $finalPermissionIds[] = $slugToId["$act-$resource"];
                        }
                    }
                }
            }

            foreach ($selectedPermissionIds as $pid) {
                $slug = $idToSlug[$pid] ?? '';
                if (!preg_match('/^(browse|create|edit|delete)\-(.+)$/', $slug)) {
                    $finalPermissionIds[] = $pid;
                }
            }

            $finalPermissionIds = array_unique($finalPermissionIds);

            $form->model()->permissions()->sync($finalPermissionIds);

            \App\Models\Admin::flushAllCachedPermissions();

            admin_toastr(__('Updated successfully'), 'success');
        });

        return $form;
    }


    public function getPermissionsByCategory($category)
    {
        $permissionModelClass = config('admin.database.permissions_model');

        $permissions = $permissionModelClass::where('category', $category)->get();
        $data = $permissions->map(function ($perm) {
            return [
                'id' => $perm->id,
                'name' => \App\Support\PanelLabel::text($perm->name),
            ];
        });

        return response()->json(['permissions' => $data]);
    }


    public function destroy($id)
    {
        // The vendor gets the canonical batch, never the raw string.
        $id = \App\Support\BatchIds::normalize($id);

        // The portal-role check runs on every id of a "5,9" batch.
        $roles = [];
        \App\Support\BatchIds::each($id, function ($one) use (&$roles) {
            $roles[] = Role::findOrFail($one);
        });

        \App\Admin\Support\HandleActionPolicy::refuseDeletingPlatformAdminRoles($roles);

        foreach ($roles as $role) {
            if (PortalRoles::isSystem($role->slug)) {
                return response()->json([
                    'status'  => false,
                    'message' => __('This role is a portal system role and is managed automatically'),
                ]);
            }
        }

        // Flushed AFTER the writes, not before: this method opens no
        // transaction of its own, so flushAllCachedPermissions()'s own
        // DB::afterCommit() runs immediately (no active transaction). Flushing
        // before revokeRewardsFromAllUsersForRole()/destroy() had committed let
        // a concurrent read in that window recompute permissions from the
        // still-there rows and cache that stale set under the new version key
        // for the full TTL — the exact race PERMISSION_CACHE_TTL's docblock
        // exists to bound, not prevent.
        //
        // finally, not a bare call after: revokeRewardsFromAllUsersForRole()
        // ran before parent::destroy() throwing must still flush — the revoke
        // already committed its own writes, so a cache left un-flushed on that
        // path would serve a permission set for grants that partially no
        // longer exist.
        try {
            // One transaction: a batch is revoked AND deleted, or neither. The vendor
            // swallows a failed delete into a status:false response, which atomically()
            // turns into a rollback of every revoke and every earlier delete.
            $response = \App\Support\BatchIds::atomically(function () use ($roles, $id) {
                // what a feature holds on this role (the rewards its holders were given) is undone by that feature, on this event
                foreach ($roles as $role) {
                    event(new \App\Events\Admin\AdminRoleDeleting((int) $role->id, (string) $role->slug));
                }

                return parent::destroy($id);
            });
        } finally {
            \App\Models\Admin::flushAllCachedPermissions();
        }

        return $response;
    }
}
