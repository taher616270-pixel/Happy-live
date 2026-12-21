<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Tests\TestCase;

/** The user's games percentage row is a relation this feature registers on the base User. */
final class GamesUtdUserRelationsTest extends TestCase
{
    public function test_the_add_on_registers_the_game_percentage_relation(): void
    {
        $this->assertInstanceOf(HasOne::class, (new User())->gamePercentage());
    }
}
