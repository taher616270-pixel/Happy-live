<?php

namespace App\Admin\Controllers;

use App\Support\MenuNewDot;
use App\Admin\Support\MenuIcons;
use App\Features\PanelMenuGate;
use Encore\Admin\Controllers\MenuController as BaseMenuController;
use Encore\Admin\Layout\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Menu Order (auth/menu): the platform administrator arranges the sidebar. Nothing is saved with a button - a drag, a drop into another
 * section, an edit in the dialog or a hide is one request that answers at once (JSON), and the page puts the row back when it fails.
 *
 * A row he touches is `arranged` (the seeders and appgo:sync-menu-order leave it where he put it). "Remove" hides the row (`hidden`, kept
 * in the list to bring back): a feature's update plants the row of its page again when it is gone, a hidden row is still there.
 * The tree is two levels - a section holds pages, a page holds nothing - and a drop that would break that is refused here too.
 */
class MenuController extends BaseMenuController
{
    public function index(Content $content)
    {
        $roles = config('admin.database.roles_model')::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn ($role) => ['id' => (int) $role->id, 'name' => __((string) $role->name)])->all();
        return $content
            ->title(__('Menu Order'))
            ->body(view('admin.menu_order', [
                'nodes' => $this->nodes(),
                'roles' => $roles,
                'permissions' => $this->offeredPermissions(),
                'icons' => MenuIcons::all(),
            ]));
    }

    /**
     * The picker's permissions: what the role form offers (the base's and the installed features'), never a row a feature that is not
     * installed left in the table.
     *
     * @return list<array{slug:string,name:string}>
     */
    public function offeredPermissions(): array
    {
        return \App\Admin\Support\BasePermissions::offered(config('admin.database.permissions_model')::query()->orderBy('name')->get(['slug', 'name']))
            ->map(fn ($p) => ['slug' => (string) $p->slug, 'name' => __((string) $p->name)])->values()->all();
    }

    /** the page that used to be the old edit form: the dialog on the list replaces it */
    public function edit($id, Content $content)
    {
        return redirect(admin_url('auth/menu'));
    }

    public function store(): JsonResponse
    {
        $data = $this->validated(null);

        $id = DB::transaction(function () use ($data) {
            $order = (int) DB::table('admin_menu')->where('parent_id', $data['parent_id'])->max('order') + 1;
            $id = (int) DB::table('admin_menu')->insertGetId($this->columns($data) + [
                'parent_id' => $data['parent_id'], 'order' => $order, 'arranged' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->syncRoles($id, $data['roles']);
            $this->arrange($data['parent_id']);

            return $id;
        });

        return response()->json(['ok' => true, 'id' => $id]);
    }

    public function update($id): JsonResponse
    {
        $row = $this->row($id);
        $data = $this->validated($row);

        DB::transaction(function () use ($row, $data) {
            $update = $this->columns($data) + ['arranged' => 1, 'updated_at' => now()];
            if ((int) $row->parent_id !== $data['parent_id']) {
                $update['parent_id'] = $data['parent_id'];
                $update['order'] = (int) DB::table('admin_menu')->where('parent_id', $data['parent_id'])->max('order') + 1;
            }
            DB::table('admin_menu')->where('id', $row->id)->update($update);
            $this->syncRoles((int) $row->id, $data['roles']);
            $this->arrange((int) $row->parent_id);
            $this->arrange($data['parent_id']);
            $this->seenByMe([(int) $row->id]);
        });

        return response()->json(['ok' => true]);
    }

    /** "Remove from the sidebar": the row is hidden, not deleted (see the class comment) */
    public function destroy($id): JsonResponse
    {
        return $this->setHidden($this->row($id), true);
    }

    /** brings a hidden row back */
    public function restore($id): JsonResponse
    {
        return $this->setHidden($this->row($id), false);
    }

    /** a drop: {id, parent_id (0 = the top level), before_id (the sibling it now stands before, none = at the end)} */
    public function move(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
            'parent_id' => ['required', 'integer', 'min:0'],
            'before_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $row = $this->row($data['id']);
        $parentId = (int) $data['parent_id'];
        $this->assertCanHold($row, $parentId);

        DB::transaction(function () use ($row, $parentId, $data) {
            $siblings = DB::table('admin_menu')->where('parent_id', $parentId)->where('id', '!=', $row->id)->orderBy('order')->orderBy('id')->pluck('id')->all();
            $at = isset($data['before_id']) ? array_search((int) $data['before_id'], $siblings, true) : false;
            array_splice($siblings, $at === false ? count($siblings) : $at, 0, [(int) $row->id]);
            foreach ($siblings as $position => $id) {
                DB::table('admin_menu')->where('id', $id)->update(['order' => $position + 1, 'arranged' => 1] + ($id === (int) $row->id ? ['parent_id' => $parentId, 'updated_at' => now()] : []));
            }
            if ((int) $row->parent_id !== $parentId) {
                $this->arrange((int) $row->parent_id);
            }
            $this->seenByMe($siblings);
        });

        return response()->json(['ok' => true]);
    }

    /** @return list<array<string, mixed>> the whole tree, the removed rows included (they are shown apart, to bring back) */
    private function nodes(): array
    {
        $rows = DB::table('admin_menu')->orderBy('order')->orderBy('id')->get();
        $roles = DB::table(config('admin.database.role_menu_table'))->get(['menu_id', 'role_id'])->groupBy('menu_id');
        $gate = PanelMenuGate::default();
        $byParent = [];
        foreach ($rows as $row) {
            $byParent[(int) $row->parent_id][] = $row;
        }

        $build = function (int $parent) use (&$build, $byParent, $roles, $gate): array {
            $out = [];
            foreach ($byParent[$parent] ?? [] as $row) {
                $uri = (string) ($row->uri ?? '');
                $out[] = [
                    'id' => (int) $row->id,
                    'title' => __((string) $row->title),
                    'icon' => (string) $row->icon,
                    'uri' => $uri,
                    'permission' => (string) ($row->permission ?? ''),
                    'roles' => ($roles[$row->id] ?? collect())->pluck('role_id')->map(fn ($r) => (int) $r)->values()->all(),
                    'hidden' => ! empty($row->hidden),
                    'off' => $gate->hides(['id' => (int) $row->id, 'title' => (string) $row->title, 'uri' => $uri]),
                    'section' => $uri === '' || isset($byParent[(int) $row->id]),
                    'children' => $build((int) $row->id),
                ];
            }

            return $out;
        };

        return $build(0);
    }

    private function row($id): object
    {
        return DB::table('admin_menu')->where('id', (int) $id)->first() ?? abort(404, __('This menu item no longer exists. Reload the page.'));
    }

    private function setHidden(object $row, bool $hidden): JsonResponse
    {
        DB::table('admin_menu')->where('id', $row->id)->update(['hidden' => $hidden ? 1 : 0, 'arranged' => 1, 'updated_at' => now()]);
        $this->seenByMe([(int) $row->id]);

        return response()->json(['ok' => true]);
    }

    /** a section holds pages, a page holds nothing: the parent is "main" or a section, and a section is never put inside one */
    private function assertCanHold(object $row, int $parentId): void
    {
        $fail = fn (string $message) => abort(response()->json(['ok' => false, 'message' => $message], 422));
        if ($parentId === (int) $row->id) {
            $fail(__('An item cannot be put inside itself.'));
        }
        if ($parentId === 0) {
            return;
        }
        $parent = DB::table('admin_menu')->where('id', $parentId)->first();
        if ($parent === null || (int) $parent->parent_id !== 0 || trim((string) ($parent->uri ?? '')) !== '') {
            $fail(__('Only a section can hold pages.'));
        }
        if (trim((string) ($row->uri ?? '')) === '' || DB::table('admin_menu')->where('parent_id', $row->id)->exists()) {
            $fail(__('A section cannot be put inside another section.'));
        }
    }

    /** @return array<string, mixed> the dialog's fields, checked */
    private function validated(?object $row): array
    {
        $request = request();
        $data = $request->validate([
            'parent_id' => ['required', 'integer', 'min:0'],
            'title' => ['required', 'string', 'max:50'],
            'icon' => ['required', 'string', 'max:50', fn ($a, $v, $fail) => MenuIcons::valid((string) $v) ? null : $fail(__('Pick an icon from the list.'))],
            'uri' => ['nullable', 'string', 'max:255', 'regex:~^(?:https?://[^\s<>"\']+|(?!.*//)/?[A-Za-z0-9_.\-/]*(\?[A-Za-z0-9_=&%.\-]+)?(\#[A-Za-z0-9_\-]+)?)$~D'],
            'permission' => ['nullable', 'string', 'max:255', Rule::exists(config('admin.database.permissions_table'), 'slug')],
            'roles' => ['nullable', 'array', 'max:100'],
            'roles.*' => ['integer', Rule::exists(config('admin.database.roles_table'), 'id')],
        ]);

        $data['parent_id'] = (int) $data['parent_id'];
        $data['roles'] = array_values(array_unique(array_map('intval', $data['roles'] ?? [])));
        $data['uri'] = trim((string) ($data['uri'] ?? ''));
        $data['permission'] = ($data['permission'] ?? '') === '' ? null : $data['permission'];
        // the dialog shows the title translated; text that was not changed keeps the stored key
        $data['title'] = $row !== null && trim($data['title']) === __((string) $row->title) ? (string) $row->title : trim($data['title']);

        if ($data['uri'] === '' && $data['parent_id'] !== 0) {
            abort(response()->json(['ok' => false, 'message' => __('A page inside a section needs an address.'), 'errors' => ['uri' => [__('A page inside a section needs an address.')]]], 422));
        }

        $holder = (object) ['id' => $row->id ?? 0, 'uri' => $data['uri']];
        if ($row !== null || $data['parent_id'] !== 0) {
            $this->assertCanHold($holder, $data['parent_id']);
        }
        if ($data['uri'] !== '' && $row !== null && DB::table('admin_menu')->where('parent_id', $row->id)->exists()) {
            abort(response()->json(['ok' => false, 'message' => __('A section that holds pages has no address.'), 'errors' => ['uri' => [__('A section that holds pages has no address.')]]], 422));
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function columns(array $data): array
    {
        return [
            'title' => $data['title'], 'icon' => $data['icon'], 'uri' => $data['uri'] === '' ? null : $data['uri'], 'permission' => $data['permission'],
        ];
    }

    private function syncRoles(int $id, array $roles): void
    {
        $table = config('admin.database.role_menu_table');
        DB::table($table)->where('menu_id', $id)->delete();
        if ($roles !== []) {
            DB::table($table)->insert(array_map(fn (int $role) => ['menu_id' => $id, 'role_id' => $role, 'created_at' => now(), 'updated_at' => now()], $roles));
        }
    }

    /** the children of $parentId are numbered 1..N again (an order is a per-parent sequence) and are the owner's from now on */
    private function arrange(int $parentId): void
    {
        $ids = DB::table('admin_menu')->where('parent_id', $parentId)->orderBy('order')->orderBy('id')->pluck('id');
        foreach ($ids as $position => $id) {
            DB::table('admin_menu')->where('id', $id)->update(['order' => $position + 1, 'arranged' => 1]);
        }
        $this->seenByMe($ids->map(fn ($v) => (int) $v)->all());
    }

    /** a row the signed-in admin moved, saved or hid is a row he has seen: its red dot goes for him (App\Support\MenuNewDot) */
    private function seenByMe(array $menuIds): void
    {
        $admin = \Encore\Admin\Facades\Admin::user();
        if ($admin) {
            MenuNewDot::seenBy((int) $admin->id, $menuIds);
        }
    }
}
