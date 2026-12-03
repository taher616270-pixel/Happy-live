{{-- App Kit Library (kit): the one switch that shows or hides the "Kit library" row in the app's Me page --}}
@if (session('status'))
    <x-panel.alert tone="success">{{ session('status') }}</x-panel.alert>
@endif
<form method="POST" action="{{ admin_url('app-kit-library') }}">
    @csrf
    <x-panel.form-section :title="__('App Kit Library')">
        <x-panel.switch-item id="app_kit_library" name="enabled" :label="__('Show the kit library in the app')" :description="__('When on, the app shows a Kit library row in the Me page so a developer can see every piece of the app kit. When off the row is hidden. Off by default.')" :checked="$enabled" />
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>
