{{-- Settings > App colors (kit). The six colours the admin owns, in the light look, one form (PanelColorsController@update). Every other colour of
     the app, and the whole dark look, is computed from these six (App\Support\PanelPalette). The six, their labels and their defaults are the data file
     database/data/panel-colors.json (App\Support\PanelColors); this page holds no colour. The preview is only a sketch of the page, a card, the main button
     and the top bar, kept live by the script at the end. "Back to default" is its own form (a form cannot sit inside a form), reached by the button's form attribute. --}}
@php
    $colors = \App\Support\PanelColors::six();
    $roles = \App\Support\PanelColors::describe();
    $sent = (array) old('colors', []);
    $locked = \App\Http\Controllers\PanelColorsController::lockedMessage();
    $canEdit = $locked === null && ($admin = \Encore\Admin\Facades\Admin::user()) && ($admin->can('*') || $admin->can('edit-settings'));
@endphp
<div id="appColors" class="settings-section" data-app-colors>
    @if ($locked !== null)
        <x-panel.alert tone="warning" data-colors-locked>{{ $locked }}</x-panel.alert>
    @endif
    <form action="{{ route('admin.app-colors.update') }}" method="POST" data-colors-form>
        @csrf
        <x-panel.form-section id="colors-six" icon="fa fa-tint" :title="__('App colors')"
            :description="__('Six colors drive the whole app. Every other color, and the dark look, is worked out from them, and kept readable whatever you choose.')">
            <div class="span-2 pnl-actions">
                @if ($canEdit)
                    <button type="submit" form="colorsReset" class="pnl-btn pnl-btn--secondary pnl-btn--sm"><i class="fa fa-undo" aria-hidden="true"></i><span>{{ __('Back to default') }}</span></button>
                @endif
            </div>
            <div class="span-2 pnl-colors-preview" data-preview aria-label="{{ __('Preview') }}"
                style="background:var(--pv-background);color:var(--pv-text);border:1px solid var(--pv-text);border-radius:12px;padding:12px">
                <div style="background:var(--pv-header);color:var(--pv-on-header,var(--pv-text));padding:8px 12px;border-radius:8px 8px 0 0">{{ __('Top bar') }}</div>
                <div style="background:var(--pv-card);padding:12px;margin:8px 0;border-radius:8px">
                    <div>{{ __('Text') }}</div>
                    <span style="display:inline-block;margin-top:8px;padding:6px 14px;border-radius:8px;background:var(--pv-primary);color:var(--pv-on-primary,var(--pv-card))">{{ __('Button') }}</span>
                    <span style="display:inline-block;margin-top:8px;padding:6px 14px;border-radius:8px;border:2px solid var(--pv-secondary);color:var(--pv-secondary)">{{ __('Button') }}</span>
                </div>
            </div>
            <fieldset class="span-2" @disabled($locked !== null) style="display:contents">
            @foreach ($roles as $role => $meta)
                @php
                    $value = data_get($sent, $role, $colors[$role]);
                @endphp
                <x-panel.color-field :name="'colors[' . $role . ']'" :id="'color-' . $role" :label="__($meta['label'])" :hint="__($meta['hint'])" :value="$value" :contrast="false" :alpha="false" required data-role="{{ $role }}" />
            @endforeach
            </fieldset>
        </x-panel.form-section>
        @if ($canEdit)
            <x-panel.save-bar :more="false" :message="__('The dashboard changes at once. To see the new colors in the app, open the app and close it twice: the first time it fetches and saves them, the next time it applies them.')" attached />
        @endif
    </form>
    @if ($canEdit)
        <form id="colorsReset" action="{{ route('admin.app-colors.reset') }}" method="POST" onsubmit="return confirm(@js(__('Put the six colors back to their defaults?')))">
            @csrf
        </form>
    @endif
</div>
<script>
    (function () {
        var root = document.getElementById('appColors');
        if (!root) return;
        var box = root.querySelector('[data-preview]');
        // WCAG contrast of two #rrggbb colours: the sketch picks the text of a fill the way the app does, the one of the card, the text and the page colour that reads best on it
        function lum(hex) {
            return [1, 3, 5].reduce(function (sum, i, k) {
                var c = parseInt(hex.substr(i, 2), 16) / 255;
                return sum + [0.2126, 0.7152, 0.0722][k] * (c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4));
            }, 0);
        }
        function ratio(a, b) { var x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }
        function readsBest(fill, pool) {
            return pool.reduce(function (best, c) { return ratio(fill, c) > ratio(fill, best) ? c : best; }, pool[0]);
        }
        function paint() {
            var got = {};
            ['primary', 'secondary', 'background', 'card', 'text', 'header'].forEach(function (role) {
                var input = root.querySelector('input[data-role="' + role + '"], [data-role="' + role + '"] input[type=text]');
                var v = input ? input.value.trim() : '';
                if (box && /^#[0-9a-f]{6}$/i.test(v)) { box.style.setProperty('--pv-' + role, v); got[role] = v; }
            });
            var pool = ['card', 'text', 'background'].filter(function (role) { return got[role]; }).map(function (role) { return got[role]; });
            if (!box || !pool.length) return;
            if (got.primary) box.style.setProperty('--pv-on-primary', readsBest(got.primary, pool));
            if (got.header) box.style.setProperty('--pv-on-header', readsBest(got.header, pool));
        }
        paint();
        root.addEventListener('input', paint);
    })();
</script>
