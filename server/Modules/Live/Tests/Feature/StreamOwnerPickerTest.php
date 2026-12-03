<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Models\LiveStream;
use Tests\TestCase;

/**
 * The picker of the panel's live-streams form (`search/users8`): it lists the people who have no live stream yet, found by name or id, and
 * only for a signed-in caller.
 */
final class StreamOwnerPickerTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $name): User
    {
        $u = User::factory()->create(['name' => $name]);

        return $u;
    }

    /** @return list<int> */
    private function ids(array $json): array
    {
        return array_map(fn ($r) => (int) $r['id'], $json['data'] ?? []);
    }

    public function test_it_lists_a_person_with_no_stream_and_leaves_out_one_who_has_a_stream(): void
    {
        $free = $this->user('Pickerfree ' . uniqid());
        $owner = $this->user('Pickerowner ' . uniqid());
        LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'QA', 'status' => 1, 'is_live' => false, 'is_broadcasting' => false]);
        Sanctum::actingAs($this->user('Caller ' . uniqid()));

        $ids = $this->ids($this->getJson(route('search.users8', ['q' => 'Picker']))->assertOk()->json());

        $this->assertContains($free->id, $ids);
        $this->assertNotContains($owner->id, $ids);
    }

    public function test_it_finds_by_name(): void
    {
        $name = 'Zzpick' . uniqid();
        $match = $this->user($name);
        $other = $this->user('Yyother ' . uniqid());
        Sanctum::actingAs($this->user('Caller ' . uniqid()));

        $ids = $this->ids($this->getJson(route('search.users8', ['q' => $name]))->assertOk()->json());

        $this->assertContains($match->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_it_is_closed_to_a_caller_who_is_not_signed_in(): void
    {
        $this->getJson(route('search.users8', ['q' => 'a']))->assertUnauthorized();
    }
}
