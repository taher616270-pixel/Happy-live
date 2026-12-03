{{-- One notification of the panel (kit): its title and text, when it came, and a button to its link when it has one. Opening the page marks it read
     (AdminNotificationController::show). --}}
<x-panel.card :title="$title" icon="fa fa-bell-o">
    <p dir="auto">{{ $message }}</p>
    <x-panel.detail-list :items="[
        [__('Created at'), $notification->created_at?->translatedFormat('d F Y H:i')],
        [__('Read'), [$notification->is_read ? __('Yes') : __('No'), $notification->is_read ? 'success' : 'accent'], 'badge'],
    ]" :columns="2" />
    <x-slot:foot>
        <x-panel.button :href="route('admin.notifications.grid')" icon="fa fa-list">{{ __('Show all notifications') }}</x-panel.button>
        @if ($link)
            <x-panel.button variant="primary" :href="$link" icon="fa fa-external-link">{{ __('View') }}</x-panel.button>
        @endif
    </x-slot:foot>
</x-panel.card>
