{{-- Markup a screen puts inside its form (App\Admin\Fields\Html, form engine): a full-width cell of the kit grid, labelled when it has a label. --}}
@if ($label !== null && $label !== '')
    <x-panel.field :label="$label" span><div class="pnl-formhtml">{!! $html !!}</div></x-panel.field>
@else
    <div class="pnl-formhtml span-2">{!! $html !!}</div>
@endif
