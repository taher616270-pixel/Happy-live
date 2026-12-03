@php
    $__admin = \Encore\Admin\Facades\Admin::user();
    $__canSeeBans = $__admin && ($__admin->can('browse-bans') || $__admin->can('*'));
    if ($__canSeeBans) {
        $__bans = \App\Models\Ban::query()
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('uid', $user->uid))
            ->with(['staff:id,name', 'liftedByAdmin:id,name'])
            ->orderByDesc('id')
            ->limit(100)
            ->get();
        $__active = $__bans->filter(fn ($b) => \App\Support\BanView::status($b) === 'active');
    }
@endphp
@if ($__canSeeBans)
<div class="tab-content {{ ($activeTab ?? '') === 'bans' ? '' : 'd-none' }}" id="bans-tab">
    <x-panel.card :title="__('bans')">
        <div class="pnl-pad">
            @if ($__active->isEmpty())
                <x-panel.badge tone="success">{{ __('Not banned') }}</x-panel.badge>
            @else
                @foreach ($__active as $__ban)
                    <x-panel.ban-type-chip :ban="$__ban" />
                @endforeach
            @endif
        </div>

        @if ($__bans->isEmpty())
            <x-panel.empty :title="__('No bans')" />
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle data-table">
                <thead class="table-light">
                <tr>
                    <th>{{ __('Type') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('duration') }}</th>
                    <th>{{ __('reason') }}</th>
                    <th>{{ __('staff') }}</th>
                    <th>{{ __('Banned at') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($__bans as $__ban)
                    <tr>
                        <td><x-panel.ban-type-chip :ban="$__ban" /></td>
                        <td><x-panel.ban-status-chip :ban="$__ban" /></td>
                        <td>{{ \App\Support\BanView::duration($__ban) }}</td>
                        <td>{{ $__ban->reason }}</td>
                        <td><bdi>{{ $__ban->staff?->name }}</bdi></td>
                        <td dir="ltr">{{ $__ban->created_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </x-panel.card>
</div>
@endif
