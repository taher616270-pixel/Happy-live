{{-- A grid of icons to pick one from (docs/PANEL-UI-KIT.md): radio buttons drawn as icon tiles, so the choice is seen, not typed. icons = Font Awesome class names
     ("fa-users"); value = the chosen one; none = text of the "no icon" tile (when given, an empty value is allowed and the tile sets `noneValue`). The chosen tile is the
     checked radio, so it is submitted, read by script and reached with the arrow keys like any radio group. --}}
@props(['name', 'icons' => [], 'value' => null, 'none' => null, 'noneValue' => ''])
<div {{ $attributes->class(['pnl-iconpick'])->merge(['role' => 'radiogroup']) }} data-iconpick>
    @if ($none !== null)
        <label class="pnl-iconpick__tile is-none" title="{{ $none }}"><input type="radio" name="{{ $name }}" value="{{ $noneValue }}" @checked((string) $value === (string) $noneValue)><span aria-hidden="true">&bull;</span><span class="pnl-sr">{{ $none }}</span></label>
    @endif
    @foreach ($icons as $icon)
        <label class="pnl-iconpick__tile" title="{{ $icon }}"><input type="radio" name="{{ $name }}" value="{{ $icon }}" @checked((string) $value === (string) $icon)><i class="fa {{ $icon }}" aria-hidden="true"></i><span class="pnl-sr">{{ $icon }}</span></label>
    @endforeach
</div>
