@php
    $canSwitch = Admin::user()->can('actions-switch-rooms') || Admin::user()->can('*');
    $tab = request('tab', 'admins');
    $roomCover = getImagePath(@$room->room_cover) ?? asset('images/room.jpg');
    $showErrors = isset($errors) && $errors instanceof \Illuminate\Support\ViewErrorBag && $errors->any();
    $nobody = asset('images/businessman-icon.jpg');
    // a person as the kit draws one (pnl-ucell): the picture comes from the user payload (Avatar), the name and ids are escaped
    $person = function ($user, ?string $missing = null) use ($nobody) {
        $img = $user ? (getImagePath(\App\Support\Avatar::of($user)) ?: $nobody) : $nobody;
        $name = $user ? $user->name : ($missing ?? __('Unknown User'));
        $ids = $user ? 'ID: ' . $user->id . ' · UID: ' . $user->uid : __('User Missing/Deleted');
        $inner = '<img class="pnl-ucell__av" src="' . e($img) . '" alt=""><span><bdi class="pnl-ucell__name">' . e($name) . '</bdi><span class="pnl-ucell__ids"><span>' . e($ids) . '</span></span></span>';

        return new \Illuminate\Support\HtmlString($user ? '<a class="pnl-ucell" target="_blank" href="' . e(admin_url('users/' . $user->id)) . '">' . $inner . '</a>' : '<div class="pnl-ucell">' . $inner . '</div>');
    };
    $badge = fn (string $tone, string $html) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.badge :tone="$tone">{!! $html !!}</x-panel.badge>', ['tone' => $tone, 'html' => $html]));
    $button = fn (string $tone, string $class, array $data, string $icon, string $label) => new \Illuminate\Support\HtmlString(
        '<button type="button" class="pnl-btn pnl-btn--' . e($tone) . ' pnl-btn--sm ' . e($class) . '"'
        . collect($data)->map(fn ($v, $k) => ' data-' . e($k) . '="' . e($v) . '"')->implode('')
        . '><i class="' . e($icon) . '" aria-hidden="true"></i> ' . e($label) . '</button>'
    );

    $adminRows = collect($admins)->values()->map(fn ($admin, $i) => [
        'n' => $i + 1,
        'operator' => $person($admin),
        'actions' => $canSwitch ? $button('danger', 'remove-admin', ['room-id' => $room->id, 'admin-id' => $admin->id], 'fas fa-trash-can', __('Remove')) : '',
    ])->all();

    $giftRows = $gifts->appends(request()->all())->through(fn ($gift) => [
        'id' => $gift->id,
        'sender' => $person($gift->sender),
        'receiver' => $person($gift->receiver),
        'gift' => new \Illuminate\Support\HtmlString('<span class="pnl-ucell"><img class="pnl-ucell__av" src="' . e(getImagePath(@$gift->gift->img ?? '')) . '" alt=""><span>' . e(@$gift->gift?->giftName ?? '') . '</span></span>'),
        'qty' => $gift->giftNum,
        'price' => number_format($gift->giftPrice),
        'at' => \Carbon\Carbon::parse($gift->created_at)->format('Y-m-d H:i'),
    ]);

    $visitorFirst = ($visitors->currentPage() - 1) * $visitors->perPage();
    $visitorRows = $visitors->appends(request()->all())->through(function ($visitor) use (&$visitorFirst, $canSwitch, $person, $badge, $button, $room) {
        $visitorFirst++;

        return [
            'n' => $visitorFirst,
            'visitor' => $person($visitor->user),
            'mic' => $visitor->mic_position
                ? $badge('info', '<i class="fas fa-microphone"></i> #' . e($visitor->mic_position))
                : $badge('neutral', e(__('Not on mic'))),
            'status' => $visitor->kick_info
                ? $badge('danger', e(__('Kicked') . ' (' . $visitor->kick_info['remaining'] . ' ' . __('min remaining') . ')'))
                : $badge('success', e(__('Active'))),
            'at' => \Carbon\Carbon::parse($visitor->created_at)->format('Y-m-d H:i:s'),
            'actions' => $canSwitch
                ? ($visitor->kick_info
                    ? $button('secondary', 'unban-visitor', ['room-id' => $room->id, 'user-id' => $visitor->user_id], 'fas fa-unlock', __('Unban'))
                    : $button('danger', 'kick-visitor', ['room-id' => $room->id, 'user-id' => $visitor->user_id], 'fas fa-ban', __('Kick')))
                : '',
        ];
    });
