{{-- The reports people filed against a person from his profile (the kit): browse-only, newest first, with three filters. --}}
@php
    $person = fn ($user) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.user-cell :user="$user" :href="$href" />', ['user' => $user, 'href' => $user === null ? null : admin_url('users/' . $user->id)]));
    $picture = fn ($path) => $path === null || $path === '' ? '' : new \Illuminate\Support\HtmlString('<a href="' . e(getImagePath($path)) . '" target="_blank" rel="noopener noreferrer">' . e(__('View')) . '</a>');
    $rows = $reports->appends(request()->all())->through(fn ($report) => [
        'id' => $report->id,
        'reporter' => $person($report->reporter),
        'reported' => $person($report->reportedUser),
        'type' => __('profile::feature.report_types.' . $report->type),
        'details' => $report->details,
        'image' => $picture($report->image),
        'created_at' => $report->created_at,
    ]);
@endphp
<x-panel.card :title="__('Profile Reports')" icon="fas fa-flag">
    <form action="" method="GET">
        <x-panel.toolbar>
            <x-panel.field :label="__('Type')" for="type">
                <div class="pnl-selectwrap">
                    <select class="pnl-select" name="type" id="type">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($types as $type)
                            <option value="{{ $type }}" @selected(request('type') === $type)>{{ __('profile::feature.report_types.' . $type) }}</option>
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
<x-panel.data-table :columns="['id' => ['label' => __('Id'), 'num' => true], 'reporter' => __('Reporter'), 'reported' => __('Reported user'), 'type' => __('Type'), 'details' => ['label' => __('Details'), 'trunc' => 240], 'image' => __('Image'), 'created_at' => __('Reported at')]"
    :rows="$rows" empty-icon="fas fa-flag" :empty-title="__('No reports yet')" />
