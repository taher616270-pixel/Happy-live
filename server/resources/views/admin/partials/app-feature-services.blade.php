{{-- The outside services one feature of the Features page needs (feature.json requires_services, App\Support\ExternalServices): a badge for each, and while
     one is not set up a notice with the link to its settings page. $services: list of {key, label, url, available}. Kit parts only. --}}
@foreach ($services as $service)
    <x-panel.badge :tone="$service['available'] ? 'info' : 'warning'" data-requires-service="{{ $service['key'] }}">{{ __('Requires :service', ['service' => $service['label']]) }}</x-panel.badge>
    @unless ($service['available'])
        <x-panel.alert tone="warning" data-service-missing="{{ $service['key'] }}">{{ __('This feature needs :service, which is not set up yet. Set it up so the feature works fully.', ['service' => $service['label']]) }}
            <x-panel.badge tone="accent" :href="$service['url']">{{ __('Set up :service', ['service' => $service['label']]) }}</x-panel.badge>
        </x-panel.alert>
    @endunless
@endforeach
