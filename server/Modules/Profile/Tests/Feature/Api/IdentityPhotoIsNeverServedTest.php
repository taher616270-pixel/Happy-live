<?php

namespace Modules\Profile\Tests\Feature\Api;

use App\Http\Resources\Api\V1\MiniUserResource;
use App\Http\Resources\Api\V1\ProfileResource;
use App\Http\Resources\Api\V1\ShortUserResource;
use App\Http\Resources\Api\V1\ShowUserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The photo of a user's identity document (profiles.image_id) is not part of any user card the API shows another user. The app never reads it. */
class IdentityPhotoIsNeverServedTest extends TestCase
{
    use DatabaseTransactions;

    private const SECRET = 'identity-proof-secret.jpg';

    private function userWithProof(): User
    {
        $user = User::factory()->create();
        $user->profile()->update(['image_id' => self::SECRET]);

        return User::with('profile')->find($user->id);
    }

    public function test_no_user_card_carries_the_identity_photo(): void
    {
        $user = $this->userWithProof();
        $this->assertSame(self::SECRET, $user->profile->image_id, 'the fixture stores the photo');

        $cards = [
            'mini' => (new MiniUserResource($user))->resolve(request()),
            'short' => (new ShortUserResource($user))->resolve(request()),
            'show' => (new ShowUserResource($user))->resolve(request()),
            'profile' => (new ProfileResource($user->profile))->resolve(request()),
        ];

        foreach ($cards as $name => $card) {
            $json = json_encode($card);
            $this->assertStringNotContainsString(self::SECRET, (string) $json, $name);
            $this->assertStringNotContainsString('image_id', (string) $json, $name);
        }
    }
}
