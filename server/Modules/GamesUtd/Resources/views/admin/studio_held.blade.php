{{-- Games > Held studio wins: newest first, 30 to a page, each with its two buttons. --}}
@php
    $rows = $flows->through(fn ($f) => [
        'id' => $f->id,
        'created_at' => $f->created_at,
        'studio' => $studioTitles[(int) $f->studio] ?? (__('Games studio') . ' ' . (int) $f->studio),
        'player' => new \Illuminate\Support\HtmlString('<a href="' . e(admin_url('users/' . $f->user_id)) . '">' . e($f->user_name ?? ('#' . $f->user_id)) . '</a> <bdi dir="ltr">#' . (int) $f->user_id . '</bdi>'),
        'held' => number_format((int) $f->held),
        'asked' => number_format((int) $f->amount),
        'credited' => number_format((int) $f->credited),
        'reason' => \Illuminate\Support\Facades\Lang::has('games_utd::studio.reason_' . $f->reason) ? __('games_utd::studio.reason_' . $f->reason) : (string) $f->reason,
        'ip' => $f->ip,
        'actions' => new \Illuminate\Support\HtmlString(view('games_utd::admin.partials.held_actions', ['id' => (int) $f->id])->render()),
    ]);
@endphp
@if ($fullHold['on'])
    <x-panel.alert tone="danger">
        {{ __('The studio is in full hold: every new win is held until you lift it. Play goes on.') }}
        {{ __('Lifting it does not make the studio pay again at once: while the hour or the day is still full by the holding limits, new wins are still held.') }}
        <form action="{{ url('admin/game-studio-held/lift') }}" method="POST" data-confirm="{{ __('Lift the full hold? New wins will be paid again by the limits.') }}">
            @csrf
            <button type="submit" class="pnl-btn pnl-btn--primary pnl-btn--sm">{{ __('Lift the full hold') }}</button>
        </form>
    </x-panel.alert>
@endif
@if ($fullHold['lifted_at'])
    <p class="pnl-hint">{{ __('Last lifted by :who at :when', ['who' => $liftedBy, 'when' => \Illuminate\Support\Carbon::createFromTimestamp($fullHold['lifted_at'])->toDateTimeString() . ' GMT']) }}</p>
@endif
<x-panel.card :title="__('Held studio wins')" icon="fas fa-hand-holding-usd">
    <p class="pnl-hint">{{ __('A win is held when it passes a limit of the player or of the whole studio. Paying it adds its held coins to the player once; leaving it unpaid moves nothing. Either way it stays here as a record.') }}</p>
</x-panel.card>
<x-panel.data-table :columns="['id' => ['label' => '#', 'num' => true], 'created_at' => __('Time'), 'studio' => __('Games studio'), 'player' => __('Player'), 'held' => ['label' => __('Held coins'), 'num' => true], 'asked' => ['label' => __('Asked'), 'num' => true], 'credited' => ['label' => __('Paid at once'), 'num' => true], 'reason' => __('Reason'), 'ip' => __('Address'), 'actions' => __('Actions')]"
    :rows="$rows" empty-icon="fas fa-hand-holding-usd" :empty-title="__('No held win')" />
