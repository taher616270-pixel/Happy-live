<?php

namespace Modules\AdvancedLogin\Tests\Feature\Security;

use App\Http\Resources\Api\V1\ShowUserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * audit follow-up (bundled with the
 * Fixes).
 *
 * ShowUserResource is what UserController::showDataUser($id) returns for ANY
 * user id, not just the caller's own profile - so google_id/huawei_id going
 * out here handed every caller the two identifiers #301/#302/#321 are about
 * protecting, for every other user on the platform.
 */
class ShowUserResourceHidesProviderIdsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_google_and_huawei_ids_are_not_serialized(): void
    {
        $user = User::factory()->create([
            'google_id' => 'some-google-sub',
            'huawei_id' => 'some-huawei-sub',
        ]);

        $array = (new ShowUserResource($user))->toArray(Request::create('/'));

        $this->assertArrayNotHasKey('google_id', $array);
        $this->assertArrayNotHasKey('huawei_id', $array);
    }
}
