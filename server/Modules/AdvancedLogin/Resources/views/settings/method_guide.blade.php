{{-- The setup guide of a sign-in method (kit): the steps, the values to paste into the provider's console, and the one "Test connection" button.
     $guide = HasSetupGuide::setupGuide(), $type = the method's `type`. A method's tab includes this above its own keys form; 'deferTest' => true leaves the Test connection card out (the tab draws method_test itself, under its keys form). --}}
<x-panel.card :title="__('Set up :name', ['name' => $guide['title']])" :subtitle="__('Do these steps once; the sign-in button appears in the app after they are done.')" icon="fa fa-list-ol">
    <x-slot:actions>
        <x-panel.button href="{{ $guide['url'] }}" target="_blank" rel="noopener" icon="fa fa-external-link" size="sm">{{ $guide['url_label'] }}</x-panel.button>
    </x-slot:actions>
    <x-panel.steps stacked :current="0" :label="__('Set up :name', ['name' => $guide['title']])" :steps="array_map(fn ($s) => [__($s[0]), __($s[1])], $guide['steps'])" />
</x-panel.card>
@if ($guide['copy'] !== [])
    <x-panel.form-section :title="__('Values to paste into the provider')" icon="fa fa-copy" :columns="1">
        @foreach ($guide['copy'] as $i => $row)
            <x-panel.copy-field :label="__($row['label'])" :value="$row['value']" :hint="isset($row['hint']) ? __($row['hint']) : null" id="lm-{{ $type }}-copy-{{ $i }}" />
        @endforeach
    </x-panel.form-section>
@endif
@unless ($deferTest ?? false)
    @include('advanced_login::settings.method_test', ['guide' => $guide, 'type' => $type])
@endunless
