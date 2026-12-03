<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Support\Identity\UserNumber;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use ReflectionProperty;
use Tests\TestCase;

/**
 * UserNumber::exact with the public-number add-on on: the number a person is shown (uid) names him first; the small ID names a person only
 * when no one has that number, so a number that is Y's uid and X's id finds Y, never X.
 */
class UserNumberPrefersTheShownNumberTest extends TestCase
{
    use DatabaseTransactions;

    private mixed $parts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parts = (new ReflectionProperty(UserPayload::class, 'parts'))->getValue();
        UserPayload::register('uid', 'profile', fn ($userId) => (string) DB::table('users')->where('id', $userId)->value('uid'));
        $this->assertTrue(UserNumber::hasUid());
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(UserPayload::class, 'parts'))->setValue(null, $this->parts);
        parent::tearDown();
    }

    private function exact(string $typed): array
    {
        return User::query()->searchByUid($typed)->pluck('id')->all();
    }

    public function test_a_number_that_is_ys_uid_and_xs_id_finds_y_only(): void
    {
        $x = User::factory()->create();
        $y = User::factory()->create();
        DB::table('users')->where('id', $y->id)->update(['uid' => (string) $x->id]);

        $this->assertSame([$y->id], $this->exact((string) $x->id));
        $this->assertSame([$y->id], UserNumber::exact(User::query(), (string) $x->id)->pluck('id')->all());
        $this->assertSame([$y->id], User::query()->where('name', 'no-such-name')->orWhere(fn ($q) => $q->searchByUid((string) $x->id))->pluck('id')->all());
    }

    public function test_the_small_id_still_names_its_owner_when_no_one_has_that_number(): void
    {
        $x = User::factory()->create();
        $this->assertNotSame((string) $x->id, (string) $x->fresh()->getRawOriginal('uid'));

        $this->assertSame([$x->id], $this->exact((string) $x->id));
    }

    public function test_the_uid_finds_its_owner(): void
    {
        $x = User::factory()->create();
        if ((string) $x->fresh()->getRawOriginal('uid') === '') {
            DB::table('users')->where('id', $x->id)->update(['uid' => '7100' . $x->id]); // the public number is a feature's: a base alone gives none
        }
        $uid = (string) $x->fresh()->getRawOriginal('uid');

        $this->assertSame([$x->id], $this->exact($uid));
    }
}
