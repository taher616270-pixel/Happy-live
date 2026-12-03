{{-- The "Deletion reasons" tab of Account Settings: $reasons is a closure that draws the delete-accounts grid (drawn only when this tab is the open one).
     The grid is a card of its own (toolbar, rows, pager), so it is the tab's one card; the reasons' help text is the tab's description. --}}
<x-panel.alert tone="info">{{ __('The reasons a person can pick when deleting the account.') }}</x-panel.alert>
{!! $reasons() !!}
