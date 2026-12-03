{{-- How many accounts one device may register (kit): one form card closed by its save bar. $limit, $action. --}}
<form action="{{ $action }}" method="POST">
    @csrf
    <x-panel.form-section :title="__('register accounts')" icon="fa fa-users">
        <x-panel.field :label="__('register account')" for="register_account" :hint="__('Number of accounts that can be registered with same device')" :error="$errors->first('register_account')">
            <input type="number" id="register_account" name="register_account" min="1" max="1000" class="pnl-input" dir="ltr" value="{{ $limit }}" required>
        </x-panel.field>
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>
