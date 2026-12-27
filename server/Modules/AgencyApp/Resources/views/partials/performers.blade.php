{{-- One list of people with a note each (the agency's stars, admins, heroes), drawn with the panel kit. Used by the agency profile pages.
     $title, $icon        the card's head
     $rows                list of ['user' => User|null, 'note' => ?string, 'tone' => ?string, 'icon' => ?string]; the badge shows note (or the icon alone)
     $emptyText           what to say when there is nobody
     $userUrlFor          fn ($user) => url --}}
<x-panel.card :icon="$icon" :title="$title">
    <x-slot:actions><x-panel.badge tone="accent">{{ count($rows) }}</x-panel.badge></x-slot:actions>
    @if (count($rows))
        <div class="pnl-stack">
            @foreach ($rows as $row)
                @php $user = $row['user'] ?? null; @endphp
                <div class="pnl-row-between">
                    {!! \Modules\AgencyApp\Admin\Support\GridCells::person($user->name ?? 'Unknown', $user?->uid ? 'UID: ' . $user->uid : null, $userUrlFor($user), getImagePath(\App\Support\Avatar::of($user))) !!}
                    <x-panel.badge :tone="$row['tone'] ?? 'accent'">@if (! empty($row['icon']))<i class="{{ $row['icon'] }}"></i>@endif {{ $row['note'] ?? '' }}</x-panel.badge>
                </div>
            @endforeach
        </div>
    @else
        <x-panel.empty :icon="$emptyIcon ?? 'fa fa-user-slash'">{{ $emptyText }}</x-panel.empty>
    @endif
</x-panel.card>
