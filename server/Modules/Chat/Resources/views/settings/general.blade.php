@php($errorMessage = $errors ? $errors->first('msg') : null)
@if ($errorMessage)
    <x-panel.alert tone="danger">{{ $errorMessage }}</x-panel.alert>
@endif
<form action="{{ url('admin/update-configs') }}" method="POST">
    @csrf
    <input type="hidden" name="redirect_to" value="{{ request()->fullUrl() }}">
    <x-panel.form-section :title="__('Chat Settings')" icon="fas fa-comments" :columns="1">
        <x-panel.field :label="__('Maximum messages')" for="max_message" :hint="__('The most messages a user can send to someone who is not a friend. Answering does not lift it, only friendship does; 0 means a non-friend cannot start a chat')">
            <input type="number" min="0" id="max_message" name="max_message" value="{{ $maxMessage }}" class="pnl-input" dir="ltr" placeholder="{{ __('Enter max messages') }}">
        </x-panel.field>
        <x-panel.field :label="__('No limit')" for="max_message_unlimited" :hint="__('Anyone may message anyone freely, without being friends')">
            <input type="hidden" name="max_message_unlimited" value="0">
            <label><input type="checkbox" id="max_message_unlimited" name="max_message_unlimited" value="1" @checked($unlimited)> {{ __('Allow free messaging') }}</label>
        </x-panel.field>
        <x-panel.field :label="__('Pinned chats')" for="chat_pin_limit" :hint="__('The most chats a person can pin to the top of the list. Another feature can raise it for its own people')">
            <input type="number" min="1" id="chat_pin_limit" name="chat_pin_limit" value="{{ $pinLimit }}" class="pnl-input" dir="ltr">
        </x-panel.field>
        <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('Save Settings') }}</button></x-slot:foot>
    </x-panel.form-section>
</form>
