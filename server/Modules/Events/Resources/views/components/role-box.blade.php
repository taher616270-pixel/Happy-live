@props(['type' => null])
{{-- The role box of an event screen: the language tabs of its general role of $type, or the slot instead of them. --}}
@if ($slot->isEmpty())
    @include('events::partials.language-tabs', ['type' => $type])
@else
    <x-panel.card :title="__('admin.roles')">{{ $slot }}</x-panel.card>
@endif
