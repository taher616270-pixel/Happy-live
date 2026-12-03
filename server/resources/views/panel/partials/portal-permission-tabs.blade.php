{{-- The permission tree of a role form, on the kit: the kit tabs - one per role category that has a
     permission to offer - and on each tab's pane its groups as kit cards of kit checkboxes (surface, text-primary, the accent as the checkbox
     colour: readable in light and dark). The caller passes the permissions it offers (App\Admin\Support\BasePermissions::offered: a feature's
     only while it is installed) and the categories ($roleCategories), or they are the categories of $portalPermissionType. The checkbox logic
     (select all per group / category / page, the hidden #permissions_all list) is panel.partials.permission-checkbox-logic; $withScript false
     leaves it to the caller, $checkboxName makes the boxes post themselves (name="permissions[]") for a form that reads the array. --}}
@php
    use App\Models\RoleCategory;

    $categories = $roleCategories ?? RoleCategory::orderBy('sort')->select('slug', 'type')->where('type', $portalPermissionType->value)->get();
    $selected = $selectedPermissions ?? [];
    $allGroupedPermissions = \App\Support\PermissionGroups::byCategory($permissions);
    // a category with nothing to offer (a feature that is not installed) has no tab
    $categories = $categories->filter(fn ($category) => ! empty($allGroupedPermissions[$category->slug] ?? []))->values();
    $firstCategory = $categories->first()->slug ?? null;
    // a page may draw two trees (a portal's tenant roles): the panes are named per tree
    $tree = isset($portalPermissionType) ? $portalPermissionType->value : 'admin';
    $paneOf = fn (string $slug) => 'perm-' . $tree . '-' . \Illuminate\Support\Str::slug($slug) . '-' . substr(md5($slug), 0, 6);
@endphp

<input type="hidden" name="permissions_all" id="permissions_all">
<div class="pnl-perms">
    @if ($withSelectAll ?? false)
        <div class="pnl-perms__bar">
            <label class="pnl-choice" for="global-select-all"><input type="checkbox" id="global-select-all"><b>{{ __('Select All Permissions') }}</b></label>
            <span class="pnl-badge" aria-live="polite"><span id="selected-count">0</span> / <span id="total-count">0</span> {{ __('selected') }}</span>
        </div>
    @endif

    <x-panel.tabs :label="__('Permissions')" id="permission-tabs">
        @foreach ($categories as $category)
            <x-panel.tab :pane="$paneOf($category->slug)" :data-category="$category->slug" :active="$category->slug === $firstCategory">{{ \App\Support\PanelLabel::text($category->slug) }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>

    @foreach ($categories as $category)
        @php $categorySlug = $category->slug; @endphp
        <div id="{{ $paneOf($categorySlug) }}" role="tabpanel" class="permissions-section" data-category="{{ $categorySlug }}" @if ($categorySlug !== $firstCategory) hidden @endif>
            <label class="pnl-choice pnl-perms__all" for="category-{{ $categorySlug }}"><input type="checkbox" class="category-select-all" data-category="{{ $categorySlug }}" id="category-{{ $categorySlug }}"><b>{{ __('Select All') }} {{ \App\Support\PanelLabel::text($categorySlug) }}</b></label>
            <div class="pnl-perms__grid">
                @foreach ($allGroupedPermissions[$categorySlug] as $group => $perms)
                    <fieldset class="pnl-perms__group permission-group">
                        <legend><label class="pnl-choice" for="group-{{ $categorySlug }}-{{ $group }}"><input type="checkbox" class="group-select-all" data-group="{{ $group }}" data-category="{{ $categorySlug }}" id="group-{{ $categorySlug }}-{{ $group }}"><b>{{ \App\Support\PanelLabel::text(ucwords(str_replace(['-', '_'], ' ', $group))) }}</b></label></legend>
                        @foreach ($perms as $perm)
                            <label class="pnl-choice" for="perm-{{ $perm->id }}"><input type="checkbox" class="permission-checkbox" @if (! empty($checkboxName)) name="{{ $checkboxName }}" @endif value="{{ $perm->id }}" data-slug="{{ $perm->slug }}" data-group="{{ $group }}" data-category="{{ $categorySlug }}" id="perm-{{ $perm->id }}" @checked(in_array($perm->id, $selected))><span>{{ \App\Support\PanelLabel::text($perm->name) }}</span></label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
        </div>
    @endforeach
</div>

@if ($withScript ?? true)
<script>
@include('panel.partials.permission-checkbox-logic')
</script>
@endif
