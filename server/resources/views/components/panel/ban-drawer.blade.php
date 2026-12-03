@props(['lookupUrl', 'submitUrl', 'actionClass'])
@php
    use App\Enums\BanRestriction;
    use App\Support\BanReasonTemplates;

    // the base knows two bans (the account, the device); every other kind is a restriction an installed feature registered (BanRestrictions)
    $__types = array_merge([
        ['key' => 'normal', 'group' => 'full', 'icon' => 'fa-user-times', 'label' => __('Account ban'), 'help' => __('Blocks the whole account from signing in.')],
        ['key' => 'device', 'group' => 'full', 'icon' => 'fa-mobile', 'label' => __('Device ban'), 'help' => __('This phone cannot sign in again, with any account.')],
    ], array_map(fn ($t) => $t + ['group' => 'restriction'], \App\Support\BanRestrictions::formTypes()));
    $__presets = [
        ['value' => '1h', 'hours' => 1, 'label' => __('1 hour')],
        ['value' => '6h', 'hours' => 6, 'label' => __('6 hours')],
        ['value' => '1d', 'hours' => 24, 'label' => __('1 day')],
        ['value' => '3d', 'hours' => 72, 'label' => __('3 days')],
        ['value' => '1w', 'hours' => 168, 'label' => __('1 week')],
        ['value' => '1m', 'hours' => 720, 'label' => __('1 month')],
        ['value' => 'permanent', 'hours' => 0, 'label' => __('Permanent')],
    ];
    $__templates = collect(BanReasonTemplates::all())->map(fn ($t, $k) => ['key' => $k, 'label' => __($t['label']), 'text' => __($t['text'])])->values();
    $__i18n = [
        'restricted' => __('api.ban_restricted'),
        'restrictedPermanent' => __('api.ban_restricted_permanent'),
        'accountPermanent' => __('api.ban_account_permanent'),
        'accountUntil' => __('api.ban_account_until'),
        'reasonLine' => __('api.ban_reason'),
        'support' => __('api.ban_contact_support'),
        'endsOn' => __('Ends on :date'),
        'never' => __('Never ends'),
        'noUser' => __('No user found'),
        'pickUser' => __('Pick a user first'),
        'chooseType' => __('Choose what the ban covers'),
        'chooseDuration' => __('Choose a ban duration'),
        'tooBig' => __('The file is larger than 5MB'),
        'failed' => __('Could not send the ban'),
        'activeBans' => __('Active bans on this user'),
    ];
