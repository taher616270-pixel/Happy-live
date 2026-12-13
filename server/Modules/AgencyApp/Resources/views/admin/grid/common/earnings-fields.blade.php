<x-panel.tabs :label="__('Fields')">
    <x-panel.tab href="?name=users" :active="request()->name == 'users' || request()->name == null">{{ __('users earnings') }}</x-panel.tab>
    <x-panel.tab href="?name=agencies" :active="request()->name == 'agencies'">{{ __('agencies earnings') }}</x-panel.tab>
</x-panel.tabs>

@php
        $users = request()->name == 'users' || request()->name == null;
        $agencies = request()->name == 'agencies';
    @endphp

@if ($users)
    @php
                $user = \App\Models\User::where('uid', @request('uid') ?? '0')->first();
                $year = request('year') == null ? now()->year : request('year');
                $month = request('month') == null ? now()->month : request('month');
                $userEarnings = \Modules\AgencyApp\Entities\UserTargetEarning::when(request()->has('uid') && request('uid') != null, function ($query) use ($user) {
                    $query->where('user_id', @$user->id);
                })
                    // ->when(request()->has('agency_id') && request('agency_id') != null, function ($query) {
                    //     $query->where('user_agency_id', request('agency_id'));
                    // })
                    // ->where(function ($query) use ($year, $month) {
                    //     $query->where(DB::raw('concat(year,"-", month)'), '<=', $year . '-' . $month);
                    // })
                    ->whereHas('user', function ($q) {
                        $q->where('agency_id', '!=', 0);
                    })
                    ->select(DB::raw('sum(earning_usd) as totalTarget2'), DB::raw('sum(earning_usd - cut_amount) as totalEarning2'))
                    ->first();
                $userCutAmoubt = \Modules\AgencyApp\Entities\UserTargetEarning::when(request()->has('uid') && request('uid') != null, function ($query) use ($user) {
                    $query->where('user_id', @$user->id);
                })
                    ->when(request()->has('agency_id') && request('agency_id') != null, function ($query) {
                        $query->where('user_agency_id', request('agency_id'));
                    })
                    ->where(function ($query) use ($year, $month) {
                        $query->where(DB::raw('concat(year,"-", month)'), '<=', $year . '-' . $month);
                    })
                    ->whereHas('user', function ($q) {
                        $q->where('agency_id', '!=', 0);
                    })
                    ->select(DB::raw('sum(cut_amount) as totalPayments'))
                    ->first();
                $totalDiamonds = \Modules\AgencyApp\Entities\UserTarget::when(request()->has('uid') && request('uid') != null, function ($query) use ($user) {
                    $query->where('user_id', @$user->id);
                })
                    // ->when(request()->has('agency_id') && request('agency_id') != null, function ($query) {
                    //     $query->where('agency_id', request('agency_id'));
                    // })
                    // ->where(function ($query) use ($year, $month) {
                    //     $query->where(DB::raw('concat(add_year,"-", add_month)'), '<=', $year . '-' . $month);
                    // })
                    ->sum(DB::raw('user_diamonds'));
                $diamons = $totalDiamonds ?? 0;
                $targe = $userEarnings->totalTarget2 ?? 0;
                $earning = $userEarnings->totalEarning2 ?? 0;
                $payments = $userCutAmoubt->totalPayments ?? 0;
    
            @endphp
    <x-panel.stat-grid size="sm">
        <x-panel.stat-card :label="__('agencyapp::admin.diamond')" :value="number_format($diamons)" :icon="\App\Admin\Support\DiamondIcon::FALLBACK_CLASS" :image="\App\Admin\Support\DiamondIcon::url('host')" tone="accent" />
        <x-panel.stat-card :label="__('agencyapp::admin.target')" :value="$targe" icon="fa fa-bullseye" tone="info" />
        <x-panel.stat-card :label="__('agencyapp::admin.earnings')" :value="$earning" icon="fa fa-dollar" tone="success" />
        <x-panel.stat-card :label="__('agencyapp::admin.payments')" :value="$payments" icon="fa fa-money" tone="warning" />
    </x-panel.stat-grid>
@else
    @php
                $year = request('year') == null ? now()->year : request('year');
                $month = request('month') == null ? now()->month : request('month');
                $agencyTargetEarning = \Modules\AgencyApp\Entities\AgencyTargetEarning::where(function ($query) use ($year, $month) {
                    $query->where(DB::raw('concat(year,"-", month)'), '<=', $year . '-' . $month);
                })
                    ->when(request()->has('id') && request('id') != null, function ($query) {
                        $query->where('agency_id', request('id'));
                    })
                    ->select(DB::raw('sum(earning_usd) as totalTarget'), DB::raw('sum(cut_amount) as totalPayments'), DB::raw('sum(earning_usd - cut_amount) as totalEarning'))
                    ->first();
                $targe = $agencyTargetEarning->totalTarget ?? 0;
                $earning = $agencyTargetEarning->totalEarning ?? 0;
                $payments = $agencyTargetEarning->totalPayments ?? 0;
            @endphp
    <x-panel.stat-grid size="sm">
        <x-panel.stat-card :label="__('agencyapp::admin.target')" :value="$targe" icon="fa fa-bullseye" tone="info" />
        <x-panel.stat-card :label="__('agencyapp::admin.earnings')" :value="$earning" icon="fa fa-dollar" tone="success" />
        <x-panel.stat-card :label="__('agencyapp::admin.payments')" :value="$payments" icon="fa fa-money" tone="warning" />
    </x-panel.stat-grid>
@endif
