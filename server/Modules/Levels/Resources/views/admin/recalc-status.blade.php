{{-- What an edit of a ladder does (kit): every user's level on it is set again from his exp, up or down, in the background. --}}
@php
    $recalc = collect(['wealth' => __('Sender level (wealth)'), 'charm' => __('Receiver level (attraction)')])
        ->map(fn ($name, $ladder) => ['name' => $name, 'status' => \Modules\Levels\Jobs\RecalculateLadderLevels::status($ladder)])
        ->filter(fn ($row) => $row['status'] !== null);
@endphp
<x-panel.alert tone="info">{{ __('Editing a level changes the level of every user on that ladder, up or down, in the background.') }}</x-panel.alert>
@foreach ($recalc as $row)
    <x-panel.alert :tone="$row['status']['state'] === 'done' ? 'success' : 'info'">
        {{ $row['name'] }}: {{ __('recalculation ' . $row['status']['state']) }} — {{ number_format($row['status']['done']) }} / {{ number_format($row['status']['total']) }}
    </x-panel.alert>
@endforeach
