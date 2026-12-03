{{-- Account Settings: a page of tabs, one card each. The base's own tabs are "Restore period" (how many days a deleted account can be restored) and "Deletion reasons"
     (the reasons a person can pick when deleting the account: their list, with add / edit / delete, is the delete-accounts grid drawn there). A feature adds a tab
     through the PanelSlots place `account_settings.tab` (label, icon?, view, view_data?, order?, permission?, visible?), opened with ?tab=<key>. --}}
<x-panel.tab-page place="account_settings.tab" :label="__('Account Settings')" :base="[
    'restore' => ['label' => __('Restore period'), 'icon' => 'fa fa-history', 'view' => 'admin.account_settings.restore_period', 'view_data' => ['days' => $days, 'canEdit' => $canEdit]],
    'reasons' => ['label' => __('Deletion reasons'), 'icon' => 'fa fa-list-ul', 'view' => 'admin.account_settings.reasons', 'view_data' => ['reasons' => $reasons]],
]" />
