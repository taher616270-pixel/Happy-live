{{-- Deleted accounts: how many days a deleted account can still be restored (the app's sign-in offers the restore inside it, and the accounts
     past it are the ones removed for good). $days is the stored number (60 until an admin sets another). --}}
@if ($canEdit)
    <form action="{{ admin_url('account-settings/restore-period') }}" method="POST" autocomplete="off">
        @csrf
        <x-panel.form-section :title="__('Restore period')" icon="fa fa-history" :description="__('After this many days from the deletion the account can no longer be restored and is removed for good.')">
            <x-panel.field :label="__('Days a deleted account can be restored')" for="days">
                <input type="text" inputmode="numeric" pattern="[0-9]*" id="days" name="days" value="{{ old('days', $days) }}" class="pnl-input" dir="ltr" required>
            </x-panel.field>
        </x-panel.form-section>
        <x-panel.save-bar attached :more="false" />
    </form>
@else
    <x-panel.alert tone="info">{{ __('A deleted account can be restored for :days days.', ['days' => $days]) }}</x-panel.alert>
@endif
