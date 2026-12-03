{{-- The overview of the admin's user profile: general information and the device the account signs in from. $profile = App\Admin\Support\UserProfileData sections. --}}
<div class="pnl-grid pnl-grid--even" id="overview-tab">
    <x-panel.card :title="__('General information')" icon="fa fa-id-card">
        <x-panel.detail-list :items="$profile['general']" />
    </x-panel.card>
    <x-panel.card :title="__('Current device')" icon="fa fa-mobile">
        <x-panel.detail-list :items="$profile['device']" />
    </x-panel.card>
</div>
