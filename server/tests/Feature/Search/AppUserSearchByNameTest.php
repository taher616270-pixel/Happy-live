<?php

namespace Tests\Feature\Search;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The app's search box (GET api/search?keywords=&page=1) finds a user by a part of the name, Arabic spelling variants being one spelling. */
class AppUserSearchByNameTest extends TestCase
{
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
        $this->me = User::factory()->create(['is_logout' => 0, 'name' => 'viewer-' . uniqid()]);
    }

    /** the exact request the app makes (EndPoints.search): same path, same parameters */
    private function found(string $keywords): array
    {
        Sanctum::actingAs($this->me);
        $json = $this->getJson('api/search?keywords=' . rawurlencode($keywords) . '&page=1')->assertOk()->json('data');

        return array_map('intval', array_column($json['user'] ?? [], 'id'));
    }

    private function named(string $name, array $extra = []): User
    {
        return User::factory()->create(array_merge(['name' => $name, 'status' => 1, 'is_logout' => 0], $extra));
    }

    public function test_the_owners_case_ahmed_with_hamza_finds_ahmed_without_it(): void
    {
        $u = $this->named('احمد سميرةاا');

        $this->assertContains($u->id, $this->found('أحمد'));
        $this->assertContains($u->id, $this->found('احمد'));
        $this->assertContains($u->id, $this->found('إحمد'));
        $this->assertContains($u->id, $this->found('سميره'));
    }

    public function test_marks_tatweel_ta_marbuta_and_alef_maqsura_are_ignored(): void
    {
        $u = $this->named('أَحْمَد');
        $this->assertContains($u->id, $this->found('احمد'));
        $this->assertContains($u->id, $this->found('احـمـد'));

        $m = $this->named('محمّد علي');
        $this->assertContains($m->id, $this->found('محمد ع'));

        $r = $this->named('فاطمة مصطفى');
        $this->assertContains($r->id, $this->found('فاطمه مصطفي'));
    }

    public function test_latin_is_case_insensitive_and_a_prefix_comes_before_a_containing_name(): void
    {
        $contains = $this->named('Big Ahmed Qz');
        $prefix = $this->named('Ahmed Qz');

        $this->assertSame([$prefix->id, $contains->id], $this->found('ahmed qz'));
    }

    public function test_arabic_prefix_comes_before_containing(): void
    {
        $contains = $this->named('علي احمد');
        $prefix = $this->named('احمد خالد');

        $ids = $this->found('أحمد');
        $this->assertSame([$prefix->id, $contains->id], array_values(array_intersect($ids, [$prefix->id, $contains->id])));
    }

    public function test_a_closed_user_stays_hidden_and_a_nonmatching_name_is_not_found(): void
    {
        $closed = $this->named('احمد مغلق', ['status' => 0]);
        $other = $this->named('خالد');

        $ids = $this->found('احمد');
        $this->assertNotContains($closed->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_a_wildcard_typed_is_a_plain_character(): void
    {
        $u = $this->named('qazxc');
        $this->assertNotContains($u->id, $this->found('q%c'));
        $this->assertNotContains($u->id, $this->found('q_zxc'));
    }

    public function test_the_number_search_still_works(): void
    {
        $u = $this->named('qa-number');

        // the number a user shows: his ID on a base alone, his public number where the add-on is on
        $this->assertContains($u->id, $this->found(\App\Support\Identity\UserNumber::of($u)));
    }
}
