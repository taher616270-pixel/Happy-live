@include('panel.login', [
    'portal'    => 'admin',
    'copy'      => 'login_admin',
    'loginUrl'  => admin_url('login'),
    'localeUrl' => admin_url('/locale'),
])