@endphp

@php($modeLabel = \Modules\VoiceRooms\Services\RoomModeService::profileLabel($room->mode))
{{-- ═════════════ HEADER ═════════════ --}}
<x-panel.profile-header variant="square" :title="@$room->room_name ?? ''" :avatar="$roomCover"
    :meta="[
        ['fas fa-hashtag', __('Room ID') . ': ' . @$room->id, true],
        ['fas fa-fingerprint', 'UID: ' . @$room->uid, true],
        ['fas fa-user-shield', __('Owner UID') . ': ' . @$room->user->uid, true],
        ['fas fa-layer-group', __('Type') . ': ' . (@$room->roomCategory->name ?: '—')],
        ['fas fa-th-large', __('Mode') . ': ' . $modeLabel],
    ]"
    :badges="array_values(array_filter([
        $room->room_status ? [__('Active'), 'success'] : [__('Inactive'), 'danger'],
        $room->is_popular == 1 ? [__('Popular'), 'warning'] : null,
        $room->is_top == 1 ? [__('Top'), 'info'] : null,
        $room->is_recommended == 1 ? [__('Recommended'), 'accent'] : null,
        $room->secret_chat == 1 ? [__('Secret Chat'), 'neutral'] : null,
        $room->is_live ? [__('Live'), 'danger'] : null,
    ]))"
    :stats="[
        [__('Visitors'), number_format(@$room->room_visitors_count)],
        [__('Online Now'), @$room->count_room_socket],
        [__('Max Admins'), @$room->max_admin],
        [__('Level'), data_get($room, 'roomLevel.level')],
    ]">
    <x-slot:meta-items>
        <span><i class="fas fa-crown" aria-hidden="true"></i> {{ __('Room Owner') }}: <a href="{{ admin_url('users/' . @$room->owner->id) }}">{{ @$room->owner->name }} (<bdi dir="ltr">{{ @$room->owner->uid }}</bdi>)</a></span>
    </x-slot:meta-items>
    <x-slot:actions>
        <a href="{{ url('admin/rooms') }}" class="pnl-btn pnl-btn--secondary"><i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __('Go Back') }}</a>
        @if(Admin::user()->can('edit-rooms') || Admin::user()->can('*'))
            <button type="button" class="pnl-btn pnl-btn--primary" data-modal="editRoomModal"><i class="fas fa-pen-to-square" aria-hidden="true"></i> {{ __('Edit Room') }}</button>
        @endif
    </x-slot:actions>
</x-panel.profile-header>

@if ($showErrors)
    <x-panel.alert tone="danger">{{ implode(' · ', $errors->all()) }}</x-panel.alert>
@endif

{{-- ═════════════ TABS (links; the panel of the open tab is the one shown) ═════════════ --}}
<x-panel.tabs :label="__('Room')">
    <x-panel.tab href="?tab=admins" icon="fas fa-user-shield" :active="$tab === 'admins'">{{ __('Room Admins') }}</x-panel.tab>
    <x-panel.tab href="?tab=gifts" icon="fas fa-gift" :active="$tab === 'gifts'">{{ __('Room Gifts') }}</x-panel.tab>
    <x-panel.tab href="?tab=visitors" icon="fas fa-user-group" :active="$tab === 'visitors'">{{ __('Room Visitors') }}</x-panel.tab>
    @foreach ($featureTabs ?? [] as $featureTab)
        <x-panel.tab :href="'?tab=' . $featureTab['key']" :icon="$featureTab['icon'] !== '' ? $featureTab['icon'] : null" :active="$tab === $featureTab['key']">{{ $featureTab['label'] }}</x-panel.tab>
    @endforeach
