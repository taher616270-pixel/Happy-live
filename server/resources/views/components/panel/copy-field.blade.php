{{-- A read-only value with a copy button (docs/PANEL-UI-KIT.md): a URL or a key the admin hands over somewhere else. label, hint, id as in <x-panel::field>;
     value is escaped. The button copies the input's text and shows a check for two seconds (public/js/panel-kit.js, [data-copy-from]). --}}
@props(['value', 'label' => null, 'hint' => null, 'id' => null])
<x-panel.field :label="$label" :for="$id" :hint="$hint" {{ $attributes }}>
    <div class="pnl-copyfield">
        <input type="text" class="pnl-input" @if ($id) id="{{ $id }}" @endif value="{{ $value }}" dir="ltr" readonly>
        <button type="button" class="pnl-btn pnl-btn--secondary pnl-btn--icon" data-copy-from aria-label="{{ __('Copy') }}"><i class="fa fa-copy" aria-hidden="true"></i></button>
    </div>
</x-panel.field>
