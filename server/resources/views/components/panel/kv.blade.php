{{-- A list of label / figure pairs (docs/PANEL-UI-KIT.md): the standing of a thing in a few rows. items = [[label, value, hint?, tone?], ...] or the rows in the slot
     (<li><span>label</span><b>value</b></li>); a row's id puts an id on its figure so a script can fill it (data arrives after the page). tone: danger. --}}
@props(['items' => []])
<ul {{ $attributes->class(['pnl-kv']) }}>
    @foreach ($items as $item)
        @php [$label, $value, $hint, $tone, $id] = array_pad((array) $item, 5, null); @endphp
        <li><span>{{ $label }}@if ($hint !== null && $hint !== '')<small>{{ $hint }}</small>@endif</span><b dir="ltr" @if ($id) id="{{ $id }}" @endif @class(['is-danger' => $tone === 'danger'])>{{ $value }}</b></li>
    @endforeach
    {{ $slot }}
</ul>
