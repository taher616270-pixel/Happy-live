{{-- Settings > App Updates (kit): a card per platform (minimum and current build number, the force-update switch, its own Save: each posts
     to its platform's route), with the store link of that platform (where the app sends a user who must update - VersionController - and where a deep link
     opens without the app - DeepLinkController), saved with the card's own Save. The version keys live in
     storage/app/settings.json (the settings() helper), read the way the API reads them. --}}
@php
    $avPlatforms = [
        'android' => [__('admin.android'), __('Google Play Store'), 'fa fa-android', route('admin.android-setting')],
        'ios' => [__('admin.ios'), __('App Store'), 'fa fa-apple', route('admin.ios-setting')],
        'huawei' => [__('admin.huawei'), __('AppGallery'), 'fa fa-mobile', route('admin.huawi-setting')],
    ];
@endphp
<div id="appVersionsSettings" class="settings-section">
    @foreach ($avPlatforms as $os => [$platformLabel, $store, $icon, $route])
        <form action="{{ $route }}" method="POST">
            @csrf
            <x-panel.form-section :title="$platformLabel" :description="$store" :icon="$icon">
                @foreach (['min_version' => __('admin.minimum_version'), 'current_version' => __('admin.current_version')] as $key => $versionLabel)
                    <x-panel.field :label="$versionLabel" :for="'av_' . $os . '_' . $key" :hint="$os === 'ios' ? __('Build number (CFBundleVersion)') : __('Build number (versionCode)')">
                        <input type="number" id="av_{{ $os }}_{{ $key }}" name="{{ $os }}_{{ $key }}" min="0" @if ($key === 'min_version') list="av_{{ $os }}_builds" @endif value="{{ settings()->get($os . '_' . $key) }}" class="pnl-input" dir="ltr" placeholder="0">
                    </x-panel.field>
                @endforeach
                {{-- builds an older server stored (code and name side by side), a suggestion only: the admin picks one or types a code; no phone writes this list any more --}}
                @php($avBuilds = json_decode((string) (settings()->get($os . '_version_names') ?? '[]'), true))
                <datalist id="av_{{ $os }}_builds">
                    @foreach (is_array($avBuilds) ? $avBuilds : [] as $avCode => $avName)
                        <option value="{{ $avCode }}">{{ $avCode }} - {{ $avName }}</option>
                    @endforeach
                </datalist>
                {{-- hidden 0 + switch 1: the controller stores the raw value; the app is forced only when it is 1 AND its build is below the minimum --}}
                <x-panel.field :label="__('Store URL')" :for="'av_' . $os . '_link'" :hint="__('Where the app sends a user who must update')">
                    <input type="url" id="av_{{ $os }}_link" name="{{ $os }}_link" value="{{ $settings[$os . '_link'] ?? '' }}" class="pnl-input" dir="ltr" placeholder="https://">
                </x-panel.field>
                <input type="hidden" name="{{ $os }}_update_required" value="0">
                <x-panel.switch-item :id="'av_' . $os . '_update_required'" :name="$os . '_update_required'" :label="__('Force Update')" :checked="settings()->get($os . '_update_required') == 1"
                    :description="__('Off: no user is ever forced to update, whatever their version. On: any user below the minimum version is forced to update.')" />
                <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-check" aria-hidden="true"></i><span>{{ __('Save') }}</span></button></x-slot:foot>
            </x-panel.form-section>
        </form>
    @endforeach
    {{-- developer switch: the release app prints its room-join timing log ([JOIN_TT]) while on; saved by the generic app-config writer --}}
    <form action="{{ route('admin.app-config.update') }}" method="POST">
        @csrf
        <x-panel.form-section :title="__('Room join timing log')" :icon="'fa fa-clock-o'">
            <input type="hidden" name="join_timeline" value="0">
            <x-panel.switch-item id="join_timeline" name="join_timeline" :label="__('Print the room join timing log in the app')" :checked="(string) ($settings['join_timeline'] ?? '0') === '1'"
                :description="__('When on, the release app prints a timing line for every step of entering a room, so the speed can be measured on a phone. Off by default.')" />
            <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-check" aria-hidden="true"></i><span>{{ __('Save') }}</span></button></x-slot:foot>
        </x-panel.form-section>
    </form>
    {{-- the identity of each user (levels, badges, frame, name) in the stream token and pushed when it changes; every receiver has its own switch too --}}
    <form action="{{ route('admin.app-config.update') }}" method="POST">
        @csrf
        <x-panel.form-section :title="__('Identity in the stream token')" :icon="'fa fa-id-card-o'">
            <input type="hidden" name="identity_attributes_send" value="0">
            <x-panel.switch-item id="identity_attributes_send" name="identity_attributes_send" :label="__('Send the identity of each user to the stream')" :checked="(string) ($settings['identity_attributes_send'] ?? '0') === '1'"
                :description="__('When on, the levels, badges and frame of a user are written into the stream token and pushed when they change, so everyone in the room sees them at once. Off by default.')" />
            <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-check" aria-hidden="true"></i><span>{{ __('Save') }}</span></button></x-slot:foot>
        </x-panel.form-section>
    </form>
</div>
