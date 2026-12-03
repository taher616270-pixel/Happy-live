<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\DailyPrize\Entities\DailyGift;
use Modules\DailyPrize\Support\PrizeTypes;
use Modules\DailyPrize\Tests\Support\RequiresFeatures;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * #703 for the weekly check-in gift form: what the operator enters for the chosen prize type is what is saved, the field is posted once and
 * the shared `expire` field is drawn for exactly the types that have a duration. Runs on the daily prize with the VIP and store features it
 * picks from; without them it says so and stops.
 */
final class DailyGiftFormKeepsTheChosenTypesValuesTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows, RequiresFeatures;

    private const PAGE_HEADERS = ['X-PJAX' => 'true', 'X-PJAX-Container' => '#pjax-container'];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }
        $this->requireFeatures('Vip', 'Mall');
        Cache::flush();
        DB::table('app_features')->whereIn('slug', ['mall', 'vip'])->update(['status' => 1]);
        foreach (['mall', 'vip'] as $slug) {
            \App\Services\AppFeatureService::forgetStatus($slug);
        }
        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-703-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 703', 'type' => 'employee',
            ...(\Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    private function week(): int
    {
        return 90 + random_int(1, 9); // a week no real row uses
    }

    private function createPage(string $uri): string
    {
        $response = $this->get($uri, self::PAGE_HEADERS);
        if ($response->isRedirection()) {
            $response = $this->get($response->headers->get('Location'), self::PAGE_HEADERS);
        }

        return $response->assertOk()->getContent();
    }

    /**
     * What the browser posts, rebuilt from the real create page: every named input in document order, PHP keeping the LAST of a repeated
     * name; the operator types into the fields of the chosen type's branch only, the other branches keep the defaults they were drawn with.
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
        foreach ($xpath->query('//form[contains(@class,"model-form")]//*[self::input or self::select or self::textarea][@name]') as $el) {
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
                $body[$name] = $value;
            }
        }

        return $body;
    }

    /** the sorted values (decoded from the cascade-group class) of the innermost `when()` branch the one drawn input sits in */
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
        if ($found[0] === null) {
            return null;
        }
        sort($found[0]);

        return $found[0];
    }

    public function test_the_expire_typed_for_the_chosen_type_is_what_the_gift_form_saves(): void
    {
        $vip = $this->fillRow('o_vips', ['name' => 'QA-703-vip']);
        $week = $this->week();
        $before = DailyGift::query()->max('id') ?? 0;

        $body = $this->bodyPostedFor("/admin/daily-gifts/{$week}/create", 'vip', ['target2' => $vip, 'expire' => 37, 'order' => 1]);
        $body['gift_type'] = 'vip';
        $this->post("/admin/daily-gifts/{$week}", $body);

        $row = DailyGift::query()->where('id', '>', $before)->first();
        $this->assertNotNull($row, 'nothing saved');
        $this->assertSame('vip', $row->gift_type);
        $this->assertSame($vip, (int) $row->target);
        $this->assertSame(37, (int) $row->expire, "the expire typed for the chosen type was replaced by another branch's copy");
    }

    public function test_the_shared_expire_is_shown_for_exactly_the_types_that_have_one(): void
    {
        $week = $this->week();
        $expected = PrizeTypes::typesWithDays();
        sort($expected);

        $branch = $this->branchOf($this->createPage("/admin/daily-gifts/{$week}/create"), 'expire');

        $this->assertSame($expected, $branch, 'a type with days missing from the list loses its field; a type without days must not get one');
        $this->assertContains('vip', $branch);
        $this->assertContains('ware', $branch);
        $this->assertNotContains('coins', $branch, 'an amount has no duration');
    }
}
