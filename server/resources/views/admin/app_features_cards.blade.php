{{-- Unified App Features page: one grid, one card per
     feature, each carrying an instant AJAX switch. Two storage layers behind
     the cards:
       - settings-table keys the mobile app reads directly
         (VersionController::getSettingsArray) — toggle type "setting".
       - app_features flags gating mobile features via API middleware/services
         (appFeatureEnable / isEnable) — toggle type "feature".
     Features stored in BOTH layers render a single merged card
     whose setting toggle flips both layers server-side; it shows enabled only
     when both layers are on. Grouped app_features rows (AGGREGATE_FEATURES,
     e.g. the four event flags) render one card — toggle type "aggregate" —
     that flips every row in the group. Colors come from the central theme
     tokens so the page follows light/dark automatically. Card art comes as a
     resolved image_url from the controller (admin upload via getImagePath, or
     the packaged public/images/app_features asset via asset() as fallback);
     the icon variant shows only when neither exists. --}}

@php $dir = isRtl() ? 'rtl' : 'ltr'; @endphp

<div dir="{{ $dir }}">

    @if (\Encore\Admin\Facades\Admin::user() && (method_exists(\Encore\Admin\Facades\Admin::user(), 'isPlatformAdmin') ? \Encore\Admin\Facades\Admin::user()->isPlatformAdmin() : \Encore\Admin\Facades\Admin::user()->can('*')))
        <div class="text-right" style="margin-bottom:12px">
            <a class="btn btn-primary" href="{{ admin_url('artisan-runner') }}">
                <i class="fa fa-terminal"></i> {{ __('Server Artisan Console') }}
            </a>
        </div>
    @endif

    <x-panel.card :title="__('App Features')" :subtitle="__('Turning a switch off hides the feature from the app and from the control panel immediately; its data stays stored.')" icon="fa fa-sliders" class="af-section">

        <div class="af-cards-grid">
            @forelse ($cards as $card)
                @php
                    $feature = $card['feature'];

                    if ($card['label']) {
                        $title = __($card['label']);
                        $desc = null;
                    } else {
                        // the name from the feature's own lang files; the stored row (English `name`, Arabic `name_ar`) only when the feature has none
                        $title = $card['name'] ?? (string) \App\Support\LocalizedText::of($feature, 'name', null, 'en');
                        $desc = (string) \App\Support\LocalizedText::of($feature, 'description', null, 'en');
                    }

                    $imagePath = $card['image_url'] ?? null;
                    $hasImage = isImageExists($imagePath);
                @endphp

                <div class="af-card {{ $hasImage ? '' : 'af-card--switch' }} {{ $card['enabled'] ? '' : 'af-card--off' }}" data-card>
                    @if ($hasImage)
                        <div class="af-card__media">
                            <img src="{{ $imagePath }}" alt="{{ $title }}">
                            <x-panel.badge :tone="$card['enabled'] ? 'success' : 'neutral'" variant="corner" data-status-chip>{{ $card['enabled'] ? __('open') : __('close') }}</x-panel.badge>
                        </div>
                        <div class="af-card__body">
                            <h3 class="af-card__title">{{ $title }}</h3>
                            @if ($desc)
                                <p class="af-card__desc">{{ $desc }}</p>
                            @endif
                            @if (! empty($card['note']))
                                <p class="af-card__note" data-card-note>{{ $card['note'] }}</p>
                            @endif
                            <x-panel.badge class="af-card__slug">{{ $card['slug'] }}</x-panel.badge>
                            @include('admin.partials.app-feature-services', ['services' => $card['services'] ?? []])
                        </div>
                    @else
                        <div class="af-card__body">
                            <span class="af-card__icon"><i class="fa {{ $card['icon'] ?: 'fa-puzzle-piece' }}"></i></span>
                            <div class="af-card__text">
                                <h3 class="af-card__title">{{ $title }}</h3>
                                @if ($desc)
                                    <p class="af-card__desc">{{ $desc }}</p>
                                @endif
                                @if (! empty($card['note']))
                                    <p class="af-card__note" data-card-note>{{ $card['note'] }}</p>
                                @endif
                                <x-panel.badge class="af-card__slug">{{ $card['slug'] }}</x-panel.badge>
                                @include('admin.partials.app-feature-services', ['services' => $card['services'] ?? []])
                            </div>
                        </div>
                    @endif
                    <div class="af-card__footer">
                        <span class="af-card__state-label" data-state-label>
                            {{ $card['enabled'] ? __('Enabled') : __('Disabled') }}
                        </span>
                        <label class="af-switch">
                            @if ($card['toggle'] === 'setting')
                                <input type="checkbox" {{ $card['enabled'] ? 'checked' : '' }}
                                       data-af-toggle="setting" data-key="{{ $card['key'] }}">
                            @elseif ($card['toggle'] === 'aggregate')
                                <input type="checkbox" {{ $card['enabled'] ? 'checked' : '' }}
                                       data-af-toggle="aggregate" data-group="{{ $card['key'] }}">
                            @else
                                <input type="checkbox" {{ $card['enabled'] ? 'checked' : '' }}
                                       data-af-toggle="feature" data-id="{{ $card['key'] }}">
                            @endif
                            <span class="af-switch__slider"></span>
                        </label>
                    </div>
                </div>
            @empty
                <x-panel.empty :title="__('No data')" icon="fa fa-sliders" />
            @endforelse
        </div>
    </x-panel.card>

