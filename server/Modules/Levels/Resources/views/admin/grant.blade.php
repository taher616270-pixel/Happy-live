{{-- Grant level points (kit): points by hand to one user through the exp writer; the page works the points out of a wanted level and the level out of the points. --}}
<div id="levelGrant">
    <form id="levelGrantForm" action="{{ url(config('admin.route.prefix') . '/level-grants') }}" method="POST">
        @csrf
        <input type="hidden" name="grant_token" value="{{ str()->uuid() }}">
        <x-panel.form-section :title="__('Grant level points')" icon="fa fa-plus-circle" :description="__('Points are added to the user\'s experience like any other source. The level is never set directly: it follows the points.')">
            <x-panel.field class="span-2" :label="__('User')" for="grant_user" :hint="__('Type the UID shown in the app: the name and picture appear to confirm the user')">
                <x-panel.user-picker name="user_id" id="grant_user" :selected="$userId ?: null" required />
            </x-panel.field>

            <x-panel.field :label="__('Level type')" for="grant_ladder">
                <div class="pnl-selectwrap">
                    <select name="ladder" id="grant_ladder" class="pnl-select" required>
                        <option value="wealth">{{ __('Wealth level') }}</option>
                        <option value="charm">{{ __('Attraction level') }}</option>
                    </select>
                </div>
            </x-panel.field>

            <x-panel.field :label="__('Number of points')" for="grant_points" :hint="__('Type the points, or type the wanted level and the points are worked out')">
                <input type="number" min="1" max="{{ $maxPoints }}" id="grant_points" name="amount" class="pnl-input" dir="ltr" required>
            </x-panel.field>

            <x-panel.field :label="__('Wanted level')" for="grant_level" :hint="__('The level the user should reach: the points needed to get there are filled in for you')">
                <input type="number" min="0" id="grant_level" class="pnl-input" dir="ltr">
            </x-panel.field>

            <x-panel.alert tone="info" class="span-2" id="grantInfo" hidden><span id="grantInfoText"></span></x-panel.alert>
            <x-panel.alert tone="danger" class="span-2" id="grantError" hidden><span id="grantErrorText"></span></x-panel.alert>

            <x-panel.field class="span-2" :label="__('Reason')" for="grant_reason" :hint="__('Required. It is kept in the log below.')">
                <input type="text" id="grant_reason" name="reason" class="pnl-input" minlength="3" maxlength="255" required>
            </x-panel.field>
            <x-slot:foot>
                <x-panel.button type="submit" variant="primary" id="grantBtn" icon="fa fa-check" :disabled="true">{{ __('Grant points') }}</x-panel.button>
            </x-slot:foot>
        </x-panel.form-section>
    </form>

    <x-panel.table :title="__('Grants log')" icon="fa fa-history" density="compact" mobile="scroll">
        @if ($history->isEmpty())
            <x-panel.empty :title="__('No grants yet')" />
        @else
            <table class="pnl-table">
                <thead>
                    <tr>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Granted by') }}</th>
                        <th>{{ __('User') }}</th>
                        <th>{{ __('Level type') }}</th>
                        <th>{{ __('Points') }}</th>
                        <th>{{ __('Level before') }}</th>
                        <th>{{ __('Level after') }}</th>
                        <th>{{ __('Reason') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($history as $row)
                        <tr>
                            <td class="pnl-nowrap" dir="ltr">{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('Y-m-d H:i') }}</td>
                            <td class="pnl-nowrap">{{ $row->admin_name ?? $row->admin_id }}</td>
                            <td class="pnl-nowrap">{{ $row->user_name }} <span dir="ltr">{{ $row->user_uid }}</span></td>
                            <td class="pnl-nowrap">{{ $row->ladder === 'wealth' ? __('Wealth level') : __('Attraction level') }}</td>
                            <td class="pnl-nowrap" dir="ltr">+{{ number_format($row->points) }}</td>
                            <td dir="ltr">{{ $row->level_before }}</td>
                            <td dir="ltr">{{ $row->level_after }}</td>
                            <td>{{ $row->reason }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-panel.table>

    <script>
        (function () {
            const userInput = document.querySelector('#levelGrantForm input[name=user_id]');
            const uidInput = document.querySelector('#levelGrantForm input[name=user_id_uid]');
            const ladderInput = document.getElementById('grant_ladder');
            const pointsInput = document.getElementById('grant_points');
            const levelInput = document.getElementById('grant_level');
            const btn = document.getElementById('grantBtn');
            const reasonInput = document.getElementById('grant_reason');
            const info = document.getElementById('grantInfo');
            const infoText = document.getElementById('grantInfoText');
            const err = document.getElementById('grantError');
            const errText = document.getElementById('grantErrorText');
            if (!userInput) return;

            const T = {
                after: @json(__('After the grant :name will be at level :level (now :now).')),
                notHigher: @json(__('That level is not above the current one (level :now). A grant only adds points, so it cannot lower or keep the level.')),
                capped: @json(__('That level is above the last level of the ladder. It stops at the last level (:level), which needs :points more points.')),
                noLadder: @json(__('This level type has no levels yet.')),
                failed: @json(__('Could not work it out')),
            };
            const PREVIEW = @json(url(config('admin.route.prefix') . '/level-grants/preview'));
            const TOKEN = document.querySelector('#levelGrantForm input[name=_token]').value;
            let timer = null, controller = null, source = 'points';

            function show(box, textEl, text) { textEl.textContent = text; box.hidden = false; }
            function clear() { info.hidden = true; err.hidden = true; }

            // the button waits only for what the form still lacks: a user, points and a reason
            function refreshButton() {
                btn.disabled = !(parseInt(userInput.value, 10) > 0 && parseInt(pointsInput.value, 10) > 0 && reasonInput.value.trim().length >= 3);
            }

            function ask() {
                clearTimeout(timer);
                timer = setTimeout(run, 250);
            }

            function run() {
                clear();
                const id = parseInt(userInput.value, 10);
                const raw = source === 'points' ? pointsInput.value : levelInput.value;
                const value = parseInt(raw, 10);
                if (!Number.isFinite(id) || id < 1 || !Number.isFinite(value) || value < 0) return;
                if (controller) controller.abort();
                controller = new AbortController();
                const body = new FormData();
                body.append('_token', TOKEN);
                body.append('user_id', id);
                body.append('user_id_uid', uidInput ? uidInput.value : '');
                body.append('ladder', ladderInput.value);
                body.append('from', source);
                body.append('value', value);
                fetch(PREVIEW, {method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: body, signal: controller.signal})
                    .then(async r => {
                        const d = await r.json();
                        if (!r.ok || !d.ok) throw new Error(d.message || Object.values(d.errors || {}).flat().join(' — ') || T.failed);
                        if (source === 'level') {
                            pointsInput.value = d.points > 0 ? d.points : ''; refreshButton();
                            if (d.status === 'no_ladder') return show(err, errText, T.noLadder);
                            if (d.status === 'not_higher') return show(err, errText, T.notHigher.replace(':now', d.level));
                            if (d.status === 'capped') show(info, infoText, T.capped.replace(':level', d.target_level).replace(':points', Number(d.points).toLocaleString('en-US')));
                        }
                        if (source === 'points' || d.status === 'ok') {
                            show(info, infoText, T.after.replace(':name', d.name).replace(':level', d.level_after).replace(':now', d.level));
                        }
                        refreshButton();
                    })
                    .catch(e => { if (e.name !== 'AbortError') show(err, errText, e.message); });
            }

            pointsInput.addEventListener('input', function () { source = 'points'; levelInput.value = ''; ask(); });
            levelInput.addEventListener('input', function () { source = 'level'; ask(); });
            [userInput, ladderInput].forEach(function (el) { el.addEventListener('input', ask); el.addEventListener('change', ask); });
            [userInput, pointsInput, reasonInput].forEach(function (el) { el.addEventListener('input', refreshButton); el.addEventListener('change', refreshButton); });
            refreshButton();
            document.getElementById('levelGrantForm').addEventListener('submit', function (e) { if (btn.disabled) e.preventDefault(); });
        })();
    </script>
</div>
