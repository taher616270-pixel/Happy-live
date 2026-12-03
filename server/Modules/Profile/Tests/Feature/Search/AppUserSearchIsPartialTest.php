<?php

namespace Modules\Profile\Tests\Feature\Search;

use Modules\Profile\Entities\Profile;
use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The app's search (GET api/search?keywords=) finds a user by a part of the name (Arabic spellings normalised, the name that starts with the text first) or by the whole displayed number. */
class AppUserSearchIsPartialTest extends TestCase
{
    use \Modules\Profile\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        $this->me = User::factory()->create(['is_logout' => 0, 'name' => 'qa-search-viewer-' . uniqid()]);
    }

    /** @return list<int> the ids of the users the search answered */
    private function found(string $keywords): array
    {
        Sanctum::actingAs($this->me);
        $response = $this->getJson('api/search?' . http_build_query(['keywords' => $keywords]));
        if ($response->getStatusCode() === 422) {
            return [];   // the request is refused before any search (no text)
        }
        $json = $response->assertOk()->json('data');

        return array_map('intval', array_column($json['user'] ?? [], 'id'));
    }

    private function named(string $name, array $extra = []): User
    {
        return User::factory()->create(array_merge(['name' => $name, 'status' => 1, 'is_logout' => 0], $extra));
    }

    public function test_a_part_of_a_name_finds_the_user_and_the_name_that_starts_with_it_comes_first(): void
    {
        $inside = $this->named('xqaahmed');
        $starts = $this->named('qaahmed2');

        $this->assertSame([$starts->id, $inside->id], $this->found('qaahme'), 'a part finds both; the one that starts with it first');
        $this->assertSame([$starts->id], $this->found('qaahmed2'));
    }

    public function test_arabic_spellings_of_the_same_letter_find_each_other(): void
    {
        $plain = $this->named('احمد');
        $long = $this->named('احمد سميرةاا');

        $this->assertEqualsCanonicalizing([$plain->id, $long->id], $this->found('احمد'));
        $this->assertContains($plain->id, $this->found('أحمد'), 'hamza on the alef does not matter');
        $this->assertContains($long->id, $this->found('أحمد'));
    }

    public function test_case_and_the_spaces_around_and_between_words_do_not_matter(): void
    {
        $user = $this->named('Qa Ahmed Ali');

        $this->assertSame([$user->id], $this->found('  QA AHMED ALI '));
        $this->assertSame([$user->id], $this->found("qa    ahmed\t ali"));
        $this->assertSame([$user->id], $this->found('qa ahmed'), 'a part of the name is enough');
    }

    public function test_a_number_finds_the_user_who_shows_exactly_that_number_and_not_the_longer_ones(): void
    {
        $this->requireFeatures('Profile');
        $short = $this->named('qa-short');
        $long = $this->named('qa-long');
        \Illuminate\Support\Facades\DB::table('users')->where('id', $short->id)->update(['uid' => '9710123']);
        \Illuminate\Support\Facades\DB::table('users')->where('id', $long->id)->update(['uid' => '97101234']);

        $this->assertSame([$short->id], $this->found('9710123'));
        $this->assertSame([], $this->found('971012'), 'a part of a number finds nobody');
    }

    public function test_digits_are_also_a_name_and_the_number_is_not_the_users_inner_id(): void
    {
        $this->requireFeatures('Profile');
        $byName = $this->named('90817263');
        $other = $this->named('qa-other');

        $this->assertSame([$byName->id], $this->found('90817263'));
        $this->assertNotContains($other->id, $this->found((string) $other->id), 'the inner id is not a displayed number');
    }

    public function test_nobody_is_found_by_empty_or_too_long_text_and_a_blocked_or_closed_user_stays_hidden(): void
    {
        $closed = $this->named('qaclosed', ['status' => 0]);

        $this->assertSame([], $this->found('   '));
        $this->assertSame([], $this->found(str_repeat('a', 201)));
        $this->assertSame([], $this->found('qaclosed'));
        $this->assertNotNull($closed->id);
    }

    public function test_the_base_alone_answers_the_users_without_a_picture_and_the_features_add_theirs(): void
    {
        $user = $this->named('qapicture');
        Profile::query()->updateOrCreate(['user_id' => $user->id], ['avatar' => 'avatars/qa-picture.png']);

        // with the features installed: the profile card (the picture among it)
        Sanctum::actingAs($this->me);
        $with = $this->getJson('api/search?keywords=qapicture')->assertOk()->json('data');
        $this->assertStringContainsString('avatars/qa-picture.png', (string) ($with['user'][0]['profile']['image'] ?? ''));

        // a base alone: no registration of any feature
        $kept = UserPayload::registered();
        UserPayload::flush();
        try {
            Sanctum::actingAs($this->me);
            $alone = $this->getJson('api/search?keywords=qapicture')->assertOk()->json('data');
        } finally {
            // the next test boots its own app, whose providers register again
            UserPayload::flush();
        }
        $this->assertNotEmpty($kept);
        $this->assertArrayNotHasKey('profile', $alone['user'][0]);
        $this->assertStringNotContainsString('qa-picture.png', json_encode($alone));
        $this->assertSame($user->id, (int) $alone['user'][0]['id']);
    }
}
