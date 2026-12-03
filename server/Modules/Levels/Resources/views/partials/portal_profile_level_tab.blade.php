{{-- The level tab of the country / region portals' user profile (?tab=level): a level is never edited here, points are granted from the grant page with a reason.
     Registered by the Levels provider on ProfileTabs::SURFACE_PORTAL_MANAGER. On the panel kit. --}}
<x-panel.form-section :title="__('level')" icon="fa fa-signal" :description="__('The level follows the points of the user. To give points, use the grant page: it asks for a reason and keeps a log.')">
    <div class="pnl-field span-2">
        <x-panel.button variant="primary" icon="fa fa-plus-circle" :href="url(config('admin.route.prefix') . '/level-grants?user=' . $user->id)">{{ __('Grant level points') }}</x-panel.button>
    </div>
</x-panel.form-section>
