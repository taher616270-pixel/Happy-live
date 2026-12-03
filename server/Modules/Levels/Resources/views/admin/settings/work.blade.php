{{-- Work settings (kit): the XP conversion rates and the level curve generator, as two form cards closed by their save bars.
     The page of the Levels menu (route level-settings), the last item of the section. --}}
<div id="workSettings">
        @php
            $oldExpData = cache('exp_percentages') ?? [];
            // the ladders come through the catalogue port: none without the levels feature
            $vipTypeCounts = collect([1, 2, 5])->mapWithKeys(fn ($t) => [$t => count(app(\Modules\Levels\Contracts\LevelTierCatalog::class)->byType($t))])->filter();

            // the ladders the curve generator fills: the feature's two, and the charge ladder only while its add-on answers
            $expTypes = [
                ['type' => 2, 'name' => __('Sender level (wealth)')],
                ['type' => 1, 'name' => __('Receiver level (attraction)')],
            ];
            // the XP rate of a coin of a ladder that is not a source of the catalogue below: only the charge ladder (the add-on's)
            $expRates = [];
            if (\App\Support\FeatureCalls::has('levels_charge.users_level')) {
                $expTypes[] = ['type' => 5, 'name' => __('Charge level')];
                $expRates[] = [
                    'key'  => 'exp_charge_percentage',
                    'type' => 5,
                    'name' => __('Charge level'),
                    'hint' => __('Every 1 coin the user recharges = how many XP points'),
                ];
            }
        @endphp

        <!-- ═══════════════ Experience Tab ═══════════════ -->
        <div id="Experience_tab">

            {{-- ── Section A: conversion coefficients (a ladder with an XP rate of its own: the charge add-on) ── --}}
            @if ($expRates !== [])
            <form action="{{ route('admin.level-exp-rates') }}" method="POST">
                @csrf
                <x-panel.form-section :title="__('XP conversion rates')" icon="fa fa-exchange" :description="__('How many XP points each spent coin generates, per level type')">
                    @foreach ($expRates as $expType)
                        <x-panel.field :for="$expType['key']" :hint="$expType['hint']"
                                       :label="$expType['name'] . ' (' . trans_choice('{0} No levels|{1} One level|{2} Two levels|[3,10] :count levels|[11,*] :count levels', $vipTypeCounts[$expType['type']] ?? 0) . ')'">
                            <input type="number" id="{{ $expType['key'] }}" name="{{ $expType['key'] }}"
                                   value="{{ $oldExpData[$expType['key']] ?? '' }}"
                                   placeholder="1" class="pnl-input" dir="ltr" step="any" min="0" required>
                            <span class="pnl-hint">XP</span>
                        </x-panel.field>
                    @endforeach
                </x-panel.form-section>
                <x-panel.save-bar attached :more="false" />
            </form>
            @endif

            {{-- ── Section A2: exp sources — every installed feature declares where its exp comes from, grouped by the level it feeds ── --}}
            @php
                $expSources = \Modules\Levels\Support\ExpSourceCatalog::adjustable();
                $sourceGroups = [
                    'wealth' => ['title' => __('Wealth level'), 'icon' => 'fa fa-gem', 'text' => __('Fed by what the user spends. A higher number here makes spenders climb faster.')],
                    'charm'  => ['title' => __('Attraction level'), 'icon' => 'fa fa-star', 'text' => __('Fed by what the user receives. A higher number here makes receivers climb faster.')],
                ];
            @endphp
            <form action="{{ route('admin.level-exp-sources') }}" method="POST">
                @csrf
                @if ($expSources === [])
                    <x-panel.empty :title="__('No feature gives XP yet')" />
                @else
                    <x-panel.alert tone="info">
                        <strong>{{ __('How the points are counted') }}</strong><br>
                        <ul>
                            <li>{{ __('Multiplier: scales the whole source (1 coin = 1 point at 1, 2 = twice as fast, 0.5 = half as fast).') }}</li>
                            <li>{{ __('Fixed points: replaces the coin amount with your own number per action; the multiplier still applies.') }}</li>
                            <li>{{ __('Daily limit: the most one user can earn from the source in a day. A change counts from now on; levels already reached stay.') }}</li>
                        </ul>
                    </x-panel.alert>
                    @foreach ($sourceGroups as $ladder => $group)
                        @php $inGroup = array_filter($expSources, fn ($s) => $s['ladder'] === $ladder); @endphp
                        @continue($inGroup === [])
                        <x-panel.form-section :title="$group['title']" :description="$group['text']" :icon="$group['icon']" :columns="1">
                            @foreach ($inGroup as $source)
                                @php
                                    $sid = 'xp_' . preg_replace('/[^A-Za-z0-9_]/', '_', $source['key']);
                                    $own = __('exp_hint:' . $source['key']);
                                    $hint = $own !== 'exp_hint:' . $source['key']
                                        ? $own
                                        : ($ladder === 'wealth'
                                            ? __('Every coin spent on this = 1 point in the wealth level')
                                            : __('Every coin received from this = 1 point in the attraction level'));
                                @endphp
                                <div class="pnl-field span-2">
                                    <x-panel.switch-item :id="$sid . '_on'" :label="__($source['name'])" :description="$hint" :name="'sources[' . $source['key'] . '][enabled]'" :checked="$source['enabled']" />
                                    <div class="pnl-fcols">
                                        <x-panel.field :for="$sid . '_m'" :label="__('Multiplier')" :hint="__('1 = normal speed')">
                                            <input type="number" id="{{ $sid }}_m" class="pnl-input" dir="ltr" step="any" min="0" max="1000"
                                                   name="sources[{{ $source['key'] }}][multiplier]" value="{{ $source['multiplier'] }}">
                                        </x-panel.field>
                                        <x-panel.field :for="$sid . '_f'" :label="__('Fixed XP per action')" :hint="__('Empty = the coins of the action')">
                                            <input type="number" id="{{ $sid }}_f" class="pnl-input" dir="ltr" min="1"
                                                   name="sources[{{ $source['key'] }}][fixed_amount]" value="{{ $source['fixed_amount'] }}"
                                                   placeholder="{{ __('1 coin = 1 XP') }}">
                                        </x-panel.field>
                                        <x-panel.field :for="$sid . '_d'" :label="__('Daily limit per user')" :hint="__('Empty = no limit')">
                                            <input type="number" id="{{ $sid }}_d" class="pnl-input" dir="ltr" min="1"
                                                   name="sources[{{ $source['key'] }}][daily_cap]" value="{{ $source['daily_cap'] }}"
                                                   placeholder="{{ __('No limit') }}">
                                        </x-panel.field>
                                    </div>
                                </div>
                            @endforeach
                        </x-panel.form-section>
                    @endforeach
                    <x-panel.save-bar attached :more="false" />
                @endif
            </form>
            {{-- ── Section B: curve generator ── --}}
            <form id="curveApplyForm" action="{{ route('admin.level-curve-apply') }}" method="POST">
                @csrf
                <x-panel.form-section :title="__('Level curve generator')" icon="fa fa-line-chart" :description="__('Generate the XP thresholds of a whole level ladder — the preview updates live as you type')">
                    <x-panel.field :label="__('Level type')" for="curve_level_type">
                        <div class="pnl-selectwrap">
                            <select name="level_type" id="curve_level_type" class="pnl-select" required>
                                @foreach ($expTypes as $expType)
                                    <option value="{{ $expType['type'] }}" data-count="{{ $vipTypeCounts[$expType['type']] ?? 0 }}">
                                        {{ $expType['name'] }} ({{ trans_choice('{0} No levels|{1} One level|{2} Two levels|[3,10] :count levels|[11,*] :count levels', $vipTypeCounts[$expType['type']] ?? 0) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </x-panel.field>

                    <x-panel.field :label="__('Number of levels')" for="curve_levels_count">
                        <input type="number" name="levels_count" id="curve_levels_count" class="pnl-input" dir="ltr" min="1" max="500" required
                               value="{{ $vipTypeCounts[$expTypes[0]['type']] ?? 100 }}">
                    </x-panel.field>

                    <x-panel.field :label="__('XP of first level')" for="curve_first_exp">
                        <input type="number" name="first_exp" id="curve_first_exp" class="pnl-input" dir="ltr" min="1" required value="{{ \Modules\Levels\Services\LevelCurveService::DEFAULT_FIRST_EXP }}">
                    </x-panel.field>

                    <x-panel.field :label="__('XP of last level (coins)')" for="curve_last_exp" :hint="__('1 coin = 1 point. The levels in between are spread smoothly from the first to this one')">
                        <input type="number" name="last_exp" id="curve_last_exp" class="pnl-input" dir="ltr" min="1" max="{{ \Modules\Levels\Services\LevelCurveService::MAX_LAST_EXP }}" required value="{{ \Modules\Levels\Services\LevelCurveService::DEFAULT_LAST_EXP }}">
                    </x-panel.field>

                    <x-panel.alert tone="danger" class="span-2" id="curvePreviewError" hidden><span id="curvePreviewErrorText"></span></x-panel.alert>

                    {{-- Tells the admin, before Apply is even pressed, exactly what will
                         happen to levels beyond the entered count -- and whether Apply is
                         going to be rejected outright (levels_count shorter than the type's
                         actual row count is what silently broke this feature before). --}}
                    <x-panel.alert tone="info" class="span-2" id="curveTailWarning" hidden><span id="curveTailWarningText"></span></x-panel.alert>

                    <div id="curveStatsRow" class="pnl-field span-2" hidden><div class="pnl-stats">
                        <x-panel.stat-card :label="__('Last level costs')" value="—" value-id="curveStatLastCost" />
                        <x-panel.stat-card :label="__('Total to reach last level')" value="—" value-id="curveStatTotal" />
                        <x-panel.stat-card :label="__('Last level vs. first')" value="—" value-id="curveStatRatio" />
                    </div></div>
                </x-panel.form-section>

                <div id="curvePreviewWrap" hidden>
                    <x-panel.table :title="__('Curve preview')" icon="fa fa-table" density="compact" mobile="scroll">
                        <x-slot:toolbar><p class="pnl-hint" id="curvePreviewSummary"></p></x-slot:toolbar>
                        <table class="pnl-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Level') }}</th>
                                    <th>{{ __('Threshold') }}</th>
                                    <th>{{ __('Difference') }}</th>
                                </tr>
                            </thead>
                            <tbody id="curvePreviewRows"></tbody>
                        </table>
                        <x-slot:foot>
                            <x-panel.button type="button" variant="secondary" size="sm" id="curveShowAll" icon="fa fa-list" hidden>{{ __('Show all') }}</x-panel.button>
                        </x-slot:foot>
                    </x-panel.table>
                </div>

                <x-panel.save-bar attached :more="false" :submit="__('Apply to levels')" id="curveApplyBar" />
            </form>

            <script>
                (function () {
                    const form = document.getElementById('curveApplyForm');
                    const applyBtn = document.querySelector('#curveApplyBar button[type=submit]');
                    applyBtn.disabled = true;
                    const wrap = document.getElementById('curvePreviewWrap');
                    const rows = document.getElementById('curvePreviewRows');
                    const summary = document.getElementById('curvePreviewSummary');
                    const showAllBtn = document.getElementById('curveShowAll');
                    const errBox = document.getElementById('curvePreviewError');
                    const errText = document.getElementById('curvePreviewErrorText');
                    const tailWarning = document.getElementById('curveTailWarning');
                    const tailWarningIcon = tailWarning.querySelector('i');
                    const tailWarningText = document.getElementById('curveTailWarningText');
                    const statsRow = document.getElementById('curveStatsRow');
                    const statLastCost = document.getElementById('curveStatLastCost');
                    const statTotal = document.getElementById('curveStatTotal');
                    const statRatio = document.getElementById('curveStatRatio');

                    const typeSelect = document.getElementById('curve_level_type');
                    const levelsInput = document.getElementById('curve_levels_count');
                    const firstExpInput = document.getElementById('curve_first_exp');
                    const lastExpInput = document.getElementById('curve_last_exp');
                    if (!form || !lastExpInput) return;

                    const T = {
                        summary: @json(__(':levels levels — reaching level :last takes :coins coins in total')),
                        showAll: @json(__('Show all')),
                        showFewer: @json(__('Show fewer')),
                        previewFailed: @json(__('Preview failed')),
                        tail: @json(__('This will set the first :count level(s); the remaining :restcount level(s) (from level :taillevel) will keep their current values.')),
                        rejected: @json(__('This will be REJECTED: level :taillevel currently holds :tailvalue, which does not exceed the new curve last value :lastvalue. Increase the level count to :needcount to cover the whole ladder, or fix the conflicting rows in the levels grid first.')),
                        confirm: @json(__('This will overwrite the XP thresholds of the selected level type. Existing level images are kept. Continue?')),
                    };
                    const HEAD_ROWS = 10, TAIL_ROWS = 5;
                    let lastCurve = null, showAll = false;

                    // The field used to sit at a hardcoded default no matter which ladder was selected;
                    // selecting a type now fills levels_count with THAT type's actual current row count.
                    function syncLevelsCountFromType() {
                        const opt = typeSelect.options[typeSelect.selectedIndex];
                        const count = opt ? parseInt(opt.dataset.count, 10) : NaN;
                        if (Number.isFinite(count) && count > 0) levelsInput.value = count;
                    }

                    [levelsInput, firstExpInput, lastExpInput].forEach(function (el) { el.addEventListener('input', scheduleUpdate); });
                    typeSelect.addEventListener('change', function () { syncLevelsCountFromType(); scheduleUpdate(); });

                    // ── Live preview: the server (LevelCurveService) stays the single source of truth for the
                    // numbers — no duplicate math in JS, so the preview can never disagree with what Apply writes. ──
                    const THROTTLE_MS = 90;
                    let throttleTimer = null;
                    let lastFireAt = 0;
                    let inFlight = null;

                    function canPreview() {
                        const n = parseInt(levelsInput.value, 10);
                        const fe = parseInt(firstExpInput.value, 10);
                        const le = parseInt(lastExpInput.value, 10);
                        return Number.isFinite(n) && n >= 1 && n <= 500
                            && Number.isFinite(fe) && fe >= 1
                            && Number.isFinite(le) && le >= 1;
                    }

                    // the settings page renders every tab at once: the preview is asked for only while this tab is the open one
                    const tabRoot = document.getElementById('workSettings');
                    function tabIsOpen() {
                        return !!tabRoot && (tabRoot.classList.contains('active') || tabRoot.offsetParent !== null);
                    }
                    if (tabRoot) {
                        new MutationObserver(function () { if (tabIsOpen()) scheduleUpdate(); })
                            .observe(tabRoot, {attributes: true, attributeFilter: ['class']});
                    }

                    function hidePreview() {
                        wrap.hidden = true;
                        statsRow.hidden = true;
                        tailWarning.hidden = true;
                    }

                    function scheduleUpdate() {
                        clearTimeout(throttleTimer);
                        if (!tabIsOpen()) return;
                        if (!canPreview()) {
                            if (inFlight) { inFlight.abort(); inFlight = null; }
                            hidePreview();
                            errBox.hidden = true;
                            applyBtn.disabled = true;
                            return;
                        }
                        const elapsed = Date.now() - lastFireAt;
                        if (elapsed >= THROTTLE_MS) {
                            fireNow();
                        } else {
                            throttleTimer = setTimeout(fireNow, THROTTLE_MS - elapsed);
                        }
                    }

                    function fireNow() {
                        lastFireAt = Date.now();
                        if (inFlight) inFlight.abort();
                        const controller = new AbortController();
                        inFlight = controller;
                        applyBtn.disabled = true;

                        fetch("{{ route('admin.level-curve-preview') }}", {
                            method: 'POST',
                            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                            body: new FormData(form),
                            signal: controller.signal,
                        }).then(async r => {
                            const data = await r.json();
                            if (!r.ok || !data.curve) {
                                const msg = data.message || Object.values(data.errors || {}).flat().join(' — ') || T.previewFailed;
                                throw new Error(msg);
                            }
                            errBox.hidden = true;
                            lastCurve = data.curve;
                            renderCurve();
                            applyBtn.disabled = false;
                            renderTailWarning(data.tail);
                        }).catch(e => {
                            if (e.name === 'AbortError') return; // superseded by a newer value
                            hidePreview();
                            applyBtn.disabled = true;
                            errText.textContent = e.message;
                            errBox.hidden = false;
                        }).finally(() => {
                            if (inFlight === controller) inFlight = null;
                        });
                    }

                    // big figures read short (553B, 72M) and keep the exact number in their tooltip
                    function short(n) {
                        n = Number(n);
                        return n < 10000 ? n.toLocaleString('en-US') : new Intl.NumberFormat('en-US', {notation: 'compact', maximumFractionDigits: 1}).format(n);
                    }
                    function setFigure(el, text, exact) {
                        // a figure that reads left to right (×100K) stays that way inside a right to left page
                        el.textContent = '';
                        const figure = document.createElement('bdi');
                        figure.setAttribute('dir', 'ltr');
                        figure.textContent = text;
                        el.appendChild(figure);
                        if (exact === null) el.removeAttribute('title'); else el.title = exact;
                    }
                    function rowHtml(level, exp, prev) {
                        // the first level has nothing before it: its difference is a dash, not the whole threshold
                        const step = prev === null ? '—' : '+' + Number(exp - prev).toLocaleString('en-US');
                        return '<tr><td>' + level + '</td><td dir="ltr">' + Number(exp).toLocaleString('en-US') + '</td><td dir="ltr">' + step + '</td></tr>';
                    }

                    // a long ladder shows its first 10 and last 5 levels; "Show all" opens the rest
                    function renderCurve() {
                        const curve = lastCurve;
                        const levels = Object.keys(curve);
                        const collapse = levels.length > HEAD_ROWS + TAIL_ROWS && !showAll;
                        let html = '';
                        levels.forEach(function (level, idx) {
                            const prev = idx === 0 ? null : curve[levels[idx - 1]];
                            if (collapse && idx >= HEAD_ROWS && idx < levels.length - TAIL_ROWS) {
                                if (idx === HEAD_ROWS) html += '<tr><td colspan="3" class="pnl-hint">⋯</td></tr>';
                                return;
                            }
                            html += rowHtml(level, curve[level], prev);
                        });
                        rows.innerHTML = html;

                        const first = curve[levels[0]];
                        const last = curve[levels[levels.length - 1]];
                        const lastCost = levels.length > 1 ? (last - curve[levels[levels.length - 2]]) : last;

                        summary.textContent = T.summary.replace(':levels', levels.length).replace(':last', levels[levels.length - 1]).replace(':coins', Number(last).toLocaleString('en-US'));
                        wrap.hidden = false;

                        showAllBtn.hidden = levels.length <= HEAD_ROWS + TAIL_ROWS;
                        showAllBtn.querySelector('span').textContent = showAll ? T.showFewer : T.showAll;

                        setFigure(statLastCost, short(lastCost), Number(lastCost).toLocaleString('en-US'));
                        setFigure(statTotal, short(last), Number(last).toLocaleString('en-US'));
                        const ratio = first > 0 ? last / first : 0;
                        setFigure(statRatio, '×' + (ratio < 1000 ? Math.round(ratio).toLocaleString('en-US') : short(ratio)), null);
                        statsRow.hidden = false;
                    }

                    showAllBtn.addEventListener('click', function () {
                        showAll = !showAll;
                        if (lastCurve) renderCurve();
                    });

                    // Tells the admin BEFORE they press Apply what happens to any rows this curve does not reach (level > levels_count),
                    // and whether Apply is going to be rejected outright — exactly what LevelCurveService::apply() enforces server-side.
                    function renderTailWarning(tail) {
                        if (!tail || tail.tail_level === null || tail.tail_level === undefined) {
                            tailWarning.hidden = true;
                            tailWarning.classList.remove('pnl-alert--danger');
                            return;
                        }

                        const restCount = tail.existing_count - parseInt(levelsInput.value, 10);
                        let text = T.tail
                            .replace(':count', levelsInput.value)
                            .replace(':restcount', restCount)
                            .replace(':taillevel', tail.tail_level);

                        if (tail.will_reject) {
                            text += ' ' + T.rejected
                                .replace(':taillevel', tail.tail_level)
                                .replace(':tailvalue', Number(tail.tail_exp).toLocaleString())
                                .replace(':lastvalue', Number(tail.last_curve_value).toLocaleString())
                                .replace(':needcount', tail.existing_count);
                            tailWarningIcon.className = 'fas fa-ban';
                            tailWarning.classList.add('pnl-alert--danger');
                            applyBtn.disabled = true;
                        } else {
                            tailWarningIcon.className = 'fas fa-info-circle';
                            tailWarning.classList.remove('pnl-alert--danger');
                        }

                        tailWarningText.textContent = text;
                        tailWarning.hidden = false;
                    }

                    form.addEventListener('submit', function (e) {
                        if (applyBtn.disabled || !confirm(T.confirm)) e.preventDefault();
                    });

                    syncLevelsCountFromType();
                    scheduleUpdate();
                })();
            </script>

        </div>
</div>
