{{-- Firebase's fields of the Notification Settings card (admin.push_provider draws them inside its one form): the project (read-only, from the
     stored service account), the service account JSON (a secret: a password box never filled, empty keeps the stored one; what is stored is
     summarised in its hint), the database URI and the default image. --}}
@php
    $stored = $credential
        ? __('credential stored') . ': ' . ($credential['project_id'] ?? '—') . ' · ' . ($credential['client_email'] ?? '—') . ($credential['source'] === 'file' ? ' · ' . __('Read from the server credentials file. Paste the JSON below to manage it from the panel.') : '')
        : __('No credential stored yet.');
@endphp
<x-panel.field :label="__('Project Name')" for="fcm-project" :hint="__('For display only. It is filled in automatically from the service account.')">
    <input type="text" id="fcm-project" class="pnl-input" readonly dir="ltr" value="{{ $credential['project_id'] ?? '' }}">
</x-panel.field>
<x-panel.field :label="__('Service Account JSON')" for="fcm-json" span
    :hint="$stored . ' — ' . __('Paste the full Firebase Admin SDK service account JSON, then Save. It is validated, stored encrypted and never shown again. Leave blank to keep the current value.')">
    <input type="password" id="fcm-json" name="firebase_service_account_json" class="pnl-input pnl-mono" dir="ltr" value="" autocomplete="new-password" spellcheck="false" placeholder="{{ $credential ? '••••••••' : '{"type": "service_account", …}' }}">
</x-panel.field>
<x-panel.field :label="__('Firebase Realtime Database URI')" for="fcm-db" span :hint="__('Optional. Leave it empty if you do not use the Realtime Database.')">
    <input type="url" id="fcm-db" name="firebase_database_uri" class="pnl-input" dir="ltr" value="{{ $values['firebase_database_uri'] }}">
</x-panel.field>
<x-panel.field :label="__('Default Notification Image (optional)')" for="fcm-image" span :hint="__('Optional. Left empty, the default image of a notification is the app logo.')">
    <input type="url" id="fcm-image" name="notification_default_image" class="pnl-input" dir="ltr" value="{{ $values['notification_default_image'] }}">
</x-panel.field>
