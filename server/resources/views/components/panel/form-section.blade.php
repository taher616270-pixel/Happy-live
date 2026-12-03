{{-- One section of a panel form (docs/PANEL-UI-KIT.md): a card with icon, title and description; the fields in the slot sit on a
     grid of columns (1|2) that becomes one column under 720px; the "foot" slot (the form's buttons) is the card's foot. One look everywhere, a settings
     page too (no side column of title and description - the card at the column's width, its save bar attached under it). --}}
@props(['title', 'description' => null, 'icon' => null, 'columns' => 2])
<x-panel.card :title="$title" :subtitle="$description" :icon="$icon" {{ $attributes }}>
    <div class="{{ (int) $columns === 1 ? 'pnl-form pnl-form--fields' : 'pnl-fgrid' }}">{{ $slot }}</div>
    @isset($foot)
        <x-slot:foot>{{ $foot }}</x-slot:foot>
    @endisset
</x-panel.card>
