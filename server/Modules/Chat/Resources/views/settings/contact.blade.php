<form action="{{ url('admin/chat-limits/admin-contact') }}" method="POST" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="redirect_to" value="{{ request()->fullUrl() }}">
    <x-panel.form-section :title="__('Administration contact')" icon="fas fa-headset" :columns="1">
        <x-panel.field :label="__('Contact name')" for="contact_name" :hint="__('Empty: the app name followed by Team')">
            <input type="text" maxlength="60" id="contact_name" name="contact_name" value="{{ $contactName }}" class="pnl-input">
        </x-panel.field>
        <x-panel.file-field name="contact_image" :label="__('Contact picture')" :image="true" :max="2097152" :hint="__('PNG, JPG or WebP, up to 2 MB. None: the app logo')" :files="$contactImage !== '' ? [$contactImage => 'remove_image'] : []" />
        <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('Save Settings') }}</button></x-slot:foot>
    </x-panel.form-section>
</form>
