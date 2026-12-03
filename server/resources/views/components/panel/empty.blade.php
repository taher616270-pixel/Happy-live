{{-- The panel's empty state (docs/PANEL-UI-KIT.md, design: the panel kit, data-table/SPEC.md). Styles: public/css/panel-kit.css (.pnl-empty).
     icon in a circle, title, a line of text (the slot), and an optional "action" slot (one <x-panel::button>). The three states of a list:
     variant="none" (nothing at all: the entity's icon and the add button in the action slot), "filtered" (a search icon, "No results match these
     filters" and a Clear filters link to `clear`, the list's URL without its query) and "error" (a warning icon, "Could not load this list" and a
     Retry link to `retry`). --}}
@props(['title' => null, 'icon' => null, 'variant' => 'none', 'clear' => null, 'retry' => null])
@php
    $variant = in_array($variant, ['filtered', 'error'], true) ? $variant : 'none';
    $icon ??= ['none' => 'fa fa-inbox', 'filtered' => 'fa fa-search', 'error' => 'fa fa-exclamation-triangle'][$variant];
    $title ??= ['none' => null, 'filtered' => __('No results match these filters'), 'error' => __('Could not load this list')][$variant];
@endphp
<div {{ $attributes->class(['pnl-empty', 'pnl-empty--' . $variant => $variant !== 'none'])->merge($variant === 'error' ? ['role' => 'alert'] : []) }}>
    <div class="pnl-empty__icon" aria-hidden="true"><i class="{{ $icon }}"></i></div>
    @if ($title !== null && $title !== '')
        <div class="pnl-empty__title">{{ $title }}</div>
    @endif
    @if (trim((string) $slot) !== '')
        <div class="pnl-empty__text">{{ $slot }}</div>
    @endif
    @isset($action)
        {{ $action }}
    @elseif ($variant === 'filtered' && $clear)
        <a class="pnl-btn pnl-btn--secondary" href="{{ \App\Admin\Support\SafeUrl::of($clear) }}"><i class="fa fa-undo" aria-hidden="true"></i><span>{{ __('Clear filters') }}</span></a>
    @elseif ($variant === 'error' && $retry)
        <a class="pnl-btn pnl-btn--secondary" href="{{ \App\Admin\Support\SafeUrl::of($retry) }}"><i class="fa fa-refresh" aria-hidden="true"></i><span>{{ __('Retry') }}</span></a>
    @endisset
</div>
