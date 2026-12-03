{{-- The active filters of a list as removable chips (docs/PANEL-UI-KIT.md, design: the panel kit, data-table/SPEC.md "chips row"): one chip per
     filter ("Status: Active ✕", the ✕ is a link to the list without that filter) and "Clear all" (clear = the list without any filter). chips =
     [[label, value, removeUrl], ...]. Draws nothing when no filter is on. Every text is escaped. --}}
@props(['chips' => [], 'clear' => null])
@php $chips = array_values(array_filter($chips, fn ($c) => ($c[1] ?? '') !== '' && ($c[1] ?? null) !== null)); @endphp
@if ($chips)
<div {{ $attributes->class(['pnl-chips-row']) }} role="group" aria-label="{{ __('Active filters') }}">
    @foreach ($chips as [$label, $value, $remove])
        <span class="pnl-chip"><span>{{ $label }}</span>: <b>{{ $value }}</b>@if ($remove)<a href="{{ \App\Admin\Support\SafeUrl::of($remove) }}" aria-label="{{ __('Remove filter :name', ['name' => $label]) }}"><i class="fa fa-times" aria-hidden="true"></i></a>@endif</span>
    @endforeach
    @if ($clear)
        <a class="pnl-btn pnl-btn--ghost pnl-btn--sm" href="{{ \App\Admin\Support\SafeUrl::of($clear) }}">{{ __('Clear all') }}</a>
    @endif
</div>
@endif
