<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin as AdminAccount;
use Encore\Admin\Facades\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The header's refresh and language buttons grew by one with every page the panel opened (2, then 3, then 4): laravel-admin's Navbar::render('right') pushes a new
 * RefreshButton into the navbar each time it renders, and the panel's bootstrap file pushes the language menu each time it runs, and the navbar object lives as long as the process
 * (a long-running server keeps it between pages; a fresh PHP process per request hides it, which is why a full page load looked fine). Rendering the header twice must give
 * the same header.
 */
class PanelHeaderButtonsDoNotMultiplyTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function header(): string
    {
        Admin::bootstrap();   // the panel runs its bootstrap file on every request

        return Admin::getNavbar()->render() . Admin::getNavbar()->render('left');
    }

    public function test_the_refresh_and_language_buttons_are_drawn_once_however_many_pages_were_opened(): void
    {
        $first = $this->header();
        $this->assertSame(1, substr_count($first, 'container-refresh"'), 'one refresh button on the first page');
        $this->assertSame(1, substr_count($first, 'fa-language'), 'one language menu on the first page');

        foreach ([2, 3, 4] as $page) {
            $again = $this->header();
            $this->assertSame(1, substr_count($again, 'container-refresh"'), "one refresh button on page $page");
            $this->assertSame(1, substr_count($again, 'fa-language'), "one language menu on page $page");
        }
    }

    public function test_rendering_one_page_twice_does_not_change_it(): void
    {
        Admin::bootstrap();

        $this->assertSame(Admin::getNavbar()->render(), Admin::getNavbar()->render());
    }

    public function test_three_real_pages_in_a_row_carry_one_of_each(): void
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-hdr-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        Admin::guard()->login(AdminAccount::find($adminId));

        foreach ([1, 2, 3] as $page) {
            $html = (string) $this->get('/admin')->getContent();
            $this->assertSame(1, substr_count($html, 'class="container-refresh"'), "one refresh button on page $page");
            $this->assertSame(1, substr_count($html, 'fa fa-language'), "one language menu on page $page");
        }
    }
}
