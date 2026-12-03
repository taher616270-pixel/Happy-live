<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Admin\Support\UserSearch;
use App\Http\Resources\Api\V1\MyDataResource;
use App\Http\Resources\Api\V1\ShowUserResource;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The nickname repeated the name, so the column is gone: a person with no name takes the nickname as the name once, the others keep
 * their name, and the base's search and answers work without the column. The base installed alone: no feature is needed.
 */
final class DropNicknameFromUsersTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_11_05_000000_drop_nickname_from_users_table.php';

    /** @var list<int> */
    private array $ids = [];

    protected function tearDown(): void
    {
        if ($this->ids !== [] && Schema::hasTable('users')) {
            DB::table('users')->whereIn('id', $this->ids)->delete();
        }
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path(self::MIGRATION);
    }

    private function user(string $name): int
    {
        $user = User::factory()->create(['name' => $name]);
        $this->ids[] = $user->id;

        return $user->id;
    }

    public function test_an_unnamed_user_takes_the_nickname_and_the_column_goes(): void
    {
        $migration = $this->migration();
        $migration->down(); // brings the column back: the shape of a server that still has it
        $this->assertTrue(Schema::hasColumn('users', 'nickname'));

        $unnamed = $this->user('');
        $named = $this->user('Real Name');
        $noNick = $this->user('');
        DB::table('users')->where('id', $unnamed)->update(['nickname' => 'Nick Only']);
        DB::table('users')->where('id', $named)->update(['nickname' => 'Other Nick']);

        $migration->up();

        $this->assertFalse(Schema::hasColumn('users', 'nickname'));
        $this->assertSame('Nick Only', DB::table('users')->where('id', $unnamed)->value('name'));
        $this->assertSame('Real Name', DB::table('users')->where('id', $named)->value('name'));
        $this->assertSame('', (string) DB::table('users')->where('id', $noNick)->value('name'));

        $migration->up(); // a second run changes nothing and does not fail
        $this->assertFalse(Schema::hasColumn('users', 'nickname'));
    }

    public function test_search_and_the_answers_work_without_the_column(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'nickname'));
        $id = $this->user('Zed Findable');
        $user = User::findOrFail($id);

        $found = User::query()->where(fn ($q) => UserSearch::match($q, 'Findable'))->pluck('id')->all();
        $this->assertContains($id, $found);

        $show = (new ShowUserResource($user))->toArray(request());
        $this->assertArrayNotHasKey('nickname', $show);
        $this->assertSame('Zed Findable', $show['name']);

        $mine = (new MyDataResource($user))->toArray(request());
        $this->assertArrayNotHasKey('nickname', $mine);
        $this->assertArrayHasKey('gender', $mine);
        $this->assertStringNotContainsString('custom_image', (string) json_encode($mine['gender']));
    }
}
