{{-- Settings > App Appearance (kit). Three forms: the login background video and the loading icon save on their own,
     the rest is one form (SettingsController@updateAppConfig): the layout, the three surfaces that take a colour, a ramp or an image (page, top
     band, bottom bar), what each look restyles (the bottom bar's icons are Settings > App icons). The colours of the app itself are not here: they are Settings > App
     colors. The options are App\Admin\Support\AppAppearanceOptions; the script at the end drives the stops and the previews. --}}
@php
    $loginVideo = \App\Support\LoginBackgroundVideo::payload()['login_background_video'];
    $loader = \App\Support\BrandLoader::payload()['branding']['loader'];

@endphp
<div id="appSettings" class="settings-section" data-app-appearance>
    {{-- the login screen's background video: its own forms (the big form below cannot hold them) --}}
    <x-panel.form-section id="loginVideoSection" :title="__('Login background video')" :description="__('Plays behind the login screen. MP4 only, up to 10 MB.')">
        @if ($loginVideo)
            <div class="span-2 pnl-actions">
                <video class="pnl-media" src="{{ $loginVideo }}" muted loop playsinline controls preload="metadata"></video>
                <form action="{{ route('admin.app-config.login-video.destroy') }}" method="POST">
                    @csrf
                    <button type="submit" class="pnl-btn pnl-btn--secondary pnl-btn--sm"><i class="fa fa-trash-o" aria-hidden="true"></i><span>{{ __('Remove video') }}</span></button>
                </form>
            </div>
        @endif
        <form action="{{ route('admin.app-config.login-video.store') }}" method="POST" enctype="multipart/form-data" class="span-2 pnl-form">
            @csrf
            <x-panel.file-field name="login_background_video" id="login_background_video" accept="video/mp4" :max="10 * 1024 * 1024" required />
            <div class="pnl-actions"><button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-upload" aria-hidden="true"></i><span>{{ __('Upload') }}</span></button></div>
        </form>
    </x-panel.form-section>

    {{-- the app's loading icon (branding.loader): its own form, like the video --}}
    <form action="{{ route('admin.app-config.loader.store') }}" method="POST" enctype="multipart/form-data" data-loader-form>
        @csrf
        <x-panel.form-section id="loaderIconSection" :title="__('Loading icon')" :description="__('Shown while the app loads. Default, Lottie JSON, GIF, WebP or a PNG that spins, up to 300 KB.')">
            <x-panel.choices class="span-2" name="loader_type" :value="$loader['type']" :options="['default' => __('Default'), 'lottie' => __('Lottie (JSON)'), 'gif' => 'GIF', 'webp' => 'WebP', 'png' => __('PNG (spins)')]" />
            <x-panel.file-field class="span-2" name="loader_file" id="loaderFile" accept=".json,application/json,image/gif,image/webp,image/png" :max="300 * 1024" :image="in_array($loader['type'], ['gif', 'webp', 'png'], true)"
                :files="$loader['url'] ? [$loader['url']] : []" />
            <x-panel.switch-item id="loaderTintOn" :label="__('Tint (optional)')" :checked="$loader['tint'] !== null" />
            <x-panel.color-field name="loader_tint" :value="$loader['tint'] ?? \App\Support\PanelTheme::textOnFill()['light']" :contrast="false" :label-for="__('Tint (optional)')" data-loader-tint />
            <x-panel.field :label="__('Seconds per turn (PNG)')" for="loaderSpin">
                <input type="number" id="loaderSpin" name="loader_spin" min="0.5" max="3" step="0.1" value="{{ $loader['spin_seconds'] }}" class="pnl-input" dir="ltr">
            </x-panel.field>
            <div class="span-2 pnl-actions"><button type="submit" class="pnl-btn pnl-btn--primary"><i class="fa fa-check" aria-hidden="true"></i><span>{{ __('Save') }}</span></button></div>
        </x-panel.form-section>
    </form>

    <form action="{{ route('admin.app-config.update') }}" method="POST" enctype="multipart/form-data" data-appearance-form>
        @csrf
        {{-- what a feature adds to the appearance form: inside this form, so it saves with it --}}
        @foreach (collect(\App\Admin\Support\PanelSlots::all('appearance.section'))->filter(fn ($s) => ! isset($s['visible']) || ($s['visible'])())->sortBy(fn ($s) => $s['order'] ?? 100) as $appearanceSection)
            @include($appearanceSection['view'], ['settings' => $settings])
        @endforeach

        <x-panel.save-bar attached :more="false" />
    </form>
</div>
<script>
    (function () {
        // App Appearance: the loading icon's controls. Everything is found from #appSettings (a pjax visit swaps it in again, with new
        // listeners on the new node).
        function run() {
            var root = document.getElementById('appSettings');
            if (!root || root.hasAttribute('data-ready')) return;
            root.setAttribute('data-ready', '');

            // the loading icon: a file for every kind but the default, a tint only when switched on, the seconds for a spinning PNG
            var loader = root.querySelector('[data-loader-form]');
            function syncLoader() {
                var chosen = loader.querySelector('input[name="loader_type"]:checked'), type = chosen ? chosen.value : 'default';
                var tintOn = loader.querySelector('#loaderTintOn');
                loader.querySelector('#loaderFile').disabled = type === 'default';
                tintOn.disabled = type === 'default';
                loader.querySelectorAll('[data-loader-tint] input').forEach(function (i) { i.disabled = type === 'default' || !tintOn.checked; });
                loader.querySelector('#loaderSpin').disabled = type !== 'png';
            }
            loader.addEventListener('change', syncLoader);
            syncLoader();
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
    })();
</script>
