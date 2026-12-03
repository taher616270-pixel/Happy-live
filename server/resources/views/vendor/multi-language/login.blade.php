@include('panel.login', [
    'portal'    => 'admin', 'copy' => 'login_admin',
    'loginUrl'  => admin_url('login'), 'localeUrl' => admin_url('/locale'),
    'languages' => \App\Models\Language::nativeNames(), 'current' => app()->getLocale(), 'test' => request()->query('redirect_url'),
]){{-- /admin/auth/login (multi-language extension) renders this name: the one login page, not the extension's AdminLTE copy --}}
