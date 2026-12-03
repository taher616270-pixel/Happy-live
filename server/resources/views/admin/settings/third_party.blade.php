{{-- Settings > Third Party (kit): one kit tab per external service - the same tab strip General Settings draws - opened with ?svc=<id> (the ids
     the old sub-tabs kept in the URL, so saved links still open the same service) and drawn on the server: only the open service is on the page,
     as one form card closed by its save bar. The base services: the notification settings, the Firebase app identity (crash reporting), the email settings and Pusher - nothing
     else (the base names only its own services); the installed features add theirs through PanelSlots 'settings.third_party'
     (label, icon, view, kit?): a card drawn on the kit alone says kit => true, any other is wrapped in .settings-page for the old look it
     still wears. A base form saves back to its own tab (redirect_to). Pusher (the realtime keys) is a base service too. --}}
@php
    $services = ['tpPushProvider' => [__('Notification Settings'), 'fa fa-bell'],
        'tpFirebaseApp' => [__('Firebase App (Crashlytics)'), 'fa fa-bug'], 'tpEmail' => [__('Email Settings'), 'fa fa-envelope'],
        'tpPusher' => [__('Pusher'), 'fa fa-bolt']];
    $featureCards = \App\Admin\Support\PanelSlots::all('settings.third_party');
    $groups = \App\Admin\Support\PanelSlots::all('settings.third_party_group');   // group id => label, icon, icon_family?, order?: cards that name a group are ONE tab, a section each
    $members = [];   // group id => [card key, ...] in the order the cards were registered
    foreach ($featureCards as $cardKey => $card) {
        $group = is_string($card['group'] ?? null) && $card['group'] !== '' ? $card['group'] : null;
        if ($group === null) {
            $services['tp-' . $cardKey] = [__($card['label']), ($card['icon_family'] ?? 'fas') . ' ' . ($card['icon'] ?? 'fa-plug')];   // a card may bring its own icon family (brand icons are fab)

            continue;
        }
        if (! isset($members[$group])) {
            $g = $groups[$group] ?? [];
            $services['tp-group-' . $group] = [__($g['label'] ?? $group), ($g['icon_family'] ?? 'fas') . ' ' . ($g['icon'] ?? 'fa-plug')];
        }
        $members[$group][] = $cardKey;
    }
    $svc = (string) request('svc', 'tpPushProvider');
    // a saved link to one card of a group (?svc=tp-<card>) opens the group's tab with that card selected
    $legacyCard = null;
    foreach ($members as $group => $keys) {
        if (in_array(substr($svc, 3), $keys, true) && str_starts_with($svc, 'tp-')) {
            $legacyCard = substr($svc, 3);
            $svc = 'tp-group-' . $group;
        }
    }
    $svc = isset($services[$svc]) ? $svc : 'tpPushProvider';
    // a group tab shows ONE card at a time: ?card=<key> (the first card when it names none or a card that is not of the group); a form of the card comes back to it
    $card = null;
    if (str_starts_with($svc, 'tp-group-')) {
        $groupCards = $members[substr($svc, 9)] ?? [];
        $asked = (string) request('card', $legacyCard ?? '');
        $card = in_array($asked, $groupCards, true) ? $asked : ($groupCards[0] ?? null);
    }
    $back = admin_url('third-party-settings') . '?svc=' . $svc . ($card !== null ? '&card=' . $card : '');
    $setting = fn (string $key) => \App\Helpers\Common::getSettingValue($key) ?: '';
@endphp
<x-panel.tabs :label="__('Third Party Settings')">
    @foreach ($services as $key => [$serviceLabel, $icon])
        <x-panel.tab :href="admin_url('third-party-settings') . '?svc=' . $key" :icon="$icon" :active="$svc === $key">{{ $serviceLabel }}</x-panel.tab>
    @endforeach
</x-panel.tabs>

@if ($svc === 'tpPushProvider')
    @include('admin.push_provider')
