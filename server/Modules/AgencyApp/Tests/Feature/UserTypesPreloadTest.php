<?php

namespace Modules\AgencyApp\Tests\Feature;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The speed rule (owner 11-12): a list of users reads what `user_types` needs (the charge agency each one owns) once for the page. The
 * moments' feed read one statement of agencies for each author (MomentFeedQueryCountTest, 11-14). A users query preloaded with the key
 * `user_types` answers every user's types with no further statement, and the same types as one user read alone.
 */
final class UserTypesPreloadTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<int> */
    private array $ids = [];

    private int $owner = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('agencies')) {
            $this->markTestSkipped('needs the agencies table');
        }
        for ($i = 0; $i < 5; $i++) {
            $this->ids[] = (int) User::factory()->create(['agency_id' => 0, 'type_user' => $i % 3])->id;
        }
        $this->owner = $this->ids[3];
        // a charge agency (type 2, the charge agencies' scope); no country row is needed for what is measured
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert([
            'name' => 'QA-TYPES-' . uniqid(), 'type' => 2, 'country_id' => 0, 'app_owner_id' => $this->owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
    }

    /** @return array<int, array> id => user_types, and the statements run while they were read */
    private function typesOf($users): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $types = [];
        foreach ($users as $user) {
            $types[(int) $user->id] = UserPayload::value(null, 'user_types', $user, [0]);
        }
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return [$types, $queries];
    }

    public function test_a_preloaded_page_of_users_answers_its_types_with_no_further_statement(): void
    {
        $users = UserPayload::preload(User::query()->whereIn('id', $this->ids)->orderBy('id'), 'user_types')->get();

        [$types, $queries] = $this->typesOf($users);

        $this->assertSame([], $queries, count($queries) . " statements for 5 users:\n" . implode("\n", $queries));
        $this->assertCount(5, $types);
        $this->assertContains(3, $types[$this->owner], 'the owner of a charge agency');
        foreach ($this->ids as $id) {
            $alone = User::query()->find($id)->user_types;
            $this->assertSame($alone, $types[$id], "the types of user {$id} as read alone");
        }
    }

    /**
     * the measure sees the statements: the same page with no preload reads the agencies twice for each user (the host agency he owns and the
     * charge agency he owns: user_types is each role since agencies 1.7.66)
     */
    public function test_without_the_preload_each_user_costs_a_statement(): void
    {
        $users = User::query()->whereIn('id', $this->ids)->orderBy('id')->get();

        [, $queries] = $this->typesOf($users);

        $this->assertCount(10, array_filter($queries, fn ($q) => str_contains($q, 'from `agencies`')));
    }
}
