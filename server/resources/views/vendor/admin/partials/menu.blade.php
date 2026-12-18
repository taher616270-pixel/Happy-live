@php
use App\Services\Admin\MenuVisibility;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/* =========================================================
 | Helper: can user see THIS item itself?
 | Grant paths (any suffices): super admin / explicit
 | admin_role_menu binding / holding the item's permission
 | slug. See App\Services\Admin\MenuVisibility.
 |=========================================================*/
$canSeeSelf = function ($item) {
    return MenuVisibility::canSee(Admin::user(), $item);
};

/* =========================================================
 | Helper: recursively filter children
 |=========================================================*/
$filterChildren = function ($children) use (&$filterChildren, $canSeeSelf) {
    $visible = [];

    foreach ($children as $child) {
        $childChildren = Arr::get($child, 'children', []);

        // recurse first
        $visibleGrandChildren = $filterChildren($childChildren);

        // show child ONLY if:
        // - user can see this child
        // - OR it has any visible descendant
        if ($canSeeSelf($child) || count($visibleGrandChildren) > 0) {
            $child['children'] = $visibleGrandChildren;
            $visible[] = $child;
        }
    }

    return $visible;
};

/* =========================================================
 | URI / portal visibility: a row of a panel's own prefix is for the accounts that panel owns
 |=========================================================*/
$uri = Arr::get($item, 'uri', '');
$shouldHidePortalRow = false;
foreach (\App\Http\Middleware\AuthenticateWeb::menuPrefixes() as $portal => $prefix) {
    if (Str::startsWith($uri, $prefix) && !\App\Http\Middleware\AuthenticateWeb::panelOwnsType($portal, Admin::user()->type)) {
        $shouldHidePortalRow = true;
    }
}

/* =========================================================
 | Prevent duplicate rendering
 |=========================================================*/
$renderedMenu = $renderedMenu ?? [];
$itemId = Arr::get($item, 'id');

/* =========================================================
 | Normalize title
 |=========================================================*/
$title = Arr::get($item, 'title', '');
if (is_array($title)) {
    $title = $title[app()->getLocale()] ?? reset($title);
}
$title = (string) $title;

/* =========================================================
 | Filter children (RECURSIVE & STRICT)
 |=========================================================*/
$children = Arr::get($item, 'children', []);
$visibleChildren = $filterChildren($children);

/* a row planted after the menu existed (admin_menu.is_new) carries a red dot, and so does the section that holds one anywhere below it; it is per administrator: it goes for him when he opens the page or moves/saves it (MarkMenuPageSeen, admin_menu_seen) */
$seenNew = \App\Support\MenuNewDot::seenIds((int) Admin::user()->id);
$isNew = fn ($row) => ! empty($row['is_new']) && ! in_array((int) ($row['id'] ?? 0), $seenNew, true);
$holdsNew = function ($rows) use (&$holdsNew, $isNew) {
    foreach ($rows as $row) {
        if ($isNew($row) || $holdsNew(Arr::get($row, 'children', []))) {
            return true;
        }
    }

    return false;
};

/* =========================================================
 | FINAL visibility decision
 |=========================================================*/
$isVisible =
    !$shouldHidePortalRow
    && empty($item['hidden'])
    && !in_array($itemId, $renderedMenu)
    && (
        $canSeeSelf($item)
        || count($visibleChildren) > 0
    );

// a feature can hide the row of its screen while its own switch is off (PanelSlots 'menu.row_gate')
if (($gate = \App\Admin\Support\PanelSlots::get('menu.row_gate', (string) $uri)) && ! $gate['visible']()) {
    $isVisible = false;
}
@endphp
{{-- ===================== RENDER ===================== --}}
{{-- Whitespace is kept to a minimum on purpose: this partial renders once per sidebar item (~190), so every byte here is multiplied. --}}
@if($isVisible)
@php
    $renderedMenu[] = $itemId;
    $href = url()->isValidUrl($uri) ? $uri : admin_url($uri);
    $isRtl = \App\Models\Language::isRtl(app()->getLocale());
    $iconHtml = Str::startsWith($item['icon'] ?? '', 'fa-') ? '<i class="fa '.e($item['icon']).'"></i>' : e($item['icon'] ?? '•');
    $rowBadge = ($badgeSlot = \App\Admin\Support\PanelSlots::get('menu.row_badge', (string) $uri)) ? rescue(fn () => max(0, (int) ($badgeSlot['count'])()), 0) : 0;
    $newDot = $isNew($item) || $holdsNew($visibleChildren);
@endphp
@if(count($visibleChildren) === 0)
<li class="crs-item" data-crs-id="{{ $itemId }}"><a href="{{ $href }}" class="crs-link crs-leaf"><span class="crs-icon">{!! $iconHtml !!}</span> <span class="crs-title">{{ $title }}</span>@if($newDot)<span class="crs-dot" aria-hidden="true"></span>@endif{{ '' }}@if($rowBadge > 0) <span class="crs-badge">{{ $rowBadge > 99 ? '99+' : $rowBadge }}</span>@endif</a></li>
@else
<li class="crs-tree crs-item" data-crs-id="{{ $itemId }}"><a href="#" class="crs-link crs-toggle"><span class="crs-icon">{!! $iconHtml !!}</span> <span class="crs-title">{{ $title }}</span>@if($newDot)<span class="crs-dot" aria-hidden="true"></span>@endif <i class="fa {{ $isRtl ? 'fa-angle-left' : 'fa-angle-right' }}"></i></a>
<ul class="crs-submenu">
@foreach($visibleChildren as $child)
@include('vendor.admin.partials.menu', ['item' => $child, 'renderedMenu' => $renderedMenu])
@endforeach
</ul></li>
@endif
@endif
