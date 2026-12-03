{{-- Settings > Brand (kit, a settings page: one card closed by its save bar): the application's name - ONE field with no language in its
     label, saved as the text of the panel's default language (App\Support\I18n\DefaultLanguageText: app_title_<code>; the other languages
     come from the translation system) - then the logo and the favicon as kit file fields showing the current picture. --}}
@php $titleKey = \App\Support\I18n\DefaultLanguageText::key('app_title'); @endphp
<div id="brandSettings" class="settings-section">
    <form action="{{ route('admin.app.settings.update') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="current_tab" value="">
        <x-panel.form-section :title="__('Brand settings')" icon="fa fa-star" :description="__('Manage your application identity, titles and logos')">
            <x-panel.field :label="__('Application name')" for="app_title" span required :hint="__('The name the app and the panel show. Other languages come from the translations.')">
                <input type="text" id="app_title" name="app_title" value="{{ $settings[$titleKey] ?? '' }}" class="pnl-input" dir="auto" required>
            </x-panel.field>
            @foreach ([['app_logo', __('Application logo:')], ['app_fav_icon', __('Application Fav Icon:')]] as [$key, $imageLabel])
                <x-panel.file-field :name="$key" :id="$key" :label="$imageLabel" image :files="empty($settings[$key]) ? [] : [getImagePath($settings[$key])]" />
            @endforeach
        </x-panel.form-section>
        <x-panel.form-section :title="__('Contact information')" icon="fa fa-phone" :description="__('How a person reaches customer service. Shown to a user whose account is banned and on the app website. Every field is optional.')">
            <x-panel.field :label="__('Email')" for="support_email" :hint="__('For example support@your-domain.com')">
                <input type="email" id="support_email" name="support_email" value="{{ old('support_email', $settings['support_email'] ?? '') }}" class="pnl-input" dir="ltr" maxlength="120" autocomplete="off">
            </x-panel.field>
            <x-panel.field :label="__('Phone')" for="support_phone" :hint="__('Digits only, with + and the country code if you like.')">
                <input type="tel" id="support_phone" name="support_phone" value="{{ old('support_phone', $settings['support_phone'] ?? '') }}" class="pnl-input" dir="ltr" maxlength="25" autocomplete="off">
            </x-panel.field>
            <x-panel.field :label="__('WhatsApp')" for="support_whatsapp" :hint="__('Digits only, with + and the country code if you like.')">
                <input type="tel" id="support_whatsapp" name="support_whatsapp" value="{{ old('support_whatsapp', $settings['support_whatsapp'] ?? '') }}" class="pnl-input" dir="ltr" maxlength="25" autocomplete="off">
            </x-panel.field>
        </x-panel.form-section>
        <x-panel.save-bar attached :more="false" />
    </form>
</div>
