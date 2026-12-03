{{-- The reports users filed against a message, group or account (the kit): browse-only, newest first, with the four filters. --}}
@include('chat::partials.needs_pusher')
@php
    $person = fn ($user) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.user-cell :user="$user" :href="$href" />', ['user' => $user, 'href' => $user === null ? null : admin_url('users/' . $user->id)]));
    $senderName = fn ($report, $id) => (int) $id === (int) $report->reporter_id ? ($report->reporter?->name ?? '#' . $id) : ($report->reportedUser && (int) $id === (int) $report->reported_user_id ? ($report->reportedUser->name ?? '#' . $id) : '#' . $id);
    $messageText = fn ($m) => filled($m->body) ? $m->body : match ($m->type) { 'voice', 'audio' => __('Voice message'), 'image' => __('Image'), 'video' => __('Video'), default => __('File') };
    $copy = fn ($report) => new \Illuminate\Support\HtmlString($report->messages->map(fn ($m) => e($senderName($report, $m->sender_id)) . ': ' . e(\Illuminate\Support\Str::limit((string) $messageText($m), 160)))->implode('<br>'));
    $rows = $reports->appends(request()->all())->through(fn ($report) => [
        'id' => $report->id,
        'target_type' => __(ucfirst($report->target_type)),
        'target_id' => $report->target_id,
        'reporter' => $person($report->reporter),
        'reported' => $person($report->reportedUser),
        'reason' => $report->reason === null ? __('No reason given') : __(ucfirst(str_replace('_', ' ', $report->reason))),
        'messages' => $copy($report),
        'details' => $report->details,
        'created_at' => $report->created_at,
    ]);
@endphp
<x-panel.card :title="__('Chat Reports')" icon="fas fa-flag">
    <form action="" method="GET">
        <x-panel.toolbar>
            <x-panel.field :label="__('Target type')" for="target_type">
                <div class="pnl-selectwrap">
                    <select class="pnl-select" name="target_type" id="target_type">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($targetTypes as $type)
                            <option value="{{ $type }}" @selected(request('target_type') === $type)>{{ __(ucfirst($type)) }}</option>
                        @endforeach
                    </select>
                </div>
            </x-panel.field>
            <x-panel.field :label="__('Reason')" for="reason">
                <div class="pnl-selectwrap">
                    <select class="pnl-select" name="reason" id="reason">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($reasons as $reason)
                            <option value="{{ $reason }}" @selected(request('reason') === $reason)>{{ __(ucfirst(str_replace('_', ' ', $reason))) }}</option>
                        @endforeach
                    </select>
                </div>
            </x-panel.field>
            <x-panel.field :label="__('Reporter ID')" for="reporter_id">
                <input type="number" min="1" class="pnl-input" id="reporter_id" name="reporter_id" value="{{ request('reporter_id') }}" dir="ltr">
            </x-panel.field>
            <x-panel.field :label="__('Reported user ID')" for="reported_user_id">
                <input type="number" min="1" class="pnl-input" id="reported_user_id" name="reported_user_id" value="{{ request('reported_user_id') }}" dir="ltr">
            </x-panel.field>
            <x-slot:end>
                <button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('Search') }}</button>
                <a href="{{ url()->current() }}" class="pnl-btn pnl-btn--secondary"><i class="fa fa-undo" aria-hidden="true"></i> {{ __('Reset') }}</a>
            </x-slot:end>
        </x-panel.toolbar>
    </form>
</x-panel.card>
<x-panel.data-table :columns="['id' => ['label' => __('Id'), 'num' => true], 'target_type' => __('Target type'), 'target_id' => ['label' => __('Target ID'), 'num' => true], 'reporter' => __('Reporter'), 'reported' => __('Reported user'), 'reason' => __('Reason'), 'messages' => __('Last messages'), 'details' => ['label' => __('Details'), 'trunc' => 240], 'created_at' => __('Reported at')]"
    :rows="$rows" empty-icon="fas fa-flag" :empty-title="__('No reports yet')" />
