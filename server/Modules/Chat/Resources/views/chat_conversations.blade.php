{{-- Conversations (the kit): find a person, see their one-to-one conversations, open one to read. Read only. --}}
@include('chat::partials.needs_pusher')
@php
    $person = fn ($u) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.user-cell :user="$user" :href="$href" />', ['user' => $u, 'href' => $u === null ? null : admin_url('chat-conversations?user=' . $u->id)]));
@endphp
<x-panel.card :title="__('Find a person')" icon="fas fa-search">
    <form action="" method="GET">
        <x-panel.toolbar>
            <x-panel.field :label="__('Name or ID')" for="q">
                <input type="text" class="pnl-input" id="q" name="q" value="{{ $query }}" maxlength="100" placeholder="{{ __('Name or ID') }}">
            </x-panel.field>
            <x-slot:end>
                <button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('Search') }}</button>
                <a href="{{ url()->current() }}" class="pnl-btn pnl-btn--secondary"><i class="fa fa-undo" aria-hidden="true"></i> {{ __('Reset') }}</a>
            </x-slot:end>
        </x-panel.toolbar>
    </form>
</x-panel.card>

@if ($query !== '' && $user === null)
    <x-panel.data-table :columns="['id' => ['label' => __('Id'), 'num' => true], 'person' => __('Person')]"
        :rows="$found->map(fn ($u) => ['id' => $u->id, 'person' => $person($u)])->all()" empty-icon="fas fa-user" :empty-title="__('No person found')" />
@endif

@if ($user !== null)
    @php
        $rows = $rooms->through(fn ($room) => [
            'peer' => $person($peers[(int) $room->user_id === $user->id ? $room->user_id2 : $room->user_id] ?? null),
            'type' => __(ucfirst((string) $room->type)),
            'messages' => $counts[$room->id] ?? 0,
            'last' => $room->last_message_at,
            'open' => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.button :href="$href" icon="fa fa-comments" size="sm">{{ __(\'Read\') }}</x-panel.button>', ['href' => admin_url('chat-conversations/room?room=' . $room->id)])),
        ]);
    @endphp
    <x-panel.card :title="__('Conversations of :name', ['name' => $user->name])" :subtitle="__('ID') . ': ' . $user->public_id" icon="fas fa-comments" />
    <x-panel.data-table :columns="['peer' => __('With'), 'type' => __('Type'), 'messages' => ['label' => __('Messages'), 'num' => true], 'last' => __('Last message'), 'open' => '']"
        :rows="$rows" empty-icon="fas fa-comments" :empty-title="__('No conversations yet')" />
@endif