</x-panel.tabs>

{{-- ═════════════ EDIT ROOM ═════════════ --}}
<x-panel.modal id="editRoomModal" :title="__('Edit Room')" size="md">
    <form id="editRoomForm" method="POST">
        @csrf
        @method('PUT')
        <x-panel.field :label="__('Room Name')" for="room_name">
            <input type="text" class="pnl-input" id="room_name" name="room_name" value="{{ $room->room_name }}">
        </x-panel.field>
        <x-panel.field :label="__('Room Type')" for="room_type">
            <div class="pnl-selectwrap">
                <select class="pnl-select" id="room_type" name="room_type">
                    <option value="">{{ __('Select Type') }}</option>
                    @foreach($roomTypes as $type)
                        <option value="{{ $type->id }}" @selected($room->room_type == $type->id)>{{ $type->name }}</option>
                    @endforeach
                </select>
            </div>
        </x-panel.field>
        <x-panel.field :label="__('Max Admins')" for="max_admin">
            <input type="number" class="pnl-input" id="max_admin" name="max_admin" value="{{ $room->max_admin }}">
        </x-panel.field>
        <x-panel.switch-item id="is_popular" name="is_popular" :label="__('Popular')" :checked="$room->is_popular == 1" />
        <x-panel.switch-item id="is_top" name="is_top" :label="__('Top')" :checked="$room->is_top == 1" />
        <x-panel.switch-item id="is_recommended" name="is_recommended" :label="__('Recommended')" :checked="$room->is_recommended == 1" />
        <x-panel.switch-item id="secret_chat" name="secret_chat" :label="__('Secret Chat')" :checked="$room->secret_chat == 1" />
    </form>
    <x-slot:foot>
        <button type="button" class="pnl-btn pnl-btn--secondary" data-modal-close>{{ __('Close') }}</button>
        <button type="submit" form="editRoomForm" class="pnl-btn pnl-btn--primary">{{ __('Save Changes') }}</button>
    </x-slot:foot>
</x-panel.modal>

{{-- ═════════════ TAB: ADMINS ═════════════ --}}
<div id="admins-tab" @if ($tab !== 'admins') hidden @endif>
    <x-panel.data-table :title="__('Room Administrators')" :columns="['n' => ['label' => '#', 'num' => true], 'operator' => __('Room operator'), 'actions' => __('Actions')]"
        :rows="$adminRows"
        empty-icon="fas fa-users-slash" :empty-title="__('No data available')" />
</div>

{{-- ═════════════ TAB: GIFTS ═════════════ --}}
<div id="gifts-tab" @if ($tab !== 'gifts') hidden @endif>
    <x-panel.card :title="__('Room Gift Reports')" icon="fas fa-gift">
        <form action="" class="gift-log-form" method="GET">
            <input type="hidden" name="tab" value="gifts">
            <x-panel.toolbar>
                <x-panel.field :label="__('Sender')" for="sender-select"><x-panel.remote-select id="sender-select" name="sender_id" url="{{ route('search.users') }}" query="search" :params="['type' => 'public']" :min="1" :with-uid="true" :placeholder="__('Search for user...')" /></x-panel.field>
                <x-panel.field :label="__('Receiver')" for="receiver-select"><x-panel.remote-select id="receiver-select" name="receiver_id" url="{{ route('search.users') }}" query="search" :params="['type' => 'public']" :min="1" :with-uid="true" :placeholder="__('Search for user...')" /></x-panel.field>
                <x-panel.field :label="__('From Date')" for="date-from"><input type="date" class="pnl-input" name="start_at" id="date-from" value="{{ request('start_at') }}"></x-panel.field>
                <x-panel.field :label="__('To Date')" for="date-to"><input type="date" class="pnl-input" name="end_at" id="date-to" value="{{ request('end_at') }}"></x-panel.field>
                <x-slot:end>
                    <button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('Search') }}</button>
                    <a href="?tab=gifts" class="pnl-btn pnl-btn--secondary"><i class="fa fa-undo" aria-hidden="true"></i> {{ __('Reset') }}</a>
                </x-slot:end>
            </x-panel.toolbar>
        </form>
        <x-panel.stat-card :label="__('Total Diamonds')" :value="number_format($totalDiamonds)" :image="asset('images/diamond.jpg')" />
    </x-panel.card>

    <x-panel.data-table :columns="['id' => ['label' => '#', 'num' => true], 'sender' => __('Sender'), 'receiver' => __('Receiver'), 'gift' => __('Gift'), 'qty' => ['label' => __('Quantity'), 'num' => true], 'price' => ['label' => __('Price'), 'num' => true], 'at' => __('Created at')]"
        :rows="$giftRows"
        empty-icon="fas fa-gift" :empty-title="__('No data available')" />
