{{-- A strip of pill tabs (the kit's pill variant). $tabs: list of ['name' => label key, 'url' => link, 'active' => bool]. --}}
<x-panel.tabs variant="pill">
    @foreach ($tabs as $tab)
        <x-panel.tab :href="$tab['url']" :active="(bool) $tab['active']" data-pjax>{{ __($tab['name']) }}</x-panel.tab>
    @endforeach
</x-panel.tabs>
