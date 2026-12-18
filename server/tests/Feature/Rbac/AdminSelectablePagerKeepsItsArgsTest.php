<?php

namespace Tests\Feature\Rbac;

use App\Admin\Support\HandleActionRegistry;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Rbac\Fixtures\ProbeSelectable;
use Tests\TestCase;

/**
 * A picker ("Choose" modal) with more than one page: the modal loads the page links and the filter form it was given, so
 * they have to carry `selectable` and `args` or the executor's allow list answers 403.
 * An ordinary admin (not a platform admin) with the create permission of the screen that renders the picker.
 *
 * Every request sends X-Requested-With: a laravel-admin denial otherwise exit()s and kills the PHPUnit process.
 */
class AdminSelectablePagerKeepsItsArgsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const PROBE = 'Tests_Feature_Rbac_Fixtures_ProbeSelectable';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        HandleActionRegistry::register('pager_probe', ['selectables' => [ProbeSelectable::class => ['pager-probe']]]);

        for ($i = 1; $i <= 25; $i++) {
            DB::table('admin_users')->insert([
                'email' => sprintf('pagerprobe_%02d_%s', $i, uniqid()), 'password' => bcrypt('x'), 'name' => ($i === 17 ? 'needle ' : 'hay ') . $i,
                'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    private function ordinaryAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'ordinary_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'ordinary', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = DB::table('admin_roles')->insertGetId(['name' => 'Picker', 'slug' => 'picker_' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $perm = DB::table('admin_permissions')->where('slug', 'create-pager-probe')->value('id') ?? DB::table('admin_permissions')->insertGetId([
            'name' => 'create pager probe ' . uniqid(), 'slug' => 'create-pager-probe', 'http_method' => '', 'http_path' => '/_handle_selectable_*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function fetch(string $url)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->ordinaryAdmin(), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($url);
    }

    /** @return list<string> the page links the modal would load, as the browser would read them from the markup */
    private function hrefs(string $html, string $pattern): array
    {
        preg_match_all($pattern, $html, $m);

        return array_map(fn ($h) => html_entity_decode($h), $m[1]);
    }

    public function test_the_second_page_link_of_the_picker_is_served(): void
    {
        $first = $this->fetch('/admin/_handle_selectable_?selectable=' . self::PROBE . '&args[0]=0')->assertOk();
        $links = $this->hrefs($first->getContent(), '/<a[^>]*href="([^"]*page=2[^"]*)"/');
        $this->assertNotEmpty($links, 'the first page renders a link to page 2');

        $second = $this->fetch($links[0]);
        $this->assertSame(200, $second->getStatusCode(), 'page link ' . $links[0]);
        $this->assertStringContainsString('hay 11', $second->getContent());
        $this->assertStringNotContainsString('hay 1<', $second->getContent());
    }

    public function test_the_page_links_of_a_filtered_picker_keep_the_filter(): void
    {
        $first = $this->fetch('/admin/_handle_selectable_?selectable=' . self::PROBE . '&args[0]=0&name=hay')->assertOk();
        $links = $this->hrefs($first->getContent(), '/<a[^>]*href="([^"]*page=2[^"]*)"/');
        $this->assertNotEmpty($links);
        $this->assertStringContainsString('name=hay', $links[0]);

        $second = $this->fetch($links[0]);
        $this->assertSame(200, $second->getStatusCode(), 'page link ' . $links[0]);
        $this->assertStringNotContainsString('needle', $second->getContent(), 'page 2 of the hay filter holds hay rows');
    }

    public function test_the_filter_form_of_the_picker_is_served(): void
    {
        $first = $this->fetch('/admin/_handle_selectable_?selectable=' . self::PROBE . '&args[0]=0')->assertOk();
        $html = $first->getContent();

        $this->assertSame(1, preg_match('/<form[^>]*class="pnl-find__panel"[^>]*action="([^"]*)"[^>]*>(.*?)<\/form>/s', $html, $form), 'the first page renders the filter form: ' . substr($html, 0, 2000));
        preg_match_all('/<input type="hidden" name="([^"]*)" value="([^"]*)"/', $form[2], $hidden, PREG_SET_ORDER);
        $fields = [];
        foreach ($hidden as [, $name, $value]) {
            $fields[html_entity_decode($name)] = html_entity_decode($value);
        }

        // what the modal script does on submit: action without its query, then the form serialized (the hidden fields and what was typed)
        $query = http_build_query($fields) . '&' . http_build_query(['name' => 'needle']);
        $filtered = $this->fetch(explode('?', html_entity_decode($form[1]))[0] . '?' . urldecode($query));
        $this->assertSame(200, $filtered->getStatusCode(), 'form fields ' . json_encode($fields));
        $this->assertStringContainsString('needle 17', $filtered->getContent());
        $this->assertStringNotContainsString('hay 1<', $filtered->getContent());
    }

    public function test_the_reset_link_of_the_picker_is_served(): void
    {
        $first = $this->fetch('/admin/_handle_selectable_?selectable=' . self::PROBE . '&args[0]=0&name=needle')->assertOk();
        $reset = $this->hrefs($first->getContent(), '/<a class="pnl-btn pnl-btn--ghost" href="([^"]*)"/');
        $this->assertNotEmpty($reset);

        $this->assertSame(200, $this->fetch($reset[0])->getStatusCode(), 'reset link ' . $reset[0]);
    }

    public function test_a_selectable_no_screen_lists_is_still_refused_on_page_two(): void
    {
        $this->fetch('/admin/_handle_selectable_?selectable=App_Selectables_NoScreenRendersThis&args[0]=0&page=2')->assertForbidden();
    }

    public function test_the_args_stay_the_one_the_executor_accepts_on_page_two(): void
    {
        // the key of the attribute printed in every row (args[1]=password printed the hash) is still not the caller's to choose
        $this->fetch('/admin/_handle_selectable_?selectable=' . self::PROBE . '&args[0]=0&args[1]=password&page=2')->assertForbidden();
        $this->fetch('/admin/_handle_selectable_?selectable=' . self::PROBE . '&args[0][]=1&page=2')->assertForbidden();
    }

    public function test_the_picker_modal_script_catches_the_kit_pager_and_filter_form(): void
    {
        foreach ([\App\Admin\Fields\BelongsTo::class, \App\Admin\Fields\BelongsToMany::class] as $class) {
            \Encore\Admin\Admin::$script = [];
            $field = new $class('probe_id', [ProbeSelectable::class]);
            (new \ReflectionMethod($field, 'addScript'))->invoke($field);
            $script = implode("
", \Encore\Admin\Admin::$script);

            $this->assertStringContainsString("'.page-item a, .filter-box a, .pnl-pager a, .pnl-find a'", $script, $class);
            $this->assertStringContainsString("'.box-header form, .pnl-find__panel'", $script, $class);
            $this->assertStringContainsString("\$(this).attr('action').split('?')[0]+'?'+\$(this).serialize()", $script, $class);
        }

        \Encore\Admin\Admin::$script = [];
    }

    public function test_args_that_are_not_the_default_stay_on_the_page_links_and_the_filter_form(): void
    {
        // belongsToMany opens its picker with args[0]=1: the first page, page 2 and the filter form must all send it back
        $first = $this->fetch('/admin/_handle_selectable_?selectable=' . self::PROBE . '&args[0]=1')->assertOk();
        $html = $first->getContent();

        $links = $this->hrefs($html, '/<a[^>]*href="([^"]*page=2[^"]*)"/');
        $this->assertNotEmpty($links);
        parse_str((string) parse_url($links[0], PHP_URL_QUERY), $query);
        $this->assertSame(['1'], $query['args'] ?? null, 'page link ' . $links[0]);
        $this->assertSame(200, $this->fetch($links[0])->getStatusCode());

        $this->assertSame(1, preg_match('/<form[^>]*class="pnl-find__panel"[^>]*>(.*?)<\/form>/s', $html, $form));
        $this->assertMatchesRegularExpression('/<input type="hidden" name="args\[0\]" value="1"/', $form[1]);

        $reset = $this->hrefs($html, '/<a class="pnl-btn pnl-btn--ghost" href="([^"]*)"/');
        parse_str((string) parse_url($reset[0], PHP_URL_QUERY), $resetQuery);
        $this->assertSame(['1'], $resetQuery['args'] ?? null, 'reset link ' . $reset[0]);
    }

    public function test_the_panel_registers_the_kit_pickers_for_belongs_to_and_belongs_to_many(): void
    {
        $this->fetch('/admin/_handle_selectable_?selectable=' . self::PROBE . '&args[0]=0')->assertOk();

        $this->assertSame(\App\Admin\Fields\BelongsTo::class, \Encore\Admin\Form::findFieldClass('belongsTo'));
        $this->assertSame(\App\Admin\Fields\BelongsToMany::class, \Encore\Admin\Form::findFieldClass('belongsToMany'));
    }

    public function test_a_vendor_script_that_no_longer_has_the_text_to_patch_fails_loudly(): void
    {
        $this->expectException(\LogicException::class);

        \App\Admin\Fields\BelongsTo::patchPickerScript('modal.on("click", ".page-link a", function () {});');
    }
}

