<?php

namespace Modules\VoiceRooms\Tests\Feature\Portal;

use App\Support\Scope\ScopedModels;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * R1 (wave 6): the base owns only 'user' in ScopedModels; bd/bd_team (agencies), country_account (regions/countries) and
 * room (voice rooms) are registered by their providers. The definitions must be exactly the ones the base used to carry.
 */
class ScopedModelsRegistrationTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    #[Group('needs:Bd')]
    #[Group('needs:AdminPositions')]
    #[Group('needs:AgencyApp')]
    public function test_the_booted_app_has_the_same_six_definitions_the_base_used_to_list(): void
    {
        $this->requireFeatures('Bd', 'AdminPositions', 'AgencyApp');
        $this->assertSame([
            'user' => ['model' => \App\Models\User::class, 'column' => 'country_id', 'via' => null, 'notFound' => 'User not found'],
            'bd' => ['model' => \Modules\Bd\Entities\Bd::class, 'column' => 'country_id', 'via' => null, 'notFound' => 'Bd not found'],
            'bd_team' => ['model' => \Modules\Bd\Entities\Bd::class, 'column' => 'country_id', 'via' => null, 'notFound' => 'Bd not found', 'team' => 'parent_id'],
            'country_account' => ['model' => \Modules\AdminPositions\Country\Entities\CountryAccount::class, 'column' => 'country_id', 'via' => null, 'notFound' => 'not found'],
            'room' => ['model' => \Modules\VoiceRooms\Entities\Room::class, 'column' => 'country_id', 'via' => 'owner', 'notFound' => 'Room not found'],
            'agency' => ['model' => \Modules\AgencyApp\Entities\Agency::class, 'column' => 'country_id', 'via' => null, 'notFound' => 'Agency not found'],
        ], $this->sorted(ScopedModels::all()));
    }

    public function test_the_room_definition_is_the_rooms_own(): void
    {
        $all = ScopedModels::all();

        $this->assertSame(['model' => \Modules\VoiceRooms\Entities\Room::class, 'column' => 'country_id', 'via' => 'owner', 'notFound' => 'Room not found'], $all['room']);
    }

    public function test_a_base_without_the_feature_providers_knows_only_the_user(): void
    {
        $before = ScopedModels::all();
        try {
            ScopedModels::flush();

            $this->assertSame(['user'], array_keys(ScopedModels::all()));
            $this->expectException(\InvalidArgumentException::class);
            ScopedModels::get('room');
        } finally {
            foreach ($before as $key => $definition) {
                if ($key !== 'user') {
                    ScopedModels::register($key, $definition, $this->ownerOf($key));
                }
            }
        }
    }

    public function test_another_feature_cannot_take_a_registered_key_and_nobody_can_take_the_base_one(): void
    {
        $definition = ['model' => \Modules\VoiceRooms\Entities\Room::class, 'column' => 'country_id', 'via' => 'owner', 'notFound' => 'x'];

        try {
            ScopedModels::register('room', $definition, 'someone-else');
            $this->fail('a second owner took the key');
        } catch (\LogicException $e) {
            $this->assertStringContainsString("'room' is already registered by 'rooms'", $e->getMessage());
        }

        $this->expectException(\LogicException::class);
        ScopedModels::register('user', $definition, 'rooms');
    }

    public function test_the_same_owner_registering_again_replaces_quietly(): void
    {
        $same = ScopedModels::get('room');
        ScopedModels::register('room', $same, 'rooms');

        $this->assertSame($same, ScopedModels::get('room'));
    }

    public function test_a_malformed_definition_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ScopedModels::register('half', ['model' => \Modules\VoiceRooms\Entities\Room::class], 'rooms');
    }

    private function ownerOf(string $key): string
    {
        return ['bd' => 'bd', 'bd_team' => 'bd', 'country_account' => 'admin_positions', 'room' => 'rooms', 'agency' => 'agencies'][$key];
    }

    /** @param array<string, array> $all */
    private function sorted(array $all): array
    {
        $order = ['user', 'bd', 'bd_team', 'country_account', 'room', 'agency'];
        $this->assertEqualsCanonicalizing($order, array_keys($all));

        return array_replace(array_flip($order), $all);
    }
}
