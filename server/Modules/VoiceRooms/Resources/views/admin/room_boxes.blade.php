@php
    use Carbon\Carbon;
    $nobody = asset('images/businessman-icon.jpg');
    $now = Carbon::now()->timestamp;
    $person = function ($user) use ($nobody) {
        $img = getImagePath(\App\Support\Avatar::of($user)) ?: $nobody;

        return new \Illuminate\Support\HtmlString('<a class="pnl-ucell" target="_blank" href="' . e(admin_url('users/' . $user->id)) . '"><img class="pnl-ucell__av" src="' . e($img) . '" alt=""><span><bdi class="pnl-ucell__name">' . e($user->name) . '</bdi><span class="pnl-ucell__ids"><span>UID: ' . e($user->uid) . '</span></span></span></a>');
    };
    $badge = fn (string $tone, string $text) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-panel.badge :tone="$tone">{{ $text }}</x-panel.badge>', ['tone' => $tone, 'text' => $text]));
    $rows = $boxes->appends(request()->all())->through(function ($box) use ($person, $badge, $now) {
        $percentage = $box->users_num > 0 ? ($box->used_num / $box->users_num) * 100 : 0;
        $isExpired = $box->end_at < $now;
        $isClosed = $box->is_closed;
        $coins = '<strong>' . e(number_format($box->coins)) . '</strong> <img class="pnl-img pnl-img--icon-round" src="' . e(asset('images/coin.jpg')) . '" alt="">'
            . '<div class="pnl-hint">' . e(__('Used')) . ': ' . e(number_format($box->used_coins)) . '</div>'
            . '<div class="pnl-hint pnl-t-success">' . e(__('Remains')) . ': ' . e(number_format($box->unused_coins)) . '</div>';
        $picked = '<div class="pnl-progress pnl-progress--success" style="--v:' . e(round($percentage, 1)) . '%"><i></i></div>'
            . '<div class="pnl-hint"><strong>' . e(number_format($percentage, 1)) . '%</strong> · ' . e($box->used_num) . '/' . e($box->users_num) . '<br>'
            . '<a href="javascript:void(0)" class="show-picked-users" data-picked-users="' . e($box->picks->pluck('user_id')->implode(',')) . '"><i class="fas fa-eye" aria-hidden="true"></i> ' . e(__('Show Users')) . '</a></div>';

        return [
            'id' => $box->id,
            'type' => $badge($box->type == 0 ? 'info' : 'warning', $box->type == 0 ? __('Normal') : __('Super')),
            'owner' => $person($box->user),
            'coins' => new \Illuminate\Support\HtmlString($coins),
            'picked' => new \Illuminate\Support\HtmlString($picked),
            'status' => $badge($isExpired || $isClosed ? 'danger' : 'success', $isExpired ? __('Expired') : ($isClosed ? __('Closed') : __('Active'))),
            'start' => Carbon::createFromTimestamp($box->start_at)->format('Y-m-d H:i:s'),
            'end' => Carbon::createFromTimestamp($box->end_at)->format('Y-m-d H:i:s'),
        ];
    });
@endphp

<x-panel.card :title="__('Boxes in Room')" icon="fas fa-box-open">
    <form action="" method="GET">
        <input type="hidden" name="tab" value="boxes">
        <x-panel.toolbar>
            <x-panel.field :label="__('Box Type')" for="type-select">
                <div class="pnl-selectwrap">
                    <select class="pnl-select" name="type" id="type-select">
                        <option value="">{{ __('All Types') }}</option>
                        <option value="0" @selected(request('type') === '0')>{{ __('Normal') }}</option>
                        <option value="1" @selected(request('type') === '1')>{{ __('Super') }}</option>
                    </select>
                </div>
            </x-panel.field>
            <x-panel.field :label="__('Status')" for="status-select">
                <div class="pnl-selectwrap">
                    <select class="pnl-select" name="status" id="status-select">
                        <option value="">{{ __('All Status') }}</option>
                        <option value="active" @selected(request('status') === 'active')>{{ __('Active') }}</option>
                        <option value="closed" @selected(request('status') === 'closed')>{{ __('Closed') }}</option>
                        <option value="expired" @selected(request('status') === 'expired')>{{ __('Expired') }}</option>
                    </select>
                </div>
            </x-panel.field>
            <x-slot:end>
                <button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('Search') }}</button>
                <a href="?tab=boxes" class="pnl-btn pnl-btn--secondary"><i class="fa fa-undo" aria-hidden="true"></i> {{ __('Reset') }}</a>
            </x-slot:end>
        </x-panel.toolbar>
    </form>
</x-panel.card>

<x-panel.data-table :columns="['id' => ['label' => '#', 'num' => true], 'type' => __('Box Type'), 'owner' => __('Owner'), 'coins' => __('Coins'), 'picked' => __('Users Picked'), 'status' => __('Status'), 'start' => __('Created At'), 'end' => __('Expires At')]"
    :rows="$rows" :per-page="[]" empty-icon="fas fa-box-open" :empty-title="__('No boxes available')" />

<script>
(function () {
    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

        if (window.luckyBoxPickedHandler) { document.removeEventListener('click', window.luckyBoxPickedHandler); }
        window.luckyBoxPickedHandler = function (e) {
            const trigger = e.target.closest('.show-picked-users');
            if (!trigger) return;
            const pickedUsers = trigger.getAttribute('data-picked-users');
            if (!pickedUsers) { Swal.fire('{{ __("Error") }}', '{{ __("No users found") }}', 'error'); return; }
            const userIds = pickedUsers.toString().split(',').filter(id => id.trim());
            Swal.fire({
                title: '{{ __("Loading...") }}', allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                    fetch('{{ route("admin.get.users") }}', {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({ user_ids: userIds })
                    }).then(function (res) { if (!res.ok) throw new Error(res.status); return res.json(); }).then(function (response) {
                        let membersList = '';
                        response.forEach(function (user) {
                            membersList += `<a href="{{ admin_url('users') }}/${escapeHtml(user.id)}" class="pnl-ucell" target="_blank"><img class="pnl-ucell__av" src="${escapeHtml(user.avatar_url || '{{ asset("images/businessman-icon.jpg") }}')}" alt=""><span><bdi class="pnl-ucell__name">${escapeHtml(user.name)}</bdi><span class="pnl-ucell__ids"><span>ID: ${escapeHtml(user.id)}</span><span>UID: ${escapeHtml(user.uid)}</span></span></span></a>`;
                        });
                        Swal.fire({ title: '{{ __("Box Picked Users") }}', html: `<div class="pnl-memberlist">${membersList}</div>`, width: '800px', showConfirmButton: false, showCloseButton: true });
                    }).catch(function () { Swal.fire('{{ __("Error") }}', '{{ __("Failed to load users") }}', 'error'); });
                }
            });
        };
        document.addEventListener('click', window.luckyBoxPickedHandler);
})();
</script>