@elseif ($svc === 'tpFirebaseApp')
    {{-- crash reporting stays base: the per-platform client identity (identifiers, not secrets) in the settings table, served
         by /firebase-config so a white-label clone configures its own Firebase from the panel; one card, a divider per platform. The Realtime
         Database URL is one field of the Notification Settings card (one place for one key). --}}
    @php
        $fields = [
            'android' => [__('admin.android'), 'fa fa-android', [
                'api_key' => [__('Android — API Key'), 'AIza...', __('Android app API key (Firebase console — Project settings — Your apps). Leave blank to fall back to the Web API key.')],
                'app_id' => [__('Android — App ID'), '1:000000000000:android:xxxxxxxxxxxx', __('Android Firebase application id.')],
                'sender_id' => [__('Android — Messaging Sender ID'), '000000000000', __('Sender id / project number for the Android app.')],
                'project_id' => [__('Android — Project ID'), 'your-firebase-project-id', __('Firebase project id for the Android app.')],
                'bucket' => [__('Android — Storage Bucket'), 'your-project.appspot.com', __('Firebase storage bucket for the Android app.')],
            ]],
            'ios' => [__('admin.ios'), 'fa fa-apple', [
                'api_key' => [__('iOS — API Key'), 'AIza...', __('iOS app API key (Firebase console — Project settings — Your apps). Leave blank to fall back to the Web API key.')],
                'app_id' => [__('iOS — App ID'), '1:000000000000:ios:xxxxxxxxxxxx', __('iOS Firebase application id.')],
                'sender_id' => [__('iOS — Messaging Sender ID'), '000000000000', __('Sender id / project number for the iOS app.')],
                'project_id' => [__('iOS — Project ID'), 'your-firebase-project-id', __('Firebase project id for the iOS app.')],
                'bucket' => [__('iOS — Storage Bucket'), 'your-project.appspot.com', __('Firebase storage bucket for the iOS app.')],
            ]],
            'web' => [__('Web'), 'fa fa-globe', [
                'api_key' => [__('Web — API Key'), 'AIza...', __('Web app API key. Leave blank to fall back to the Web API key above.')],
                'app_id' => [__('Web — App ID'), '1:000000000000:web:xxxxxxxxxxxx', __('Web Firebase application id (required for the web build to initialize Firebase).')],
                'sender_id' => [__('Web — Messaging Sender ID'), '000000000000', __('Leave blank to reuse the Android sender id (same Firebase project).')],
                'project_id' => [__('Web — Project ID'), 'your-firebase-project-id', __('Leave blank to reuse the Android project id (same Firebase project).')],
                'bucket' => [__('Web — Storage Bucket'), 'your-project.appspot.com', __('Leave blank to reuse the Android storage bucket.')],
                'measurement_id' => [__('Web — Measurement ID'), 'G-XXXXXXXXXX', __('Optional Google Analytics measurement id for the web app.')],
                'vapid_key' => [__('Web — Push key (VAPID)'), 'BN...', __('Needed for the panel bell to reach a closed browser: Firebase console, Project settings, Cloud Messaging, Web Push certificates, Generate key pair, then copy the Key pair here. The API key, App ID, Sender ID and Project ID above must be filled too. Without them the bell still updates whenever a page opens.')],
            ]],
        ];
    @endphp
    <form action="{{ route('admin.update-third-party-settings') }}" method="POST">
        @csrf
        <input type="hidden" name="redirect_to" value="{{ $back }}">
        <x-panel.form-section :title="__('Firebase App Config (Crashlytics / Auth / Firestore)')" icon="fa fa-bug" :description="__('Per-platform app identity (Android / iOS / Web) — copied from google-services.json and the Firebase console; powers Crashlytics, Auth and Firestore in the app.')">
            @foreach ($fields as $platform => [$platformLabel, $icon, $platformFields])
                <div class="pnl-formdivider span-2"><i class="{{ $icon }}" aria-hidden="true"></i><span>{{ $platformLabel }}</span></div>
                @foreach ($platformFields as $key => [$fieldLabel, $example, $hint])
                    <x-panel.field :label="$fieldLabel" :for="'firebase_app_' . $platform . '_' . $key" :hint="$hint">
                        <input type="text" id="firebase_app_{{ $platform }}_{{ $key }}" name="firebase_app_{{ $platform }}_{{ $key }}" value="{{ $setting('firebase_app_' . $platform . '_' . $key) }}" class="pnl-input" dir="ltr" placeholder="{{ $example }}">
                    </x-panel.field>
                @endforeach
            @endforeach
        </x-panel.form-section>
        <x-panel.save-bar attached :more="false" />
    </form>
@elseif ($svc === 'tpPusher')
    @include('admin.settings.pusher')
@elseif ($svc === 'tpEmail')
    @include('admin.mail.settings')
@elseif (str_starts_with($svc, 'tp-group-'))
    {{-- one tab, a pill for each card of the group and ONE card at a time (?card=<key>); each card is its own form and saves by itself --}}
    <x-panel.tabs variant="pill" wrap :label="$services[$svc][0]">
        @foreach ($groupCards as $cardKey)
            <x-panel.tab :href="admin_url('third-party-settings') . '?svc=' . $svc . '&card=' . $cardKey" :icon="($featureCards[$cardKey]['icon_family'] ?? 'fas') . ' ' . ($featureCards[$cardKey]['icon'] ?? 'fa-plug')" :active="$card === $cardKey">{{ __($featureCards[$cardKey]['label']) }}</x-panel.tab>
        @endforeach
    </x-panel.tabs>
    @if ($card !== null)
        @if ($featureCards[$card]['kit'] ?? false)
            @include($featureCards[$card]['view'])
        @else
            <div id="{{ 'tp-' . $card }}" class="settings-page">
                @include($featureCards[$card]['view'])
            </div>
        @endif
    @endif
@elseif ($featureCards[substr($svc, 3)]['kit'] ?? false)
    @include($featureCards[substr($svc, 3)]['view'])
@else
    <div id="{{ $svc }}" class="settings-page">
        @include($featureCards[substr($svc, 3)]['view'])
    </div>
@endif
