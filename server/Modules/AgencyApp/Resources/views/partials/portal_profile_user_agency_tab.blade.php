<x-panel.table :title="__('Agency join logs')" mobile="scroll">
    <x-slot:toolbar>
        <form action="{{ url($profilePortalPrefix . '/users/profile/' . $user->id) }}" class="pnl-toolbar__form user-agency-form" method="GET" pjax-container>
            <input type="hidden" name="tab" value="user-agency">
            <input type="hidden" name="user_agency_page" value="{{ request()->get('user_agency_page', 1) }}">
            <input type="date" class="pnl-input" id="from_date" name="join_date" aria-label="{{ __('Join date') }}" value="{{ request('join_date') }}">
            <x-panel.button type="submit" icon="fa fa-search">{{ __('Search') }}</x-panel.button>
            <x-panel.button variant="ghost" icon="fa fa-undo" :href="url($profilePortalPrefix . '/users/profile/' . $user->id . '?tab=user-agency')">{{ __('Reset') }}</x-panel.button>
        </form>
    </x-slot:toolbar>
    <table class="pnl-table" id="user-agency">
        <thead>
        <tr>
            <th scope="col">#</th>
            <th scope="col">{{ __('agency') }}</th>
            <th scope="col">{{ __('status') }}</th>
            <th scope="col">{{ __('kicked By') }}</th>
            <th scope="col">{{ __('kicked By status') }}</th>
            <th scope="col">{{ __('Join date') }}</th>
            <th scope="col">{{ __('Leave date') }}</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($userJoinAgencies ?? [] as $index => $userJoinAgency)
            @php
                $agency = $userJoinAgency->agency;
                // route(), not url($profilePortalPrefix.'/agencies/profile/'.$id): the
                // three portals do NOT share one URL shape for this page - Region's
                // real route is 'region/profile-agency/{id}', not
                // 'region/agencies/profile/{id}' (Country/Bd's shape). Building the
                // path by hand sent Region into a 404 (Omar's review of card 233). Every
                // portal names the route the same way ('{prefix}.agency.profile'),
                // which is what makes routing off the name, not the path, safe here.
                $profileUrl = route($profilePortalPrefix . '.agency.profile', ['id' => @$agency->id ?? 0]);

                $kickedBy = null;
                $kickedByName = '';
                $kickedByUid = '';
                $kickedByImage = null;
                $kickedByUrl = null;
                $status = '';
                if ($userJoinAgency->status == 'kick off') {
                    if ($userJoinAgency->kicked_by_app) {
                        $status = 'app';
                        $kickedBy = $userJoinAgency['kickedByApp'];
                        $kickedByName = $kickedBy->name ?? '';
                        $kickedByUid = $kickedBy->uid ?? '';
                        $kickedByImage = getImagePath(\App\Support\Avatar::of($kickedBy));
                        $kickedByUrl = url($profilePortalPrefix . '/users/profile/' . ($kickedBy->id ?? 0));
                    }
                    if ($userJoinAgency->kicked_by_admin) {
                        $status = 'admin';
                        $kickedBy = $userJoinAgency['kickedByAdmin'];
                        $kickedByName = $kickedBy->name ?? '';
                        $kickedByUid = $kickedBy->id ?? '';
                        $kickedByImage = getImagePath($kickedBy?->avatar);
                        $kickedByUrl = null;
                    }
                }
            @endphp
            <tr>
                <td><bdi dir="ltr">{{ $index + 1 + (($userJoinAgencies->currentPage() - 1) * $userJoinAgencies->perPage()) }}</bdi></td>
                <td class="cell-user">{!! \Modules\AgencyApp\Admin\Support\GridCells::person($agency->name ?? '', 'ID: ' . ($agency->id ?? 0), $profileUrl, getImagePath($agency->img ?? null)) !!}</td>
                <td>{{ $userJoinAgency->status }}</td>
                <td class="cell-user">
                    @if (! empty($kickedBy) && ! empty($kickedBy->id))
                        {!! \Modules\AgencyApp\Admin\Support\GridCells::person($kickedByName, $kickedByUid !== '' ? '(' . $kickedByUid . ')' : null, $kickedByUrl, $kickedByImage) !!}
                    @endif
                </td>
                <td>{{ $status }}</td>
                <td><bdi dir="ltr">{{ $userJoinAgency->join_date }}</bdi></td>
                <td><bdi dir="ltr">{{ $userJoinAgency->leave_date }}</bdi></td>
            </tr>
        @empty
            <tr><td colspan="7"><x-panel.empty icon="fa fa-history">{{ __('No agency join logs found') }}</x-panel.empty></td></tr>
        @endforelse
        </tbody>
    </table>
    @if ($userJoinAgencies && $userJoinAgencies->count())
        <x-slot:foot><x-panel.pagination :paginator="$userJoinAgencies->appends(['tab' => 'user-agency', 'user_agency_page' => $userJoinAgencies->currentPage()])" /></x-slot:foot>
    @endif
</x-panel.table>
