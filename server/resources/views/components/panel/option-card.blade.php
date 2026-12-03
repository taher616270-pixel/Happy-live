{{-- One choice drawn as a card (docs/PANEL-UI-KIT.md, design: the panel kit, form-engine/SPEC.md: radio/checkbox "--cards", a choice with an
     explanation): the input, a title and a line under it; the checked card takes the accent frame. type radio | checkbox. Put several in
     <x-panel.choices cards> (or any .pnl-choices--cards) so they sit on one grid. --}}
@props(['name', 'value', 'title', 'description' => null, 'type' => 'radio', 'checked' => false, 'disabled' => false, 'icon' => null])
<label {{ $attributes->class(['pnl-choice', 'pnl-option', 'is-disabled' => $disabled]) }}>
    <input type="{{ $type === 'checkbox' ? 'checkbox' : 'radio' }}" name="{{ $name }}" value="{{ $value }}" @checked($checked) @disabled($disabled)>
    @if ($icon)<i class="{{ $icon }} pnl-option__icon" aria-hidden="true"></i>@endif
    <span><b>{{ $title }}</b>@if ($description !== null && $description !== '')<small>{{ $description }}</small>@endif</span>
</label>
