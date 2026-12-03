{{-- Kit Library (Dashboard Elements): every piece of the panel UI kit, drawn live in the light and the dark theme, with its name, when to use it, the code to copy and
     where it is used (the scan is resources/kit-library/usage.json); then the tokens as a table. Built from the kit alone. The pieces are the files of
     resources/kit-library (App\Admin\Support\KitLibrary); a piece of the kit that has no file there. --}}
<div class="pnl-lib">
    <x-panel.page-head :description="__('Every piece of the dashboard kit, drawn live in the light and the dark theme, with when to use it, the code to copy and the screens that use it. A feature or an add-on is built from these; a piece that is missing is asked from the kit, never drawn by hand.')" />

    <x-panel.card :title="__('Contents')" icon="fa fa-list">
        <nav class="pnl-lib__nav" aria-label="{{ __('Contents') }}">
            @foreach ($groups as $group => $entries)
                <a class="pnl-btn pnl-btn--secondary pnl-btn--sm" href="#kit-group-{{ $loop->index }}">{{ __($group) }} <x-panel.badge>{{ count($entries) }}</x-panel.badge></a>
            @endforeach
            <a class="pnl-btn pnl-btn--secondary pnl-btn--sm" href="#kit-tokens">{{ __('Tokens') }}</a>
        </nav>
    </x-panel.card>

    @foreach ($groups as $group => $entries)
        <section class="pnl-lib__group" id="kit-group-{{ $loop->index }}">
            <h2 class="pnl-lib__heading">{{ __($group) }}</h2>

            @foreach ($entries as $entry)
                @php $used = $usage[$entry['key']] ?? ['count' => 0, 'screens' => []]; @endphp
                <x-panel.card class="pnl-lib__entry" id="kit-{{ $entry['key'] }}" :title="$entry['name']" :subtitle="__($entry['when'])">
                    <x-slot:actions>
                        @if ($used['count'] > 0)
                            <x-panel.badge tone="success" dot>{{ $used['count'] === 1 ? __('Used by 1 screen') : __('Used by :count screens', ['count' => $used['count']]) }}</x-panel.badge>
                        @else
                            <x-panel.badge tone="warning">{{ __('Not used') }}</x-panel.badge>
                        @endif
                    </x-slot:actions>

                    @if ($entry['note'])
                        <x-panel.alert tone="warning">{{ __($entry['note']) }}</x-panel.alert>
                    @endif

                    @foreach ($entry['examples'] as $example)
                        @php $drawn = \App\Admin\Support\KitLibrary::render($example['code']); @endphp
                        <div class="pnl-lib__example">
                            <h3 class="pnl-lib__title">{{ __($example['title']) }}</h3>
                            @if ($drawn['error'] !== null)
                                <x-panel.alert tone="danger">{{ $drawn['error'] }}</x-panel.alert>
                            @else
                                <div class="pnl-lib__stages">
                                    <div class="pnl-lib__stage light-mode"><span class="pnl-lib__mode">{{ __('Light') }}</span>{!! $drawn['light'] !!}</div>
                                    <div class="pnl-lib__stage dark-mode"><span class="pnl-lib__mode">{{ __('Dark') }}</span>{!! $drawn['dark'] !!}</div>
                                </div>
                            @endif
                            <x-panel.code :text="$example['code']" block lang="Blade" copy />
                        </div>
                    @endforeach

                    @if ($used['count'] > 0)
                        <details class="pnl-lib__usage">
                            <summary>{{ __('Screens that use it') }}</summary>
                            <ul>
                                @foreach ($used['screens'] as $screen)
                                    <li><x-panel.code :text="$screen" /></li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </x-panel.card>
            @endforeach
        </section>
    @endforeach

    <section class="pnl-lib__group" id="kit-tokens">
        <h2 class="pnl-lib__heading">{{ __('Tokens') }}</h2>
        @foreach ($tokens as $group => $rows)
            <x-panel.card flush :title="__($group)" :subtitle="__(':count tokens', ['count' => count($rows)])">
                <div class="pnl-tablewrap">
                    <table class="pnl-table">
                        <thead>
                            <tr><th>{{ __('Token') }}</th><th>{{ __('Light') }}</th><th>{{ __('Dark') }}</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $name => $value)
                                <tr>
                                    <td data-label="{{ __('Token') }}"><x-panel.code :text="'--' . $name" /></td>
                                    <td data-label="{{ __('Light') }}">@if ($group === 'Colours')<span class="pnl-lib__swatch" data-swatch="--{{ $name }}"></span>@endif<bdi dir="ltr">{{ $value['light'] ?? '—' }}</bdi></td>
                                    <td data-label="{{ __('Dark') }}"><span class="dark-mode">@if ($group === 'Colours')<span class="pnl-lib__swatch" data-swatch="--{{ $name }}"></span>@endif</span><bdi dir="ltr">{{ $value['dark'] ?? __('same as light') }}</bdi></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-panel.card>
        @endforeach
    </section>
</div>