@endphp
<span id="bnd-root" class="bnd-root" data-lookup="{{ $lookupUrl }}" data-submit="{{ $submitUrl }}" data-action="{{ $actionClass }}">
    <x-panel.button variant="danger" size="sm" icon="fa fa-ban" id="bnd-open" data-drawer="bnd-drawer">{{ __('New ban') }}</x-panel.button>
    <x-panel.drawer id="bnd-drawer" :title="__('Ban a user')">
            <div class="bnd-form">
                <section>
                    <div class="bnd-step">1 &middot; {{ __('User') }}</div>
                    <div id="bnd-search">
                        <input type="search" class="bnd-input" id="bnd-q" maxlength="100" autocomplete="off" placeholder="{{ __('Search by name or ID') }}" aria-label="{{ __('Search by name or ID') }}">
                        <ul class="bnd-results" id="bnd-results" hidden></ul>
                    </div>
                    <div class="bnd-target" id="bnd-target" hidden>
                        <span class="pnl-av" id="bnd-t-av" aria-hidden="true"></span>
                        <div class="bnd-t-text"><b id="bnd-t-name"></b><div class="ids" id="bnd-t-ids"></div><div class="bnd-t-active" id="bnd-t-active"></div></div>
                        <x-panel.button size="sm" id="bnd-change">{{ __('Change user') }}</x-panel.button>
                    </div>
                </section>
                <section>
                    <div class="bnd-step">2 &middot; {{ __('Type') }} <small>{{ __('You can pick more than one') }}</small></div>
                    @foreach (['full' => __('Full ban'), 'restriction' => __('Custom ban')] as $__group => $__groupLabel)
                        @continue(! array_filter($__types, fn ($t) => $t['group'] === $__group))
                        <div class="bnd-group">{{ $__groupLabel }}</div>
                        <div class="bnd-cards">
                            @foreach (array_filter($__types, fn ($t) => $t['group'] === $__group) as $__t)
                                <button type="button" class="bnd-card {{ $__group === 'full' ? 'bnd-card--full' : '' }}" data-type="{{ $__t['key'] }}" data-group="{{ $__group }}" aria-pressed="false">
                                    <span class="ic"><i class="fa {{ $__t['icon'] }}" aria-hidden="true"></i></span>
                                    <span><b>{{ $__t['label'] }}</b><small>{{ $__t['help'] }}</small></span>
                                </button>
                            @endforeach
                        </div>
                    @endforeach
                </section>
                <section>
                    <div class="bnd-step">3 &middot; {{ __('duration') }}</div>
                    <div class="bnd-presets" id="bnd-presets">
                        @foreach ($__presets as $__p)
                            <button type="button" class="bnd-preset {{ $__p['value'] === 'permanent' ? 'bnd-preset--perm' : '' }}" data-duration="{{ $__p['value'] }}" data-hours="{{ $__p['hours'] }}" aria-pressed="false">{{ $__p['label'] }}</button>
                        @endforeach
                        <button type="button" class="bnd-preset" data-duration="custom" aria-pressed="false">{{ __('Custom') }}</button>
                    </div>
                    <div class="bnd-custom" id="bnd-custom">
                        <input type="number" class="bnd-input" id="bnd-c-num" min="1" max="365" value="1" aria-label="{{ __('duration') }}">
                        <select class="bnd-input" id="bnd-c-unit" aria-label="{{ __('duration') }}">
                            <option value="1">{{ __('Hours') }}</option>
                            <option value="24" selected>{{ __('Days') }}</option>
                        </select>
                    </div>
                    <div class="bnd-ends" id="bnd-ends" aria-live="polite"></div>
                </section>
                <section>
                    <div class="bnd-step">4 &middot; {{ __('reason') }}</div>
                    <div class="bnd-tpls" role="group" aria-label="{{ __('Reason templates') }}">
                        @foreach ($__templates as $__tpl)
                            <button type="button" class="bnd-tpl" data-text="{{ $__tpl['text'] }}">{{ $__tpl['label'] }}</button>
                        @endforeach
                    </div>
                    <label class="bnd-lbl" for="bnd-reason">{{ __('Ban reason') }}</label>
                    <textarea class="bnd-input" id="bnd-reason" maxlength="255"></textarea>
                    <label class="bnd-lbl" for="bnd-note">{{ __('Internal note (staff only)') }}</label>
                    <textarea class="bnd-input" id="bnd-note" maxlength="500"></textarea>
                </section>
                <section>
                    <div class="bnd-step">5 &middot; {{ __('Evidence') }} <small>{{ __('Optional, PNG or JPG up to 5MB') }}</small></div>
                    <input type="file" class="bnd-input" id="bnd-img" accept="image/png,image/jpeg" aria-label="{{ __('Choose file') }}">
                </section>
            </div>
            <details class="bnd-prev">
                <summary class="bnd-step">{{ __('What the user will see') }}</summary>
                <div class="bnd-phone" id="bnd-phone" aria-live="polite">
                    <div class="ring"><i class="fa fa-ban" aria-hidden="true"></i></div>
                    <div id="bnd-ptext"></div>
                </div>
            </details>
            <div class="bnd-warn">{{ __('The ban applies immediately and is logged under your name.') }}<div class="bnd-err" id="bnd-err" role="alert"></div></div>
        <x-slot:foot>
            <div class="pnl-actions">
                <x-panel.button id="bnd-cancel" data-drawer-close>{{ __('Cancel') }}</x-panel.button>
                <x-panel.button variant="danger" id="bnd-confirm">{{ __('Confirm ban') }}</x-panel.button>
            </div>
        </x-slot:foot>
    </x-panel.drawer>
