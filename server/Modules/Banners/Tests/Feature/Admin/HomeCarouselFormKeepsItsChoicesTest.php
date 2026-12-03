<?php

namespace Modules\Banners\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Tests\OpensTheHomeTabs;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The home carousel form draws each field once under its own name, and a duration past its unit's ceiling is a form error in words. */
class HomeCarouselFormKeepsItsChoicesTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;
    use OpensTheHomeTabs;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }
        $this->openTheHomeTabs();
        Cache::flush();
        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-703-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 703', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    protected function tearDown(): void
    {
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    /** with no Events feature there is no event link type: the url is drawn once, for the link type alone */
    public function test_the_home_carousel_form_draws_the_count_and_the_url_once_for_the_right_choices(): void
    {
        $create = $this->createPage('/admin/home_carousels/create');
        $this->assertSame(['1', '2', '3'], $this->branchOf($create, 'input'), 'the count: hours, days, months - not lifetime');
        $this->assertSame(['link'], $this->branchOf($create, 'url'), 'the url: the link type alone');
    }

    /** a count that would push end_at past the timestamp range is a form error in words, not a 500 */
    public function test_a_banner_duration_beyond_its_unit_ceiling_is_refused(): void
    {
        foreach ([1 => 87601, 2 => 3651, 3 => 121] as $unit => $tooMany) {
            $response = $this->post('/admin/home_carousels', ['form' => $unit, 'input' => $tooMany, 'type' => 'normal', 'sort' => 1]);
            $this->assertNotSame(500, $response->getStatusCode(), "unit {$unit}");
            $response->assertSessionHasErrors('input');
        }
        $this->assertSame(0, DB::table('home_carousels')->where('input', '>', 3650)->count());
    }

    private function branchOf(string $html, string $name): ?array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($dom);
        $found = [];
        foreach ($xpath->query('//form[contains(@class,"model-form")]//*[@name="' . $name . '"][not(@type="hidden") or contains(@class,"duration-days")]') as $el) {
            $values = null;
            foreach ($xpath->query('ancestor::div[contains(@class,"cascade-group")]', $el) as $group) {
                if (preg_match('/cascade-(?!group)\w+?-([0-9a-f]+)(?:\s|$)/', $group->getAttribute('class'), $m)) {
                    $values = explode('-', (string) hex2bin($m[1]));
                }
            }
            $found[] = $values;
        }
        $this->assertCount(1, $found, "{$name} is drawn once");

        return $found[0] === null ? null : (function (array $v) { sort($v); return $v; })($found[0]);
    }

    private function createPage(string $uri): string
    {
        $headers = ['X-PJAX' => 'true', 'X-PJAX-Container' => '#pjax-container'];
        $response = $this->get($uri, $headers);
        if ($response->isRedirection()) {
            $response = $this->get($response->headers->get('Location'), $headers);
        }

        return $response->assertOk()->getContent();
    }
}