</div>

{{-- ═════════════ TAB: VISITORS ═════════════ --}}
<div id="visitors-tab" @if ($tab !== 'visitors') hidden @endif>
    <x-panel.data-table :title="__('Room Visitors')" :columns="['n' => ['label' => '#', 'num' => true], 'visitor' => __('Visitor'), 'mic' => __('Mic Position'), 'status' => __('Status'), 'at' => __('Join Time'), 'actions' => __('Actions')]"
        :rows="$visitorRows"
        empty-icon="fas fa-users-slash" :empty-title="__('No data available')">
        <x-slot:actions>
            @if($canSwitch)
                <button type="button" class="pnl-btn pnl-btn--primary pnl-btn--sm" id="visitor-add-btn"><i class="fas fa-plus" aria-hidden="true"></i> {{ __('Add Visitor') }}</button>
            @endif
        </x-slot:actions>
    </x-panel.data-table>
</div>

{{-- panel_room_profile_tabs: a feature tab's body is the feature's own HTML, rendered only when that tab is active --}}
@foreach ($featureTabs ?? [] as $featureTab)
    <div id="{{ $featureTab['key'] }}-tab" @if ($tab !== $featureTab['key']) hidden @endif>
        @if ($tab === $featureTab['key']){!! $featureTabBody !!}@endif
    </div>
@endforeach

{{-- ═════════════ SCRIPTS ═════════════ --}}
<link href="{{ admin_asset('vendor/laravel-admin/AdminLTE/plugins/select2/select2.min.css') }}" rel="stylesheet"/>

