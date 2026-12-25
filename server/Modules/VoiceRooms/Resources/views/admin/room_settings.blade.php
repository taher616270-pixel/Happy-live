{{-- Voice rooms > Settings (kit): one tab per group of settings (?firsttab= keeps the open tab through a save), each group one form card closed by its Save button. --}}
@php
    $firstTab = request('firsttab', 'PaidRoom');
    $tabs = [
        'PaidRoom' => __('Paid Room'),
        'additional_settings' => __('Additional settings'),
        'admin_settings' => __('Admin settings'),
        'show_room' => __('show rooms'),
        'microphone_settings' => __('Microphone settings'),
        'room_background' => __('Room background'),
        'room_modes' => __('Room Modes'),
        'utd_stream' => __('Engine (UTD Stream)'),
    ];
    if (! empty($addonSwitches)) {
        $tabs['room_addons'] = __('Add-ons');
    }
    foreach ($sections as $sectionId => $section) {
        $tabs[$sectionId] = __($section['label']);
    }
    if (! array_key_exists($firstTab, $tabs)) {
        $firstTab = 'PaidRoom';
    }
    $store = route('admin.room-settings.store');
    $streamKey = fn (string $k) => \Modules\VoiceRooms\Services\StreamSettings::get($k);
    $micDefaults = \Modules\VoiceRooms\Admin\Controllers\RoomSettingsController::MIC_DEFAULTS;
