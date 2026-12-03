{{-- One stream (the kit), read only: what it is, who runs it, who is in it. It links nowhere outside the live feature. --}}
@php
    $person = fn ($user, $id = null) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.user-cell :user="$user" :uid="$id" :href="$href" />', ['user' => $user, 'id' => $id, 'href' => $user === null ? null : $userUrl($user->id)]));
    $cover = getImagePath($stream->cover) ?: asset('images/room.jpg');
@endphp
<x-panel.card :title="$stream->title !== '' ? $stream->title : __('Stream')" icon="fas fa-video">
    <x-slot:actions>
        <x-panel.button size="sm" icon="fa fa-arrow-left" :href="$base">{{ __('Streams') }}</x-panel.button>
        @if ($canEdit)
            <x-panel.button size="sm" variant="primary" icon="fa fa-edit" :href="$base . '/' . $stream->id . '/edit'">{{ __('Edit') }}</x-panel.button>
        @endif
    </x-slot:actions>
    <x-panel.avatar size="lg" :src="$cover" :name="$stream->title" />
    <x-panel.detail-list :columns="2" :items="[
        [__('ID'), $stream->id, 'id'],
        ['numid', $stream->numid],
        [__('Stream owner'), $person($stream->owner, $stream->owner_id), 'html'],
        [__('Stream status'), [$stream->is_live ? __('On air') : __('Off air'), $stream->is_live ? 'success' : 'neutral'], 'badge'],
        [__('pin'), (bool) $stream->pin, 'bool'],
        [__('Top stream (API sort)'), (int) $stream->is_top === 1, 'bool'],
        [__('Gifts'), (int) $stream->session, 'number'],
        [__('Diamonds'), (int) $stream->diamonds, 'number'],
        [__('Viewers'), $viewerCount, 'number'],
        [__('Viewers so far'), (int) $stream->live_viewers_total, 'number'],
        [__('Stream description'), $stream->intro, 'long'],
        [__('Created'), $stream->created_at, 'datetime'],
    ]" />
</x-panel.card>
<x-panel.card :title="__('Admins')" icon="fas fa-user-shield">
    @forelse ($admins as $admin)
        <div>{{ $person($admin->user, $admin->user_id) }}</div>
    @empty
        <x-panel.empty icon="fas fa-user-shield" :title="__('No admins')" />
    @endforelse
</x-panel.card>
<x-panel.card :title="__('Seats')" icon="fas fa-chair">
    @forelse ($seats as $seat)
        <div><bdi dir="ltr" class="pnl-num">{{ $seat->position }}</bdi> {{ $person($seat->user, $seat->user_id) }}</div>
    @empty
        <x-panel.empty icon="fas fa-chair" :title="__('No one on a seat')" />
    @endforelse
</x-panel.card>
<x-panel.card :title="__('Viewers')" icon="fas fa-users" :subtitle="number_format($viewerCount)">
    @forelse ($viewers as $viewer)
        <div>{{ $person($viewer->user, $viewer->user_id) }}</div>
    @empty
        <x-panel.empty icon="fas fa-users" :title="__('No one is watching')" />
    @endforelse
</x-panel.card>
@if ($gifts->count())
<x-panel.table :title="__('Gifts')">
    <table class="pnl-table">
        <thead>
            <tr>
                <th>{{ __('Gift') }}</th>
                <th>{{ __('Number') }}</th>
                <th>{{ __('Price') }}</th>
                <th>{{ __('From') }}</th>
                <th>{{ __('To') }}</th>
                <th>{{ __('Created') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($gifts as $gift)
                <tr>
                    <td data-label="{{ __('Gift') }}">{{ $gift->name }}</td>
                    <td data-label="{{ __('Number') }}"><bdi dir="ltr" class="pnl-num">{{ number_format($gift->number) }}</bdi></td>
                    <td data-label="{{ __('Price') }}"><bdi dir="ltr" class="pnl-num">{{ number_format((float) $gift->price) }}</bdi></td>
                    <td data-label="{{ __('From') }}">{{ $person($gift->sender, $gift->sender_id) }}</td>
                    <td data-label="{{ __('To') }}">{{ $person($gift->receiver, $gift->receiver_id) }}</td>
                    <td data-label="{{ __('Created') }}">{!! \App\Admin\Support\KitDate::html($gift->at) !!}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <x-slot:foot>
        {{ $gifts->links('vendor.pagination.default') }}
    </x-slot:foot>
</x-panel.table>
@else
<x-panel.card :title="__('Gifts')" icon="fas fa-gift">
    <x-panel.empty icon="fas fa-gift" :title="__('No gifts yet')" />
</x-panel.card>
@endif
