{{-- the pieces a feature adds to the panel header (PanelSlots places header.left / flag / bell / preview / script): nothing here names a feature --}}
@foreach (\App\Admin\Support\PanelSlots::all('header.' . $area) as $headerSlot)
    @if (! isset($headerSlot['visible']) || ($headerSlot['visible'])())
        @include($headerSlot['view'])
    @endif
@endforeach
