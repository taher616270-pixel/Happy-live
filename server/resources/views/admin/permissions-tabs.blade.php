@php
    use App\Models\RoleCategory;
    use App\Enums\PermissionType;

    $roleCategories = RoleCategory::orderBy('sort')
        ->select('slug', 'type')
        ->where('type', PermissionType::ADMIN->value)
        ->get();

    // "All permissions" (the '*' row) is the select-all box above the tabs, not a permission of a tab of its own
    $wildcard = $permissions->firstWhere('slug', '*');
    $permissions = $permissions->reject(fn ($permission) => $permission->slug === '*')->values();

    // Resilience: role_categories isn't seeded on every white-label instance. When
    // it is empty, derive the tabs directly from the permissions' own `category`
    // values so the granular tree still renders (tabs match the checkbox sections).
    if ($roleCategories->isEmpty()) {
        $roleCategories = $permissions->pluck('category')->filter()->unique()->values()
            ->map(fn ($slug) => (object) ['slug' => $slug, 'type' => PermissionType::ADMIN->value]);
    }
@endphp
{{-- The admin role form's permission tree: the shared tree, with the admin's own categories and the select-all-permissions bar. The select-all box
     also holds the '*' row (every permission, now and later): a hidden box the bar ticks with the rest. --}}
@if ($wildcard)
    <input type="checkbox" class="permission-checkbox" value="{{ $wildcard->id }}" data-slug="*" id="perm-{{ $wildcard->id }}" hidden @checked(in_array($wildcard->id, $selectedPermissions ?? []))>
@endif
@include('panel.partials.portal-permission-tabs', ['roleCategories' => $roleCategories, 'withSelectAll' => true])
