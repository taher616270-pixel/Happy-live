<?php

declare(strict_types=1);

namespace Modules\Family\Tests\Feature\Admin;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyLevel;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Http\Controllers\web\FamilyLevelController;
use Modules\Family\Tests\Support\BaseFactoryColumns;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The level form has no ID box (the number is made by the database); it asks for the name, the picture, the BACKGROUND, the
 * experience, the number of people and the number of admins, each with a line of help. The background is the picture under the family card in the
 * small profile: it comes back with the family's level in the one payload the sheet already reads, for anyone who opens the profile of a family member
 * (the payload belongs to the profile's owner, not to the one looking); a user with no family has no card.
 */
final class FamilyLevelBackgroundTest extends TestCase
{
    use AppliesPanelBans;
    use BaseFactoryColumns;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        User::$withoutAppends = false;
        DB::table('app_features')->where('slug', 'families')->update(['status' => 1]);
        $route = (new \Illuminate\Routing\Route('GET', 'admin/family_levels/create', []))->name('admin.family_levels.create');
        $route->bind(request());
        request()->setRouteResolver(fn () => $route);
        Cache::forget('family_levels_all');
    }

    protected function tearDown(): void
    {
        Cache::forget('family_levels_all');
        parent::tearDown();
    }

    /** @return array<int, \Encore\Admin\Form\Field> the fields of the real form, in the order they are drawn */
    private function fields(): array
    {
        $form = (new \ReflectionMethod(FamilyLevelController::class, 'form'))->invoke(app(FamilyLevelController::class));

        return array_values(array_filter($form->builder()->fields()->all(), fn ($field) => ! str_starts_with((string) $field->column(), '__')));
    }

    private function familyOf(int $totalDiamond): array
    {
        $owner = $this->appUser();
        $member = $this->appUser();
        $family = Family::query()->create([
            'name' => 'lvlbg-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $owner->id,
            'num' => 20, 'image' => 'families/x.png', 'status' => 1, 'total_diamond' => $totalDiamond,
        ]);
        foreach ([[$owner, 2], [$member, 0]] as [$user, $type]) {
            FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $family->id, 'user_type' => $type, 'status' => 1]);
            DB::table('users')->where('id', $user->id)->update(['family_id' => $family->id]);
        }

        return [$family, User::query()->findOrFail($member->id)];
    }

    public function test_the_form_has_no_id_box_and_asks_the_six_things_in_order(): void
    {
        $fields = $this->fields();
        $columns = array_map(fn ($field) => $field->column(), $fields);

        $this->assertSame(['name', 'img', 'bg_img', 'exp', 'members', 'admins'], $columns, 'no ID box; the background comes after the level picture');
        foreach ($fields as $field) {
            $this->assertNotSame('', trim((string) ((new \ReflectionProperty($field, 'help'))->getValue($field)['text'] ?? '')), $field->column() . ' has a line of help under it');
        }
    }

    public function test_the_experience_is_a_whole_number_up_to_nine_quadrillion(): void
    {
        $exp = collect($this->fields())->first(fn ($field) => $field->column() === 'exp');
        $rules = ['exp' => $exp->getRules()];

        $this->assertTrue(Validator::make(['exp' => 9000000000000000], $rules)->passes());
        $this->assertFalse(Validator::make(['exp' => 9000000000000001], $rules)->passes());
        $this->assertFalse(Validator::make(['exp' => -1], $rules)->passes());
        $this->assertFalse(Validator::make(['exp' => null], $rules)->passes(), 'a level without experience is not a level');
    }

    public function test_the_experience_column_holds_the_biggest_number_the_owner_asked_for(): void
    {
        $this->assertSame('bigint', Schema::getColumnType('family_levels', 'exp'));
        $level = FamilyLevel::create(['name' => 'big', 'exp' => 9000000000000000, 'members' => 1, 'admins' => 1]);

        $this->assertSame(9000000000000000, (int) DB::table('family_levels')->where('id', $level->id)->value('exp'));
    }

    public function test_the_background_is_saved_and_comes_back_with_the_level_of_a_member(): void
    {
        $exp = random_int(1_000_000, 9_000_000);
        FamilyLevel::create(['name' => 'purple', 'img' => 'levels/one.png', 'bg_img' => 'levels/purple-bg.png', 'exp' => $exp, 'members' => 20, 'admins' => 2]);
        [$family, $member] = $this->familyOf($exp + 5);

        $this->assertSame('levels/purple-bg.png', FamilyLevel::query()->where('exp', $exp)->value('bg_img'));

        $profile = UserPayload::extras(new \stdClass(), 'data_user', $member);
        $this->assertSame('levels/purple-bg.png', $profile['family_data']['level']['level_bg']);
        $this->assertSame('levels/one.png', $profile['family_data']['level']['level_img']);

        $card = \App\Support\FeatureCalls::call('family.card', 'default', $member->id);
        $this->assertSame('levels/purple-bg.png', $card['level']['level_bg']);
    }

    public function test_a_user_with_no_family_gets_no_family_card(): void
    {
        $exp = random_int(1_000_000, 9_000_000);
        FamilyLevel::create(['name' => 'purple', 'bg_img' => 'levels/purple-bg.png', 'exp' => $exp, 'members' => 20, 'admins' => 2]);
        $this->familyOf($exp + 5);
        $noFamily = User::query()->findOrFail($this->appUser()->id);

        $this->assertNull(UserPayload::extras(new \stdClass(), 'data_user', $noFamily)['family_data']);
        $this->assertNull(\App\Support\FeatureCalls::call('family.card', 'default', $noFamily->id));
    }

    public function test_a_level_without_a_background_answers_an_empty_text(): void
    {
        $exp = random_int(1_000_000, 9_000_000);
        FamilyLevel::create(['name' => 'plain', 'exp' => $exp, 'members' => 20, 'admins' => 2]);
        [, $member] = $this->familyOf($exp + 5);

        $this->assertSame('', UserPayload::extras(new \stdClass(), 'data_user', $member)['family_data']['level']['level_bg']);
    }

    public function test_the_background_costs_no_extra_read(): void
    {
        $withBg = random_int(1_000_000, 3_000_000);
        $without = random_int(4_000_000, 6_000_000);
        FamilyLevel::create(['name' => 'a', 'bg_img' => 'levels/a.png', 'exp' => $withBg, 'members' => 20, 'admins' => 2]);
        FamilyLevel::create(['name' => 'b', 'exp' => $without, 'members' => 20, 'admins' => 2]);
        FamilyLevel::create(['name' => 'c', 'exp' => 9_000_000, 'members' => 20, 'admins' => 2]);   // both families have a next level
        [, $memberWithBg] = $this->familyOf($withBg + 1);
        [, $memberWithout] = $this->familyOf($without + 1);

        // the whole payload also carries other features' reads (top gifts, achievements ...) that depend on which features the server has open:
        // the total is compared with and without the background, and the family's own reads (its member count and the next level) are pinned by name
        $reads = function (User $member): array {
            Cache::forget('family_levels_all');
            DB::flushQueryLog();
            DB::enableQueryLog();
            UserPayload::extras(new \stdClass(), 'data_user', $member);
            $queries = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();

            return $queries;
        };
        $familyReads = fn (array $queries): int => count(array_filter($queries, fn (string $q) => str_contains($q, '`family_levels`') || str_contains($q, '`family_user`')));

        $reads($memberWithBg);   // each member is read once first: the per-user reads that are kept after the first answer are not what is measured
        $reads($memberWithout);
        $plain = $reads($memberWithout);
        $withBg = $reads($memberWithBg);

        $this->assertSame(count($plain), count($withBg), 'the background rides on the level row the payload already reads');
        $this->assertSame(2, $familyReads($withBg), 'the member count and the next level are the only two family reads');
        $this->assertSame(2, $familyReads($plain));
    }
}
