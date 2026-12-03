{{-- The Chat section of the dashboard's Overview (PanelSlots 'dashboard.section'): today's chat figures against yesterday's. --}}
@include('chat::partials.needs_pusher')
@include('chat::statistics.cards', ['period' => 'day'])
