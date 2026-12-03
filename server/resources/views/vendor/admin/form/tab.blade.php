{{-- The tabs of a laravel-admin form (form engine): the kit tab strip and one pane per tab, each pane a kit field grid. A tab that holds a field with
     an error carries the danger dot and opens first, so a failed save lands where the mistake is. --}}
@php
    $tabs = collect($tabObj->getTabs())->map(function ($tab) {
        $html = collect($tab['fields'])->map(fn ($field) => (string) $field->render())->implode('');

        return $tab + ['html' => $html, 'error' => str_contains($html, 'pnl-field is-error') || str_contains($html, ' is-error"')];
    });
    $open = $tabs->firstWhere('error', true)['id'] ?? ($tabs->firstWhere('active', true)['id'] ?? $tabs->first()['id'] ?? null);
@endphp
<x-panel.tabs>
    @foreach ($tabs as $tab)
        <x-panel.tab :pane="'tab-' . $tab['id']" :active="$tab['id'] === $open" :id="'tab-' . $tab['id'] . '-btn'">{{ $tab['title'] }}@if ($tab['error'])<i class="fa fa-exclamation-circle pnl-tab__error" role="img" aria-label="{{ __('Has errors') }}"></i>@endif</x-panel.tab>
    @endforeach
</x-panel.tabs>
<div class="fields-group">
    @foreach ($tabs as $tab)
        <div class="pnl-fgrid" id="tab-{{ $tab['id'] }}" role="tabpanel" @if ($tab['id'] !== $open) hidden @endif>{!! $tab['html'] !!}</div>
    @endforeach
</div>
