<script>
    window.PUSHER_CONFIG = @json(['key' => \App\Services\RealtimeGate::publicConfig()['pusher_key'], 'options' => ['cluster' => \App\Services\RealtimeGate::publicConfig()['pusher_cluster'], 'useTLS' => true]]);
    window.ADMIN_TYPE = @json(Auth::user()->type);
    window.ADMIN_ID = @json(Auth::user()->id);
    window.firebaseConfig = @json(\App\Services\Notifications\AdminWebPush::browserConfig());
    window.ADMIN_ID = @json(Auth::user()->id);

</script>


<meta name="csrf-token" content="{{ csrf_token() }}">

<script>
    // Setup CSRF token for all AJAX requests (required for Octane)
    (function() {
        var token = document.querySelector('meta[name="csrf-token"]');
        if (token) {
            window.Laravel = { csrfToken: token.content };
            
            // Setup jQuery AJAX defaults
            if (typeof $ !== 'undefined') {
                $.ajaxSetup({
                    headers: {
                        'X-CSRF-TOKEN': token.content
                    }
                });
            }
            
            // Also setup when jQuery loads later
            document.addEventListener('DOMContentLoaded', function() {
                if (typeof $ !== 'undefined' || typeof jQuery !== 'undefined') {
                    ($ || jQuery).ajaxSetup({
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        }
                    });
                }
            });
        }
    })();
</script>

