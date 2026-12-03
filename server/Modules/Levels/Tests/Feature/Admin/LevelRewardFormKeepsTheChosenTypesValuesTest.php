<?php

namespace Modules\Levels\Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Entities\RewardLevelInterval;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * #703, the level reward form (moved from the base's RewardForms test, cases 5 and 7, the level-interval part): what the operator enters for the chosen
 * reward type is what is saved, and the one shared expire field is drawn for exactly the types that have an expiry.
 * The types on offer are the ones a feature registered a picker for (a store's wares, VIP), so the test skips without the store; a medal is no reward type.
 */
class LevelRewardFormKeepsTheChosenTypesValuesTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }
        if (! \Illuminate\Support\Facades\Schema::hasTable('level_intervals') || ! \Illuminate\Support\Facades\Schema::hasTable('reward_level_intervals')) {
            $this->markTestSkipped('needs the levels feature installed');
        }
        if (! isset(app(RewardPickers::class)->all()['ware']) || ! DB::getSchemaBuilder()->hasTable('wares')) {
            $this->markTestSkipped('the reward types come from the features that register a picker: needs the store feature installed');
        }
        Cache::flush();
        DB::table('app_features')->updateOrInsert(['slug' => 'levels'], ['name' => 'levels', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\AppFeatureService::forgetStatus('levels');
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-703-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 703', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    /** the cascade-group classes the form draws, decoded: the values of the innermost `when()` branch the input sits in */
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

    /**
     * What the browser posts for the form, rebuilt from the real create page: every named input in document order, PHP keeping the LAST of a repeated
     * name. The operator types into the fields of the chosen type's branch only; the other branches keep the defaults they were drawn with.
     *
     * @param array<string, scalar> $typed
     * @return array<string, scalar>
     */
    private function bodyPostedFor(string $createUri, string $chosenType, array $typed): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $this->createPage($createUri));
        $xpath = new \DOMXPath($dom);
        $copies = [];
        foreach ($xpath->query('//form[contains(@class,"model-form")]//input[@name] | //form[contains(@class,"model-form")]//select[@name] | //form[contains(@class,"model-form")]//textarea[@name]') as $el) {
            $name = $el->getAttribute('name');
            $type = strtolower($el->getAttribute('type'));
            if (str_ends_with($name, '[]') || in_array($type, ['submit', 'button', 'file', 'checkbox', 'radio'], true)) {
                continue;
            }
            $value = $el->nodeName === 'select'
                ? (string) ($xpath->query('.//option[@selected]', $el)->item(0)?->getAttribute('value') ?? $xpath->query('.//option', $el)->item(0)?->getAttribute('value'))
                : ($el->nodeName === 'textarea' ? $el->textContent : $el->getAttribute('value'));

            $inChosenBranch = true;
            foreach ($xpath->query('ancestor::div[contains(@class,"cascade-group")]', $el) as $group) {
                $hex = preg_match('/cascade-(?!group)\w+?-([0-9a-f]+)(?:\s|$)/', $group->getAttribute('class'), $m) ? $m[1] : '';
                $inChosenBranch = in_array($chosenType, explode('-', (string) hex2bin($hex)), true);
            }
            if ($inChosenBranch && array_key_exists($name, $typed)) {
                $value = $typed[$name];
            }
            $copies[] = [$name, $value, $inChosenBranch];
        }

        $posted = array_flip(array_column(array_filter($copies, fn ($c) => $c[2]), 0));
        $body = [];
        foreach ($copies as [$name, $value]) {
            if (isset($posted[$name])) {
                $body[$name] = $value; // PHP keeps the last copy of a repeated name
            }
        }

        return $body;
    }

    public function test_the_expire_typed_for_the_chosen_type_is_saved_by_the_level_reward_form(): void
    {
        $interval = $this->fillRow('level_intervals');
        $ware = $this->fillRow('wares');
        $before = RewardLevelInterval::query()->max('id') ?? 0;

        $body = $this->bodyPostedFor("/admin/reward_level_interval/{$interval}/create", 'ware', ['target1' => $ware, 'expire' => 37, 'order' => 1]);
        $body['type'] = 'ware';
        $this->post("/admin/reward_level_interval/{$interval}", $body);

        $row = RewardLevelInterval::query()->where('id', '>', $before)->first();
        $this->assertNotNull($row, 'nothing saved');
        $this->assertSame(37, (int) $row->expire, "the expire typed for the chosen type was replaced by another branch's copy");
    }

    /** a medal is no reward type any more (levels bring a medal kind of their own): the form and the grid filter do not offer it */
    public function test_the_achievement_reward_type_is_not_offered(): void
    {
        $interval = $this->fillRow('level_intervals');

        $this->assertStringNotContainsString('value="achievement"', $this->createPage("/admin/reward_level_interval/{$interval}/create"));
    }

    /** an old row of the retired «achievement» type is not listed (it gave nothing and shows no name or picture); the coin row beside it is */
    public function test_the_rewards_grid_does_not_list_an_old_medal_row(): void
    {
        $interval = $this->fillRow('level_intervals');
        $old = DB::table('reward_level_intervals')->insertGetId(['level_interval_id' => $interval, 'type' => 'achievement', 'target' => '9', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $coins = DB::table('reward_level_intervals')->insertGetId(['level_interval_id' => $interval, 'type' => 'coins', 'target' => '700', 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->createPage("/admin/reward_level_interval/{$interval}");

        $this->assertStringContainsString('700', $html, 'the grid lists the coin row');
        $this->assertStringContainsString('data-key="' . $coins . '"', $html);
        $this->assertStringNotContainsString('data-key="' . $old . '"', $html, 'the old medal row is listed');
    }

    /** the single expire field is shown for exactly the types that have an expiry - a type missing from the list loses its field */
    public function test_the_shared_expire_is_shown_for_exactly_the_offered_types_that_have_one(): void
    {
        $interval = $this->fillRow('level_intervals');
        $offered = array_keys(app(RewardPickers::class)->all());
        $expected = array_values(array_intersect(['vip', 'ware'], $offered));
        sort($expected);

        $this->assertSame($expected, $this->branchOf($this->createPage("/admin/reward_level_interval/{$interval}/create"), 'expire'));
        $this->assertNotContains('badge', $this->branchOf($this->createPage("/admin/reward_level_interval/{$interval}/create"), 'expire'), 'the level reward has no badge type in the form');
    }
}
