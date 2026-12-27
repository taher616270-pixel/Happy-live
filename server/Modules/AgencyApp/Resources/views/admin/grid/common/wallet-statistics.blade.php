@php
        $users = request()->name == 'users' || request()->name == null;
        $agencies = request()->name == 'agencies';
    @endphp

@if ($users)
    @php
                $user = \App\Models\User::where('uid', @request('uid') ?? '0')->first();
                $year =  request('year');
                $month =   request('month');
                $userEarnings = \Modules\AgencyApp\Entities\UserTargetEarning::when(request()->has('uid') && request('uid') != null, function ($query) use ($user) {
                    $query->where('user_id', @$user->id);
                })
                    // ->when(request()->has('agency_id') && request('agency_id') != null, function ($query) {
                    //     $query->where('user_agency_id', request('agency_id'));
                    // })
                    ->when(isset($year)&&isset($month),function ($query) use ($year, $month) {
                        $query->where(DB::raw('concat(year,"-", month)'), '=', $year . '-' . $month);
                    })
                    ->whereHas('user', function ($q) {
                        $q->where('agency_id', '!=', 0);
                    })
                    ->select(DB::raw('sum(earning_usd) as totalTarget2'), DB::raw('sum(achieved_diamond) as diamonds'))
                    ->first();
                $diamons = $userEarnings->diamonds ?? 0;
                $targe = $userEarnings->totalTarget2 ?? 0;
               
    
            @endphp
    <x-panel.stat-grid size="sm">
        <x-panel.stat-card :label="__('agencyapp::admin.diamond')" :value="number_format($diamons)" :icon="\App\Admin\Support\DiamondIcon::FALLBACK_CLASS" :image="\App\Admin\Support\DiamondIcon::url('host')" tone="accent" />
        <x-panel.stat-card :label="__('agencyapp::admin.total')" :value="truncateAndTrim($targe)" icon="fa fa-dollar" tone="success" />
    </x-panel.stat-grid>
@else
    @php
                $year = request('year');
                $month =request('month');
                $agency = request('agency_or_uid');
                $agencyTargetEarning =  \Modules\AgencyApp\Entities\AgencyTargetEarning::
               when(isset($month)&&isset($year),function ($query) use ($year, $month) {
                        $query->where(DB::raw('concat(year,"-", month)'), '=', $year . '-' . $month);
                    })
                    ->when(isset($agency), function ($query) use ($agency) {
                        $query->where('agency_id', $agency) // Match directly on agency_id
                            ->orWhereHas('agency.owner', function ($subQuery) use ($agency) {
                                $subQuery->where('uid', $agency); // Match on related owner UID
                            });
                    })
                    ->select([
                        DB::raw('SUM(earning_usd) as totalTarget'),
                        DB::raw('SUM(cut_amount) as totalPayments'),
                        DB::raw('SUM(earning_usd - cut_amount) as totalEarning')
                    ])
                    ->first();
                $targe = $agencyTargetEarning->totalTarget ?? 0;
                $earning = $agencyTargetEarning->totalEarning ?? 0;
                $payments = $agencyTargetEarning->totalPayments ?? 0;
            @endphp
    <x-panel.stat-grid size="sm">
        <x-panel.stat-card :label="__('agencyapp::admin.total')" :value="truncateAndTrim($targe)" icon="fa fa-dollar" tone="success" />
    </x-panel.stat-grid>
@endif
