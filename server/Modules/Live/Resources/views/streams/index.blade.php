{{-- The live-rooms list of the admin, region and country panels (the kit): the streams of the feature's own table, 30 to a page. The filters and the tabs read
     Modules\Live\Support\PanelStreams, the queries the dashboard cards count with. --}}
@php
    $tabLabels = ['all' => __('All'), 'popular' => __('Popular'), 'last_create' => __('New'), 'hide_room' => __('Hidden streams'), 'country' => __('Country')];
    $cover = fn ($stream) => getImagePath($stream->cover) ?: asset('images/room.jpg');
    $stream = fn ($row) => new \Illuminate\Support\HtmlString(\Modules\Live\Admin\Support\StreamCell::card(
        trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string) \Illuminate\Support\Str::limit((string) $row->title, 50))),
        $cover($row), $row->id, $base . '/' . $row->id
    ));
    $owner = fn ($user) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.user-cell :user="$user" :href="$href" />', ['user' => $user, 'href' => $user === null ? null : $userUrl($user->id)]));
@endphp
<x-panel.tabs wrap>
    @foreach ($tabs as $key)
        <x-panel.tab :href="request()->fullUrlWithQuery(['tab' => $key, 'page' => null])" :active="$tab === $key">{{ $tabLabels[$key] }}</x-panel.tab>
    @endforeach
</x-panel.tabs>
<x-panel.card :title="__('Streams')" icon="fas fa-video">
    @if ($canCreate)
        <x-slot:actions>
            <x-panel.button variant="primary" size="sm" icon="fa fa-plus" :href="$base . '/create'">{{ __('New') }}</x-panel.button>
        </x-slot:actions>
    @endif
    <form action="" method="GET">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-panel.toolbar>
            <x-panel.field :label="__('User')" for="user">
                <input type="text" class="pnl-input" id="user" name="user" maxlength="100" value="{{ $filters['user'] ?? '' }}" placeholder="{{ __('Search by name or numId') }}">
            </x-panel.field>
            <x-panel.field :label="__('Country')" for="country">
                <div class="pnl-selectwrap">
                    <select class="pnl-select" name="country" id="country">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($countries as $id => $name)
                            <option value="{{ $id }}" @selected((string) ($filters['country'] ?? '') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
            </x-panel.field>
            <x-panel.field :label="__('Stream status')" for="is_live">
                <div class="pnl-selectwrap">
                    <select class="pnl-select" name="is_live" id="is_live">
                        <option value="">{{ __('All') }}</option>
                        <option value="1" @selected(($filters['is_live'] ?? '') === '1')>{{ __('On air') }}</option>
                        <option value="0" @selected(($filters['is_live'] ?? '') === '0')>{{ __('Off air') }}</option>
                    </select>
                </div>
            </x-panel.field>
            <x-panel.field :label="__('Viewers')" for="online">
                <div class="pnl-selectwrap">
                    <select class="pnl-select" name="online" id="online">
                        <option value="">{{ __('All') }}</option>
                        <option value="1" @selected(($filters['online'] ?? '') === '1')>{{ __('With viewers now') }}</option>
                    </select>
                </div>
            </x-panel.field>
            <x-slot:end>
                <x-panel.button type="submit" variant="primary" icon="fa fa-search">{{ __('Search') }}</x-panel.button>
                <x-panel.button :href="url()->current() . '?tab=' . $tab" icon="fa fa-undo">{{ __('Reset') }}</x-panel.button>
            </x-slot:end>
        </x-panel.toolbar>
    </form>
</x-panel.card>
@if ($streams->count())
<x-panel.table>
    <table class="pnl-table">
        <thead>
            <tr>
                <th>{{ __('Pin Status') }}</th>
                <th>{{ __('ID') }}</th>
                <th>{{ __('Stream') }}</th>
                <th>{{ __('Stream owner') }}</th>
                <th>{{ __('Stream status') }}</th>
                <th>{{ __('Gifts') }}</th>
                <th>{{ __('Number of users') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($streams as $row)
                <tr>
                    <td data-label="{{ __('Pin Status') }}">{!! \App\Admin\Grid\KitCell::yesNo((bool) $row->pin) !!}</td>
                    <td data-label="{{ __('ID') }}"><bdi dir="ltr" class="pnl-num">{{ $row->id }}</bdi></td>
                    <td data-label="{{ __('Stream') }}">{{ $stream($row) }}</td>
                    <td data-label="{{ __('Stream owner') }}">{{ $owner($row->owner) }}</td>
                    <td data-label="{{ __('Stream status') }}"><x-panel.badge :tone="$row->is_live ? 'success' : 'neutral'">{{ $row->is_live ? __('On air') : __('Off air') }}</x-panel.badge></td>
                    <td data-label="{{ __('Gifts') }}"><bdi dir="ltr" class="pnl-num">{{ number_format((int) $row->session) }}</bdi></td>
                    <td data-label="{{ __('Number of users') }}"><bdi dir="ltr" class="pnl-num">{{ number_format((int) $row->viewers_count) }}</bdi></td>
                    <td data-label="">
                        <x-panel.button size="sm" icon="fa fa-eye" :href="$base . '/' . $row->id">{{ __('View') }}</x-panel.button>
                        @if ($canEdit)
                            <x-panel.button size="sm" icon="fa fa-edit" :href="$base . '/' . $row->id . '/edit'">{{ __('Edit') }}</x-panel.button>
                        @endif
                        @if ($canDelete)
                            <form method="POST" action="{{ $base . '/' . $row->id }}" data-confirm="{{ __('This action cannot be undone!') }}" data-confirm-tone="danger">
                                @csrf
                                @method('DELETE')
                                <x-panel.button type="submit" size="sm" variant="danger" icon="fa fa-trash">{{ __('Delete') }}</x-panel.button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <x-slot:foot>
        {{ $streams->links('vendor.pagination.default') }}
    </x-slot:foot>
</x-panel.table>
@else
<x-panel.card>
    <x-panel.empty icon="fas fa-video" variant="filtered" :clear="url()->current()" />
</x-panel.card>
@endif
