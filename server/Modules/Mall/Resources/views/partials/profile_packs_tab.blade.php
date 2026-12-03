{{-- The "packs" tab of the user profiles (admin, country / region, BD), on the panel kit: the pack types as pill tabs, then x-panel.table.
     $packs: paginator of Pack, $types: type id => name. --}}
@php
    $columns = [__('Admin'), __('get type'), __('type'), __('img'), __('expire')];
    $defaultType = $types->keys()->first();
    $selectedType = request()->get('type', $defaultType);
    $typeTabs = [];
    foreach ($types as $id => $name) {
        $typeTabs[] = ['name' => $name, 'url' => request()->fullUrlWithQuery(['type' => $id]), 'active' => $selectedType == $id];
    }
@endphp
@include('panel.partials.pill-tab-strip', ['tabs' => $typeTabs])
<x-panel.table :title="__('pack')">
    @if ($packs && $packs->count())
        <table class="pnl-table" id="pack">
            <thead>
                <tr>
                    <th>#</th>
                    @foreach ($columns as $column)
                        <th>{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($packs as $index => $pack)
                    @php
                        $path = @$pack->ware?->show_img ?? '';

                        $admin = null;

                        if ($pack->vip_user_id && optional($pack->userVip)->admin) {
                            $admin = $pack->userVip->admin;
                        } elseif ($pack->dash_user_id && optional($pack)->admin) {
                            $admin = $pack->admin;
                        }

                        $nameRaw = optional($admin)->name;
                        $name = is_array($nameRaw) ? reset($nameRaw) : (string) $nameRaw;
                        $uid = optional($admin)->id ?? 0;
                    @endphp
                    <tr>
                        <td data-label="#"><span class="pnl-num">{{ $packs->firstItem() + $index }}</span></td>
                        <td data-label="{{ $columns[0] }}">
                            @if ($admin)
                                <span>{{ $name }} ({{ $uid }})</span>
                            @endif
                        </td>
                        <td data-label="{{ $columns[1] }}">{{ $pack->getTypeGet() }}</td>
                        <td data-label="{{ $columns[2] }}">{{ $pack->getType() }}</td>
                        <td data-label="{{ $columns[3] }}"><x-panel.evidence-thumb :img="$path" :size="40" /></td>
                        <td data-label="{{ $columns[4] }}">{{ $pack->durationLabel() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <x-slot:foot>
            {{ $packs->appends(array_filter(['tab' => 'packs', 'type' => request()->query('type')]))->links('vendor.pagination.default') }}
        </x-slot:foot>
    @else
        <x-panel.empty icon="fa fa-cube" :title="__('No data')" />
    @endif
</x-panel.table>