</span>
<script>
(function () {
    var root = document.getElementById('bnd-root');
    if (!root) return;
    // A fixed overlay breaks under a transformed ancestor: host the drawer on <body>, once per page load (a pjax reload brings a new one).
    // The drawer is still inside the root only on the first run of this markup: a second run of the same script (a re-executed fragment) has nothing to host and must not bind twice.
    var host = root.querySelector('#bnd-drawer');
    if (!host) return;
    document.querySelectorAll('body > #bnd-drawer').forEach(function (old) { old.remove(); });
    document.body.appendChild(host);
    var T = {!! \Illuminate\Support\Js::from($__i18n) !!};
    var restrictionLabels = {!! \Illuminate\Support\Js::from(collect($__types)->where('group', 'restriction')->mapWithKeys(fn ($t) => [$t['key'] => $t['label']])->all()) !!};
    var locale = {!! \Illuminate\Support\Js::from(app()->getLocale()) !!};
    var rtl = {!! \Illuminate\Support\Js::from(isRtl()) !!};
    var byId = function (id) { return document.getElementById(id); };
    var state = { user: null, types: {}, duration: null, hours: null, timer: null };

    function fill(tpl, vars) { return tpl.replace(/:(\w+)/g, function (m, k) { return vars[k] !== undefined ? vars[k] : m; }); }
    // the kit opens the drawer from [data-drawer]; closing from here is the same click the Cancel button makes
    function close() { byId('bnd-cancel').click(); }
    function currentHours() {
        if (state.duration === 'custom') {
            var n = parseInt(byId('bnd-c-num').value, 10), u = parseInt(byId('bnd-c-unit').value, 10);
            return isNaN(n) || n < 1 ? null : Math.min(n * u, 8760);
        }
        return state.hours;
    }
    function untilText() {
        var h = currentHours();
        if (state.duration === null) return '';
        if (state.duration === 'permanent') return T.never;
        if (h === null) return '';
        var d = new Date(Date.now() + h * 3600000);
        return d.toLocaleString(locale);
    }
    function render() {
        var ends = untilText();
        byId('bnd-ends').textContent = state.duration === null ? '' : (state.duration === 'permanent' ? T.never : fill(T.endsOn, { date: ends }));
        var full = state.types.normal || state.types.device;
        var parts = Object.keys(state.types).filter(function (k) { return k !== 'normal' && k !== 'device'; });
        var reason = byId('bnd-reason').value;
        var box = byId('bnd-ptext'); box.textContent = '';
        function line(text) { var p = document.createElement('p'); p.textContent = text; box.appendChild(p); }
        byId('bnd-phone').classList.toggle('bnd-phone--part', !full && parts.length > 0);
        if (full) {
            line(state.duration === 'permanent' || state.duration === null ? T.accountPermanent : fill(T.accountUntil, { until: ends }));
            if (reason) line(fill(T.reasonLine, { reason: reason }));
            line(T.support);
        } else {
            parts.forEach(function (k) {
                var what = restrictionLabels[k];
                line(state.duration === 'permanent' || state.duration === null
                    ? fill(T.restrictedPermanent, { what: what, reason: reason })
                    : fill(T.restricted, { what: what, until: ends, reason: reason }));
            });
        }
    }
    // the kit's avatar: the picture when there is one, otherwise the first letter of the name
    function fillAvatar(el, u) {
        el.textContent = '';
        if (u.avatar) { var img = document.createElement('img'); img.alt = ''; img.src = u.avatar; el.appendChild(img); }
        else {
            var name = (u.name || '?').trim(), h = 0;
            for (var i = 0; i < name.length; i++) { h += name.charCodeAt(i); }
            el.textContent = (name.charAt(0) || '?').toUpperCase();
            el.className = el.className.replace(/ ?pnl-av--c\d/, '') + ' pnl-av--c' + (1 + h % 8);
        }
    }
    function setUser(u) {
        state.user = u;
        byId('bnd-search').hidden = !!u; byId('bnd-target').hidden = !u; byId('bnd-results').hidden = true;
        if (!u) return;
        fillAvatar(byId('bnd-t-av'), u);
        byId('bnd-t-name').textContent = u.name || '';
        byId('bnd-t-ids').setAttribute('dir', 'auto'); byId('bnd-t-ids').textContent = 'ID: ' + u.uid;   // dir=auto: the label decides, so Arabic never turns it into '603 :ID'
        byId('bnd-t-active').textContent = u.active_bans > 0 ? T.activeBans + ': ' + u.active_bans : '';
    }
    function search() {
        var q = byId('bnd-q').value.trim(), list = byId('bnd-results');
        if (q.length < 2) { list.hidden = true; return; }
        fetch(root.dataset.lookup + '?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : { data: [] }; })
            .then(function (res) {
                list.textContent = '';
                (res.data || []).forEach(function (u) {
                    var li = document.createElement('li'), b = document.createElement('button'), av = document.createElement('span'), nm = document.createElement('span'), ids = document.createElement('span');
                    b.type = 'button'; av.className = 'pnl-av pnl-av--xs'; fillAvatar(av, u);
                    nm.textContent = u.name || ''; ids.className = 'ids'; ids.textContent = u.uid;
                    b.appendChild(av); b.appendChild(nm); b.appendChild(ids);
                    b.addEventListener('click', function () { setUser(u); });
                    li.appendChild(b); list.appendChild(li);
                });
                if (!(res.data || []).length) { var li = document.createElement('li'); li.className = 'bnd-empty'; li.textContent = T.noUser; list.appendChild(li); }
                list.hidden = false;
            });
    }
    function plain(html) { return new DOMParser().parseFromString(String(html), 'text/html').body.textContent; }
    function fail(msg) { byId('bnd-err').textContent = msg; }

    byId('bnd-q').addEventListener('input', function () { clearTimeout(state.timer); state.timer = setTimeout(search, 250); });
    byId('bnd-change').addEventListener('click', function () { setUser(null); byId('bnd-q').focus(); });
    host.querySelectorAll('.bnd-card').forEach(function (c) {
        c.addEventListener('click', function () {
            var k = c.dataset.type, on = !state.types[k];
            if (on) state.types[k] = true; else delete state.types[k];
            c.setAttribute('aria-pressed', on ? 'true' : 'false'); render();
        });
    });
    host.querySelectorAll('#bnd-presets .bnd-preset').forEach(function (c) {
        c.addEventListener('click', function () {
            host.querySelectorAll('#bnd-presets .bnd-preset').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
            c.setAttribute('aria-pressed', 'true');
            state.duration = c.dataset.duration;
            state.hours = c.dataset.hours === undefined ? null : parseInt(c.dataset.hours, 10);
            byId('bnd-custom').classList.toggle('is-on', state.duration === 'custom'); render();
        });
    });
    ['bnd-c-num', 'bnd-c-unit', 'bnd-reason'].forEach(function (id) { byId(id).addEventListener('input', render); });
    host.querySelectorAll('.bnd-tpl').forEach(function (b) {
        b.addEventListener('click', function () { byId('bnd-reason').value = b.dataset.text; render(); });
    });
    byId('bnd-img').addEventListener('change', function () {
        var f = this.files && this.files[0];
        if (f && f.size > 5 * 1024 * 1024) { this.value = ''; fail(T.tooBig); } else { fail(''); }
    });
    byId('bnd-confirm').addEventListener('click', function () {
        fail('');
        if (!state.user) return fail(T.pickUser);
        if (!Object.keys(state.types).length) return fail(T.chooseType);
        if (state.duration === null || (state.duration === 'custom' && currentHours() === null)) return fail(T.chooseDuration);
        var fd = new FormData();
        fd.append('_token', LA.token);
        fd.append('_action', root.dataset.action);
        fd.append('uid', state.user.id);
        fd.append('duration', state.duration);
        if (state.duration === 'custom') fd.append('custom_hours', currentHours());
        fd.append('description', byId('bnd-reason').value);
        fd.append('internal_note', byId('bnd-note').value);
        Object.keys(state.types).forEach(function (k) { fd.append(k === 'normal' || k === 'device' ? 'type[]' : 'restrictions[]', k); });
        if (byId('bnd-img').files[0]) fd.append('img', byId('bnd-img').files[0]);
        var btn = byId('bnd-confirm'); btn.disabled = true;
        fetch(root.dataset.submit, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
            .then(function (res) {
                btn.disabled = false;
                var tt = res.body && res.body.toastr;
                if (res.ok && res.body && res.body.status === true) { close(); if (window.toastr) toastr[(tt && tt.type) || 'success'](plain(tt && tt.content ? tt.content : '')); jQuery.admin.reload(); return; }
                var msg = (tt && tt.content) || (res.body && res.body.message) || T.failed;
                fail(plain(msg));
            })
            .catch(function () { btn.disabled = false; fail(T.failed); });
    });
    render();
})();
</script>
