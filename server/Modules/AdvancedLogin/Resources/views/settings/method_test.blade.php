{{-- The "Test connection" card of a sign-in method (kit): one button that asks the provider whether the saved keys work. method_guide draws it under the steps; a tab whose keys form comes first draws method_guide with 'deferTest' => true and includes this under the form. $guide = HasSetupGuide::setupGuide(), $type = the method's `type`. --}}
<form action="{{ admin_url('login-methods/' . $type . '/test') }}" method="POST">
    @csrf
    @foreach (($guide['test_fields'] ?? []) as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
    <x-panel.form-section :title="__('Connection')" icon="fa fa-plug" :description="__('Checks, with the saved keys, that the provider answers. It signs nobody in.')" :columns="1">
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" :submit="__('Test connection')" icon="fa fa-plug" />
</form>
