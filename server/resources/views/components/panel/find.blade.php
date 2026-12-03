{{-- The panel's ONE search-and-filter bar (docs/PANEL-UI-KIT.md): a search field and a "Filters" button in one place, the filters' fields in a panel that
     opens under the bar, the filters that are on as removable chips, one Apply and one Reset. The same on every table (the laravel-admin grid draws it
     from vendor/admin/grid/table.blade.php, a blade list draws it with the fields in the slot).
     action: where the form goes (the list without its filters) · search: the name of the search field (null = no search) · value / placeholder ·
     chips: [[label, value, removeUrl], ...] · clear: the list without any filter/search · keep: [name => value] other parameters the list keeps.
     The search field belongs to the bar's form by form="id", so Enter in it sends the search AND the filters together. --}}
@props(['action', 'id' => null, 'search' => null, 'value' => '', 'placeholder' => null, 'chips' => [], 'clear' => null, 'keep' => []])
@php
    $id = $id ?: 'find-' . substr(md5((string) $action . (string) $search), 0, 8);
    $hasFilters = trim((string) $slot) !== '';
    $chips = array_values(array_filter($chips, fn ($c) => ($c[1] ?? '') !== ''));
    $label = $placeholder !== null && $placeholder !== '' ? $placeholder : __('Search');
    $action = \App\Admin\Support\SafeUrl::of($action) ?? '';
@endphp
<div {{ $attributes->class(['pnl-find', 'has-filters' => $hasFilters, 'is-filtered' => count($chips) > 0]) }} data-find>
    <div @class(['pnl-find__bar', 'pnl-find__bar--search' => (bool) $search]) role="search">
        @if ($search)
            <label class="pnl-find__search">
                <i class="fa fa-search" aria-hidden="true"></i>
                <input type="search" class="pnl-find__input" name="{{ $search }}" value="{{ $value }}" form="{{ $id }}" placeholder="{{ $label }}" aria-label="{{ $label }}" maxlength="100" enterkeyhint="search" autocomplete="off">
            </label>
        @endif
        @if ($hasFilters)
            <button type="button" class="pnl-btn pnl-btn--secondary pnl-find__toggle" data-find-toggle aria-expanded="false" aria-controls="{{ $id }}">
                <i class="fa fa-sliders" aria-hidden="true"></i><span>{{ __('Filters') }}</span>@if (count($chips))<b class="pnl-find__count">{{ count($chips) }}</b>@endif
            </button>
        @endif
    </div>

    <form id="{{ $id }}" class="pnl-find__panel" method="get" action="{{ $action }}" pjax-container @unless ($hasFilters) hidden @endunless>
        @foreach ($keep as $key => $keptValue)
            <input type="hidden" name="{{ $key }}" value="{{ $keptValue }}">
        @endforeach
        @if ($hasFilters)
            <div class="pnl-find__fields">{!! $slot !!}</div>
            <div class="pnl-find__actions">
                <a class="pnl-btn pnl-btn--ghost" href="{{ \App\Admin\Support\SafeUrl::of($clear ?? $action) }}"><i class="fa fa-undo" aria-hidden="true"></i><span>{{ __('Reset') }}</span></a>
                <button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-check" aria-hidden="true"></i><span>{{ __('Apply') }}</span></button>
            </div>
        @endif
    </form>

    <x-panel.chip-group :chips="$chips" :clear="$clear ?? $action" class="pnl-find__chips" />
</div>