<script>
(function () {
    // Stored values (names, messages) are data, not markup.
    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    var token = '{{ csrf_token() }}';

    // POST form fields, answer the JSON body; a refused request answers success=false with the server's message.
    function send(url, fields) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
            body: new URLSearchParams(fields)
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (body) {
                if (!response.ok) { body.success = false; }
                return body;
            });
        }).catch(function () {
            return { success: false, message: '{{ __("An error occurred") }}' };
        });
    }

    function failure(title, message) {
        return Swal.fire({ icon: 'error', title: title, text: message });
    }

    var form = document.getElementById('editRoomForm');
    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            send('{{ route("admin.rooms.basic_update", $room->id) }}', new FormData(form)).then(function (response) {
                if (response.success) {
                    Swal.fire({ icon: 'success', title: '{{ __("Success") }}', text: response.message, showConfirmButton: false, timer: 1500 }).then(function () { $.admin.reload(); });
                } else {
                    failure('{{ __("Error") }}', response.message || '{{ __("Something went wrong") }}');
                }
            });
        });
    }

    function addVisitor() {
        Swal.fire({
            title: '{{ __("Add Visitor") }}', html: '<select id="visitor-select" class="pnl-select pnl-w-full" data-remote-select="{{ route("search.users") }}" data-q="search" data-min="1" data-with-uid="1" data-params="{&quot;type&quot;:&quot;public&quot;}" data-placeholder="{{ __("Search for user...") }}"></select>',
            showCancelButton: true, confirmButtonText: '{{ __("Add") }}', cancelButtonText: '{{ __("Cancel") }}',
            didOpen: function () {
                window.PanelRemoteSelect.init(document.getElementById('visitor-select'));
            },
            preConfirm: function () {
                var selectedId = document.getElementById('visitor-select').value;
                if (!selectedId) { Swal.showValidationMessage('{{ __("Please select a user") }}'); return false; }
                return send('{{ admin_url("rooms/{$room->id}/add-visitor") }}', { user_id: selectedId });
            }
        }).then(function (result) {
            if (result.value) {
                if (result.value.success) { $.admin.reload(); }
                else { failure('{{ __("Error") }}', result.value.message); }
            }
        });
    }

    function kickVisitor(userId) {
        Swal.fire({
            title: '{{ __("Kick Visitor") }}',
            html: '<div class="pnl-field"><label for="kick-duration">{{ __("Duration (minutes)") }}</label><input type="number" id="kick-duration" class="pnl-input" value="5" min="1"></div>',
            icon: 'warning', showCancelButton: true, confirmButtonText: '{{ __("Yes, kick them") }}', cancelButtonText: '{{ __("Cancel") }}',
            preConfirm: function () {
                var duration = document.getElementById('kick-duration').value;
                if (!duration || duration < 1) { Swal.showValidationMessage('{{ __("Please enter a valid duration") }}'); return false; }
                return send('{{ admin_url("rooms/{$room->id}/kick-visitor") }}', { user_id: userId, minutes: duration });
            }
        }).then(function (result) {
            if (result.value) {
                if (result.value.success) { $.admin.reload(); }
                else { failure('{{ __("Error") }}', result.value.message); }
            }
        });
    }

    function unbanVisitor(roomId, userId) {
        Swal.fire({
            title: '{{ __("Unban Visitor") }}', text: '{{ __("Are you sure you want to remove the ban for this visitor?") }}',
            icon: 'warning', showCancelButton: true, confirmButtonText: '{{ __("Yes, unban them") }}', cancelButtonText: '{{ __("Cancel") }}',
            preConfirm: function () {
                return send('{{ admin_url("rooms") }}/' + encodeURIComponent(roomId) + '/unban-visitor', { user_id: userId });
            }
        }).then(function (result) {
            if (result.value) {
                if (result.value.success) {
                    Swal.fire({ icon: 'success', title: '{{ __("Success") }}', text: result.value.message, timer: 1500, showConfirmButton: false }).then(function () { $.admin.reload(); });
                } else {
                    failure('{{ __("Error") }}', result.value.message);
                }
            }
        });
    }

    function removeAdmin(roomId, adminId) {
        send('{{ admin_url('rooms') }}/' + encodeURIComponent(roomId) + '/remove-admin', { admin_id: adminId }).then(function (response) {
            if (response.success) {
                Swal.fire({ title: '{{ __("Success!") }}', text: response.message, icon: 'success' }).then(function () { $.admin.reload(); });
            } else {
                failure('{{ __("Error!") }}', response.message || '{{ __("Something went wrong!") }}');
            }
        });
    }

    // one delegated listener, replaced when the page is shown again by pjax
    if (window.roomProfileClick) { document.removeEventListener('click', window.roomProfileClick); }
    window.roomProfileClick = function (e) {
        var hit = function (selector) { return e.target.closest(selector); };
        var el;
        if (hit('#visitor-add-btn')) { addVisitor(); }
        else if ((el = hit('.kick-visitor'))) { kickVisitor(el.dataset.userId); }
        else if ((el = hit('.unban-visitor'))) { unbanVisitor(el.dataset.roomId, el.dataset.userId); }
        else if ((el = hit('.remove-admin'))) { removeAdmin(el.dataset.roomId, el.dataset.adminId); }
    };
    document.addEventListener('click', window.roomProfileClick);
})();
</script>
