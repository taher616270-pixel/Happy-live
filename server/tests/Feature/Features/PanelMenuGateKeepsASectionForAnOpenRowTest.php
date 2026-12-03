<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\PanelMenuGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A section planted by a feature that is off stays drawn while a row of a feature that is ON sits in it (a page one feature put under the section
 * of another, as the profile reports page under Support); the closed feature's own rows stay hidden, and a section holding rows of closed
 * features only is hidden as before. Two throw-away features, a modules folder and a statuses file of their own.
 */
final class PanelMenuGateKeepsASectionForAnOpenRowTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/pmg-' . uniqid());
        foreach (['PmgOwner' => 'pmg_owner', 'PmgGuest' => 'pmg_guest', 'PmgOther' => 'pmg_other'] as $folder => $slug) {
            mkdir($this->dir . '/' . $folder, 0777, true);
            file_put_contents($this->dir . '/' . $folder . '/feature.json', json_encode(['slug' => $slug]));
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*/feature.json') ?: [] as $f) {
            @unlink($f);
            @rmdir(dirname($f));
        }
        @unlink($this->dir . '/statuses.json');
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function gate(array $statuses): PanelMenuGate
    {
        file_put_contents($this->dir . '/statuses.json', json_encode($statuses));

        return new PanelMenuGate($this->dir, $this->dir . '/statuses.json');
    }

    private function row(int $parent, string $title, ?string $uri, string $slug, string $key): int
    {
        $id = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => 900, 'title' => $title, 'icon' => 'fa-bars', 'uri' => $uri, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('feature_panel_rows')->insert(['feature_slug' => $slug, 'kind' => 'menu', 'ref_key' => $key, 'ref_id' => $id, 'created_at' => now()]);

        return $id;
    }

    /** @return array{0:int,1:int,2:int} section, owner's page, guest's page */
    private function plant(): array
    {
        $section = $this->row(0, 'PMG Section', null, 'pmg_owner', 'section:PMG Section');
        $own = $this->row($section, 'PMG Own page', 'pmg-own', 'pmg_owner', 'pmg-own');
        $guest = $this->row($section, 'PMG Guest page', 'pmg-guest', 'pmg_guest', 'pmg-guest');

        return [$section, $own, $guest];
    }

    public function test_the_owner_closed_a_guest_row_of_an_open_feature_keeps_the_section_drawn(): void
    {
        [$section, $own, $guest] = $this->plant();

        $hidden = $this->gate(['PmgOwner' => false, 'PmgGuest' => true, 'PmgOther' => false])->hiddenIds();

        $this->assertArrayNotHasKey($section, $hidden, 'the section is drawn for the open guest row');
        $this->assertArrayHasKey($own, $hidden, 'the closed owner keeps its own page hidden');
        $this->assertArrayNotHasKey($guest, $hidden);
    }

    public function test_every_feature_in_the_section_closed_the_section_is_hidden(): void
    {
        [$section, $own, $guest] = $this->plant();

        $hidden = $this->gate(['PmgOwner' => false, 'PmgGuest' => false, 'PmgOther' => true])->hiddenIds();

        $this->assertSame([$section, $own, $guest], array_values(array_intersect([$section, $own, $guest], array_keys($hidden))));
    }

    public function test_an_open_row_of_another_section_does_not_keep_this_one(): void
    {
        [$section] = $this->plant();
        $elsewhere = $this->row(0, 'PMG Elsewhere', null, 'pmg_other', 'section:PMG Elsewhere');
        $this->row($elsewhere, 'PMG Elsewhere page', 'pmg-else', 'pmg_other', 'pmg-else');

        $hidden = $this->gate(['PmgOwner' => false, 'PmgGuest' => false, 'PmgOther' => true])->hiddenIds();

        $this->assertArrayHasKey($section, $hidden);
        $this->assertArrayNotHasKey($elsewhere, $hidden);
    }

    public function test_the_owner_open_nothing_is_hidden(): void
    {
        [$section, $own, $guest] = $this->plant();

        $this->assertSame([], array_intersect_key($this->gate(['PmgOwner' => true, 'PmgGuest' => true, 'PmgOther' => true])->hiddenIds(), array_flip([$section, $own, $guest])));
    }

    public function test_a_closed_page_stays_hidden_when_an_open_row_sits_under_it(): void
    {
        [$section] = $this->plant();
        $page = $this->row($section, 'PMG Closed page', 'pmg-closed-page', 'pmg_owner', 'pmg-closed-page');
        $this->row($page, 'PMG Open child', 'pmg-open-child', 'pmg_guest', 'pmg-open-child');

        $hidden = $this->gate(['PmgOwner' => false, 'PmgGuest' => true, 'PmgOther' => false])->hiddenIds();

        $this->assertArrayHasKey($page, $hidden, 'only a section is kept by an open row: a closed page with an open child stays hidden');
        $this->assertArrayNotHasKey($section, $hidden, 'the section holds the open guest row of plant()');
    }

    public function test_a_row_on_a_recorded_id_with_another_uri_does_not_keep_the_section(): void
    {
        $section = $this->row(0, 'PMG Section', null, 'pmg_owner', 'section:PMG Section');
        $this->row($section, 'PMG Own page', 'pmg-own', 'pmg_owner', 'pmg-own');
        $guest = $this->row($section, 'PMG Guest page', 'pmg-guest', 'pmg_guest', 'pmg-guest');
        // a seeder rebuilt the menu: another page sits on the id the guest recorded
        DB::table('admin_menu')->where('id', $guest)->update(['uri' => 'base-page-qa', 'title' => 'Base page']);

        $hidden = $this->gate(['PmgOwner' => false, 'PmgGuest' => true, 'PmgOther' => false])->hiddenIds();

        $this->assertArrayHasKey($section, $hidden, 'the row on the id is not the guest\'s: it keeps nothing');
    }

    public function test_a_recorded_section_title_that_no_longer_matches_does_not_keep_the_section(): void
    {
        $section = $this->row(0, 'PMG Section', null, 'pmg_owner', 'section:PMG Section');
        $inner = $this->row($section, 'PMG Guest section', null, 'pmg_guest', 'section:PMG Guest section');
        $this->assertArrayNotHasKey($section, $this->gate(['PmgOwner' => false, 'PmgGuest' => true, 'PmgOther' => false])->hiddenIds(), 'an open section of a guest inside it keeps it');

        DB::table('admin_menu')->where('id', $inner)->update(['title' => 'Something else']);
        $this->assertArrayHasKey($section, $this->gate(['PmgOwner' => false, 'PmgGuest' => true, 'PmgOther' => false])->hiddenIds());
    }
}
