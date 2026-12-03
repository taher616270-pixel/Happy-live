<?php

namespace Tests\Feature\Portal;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The five panels share ONE login
 * page (resources/views/panel/login.blade.php); each panel's own login view is
 * a one-line include. What tells the pages apart is the panel's name, written on
 * the page in the visitor's language.
 */
class UnifiedLoginPageTest extends TestCase
{
    // Its accounts (a region manager called "Unified login" among them) used to stay in admin_users for ever, and every
    // grid page that lists region managers in its header carried them into whichever test ran next.
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        Cache::flush();

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions'] as $table) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
                $this->markTestSkipped("needs table {$table}");
            }
        }
    }

    private function page(string $path, string $locale): string
    {
        $this->flushSession();

        // ?locale= is the middleware's explicit choice; it wins over cookie and session.
        return $this->get('/' . $path . '?locale=' . $locale)->assertOk()->getContent();
    }

    private function heading(string $html): ?string
    {
        return preg_match('~<h1 class="brand-title">(.*?)</h1>~s', $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5) : null;
    }

    /** What GET /admin/auth/login renders for whoever the guard lets through: the extension's view name. */
    private function extensionLoginView(): string
    {
        app()->setLocale('en');
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        return view('multi-language::login', ['languages' => ['en' => 'English'], 'current' => 'en'])->render();
    }

    public function test_the_admins_own_login_address_has_no_page_of_its_own(): void
    {
        $html = $this->extensionLoginView();

        $this->assertStringContainsString('class="login-body"', $html, 'the shared page');
        $this->assertStringNotContainsString('login-box', $html, 'not the extension\'s AdminLTE page');
        $this->assertSame(trans('dashboard.login_portal.admin', [], 'en'), $this->heading($html));
        $this->assertMatchesRegularExpression('~<form action="[^"]*/admin/login" method="post" id="loginForm">~', $html, 'posts to admin/login, the route that carries throttle:admin-login');

        $throttled = collect(app('router')->getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'admin/login' && in_array('POST', $r->methods(), true));
        $this->assertContains('throttle:admin-login', $throttled->gatherMiddleware());

        // and a guest who types that address lands on the shared page
        $this->flushSession();
        $this->get('/admin/auth/login')->assertRedirect(url('/admin/login') . '?redirect_url=' . urlencode('/admin/auth/login'));
    }

}