<header class="main-header">
    <a href="{{ admin_url('/') }}" class="menu-link logo">
        <div class="logo-icon">
            @php
                $logo   = getAppLogo();
                $locale = $lang ?? app()->getLocale();
                $appName = $locale == 'ar'
                    ? Cache::get('app_title_ar')
                    : Cache::get('app_title_en');
                $appName = $appName ?: \App\Services\SettingsService::brandName();
            @endphp

            @if(!empty($logo) && ! str_contains($logo, 'brand-placeholder'))
                <img src="{{ $logo }}"
                     alt="{{ $appName }}">
            @else
                <span class="logo-letter">
                {{ strtoupper(substr($appName, 0, 1)) }}
            </span>
            @endif
        </div>
        <span class="logo-name">{{ $appName }}</span>
    </a>

    <nav class="navbar navbar-static-top" role="navigation">

        <a href="#" class="sidebar-toggle" data-toggle="offcanvas" role="button">
            <span class="sr-only">{{ __('Toggle navigation') }}</span>
        </a>

        @include('admin::partials.header-slot', ['area' => 'left'])

        <ul class="nav navbar-nav navbar-left-nav">
            {!! Admin::getNavbar()->render('left') !!}
        </ul>

        <div class="navbar-custom-menu">

            @include('admin::partials.header-slot', ['area' => 'flag'])

            <ul class="nav navbar-nav">

                <li>
                    <button type="button" id="theme-toggle-btn" title="{{ __('Toggle theme') }}" aria-label="{{ __('Toggle theme') }}">
                        <i class="fa fa-moon-o tt-moon" aria-hidden="true"></i><i class="fa fa-sun-o tt-sun" aria-hidden="true"></i>
                    </button>
                </li>

                {{-- shown by the kit's script only where the browser can do it (not on an iPhone) --}}
                <li id="fullscreen-item" hidden>
                    <button type="button" id="fullscreen-btn" data-fullscreen-toggle data-title-enter="{{ __('Full screen') }}" data-title-exit="{{ __('Exit full screen') }}" title="{{ __('Full screen') }}" aria-label="{{ __('Full screen') }}">
                        <i class="fa fa-expand fs-enter" aria-hidden="true"></i><i class="fa fa-compress fs-exit" aria-hidden="true"></i>
                    </button>
                </li>

                @php
                        $admin = Auth::user();

                        // The platform panel's notification bell. The condition was
                        // `empty($admin->type)` -- a state no panel account is ever in:
                        // EncorUsersController:228 stamps every account it creates with
                        // type='employee', a migration backfilled the
                        // bootstrap admin, and AuthenticateWeb::normaliseType() reads the
                        // remaining legacy NULLs as 'employee' too. So the bell rendered
                        // for nobody while SendFirebaseNotificationsToAdmins kept pushing
                        // to `type = 'employee'`, and it read as "never built".
                        // Asked of the routing registry, never spelled out here.
                        $isAdminPanelActor = \App\Http\Middleware\AuthenticateWeb::panelOwnsType('admin', $admin->type);
                    @endphp

                    @if ($isAdminPanelActor)
                        @include('admin.notifications.admin')
                    @endif

                @include('admin::partials.header-slot', ['area' => 'bell'])
                {!! Admin::getNavbar()->render() !!}

                <li class="dropdown user user-menu">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                        {!! adminAvatarTag(Admin::user()->image, Admin::user()->name, Admin::user()->email, 'user-image') !!}
                        <span class="hidden-xs">{{ Admin::user()->name ?? Admin::user()->email }}</span>
                    </a>
                    <ul class="dropdown-menu">
                        <li class="user-header">
                            {!! adminAvatarTag(Admin::user()->image, Admin::user()->name, Admin::user()->email, 'img-circle') !!}
                            <p>
                                {{ Admin::user()->name }}
                                <small>{{ __('Member since :date', ['date' => Admin::user()->created_at]) }}</small>
                            </p>
                        </li>
                        <li class="user-footer">
                            <div class="pull-left">
                                @if ($panelSettingsUrl = \App\Http\Middleware\AuthenticateWeb::panelUrlFor(Admin::user()->type, 'settings_path'))
                                    <a href="{{ $panelSettingsUrl }}"
                                       class="pnl-btn pnl-btn--secondary">{{ __('My Account') }}</a>
                                @else
                                    <a href="{{ admin_url('auth/setting') }}"
                                       class="pnl-btn pnl-btn--secondary">{{ __('My Account') }}</a>
                                @endif
                            </div>
                            <div class="pull-right">
                                @if ($panelLogoutUrl = \App\Http\Middleware\AuthenticateWeb::panelUrlFor(Admin::user()->type, 'logout_path'))
                                    <a href="{{ $panelLogoutUrl }}"
                                       class="pnl-btn pnl-btn--secondary">{{ trans('admin.logout') }}</a>
                                @else
                                    <a href="{{ admin_url('auth/logout') }}"
                                       class="pnl-btn pnl-btn--secondary">{{ trans('admin.logout') }}</a>
                                @endif
                            </div>
                        </li>
                    </ul>
                </li>

                <!-- Control Sidebar Toggle Button -->
                {{-- <li><a href="#" data-toggle="control-sidebar"><i class="fa fa-gears"></i></a></li> --}}
            </ul>
        </div>
    </nav>
</header>

<script>

    $('.container-refresh').off('click').on('click', function () {
        $.admin.reload();
        toastr.success('{{ __('admin.refresh_succeeded') }}', '', {positionClass: "toast-top-center"});
    });


    $(document).ready(function () {
        // Preserve language parameter in all links and form submissions
        function preserveLanguageInUrl(url) {
            const currentLocale = '{{ app()->getLocale() }}';
            const urlObj = new URL(url, window.location.origin);
            
            // Add locale parameter if not present and different from default
            if (currentLocale !== 'en' && !urlObj.searchParams.has('locale')) {
                urlObj.searchParams.set('locale', currentLocale);
            }
            
            return urlObj.toString();
        }

        // Override window.open to preserve language
        const originalWindowOpen = window.open;
        window.open = function(url, target, features) {
            if (url && typeof url === 'string') {
                url = preserveLanguageInUrl(url);
            }
            return originalWindowOpen.call(this, url, target, features);
        };

        // A link that opens a new tab carries the panel language: one delegated listener instead of a scan of every added node.
        document.addEventListener('mousedown', function (e) {
            var link = e.target.closest && e.target.closest('a[target="_blank"]');
            if (!link) return;
            var href = link.getAttribute('href');
            if (href && !href.startsWith('javascript:') && !href.startsWith('#')) {
                link.setAttribute('href', preserveLanguageInUrl(href));
            }
        }, true);

        const originalFetch = window.fetch;
        window.fetch = function (url, options = {}) {
            options.headers = options.headers || {};

            // Add locale header for AJAX requests
            const currentLocale = '{{ app()->getLocale() }}';
            if (currentLocale !== 'en') {
                options.headers['X-Locale'] = currentLocale;
            }

            if (!options.headers['Accept'])
                options.headers['Accept'] = 'application/json';

            return originalFetch(url, options);
        };


    });
</script>



<script>
    // A bell row opens its target through pjax when it is a page of this panel, and as a full load only for an
    // http(s) address elsewhere (anything else, e.g. javascript:, is ignored).
    window.panelGo = function (url) {
        var target = new URL(url, window.location.href);
        if (target.origin === window.location.origin && window.jQuery && jQuery.pjax && jQuery('#pjax-container').length) {
            jQuery.pjax({ url: target.href, container: '#pjax-container' });
        } else if (target.protocol === 'https:' || target.protocol === 'http:') {
            window.location.href = target.href;
        }
    };

    // A bell row opens that notification's own page (which marks it read and offers its link, when it has one).
    window.handleNotificationClick = function (id) {
        if (!id) return;
        window.panelGo(@json(admin_url('notifications')) + '/' + encodeURIComponent(id));
    };


</script>


@include('admin::partials.header-slot', ['area' => 'script'])