</div>

<script>
    (function () {
        var LABEL_ON = @json(__('Enabled'));
        var LABEL_OFF = @json(__('Disabled'));
        var CHIP_ON = @json(__('open'));
        var CHIP_OFF = @json(__('close'));
        var URLS = {
            feature: "{{ url('admin/app-features/toggle-status') }}",
            setting: "{{ url('admin/app-features/toggle-setting') }}",
            aggregate: "{{ url('admin/app-features/toggle-aggregate') }}"
        };

        function paint(input, on) {
            var card = input.closest('[data-card]');
            if (!card) return;
            card.classList.toggle('af-card--off', !on);
            var label = card.querySelector('[data-state-label]');
            if (label) label.textContent = on ? LABEL_ON : LABEL_OFF;
            var chip = card.querySelector('[data-status-chip]');
            if (chip) {
                chip.textContent = on ? CHIP_ON : CHIP_OFF;
                chip.classList.toggle('pnl-badge--success', on);
                chip.classList.toggle('pnl-badge--neutral', !on);
            }
        }

        function bind() {
            document.querySelectorAll('[data-af-toggle]').forEach(function (input) {
                if (input.dataset.afBound) return;
                input.dataset.afBound = '1';

                input.addEventListener('change', function () {
                    var on = input.checked;
                    var type = input.dataset.afToggle;
                    var payload = { _token: LA.token };

                    if (type === 'feature') {
                        payload.id = input.dataset.id;
                        payload.status = on ? 1 : 0;
                    } else if (type === 'aggregate') {
                        payload.group = input.dataset.group;
                        payload.status = on ? 1 : 0;
                    } else {
                        payload.key = input.dataset.key;
                        payload.value = on ? 1 : 0;
                    }

                    input.disabled = true;

                    var body = new URLSearchParams();
                    Object.keys(payload).forEach(function (k) { body.set(k, payload[k]); });
                    fetch(URLS[type], {
                        method: 'POST', credentials: 'same-origin', body: body,
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': LA.token, 'Accept': 'application/json' }
                    })
                        .then(function (r) { if (!r.ok) { throw r; } return r.json(); })
                        .then(function (res) {
                            paint(input, on);
                            if (typeof toastr !== 'undefined') {
                                toastr.success(res.message || @json(__('Settings updated successfully!')));
                            }
                        })
                        .catch(function () {
                            input.checked = !on; // revert
                            if (typeof toastr !== 'undefined') {
                                toastr.error(@json(__('Something went wrong')));
                            }
                        })
                        .finally(function () {
                            input.disabled = false;
                        });
                });
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bind);
        } else {
            bind();
        }
    })();
</script>