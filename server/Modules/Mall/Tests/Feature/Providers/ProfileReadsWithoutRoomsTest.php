<?php

namespace Modules\Mall\Tests\Feature\Providers;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * The store names no relation of the rooms: with the rooms not installed, the profile screen asked the user model for
 * `nowRoomOwner` (a relation the rooms add) and answered 500.
 */
class ProfileReadsWithoutRoomsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_profile_read_answers_with_the_store_installed_and_the_rooms_not(): void
    {
        if (! Module::has('Profile') || ! Module::isEnabled('Profile')) {
            $this->markTestSkipped('Profile is not installed in this tree');
        }
        // an installed feature is CLOSED until the admin opens it: the profile read answers only while its switch is open
        DB::table('app_features')->updateOrInsert(['slug' => 'profile'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('profile');
        $this->assertTrue(Module::isEnabled('Mall'));
        if (Module::has('VoiceRooms') && Module::isEnabled('VoiceRooms')) {
            $this->markTestSkipped('the rooms are installed here: this proves the profile read on a server without them');
        }

        // a server without the rooms' files has none of the rooms' null twins either (this tree carries the folder, so take the one the profile screen asked for away)
        $resolvers = new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'relationResolvers');
        $saved = $resolvers->getValue();
        $left = $saved;
        unset($left[User::class]['nowRoomOwner']);
        $resolvers->setValue(null, $left);
        try {
            [$me, $other] = User::factory()->count(2)->create()->all();
            Sanctum::actingAs($me);

            $this->getJson('api/profile/get/' . $other->id)->assertOk();
        } finally {
            $resolvers->setValue(null, $saved);
        }
    }
}
