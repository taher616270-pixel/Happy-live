<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Uid;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\Identity\IdentityMethods;
use App\Support\Identity\UserNumber;
use App\Support\UserIdFields;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Uid\Services\UidGenerator;
use Tests\TestCase;

/** The UID add-on: the public number is drawn by it, shown by it, and found by it; the base alone knows the ID. */
final class UserUidTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_public_number_is_called_UID_and_never_translated_in_any_language(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $json = json_decode((string) file_get_contents(module_path('Profile', "Resources/lang/{$locale}.json")), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('UID', $json['uid'], "the panel's field label ({$locale})");
            foreach ($json as $key => $text) {
                if (strcasecmp((string) $key, 'uid') === 0) {
                    $this->assertDoesNotMatchRegularExpression('/آيدي|الآيدي|الايدي|معرف|معرّف/u', (string) $text, "{$locale}: UID stays English");
                }
            }
        }
        $listing = (string) file_get_contents(module_path('Profile', 'market/listing.json'));
        $this->assertStringNotContainsString('والـID بتيجي', $listing, 'the add-on number in the Profile listing is the UID');
    }

    public function test_the_uid_is_a_line_under_the_id_on_the_profile_head_and_the_cards_and_in_no_other_screen(): void
    {
        $user = User::factory()->create();
        $uid = (string) $user->fresh()->getRawOriginal('uid');

        foreach (['profile', 'portal-profile', 'card'] as $screen) {
            $this->assertSame([['UID', $uid]], \App\Admin\Support\ProfileFacts::identity($user->fresh(), $screen), $screen);
        }
        $this->assertSame([], \App\Admin\Support\ProfileFacts::identity($user->fresh(), 'statistics'));
    }

    public function test_the_panel_search_and_the_app_search_find_the_person_by_his_uid(): void
    {
        $user = User::factory()->create();
        $uid = (string) random_int(5000000, 5999999);
        DB::table('users')->where('id', $user->id)->update(['uid' => $uid]);

        $panel = User::query()->where(fn ($query) => \App\Admin\Support\UserSearch::match($query, $uid))->pluck('id')->all();
        $this->assertContains($user->id, $panel, 'the panel search box');

        $app = collect((new \App\Domain\Repositories\UserSearchRepository())->search($uid, 20, 1)->items())->pluck('id')->all();
        $this->assertContains($user->id, $app, 'the app search');
    }

    public function test_a_new_account_gets_a_server_drawn_uid_whatever_the_client_sent(): void
    {
        $user = User::factory()->create(['uid' => '1']);

        $uid = (string) User::query()->find($user->id)->getRawOriginal('uid');
        $this->assertMatchesRegularExpression('/\A[0-9]{7,8}\z/', $uid);
        $this->assertNotSame('1', $uid, 'a client cannot choose its number');
    }

    public function test_with_the_add_on_the_number_is_the_uid_in_the_fields_the_search_and_the_identity_methods(): void
    {
        $this->assertTrue(UserNumber::hasUid());
        $user = User::factory()->create();
        $uid = (string) $user->fresh()->getRawOriginal('uid');

        $this->assertSame($uid, UserNumber::of($user->fresh()));
        $this->assertSame($uid, UserIdFields::fields($user->fresh())['uid']);
        $this->assertSame([$user->id], User::query()->searchByUid($uid)->pluck('id')->all(), 'the old number still finds him');
        $this->assertContains($user->id, IdentityMethods::resolve($uid));
        $this->assertSame($uid, IdentityMethods::display($user->id));
        $this->assertSame('users.uid', UserNumber::column());
        $this->assertSame('users.uid', UserNumber::selectColumn());
    }

    public function test_a_number_that_is_one_persons_uid_and_anothers_id_names_the_uid_owner_only(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        DB::table('users')->where('id', $b->id)->update(['uid' => (string) $a->id]);   // b's UID equals a's ID

        $this->assertSame([$b->id], User::query()->searchByUid((string) $a->id)->pluck('id')->all(), 'the number typed names the UID owner, not the ID owner');
        $this->assertSame([], User::query()->searchByUid((string) $a->id)->whereKey($a->id)->pluck('id')->all(), 'the small ID of the other person does not answer while someone has that number as his UID');
    }

    public function test_the_small_id_names_its_owner_when_no_one_has_that_number_as_a_uid(): void
    {
        $a = User::factory()->create();
        $this->assertNotSame((string) $a->id, (string) $a->fresh()->getRawOriginal('uid'));
        $this->assertSame(0, DB::table('users')->where('uid', (string) $a->id)->count());

        $this->assertSame([$a->id], User::query()->searchByUid((string) $a->id)->pluck('id')->all());
    }

    public function test_the_draw_never_gives_a_number_that_is_a_users_id(): void
    {
        $user = User::factory()->create();
        $min = (int) $user->id;
        for ($i = 0; $i < 3; $i++) {
            $this->assertNull(UidGenerator::generate($min, $min, 1), 'the only number in range is someones ID');
        }
    }

    public function test_the_draw_skips_the_numbers_already_taken(): void
    {
        $taken = (string) User::factory()->create()->fresh()->getRawOriginal('uid');
        for ($i = 0; $i < 5; $i++) {
            $uid = UidGenerator::draw();
            $this->assertNotSame($taken, $uid);
        }
    }

    public function test_the_admin_forms_get_the_uid_field_from_the_add_on(): void
    {
        $slot = PanelSlots::get('users.form_field', 'uid');

        $this->assertNotNull($slot);
        $this->assertSame(['users', 'shared-users'], $slot['screens']);
        $this->assertSame('contact', $slot['section'], 'right after the email');
    }

    public function test_the_backfill_gives_each_person_without_a_uid_his_own_number_and_leaves_the_rest_alone(): void
    {
        $keeps = User::factory()->create();
        DB::table('users')->where('id', $keeps->id)->update(['uid' => '7654321']);
        $a = User::factory()->create();
        $b = User::factory()->create();
        $c = User::factory()->create();
        DB::table('users')->where('id', $a->id)->update(['uid' => null]);
        DB::table('users')->where('id', $b->id)->update(['uid' => null]);
        DB::table('users')->where('id', $c->id)->update(['uid' => '']);

        $migration = require module_path('Profile', 'Database/Migrations/2026_10_31_090000_backfill_the_uid_of_people_without_one.php');
        $migration->up();

        $uids = DB::table('users')->whereIn('id', [$a->id, $b->id, $c->id])->pluck('uid', 'id')->all();
        foreach ($uids as $uid) {
            $this->assertMatchesRegularExpression('/\A[0-9]{7}\z/', (string) $uid);
        }
        $this->assertCount(3, array_unique($uids), 'each gets a different number');
        $this->assertSame('7654321', DB::table('users')->where('id', $keeps->id)->value('uid'), 'a number someone has is never changed');

        $migration->up();
        $this->assertSame($uids, DB::table('users')->whereIn('id', [$a->id, $b->id, $c->id])->pluck('uid', 'id')->all(), 'running it again changes nothing');
        $this->assertSame(0, DB::table('users')->where(fn ($q) => $q->whereNull('uid')->orWhere('uid', ''))->count());
    }
}
