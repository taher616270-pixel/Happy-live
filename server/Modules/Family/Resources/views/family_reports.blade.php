{{-- The reports users filed against a family (the kit): browse-only, newest first, three filters. --}}
@php
    $person = fn ($user) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.user-cell :user="$user" :href="$href" />', ['user' => $user, 'href' => $user === null ? null : admin_url('users/' . $user->id)]));
    $rows = $reports->appends(request()->all())->through(fn ($report) => [
        'id' => $report->id,
        'family' => $report->family ? '#' . $report->family->id . ' ' . $report->family->name : '#' . $report->family_id,
        'reporter' => $person($report->reporter),
        'reason' => __(ucfirst(str_replace('_', ' ', $report->reason))),
        'details' => $report->details,
        'created_at' => $report->created_at,
    ]);
@endphp
<x-panel.card :title="__('Family Reports')" icon="fas fa-flag">
    <form action="" method="GET">
        <x-panel.toolbar>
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
            <x-panel.field :label="__('Family ID')" for="family_id">
                <input type="number" min="1" class="pnl-input" id="family_id" name="family_id" value="{{ request('family_id') }}" dir="ltr">
            </x-panel.field>
            <x-panel.field :label="__('Reporter ID')" for="reporter_id">
                <input type="number" min="1" class="pnl-input" id="reporter_id" name="reporter_id" value="{{ request('reporter_id') }}" dir="ltr">
            </x-panel.field>
            <x-slot:end>
                <x-panel.button variant="primary" type="submit" icon="fa fa-search">{{ __('Search') }}</x-panel.button>
                <x-panel.button :href="url()->current()" icon="fa fa-undo">{{ __('Reset') }}</x-panel.button>
            </x-slot:end>
        </x-panel.toolbar>
    </form>
</x-panel.card>
<x-panel.data-table :columns="['id' => ['label' => __('Id'), 'num' => true], 'family' => __('Family'), 'reporter' => __('Reporter'), 'reason' => __('Reason'), 'details' => ['label' => __('Details'), 'trunc' => 240], 'created_at' => __('Reported at')]"
    :rows="$rows" empty-icon="fas fa-flag" :empty-title="__('No reports yet')" />