@endphp
<div class="room-settings-page">
    <x-panel.tabs :label="__('setting')">
        @foreach ($tabs as $tabId => $tabLabel)
            <x-panel.tab :href="'?firsttab=' . $tabId" :active="$firstTab === $tabId">{{ $tabLabel }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>

    {{-- ═════════════ Paid room ═════════════ --}}
    <div id="PaidRoom" role="tabpanel" @if ($firstTab !== 'PaidRoom') hidden @endif>
        <form id="paidRoomForm" action="{{ $store }}" method="POST">
            @csrf
            <x-panel.form-section :title="__('Paid Room')" :columns="1">
                <x-panel.switch-item id="switch_toggle" :label="__('Enable Pay Room')" :checked="(bool) ($settings['paid_room'] ?? false)" />
                <input type="hidden" name="paid_room" id="switch_value" value="{{ $settings['paid_room'] ?? '0' }}">
                <div id="numberInputContainer" @unless ($settings['paid_room'] ?? false) hidden @endunless>
                    <x-panel.field :label="__('Enter Number')" for="paid_room_amount">
                        <input type="number" id="paid_room_amount" name="paid_room_amount" class="pnl-input" value="{{ $settings['paid_room_amount'] ?? '' }}">
                    </x-panel.field>
                </div>
                <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('Save') }}</button></x-slot:foot>
            </x-panel.form-section>
        </form>
    </div>

    {{-- ═════════════ Additional ═════════════ --}}
    <div id="additional_settings" role="tabpanel" @if ($firstTab !== 'additional_settings') hidden @endif>
        <form action="{{ $store }}" method="POST" id="roomSettingsForm">
            @csrf
            <x-panel.form-section :title="__('Additional settings')" :columns="1">
                <x-panel.field :label="__('Room Rule:')" for="room_rule" :required="true" :hint="__('The rules of the room, in the default language. The other languages are written in the Translations page.')">
                    <input class="pnl-input" id="room_rule" type="text" name="room_rule" value="{{ $settings['room_rule'] ?? '' }}" required>
                </x-panel.field>
                <x-panel.field :label="__('Private Comment Price:')" for="private_comment_price">
                    <input class="pnl-input" id="private_comment_price" type="text" name="private_comment_price" value="{{ $settings['private_comment_price'] ?? '' }}">
                </x-panel.field>
                <x-panel.field :label="__('special message coin')" for="special_message_coin">
                    <input class="pnl-input" id="special_message_coin" type="number" name="special_message_coin" dir="ltr" value="{{ $settings['special_message_coin'] ?? '' }}">
                </x-panel.field>
                <x-panel.field :label="__('New rooms: days')" for="new_room_days" :hint="__('A room created in the last days is a new room in the home tab «New rooms». Empty: 7.')">
                    <input class="pnl-input" id="new_room_days" type="number" min="1" max="30" name="new_room_days" dir="ltr" value="{{ $settings['new_room_days'] ?? '' }}">
                </x-panel.field>
                <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('save') }}</button></x-slot:foot>
            </x-panel.form-section>
        </form>
    </div>

    {{-- ═════════════ Admins ═════════════ --}}
    <div id="admin_settings" role="tabpanel" @if ($firstTab !== 'admin_settings') hidden @endif>
        <form action="{{ $store }}" method="POST">
            @csrf
            <x-panel.form-section :title="__('Admin settings')" :columns="1">
                <x-panel.field :label="__('admins number')" for="max_room_admin" :hint="__('This is the default number of admins allowed per room.')">
                    <input class="pnl-input" id="max_room_admin" type="number" min="1" name="max_room_admin" dir="ltr" value="{{ $settings['max_room_admin'] ?? 4 }}">
                </x-panel.field>
                <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('save') }}</button></x-slot:foot>
            </x-panel.form-section>
        </form>
    </div>

    {{-- ═════════════ Show rooms ═════════════ --}}
    <div id="show_room" role="tabpanel" @if ($firstTab !== 'show_room') hidden @endif>
        <form action="{{ $store }}" method="POST">
            @csrf
            <x-panel.form-section :title="__('show rooms')" :columns="1">
                <input type="hidden" name="show_room" value="0">
                <x-panel.switch-item id="show_room_switch" name="show_room" value="1" :label="__('room in home screen layer')" :checked="(bool) ($settings['show_room'] ?? false)" />
                <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('save') }}</button></x-slot:foot>
            </x-panel.form-section>
        </form>
    </div>

    {{-- ═════════════ Microphones ═════════════ --}}
    <div id="microphone_settings" role="tabpanel" @if ($firstTab !== 'microphone_settings') hidden @endif>
        <form action="{{ $store }}" method="POST" enctype="multipart/form-data">
            @csrf
            <x-panel.form-section :title="__('Microphone settings')" :columns="1">
                <div class="pnl-imgslots">
                    @foreach (['open_mic_image' => ['Open Mic Image', 'Upload an image for the open (active) microphone.'], 'close_mic_image' => ['Close Mic Image', 'Upload an image for the closed (muted) microphone.']] as $col => [$micLabel, $micHint])
                        @include('voice_rooms::admin.partials.mic-image', [
                            'label' => __($micLabel),
                            'srLabel' => $col === 'open_mic_image' ? __('Open Mic') : __('Close Mic'),
                            'inputName' => $col,
                            'previewKey' => $col,
                            'current' => $settings[$col] ?? null,
                            'defaultUrl' => asset($micDefaults[$col]),
                            'resetFormId' => 'reset-' . $col,
                            'hint' => __($micHint),
                        ])
                    @endforeach
                </div>
                <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('save') }}</button></x-slot:foot>
            </x-panel.form-section>
        </form>
        <form id="reset-open_mic_image" action="{{ route('admin.room-settings.reset-mic-image') }}" method="POST" hidden>@csrf<input type="hidden" name="field" value="open_mic_image"></form>
        <form id="reset-close_mic_image" action="{{ route('admin.room-settings.reset-mic-image') }}" method="POST" hidden>@csrf<input type="hidden" name="field" value="close_mic_image"></form>
    </div>

    {{-- ═════════════ Room background (the default one: no add-on needed) ═════════════ --}}
    <div id="room_background" role="tabpanel" @if ($firstTab !== 'room_background') hidden @endif>
        <form action="{{ $store }}" method="POST" enctype="multipart/form-data">
            @csrf
            <x-panel.form-section :title="__('Room background')" :description="__('The picture behind a room that has no background of its own. It is also what the room opens with when the store is not installed.')" :columns="1">
                <div class="pnl-imgslots">
                    @include('voice_rooms::admin.partials.mic-image', [
                        'label' => __('Default room background'),
                        'srLabel' => __('Default room background'),
                        'inputName' => 'default_room_background',
                        'previewKey' => 'default_room_background',
                        'current' => $settings['default_room_background'] ?? null,
                        'defaultUrl' => \Modules\VoiceRooms\Support\DefaultRoomBackground::shipped(),
                        'resetFormId' => 'reset-default_room_background',
                        'hint' => __('Upload a picture (JPG, PNG or WEBP, up to 8 MB).'),
                    ])
                </div>
                <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('save') }}</button></x-slot:foot>
            </x-panel.form-section>
        </form>
        <form id="reset-default_room_background" action="{{ route('admin.room-settings.reset-mic-image') }}" method="POST" hidden>@csrf<input type="hidden" name="field" value="default_room_background"></form>
    </div>

    {{-- ═════════════ Engine ═════════════ --}}
    <div id="utd_stream" role="tabpanel" @if ($firstTab !== 'utd_stream') hidden @endif>
        <form action="{{ route('admin.room-settings.stream') }}" method="POST">
            @csrf
            <x-panel.form-section :title="__('Engine (UTD Stream)')" :description="__('The real-time audio engine of the rooms: its address, this app\'s id and key, and the two secrets. A secret left blank keeps the stored one.')" :columns="1">
                <x-panel.field label="Base URL" for="stream_base_url" :hint="__('The address of the rooms engine (UTD Stream), filled in for you. Change it only if UTD Stream gives you another.')">
                    <input type="url" class="pnl-input" id="stream_base_url" name="base_url" dir="ltr" value="{{ $streamKey('base_url') ?: config('voice_rooms.stream.base_url') }}">
                </x-panel.field>
                <x-panel.field label="App ID" for="stream_app_id">
                    <input type="text" class="pnl-input" id="stream_app_id" name="app_id" dir="ltr" value="{{ $streamKey('app_id') }}" autocomplete="off">
                </x-panel.field>
                <x-panel.field label="App Key" for="stream_app_key">
                    <input type="password" class="pnl-input" id="stream_app_key" name="app_key" value="" autocomplete="new-password" placeholder="{{ $streamKey('app_key') ? __('Saved - leave blank to keep') : '' }}">
                </x-panel.field>
                <x-panel.field label="Server Secret" for="stream_server_secret">
                    <input type="password" class="pnl-input" id="stream_server_secret" name="server_secret" value="" autocomplete="new-password" placeholder="{{ $streamKey('server_secret') ? __('Saved - leave blank to keep') : '' }}">
                </x-panel.field>
                <x-panel.field label="Callback Secret" for="stream_callback_secret">
                    <input type="password" class="pnl-input" id="stream_callback_secret" name="callback_secret" value="" autocomplete="new-password" placeholder="{{ $streamKey('callback_secret') ? __('Saved - leave blank to keep') : '' }}">
                </x-panel.field>
                <x-panel.copy-field label="Webhook URL" id="stream_webhook" :value="url('api/utd-stream-webhook')" :hint="__('Copy this URL and put it in the UTD Stream panel in the Webhook field')" />
                <input type="hidden" name="identity_attributes_send" value="0">
                <x-panel.switch-item id="stream_identity_send" name="identity_attributes_send" value="1" :label="__('Send identity data in the token')" :checked="(string) \App\Services\SettingsService::getSettingValue(\Modules\VoiceRooms\Services\RoomIdentitySink::SWITCH_KEY) === '1'" />
                <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('save') }}</button></x-slot:foot>
            </x-panel.form-section>
        </form>
    </div>

    {{-- ═════════════ Add-ons (a switch for each installed add-on that is part of the rooms) ═════════════ --}}
    @if (! empty($addonSwitches))
        <div id="room_addons" role="tabpanel" @if ($firstTab !== 'room_addons') hidden @endif>
            <form action="{{ route('admin.room-settings.addons') }}" method="POST">
                @csrf
                <x-panel.form-section :title="__('Add-ons')" :description="__('Turning an add-on off hides it from the app. Its data is kept, and turning it on again brings it back.')" :columns="1">
                    @foreach ($addonSwitches as $addon)
                        <input type="hidden" name="addon_{{ $addon['slug'] }}" value="0">
                        <x-panel.switch-item :id="'addon_switch_' . $addon['slug']" :name="'addon_' . $addon['slug']" value="1" :label="__($addon['label'])" :checked="$addon['on']" />
                    @endforeach
                    <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('save') }}</button></x-slot:foot>
                </x-panel.form-section>
            </form>
        </div>
    @endif

    {{-- ═════════════ Room modes ═════════════ --}}
    <div id="room_modes" role="tabpanel" @if ($firstTab !== 'room_modes') hidden @endif>
        <form action="{{ route('admin.room-settings.modes') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <x-panel.form-section :title="__('Room Modes')" :description="__('A mode that is switched off is refused by the API: it cannot be picked when a room is created, nor switched to inside a room.')" :columns="1">
                @foreach ($roomModes as $id => $mode)
                    @php($isLastEnabled = (string) $lastEnabledMode === (string) $id)
                    <x-panel.fold :title="__($mode['name'] ?: $mode['title'])">
                        {{-- A disabled checkbox is not submitted, so the companion hidden field carries the CURRENT state - otherwise the locked-on switch
                             would post "off" and the server would refuse the whole save. --}}
                        <input type="hidden" name="mode_{{ $id }}" value="{{ $isLastEnabled ? '1' : '0' }}">
                        <x-panel.switch-item :id="'mode_switch_' . $id" :name="'mode_' . $id" value="1" :label="$mode['title']" :checked="(bool) $mode['enabled']" :disabled="$isLastEnabled"
                            :description="$isLastEnabled ? __('This is the last open layout - at least one seat layout must stay open.') : null" />

                        <x-panel.field :label="__('Mode name')" :for="'mode_name_' . $id">
                            <input class="pnl-input" type="text" id="mode_name_{{ $id }}" name="mode_name_{{ $id }}" maxlength="60" value="{{ $mode['name'] }}" placeholder="{{ $mode['title'] }}">
                        </x-panel.field>

                        <div class="pnl-imgslots">
                            <x-panel.image-slot :label="__('Mode image')" :name="'mode_image_' . $id" :is-default="empty($mode['image'])" :hint="__('Leave empty to keep the current card exactly as it is drawn today.')">
                                @if (! empty($mode['image']))
                                    <img src="{{ $mode['image'] }}" alt="{{ $mode['title'] }}" class="pnl-img pnl-img--zoom pnl-img--mode" data-modal="modeImageModal" data-full-src="{{ $mode['image'] }}">
                                @endif
                            </x-panel.image-slot>
                        </div>

                        {{-- The mode's own mic pictures: default of the mode = the global picture (Microphone settings tab), default of that = the app's bundled one --}}
                        <div class="pnl-imgslots">
                            @foreach (['open' => 'Open mic image', 'close' => 'Closed mic image'] as $which => $micLabel)
                                @php($globalKey = $which . '_mic_image')
                                @include('voice_rooms::admin.partials.mic-image', [
                                    'label' => __($micLabel),
                                    'inputName' => 'mode_mic_' . $which . '_' . $id,
                                    'previewKey' => 'mode_mic_' . $which . '_' . $id,
                                    'current' => ($mode['mic_' . $which] ?? null) ?: ($settings[$globalKey] ?? null),
                                    'defaultUrl' => asset($micDefaults[$globalKey]),
                                    'isDefault' => empty($mode['mic_' . $which]),
                                    'resetFormId' => ! empty($mode['mic_' . $which]) ? 'reset-mode-mic-' . $id . '-' . $which : null,
                                ])
                            @endforeach
                        </div>
                    </x-panel.fold>
                @endforeach
                <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('save') }}</button></x-slot:foot>
            </x-panel.form-section>
        </form>
        @foreach ($roomModes as $id => $mode)
            @foreach (['open', 'close'] as $which)
                @if (! empty($mode['mic_' . $which]))
                    <form id="reset-mode-mic-{{ $id }}-{{ $which }}" action="{{ route('admin.room-settings.reset-mode-mic-image') }}" method="POST" hidden>@csrf<input type="hidden" name="mode" value="{{ $id }}"><input type="hidden" name="which" value="{{ $which }}"></form>
                @endif
            @endforeach
        @endforeach
    </div>

    <x-panel.modal id="modeImageModal" variant="image" :title="__('Mode image')">
        <img id="fullImage" class="pnl-img pnl-img--full" alt="">
    </x-panel.modal>

    {{-- ═════════════ Sections of add-ons (room_settings.section): each keeps its own form ═════════════ --}}
    @foreach ($sections as $sectionId => $section)
        <div id="{{ $sectionId }}" role="tabpanel" @if ($firstTab !== $sectionId) hidden @endif>
            @include($section['view'], array_merge($section['view_data'], ['settings' => $settings]))
        </div>
    @endforeach

    <script>
        (function () {
            var box = document.getElementById('switch_toggle');
            if (!box) { return; }
            box.addEventListener('change', function () {
                document.getElementById('numberInputContainer').hidden = !box.checked;
                document.getElementById('switch_value').value = box.checked ? '1' : '0';
            });
        })();
        // a mode picture opens in the image dialog: the dialog is opened by the kit (data-modal), this only gives it the picture
        document.addEventListener('click', function (e) {
            var img = e.target.closest('[data-full-src]');
            if (img) { document.getElementById('fullImage').src = img.getAttribute('data-full-src'); }
        });
    </script>
</div>
