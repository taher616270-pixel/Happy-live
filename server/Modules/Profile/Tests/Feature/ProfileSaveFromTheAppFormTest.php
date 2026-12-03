<?php

namespace Modules\Profile\Tests\Feature;

use App\Helpers\Common;
use App\Jobs\ConvertImageToWebPJob;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The owner (gender 0) could not save a name, a bio or a photo from the app on 2026-10-31 while the same fields posted by curl saved fine:
 * the app's edit form sent `gender=1` with every save, and the gender is chosen once. This test posts the form exactly as the app builds it
 * (name, bio, image, old_multi_image, notification_id) so the server side of that contract stays walked with the app's own shape.
 */
class ProfileSaveFromTheAppFormTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Storage::fake(Common::webDisk());
        Queue::fake([ConvertImageToWebPJob::class]);
    }

    /** the fields the app's edit screen posts (AuthenticationRemoteDataSourceImp::addInfo), without the gender it must no longer send */
    private function appForm(array $extra = []): array
    {
        return [
            'name' => 'Edited Name',
            'bio' => 'edited bio',
            'image' => UploadedFile::fake()->image('me.png', 200, 200),
            'notification_id' => 'fcm-token-of-this-phone',
            'old_multi_image' => '',
        ] + $extra;
    }

    public function test_the_edit_form_of_a_user_who_signed_up_as_female_saves_name_bio_and_photo(): void
    {
        $me = User::factory()->create(['gender' => 0, 'is_first_login' => 0, 'gender_chosen' => 1]);
        Sanctum::actingAs($me);

        $this->post('api/profile/update', $this->appForm(), ['Accept' => 'application/json'])->assertOk();

        $data = $this->getJson('api/my-data')->assertOk()->json('data');
        $this->assertSame('Edited Name', $data['name']);
        $this->assertSame('edited bio', $data['bio']);
        $this->assertSame(0, (int) $data['gender']);
        $this->assertNotEmpty($data['profile']['image'] ?? null);
    }

    /** the value the app's add-information form sends for the choice (AddInformationBloc: male = 1, female = 0) */
    public function test_a_person_who_chooses_male_in_the_app_is_saved_and_read_back_as_male_and_one_who_chooses_female_as_female(): void
    {
        foreach ([1 => 'male', 0 => 'female'] as $sent => $name) {
            $me = User::factory()->create(['gender' => null, 'is_first_login' => 1]);
            Sanctum::actingAs($me);

            $this->post('api/profile/update', $this->appForm(['gender' => $sent, 'birthday' => '1990-05-06']), ['Accept' => 'application/json'])->assertOk();

            $this->assertSame($sent, (int) \Illuminate\Support\Facades\DB::table('users')->where('id', $me->id)->value('gender'), "{$name}: what is stored");
            $data = $this->getJson('api/my-data')->assertOk()->json('data');
            $this->assertSame($sent, (int) $data['gender'], "{$name}: what the app reads back");
        }
    }

    public function test_a_male_who_edits_his_name_without_a_gender_stays_male_and_one_who_sends_male_again_is_not_refused(): void
    {
        $me = User::factory()->create(['gender' => 1, 'is_first_login' => 0, 'gender_chosen' => 1]);
        Sanctum::actingAs($me);

        $this->post('api/profile/update', $this->appForm(), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, (int) $this->getJson('api/my-data')->json('data.gender'));

        $this->post('api/profile/update', array_replace($this->appForm(), ['name' => 'Again', 'gender' => 1]), ['Accept' => 'application/json'])->assertOk();
        $data = $this->getJson('api/my-data')->json('data');
        $this->assertSame('Again', $data['name']);
        $this->assertSame(1, (int) $data['gender']);
    }

    public function test_the_old_form_that_always_sent_gender_1_is_refused_for_that_user_which_is_what_the_owner_hit(): void
    {
        $me = User::factory()->create(['gender' => 0, 'is_first_login' => 0, 'gender_chosen' => 1]);
        Sanctum::actingAs($me);

        $reply = $this->post('api/profile/update', $this->appForm(['gender' => 1]), ['Accept' => 'application/json']);

        $this->assertFalse((bool) $reply->json('success'));
        $this->assertSame('Edited Name' === $me->fresh()->name, false, 'nothing of a refused save is written');
    }

    /** an account made by e-mail has is_first_login 0 and the default gender (male); choosing female at sign-up was refused as a change */
    public function test_a_new_account_that_still_holds_the_default_gender_can_choose_female_once_and_is_then_locked(): void
    {
        $me = User::factory()->create(['gender' => 1, 'is_first_login' => 0, 'gender_chosen' => 0]);
        Sanctum::actingAs($me);

        $this->post('api/profile/update', $this->appForm(['gender' => 0, 'birthday' => '1990-05-06']), ['Accept' => 'application/json'])->assertOk();
        $row = \Illuminate\Support\Facades\DB::table('users')->where('id', $me->id)->first();
        $this->assertSame([0, 1], [(int) $row->gender, (int) $row->gender_chosen]);

        $reply = $this->post('api/profile/update', $this->appForm(['gender' => 1]), ['Accept' => 'application/json']);
        $this->assertFalse((bool) $reply->json('success'));
        $this->assertSame(0, (int) \Illuminate\Support\Facades\DB::table('users')->where('id', $me->id)->value('gender'));
    }

    /** under 18 came back as a bare 400 (a toast on top of the screen); it is a 422 that names the birthday, so the field shows it */
    public function test_a_birthday_under_18_is_a_422_that_names_the_birthday_field_and_a_missing_one_at_sign_up_too(): void
    {
        $me = User::factory()->create(['is_first_login' => 1]);
        Sanctum::actingAs($me);

        $young = $this->post('api/profile/update', $this->appForm(['birthday' => now()->subYears(10)->toDateString()]), ['Accept' => 'application/json']);
        $young->assertStatus(422);
        $this->assertSame(__("sorry you can't use this app because you are Under 18"), $young->json('data.birthday.0'));

        $missing = $this->post('api/profile/update', $this->appForm(), ['Accept' => 'application/json']);
        $missing->assertStatus(422);
        $this->assertArrayHasKey('birthday', $missing->json('data'));
        $this->assertSame(1, (int) $me->fresh()->is_first_login, 'a refused sign-up writes nothing');
    }

    /** a save that names no gender (a name, a bio, a photo) must not lock a new account on the default male */
    public function test_saving_a_name_without_a_gender_leaves_the_gender_open(): void
    {
        $me = User::factory()->create(['gender' => 1, 'is_first_login' => 0, 'gender_chosen' => 0]);
        Sanctum::actingAs($me);

        foreach ([[], ['gender' => ''], ['gender' => null]] as $i => $extra) {
            $this->post('api/profile/update', $this->appForm(['name' => "Name {$i}"] + $extra), ['Accept' => 'application/json'])->assertOk();
            $row = \Illuminate\Support\Facades\DB::table('users')->where('id', $me->id)->first();
            $this->assertSame(0, (int) $row->gender_chosen, "save {$i} named no gender: the account is still open");
            if ($extra === []) {
                $this->assertSame(1, (int) $row->gender, 'a save without the key leaves the gender as it was');
            }
        }

        $this->post('api/profile/update', $this->appForm(['gender' => 0]), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(0, (int) \Illuminate\Support\Facades\DB::table('users')->where('id', $me->id)->value('gender'), 'the first explicit choice still lands');
    }

    /** the choice is marked in the same call even when it carries none of the profile's own fields (no birthday on it) */
    public function test_a_first_choice_that_carries_no_birthday_is_marked_in_the_same_call(): void
    {
        $me = User::factory()->create(['gender' => 1, 'is_first_login' => 0, 'gender_chosen' => 0]);
        Sanctum::actingAs($me);

        $this->post('api/profile/update', $this->appForm(['gender' => 1]), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, (int) \Illuminate\Support\Facades\DB::table('users')->where('id', $me->id)->value('gender_chosen'), 'male named on purpose is a choice too');

        $reply = $this->post('api/profile/update', $this->appForm(['gender' => 0]), ['Accept' => 'application/json']);
        $this->assertFalse((bool) $reply->json('success'));
        $this->assertSame(1, (int) \Illuminate\Support\Facades\DB::table('users')->where('id', $me->id)->value('gender'));
    }
}
