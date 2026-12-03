{{-- One conversation, read only (the kit): the bubbles of one page of messages, oldest first; the pager goes to older messages. --}}
@include('chat::partials.needs_pusher')
@php
    $first = $people[$room->user_id] ?? null;
    $second = $people[$room->user_id2] ?? null;
    $name = fn ($u) => $u === null ? __('Deleted user') : (string) $u->name;
    $labels = ['voice' => __('Voice message'), 'video' => __('Video'), 'file' => __('File')];
@endphp
<x-panel.card :title="$name($first) . ' / ' . $name($second)" icon="fas fa-comments" :subtitle="__('Read only')">
    <x-slot:actions>
        @if ($first)<a class="pnl-btn pnl-btn--secondary" href="{{ admin_url('chat-conversations?user=' . $first->id) }}">{{ $name($first) }}</a>@endif
        @if ($second)<a class="pnl-btn pnl-btn--secondary" href="{{ admin_url('chat-conversations?user=' . $second->id) }}">{{ $name($second) }}</a>@endif
    </x-slot:actions>
    @forelse ($messages->reverse() as $message)
        @php
            $files = $albums[$message->id] ?? collect();
            $images = $files->whereIn('type', ['img', 'gif']);
            $others = $files->whereNotIn('type', ['img', 'gif']);
            $text = $message->kind === 'system' || ($message->type !== 'message' && $message->type !== 'text' && $files->isEmpty() && (string) $message->message === '')
                ? '[' . __(ucfirst(str_replace('_', ' ', (string) ($message->system_event ?: $message->type)))) . ']'
                : (string) $message->message;
            $side = (int) $message->user_id === (int) $room->user_id ? 'in' : 'out';
            $author = $name($people[$message->user_id] ?? null);
        @endphp
        @foreach ($images as $album)
            <x-panel.bubble :side="$side" :author="$author" :time="$message->created_at" :image="getImagePath($album->file)">@if ($loop->last){{ $text }}@endif</x-panel.bubble>
        @endforeach
        @foreach ($others as $album)
            <x-panel.bubble :side="$side" :author="$author" :time="$message->created_at">[{{ $labels[$album->type] ?? __('File') }}]</x-panel.bubble>
        @endforeach
        @if ($files->isEmpty() || ($images->isEmpty() && $text !== ''))
            <x-panel.bubble :side="$side" :author="$author" :time="$message->created_at">{{ $text }}</x-panel.bubble>
        @endif
    @empty
        <x-panel.empty icon="fas fa-comments" :title="__('No messages yet')" />
    @endforelse
</x-panel.card>
<x-panel.pagination :paginator="$messages" />
