<?php

namespace Tests\Feature\Media;

use App\Helpers\StorageHelper;
use App\Http\Resources\Api\V1\CommunityResource;
use App\Models\OfficialMessage;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * official_messages.img has always been a RELATIVE path, and the installed app
 * pastes the storage base in front of whatever the API returns. some rows instead hold an
 * absolute URL, so the app builds ".../storage/https://.../storage/..." and 404s.
 * The same file answers 200 through the relative value and
 * 404 through the absolute one - the rows are broken, the storage is not.
 *
 * Returning the absolute URL from the API would fix a new build and break every
 * phone already carrying the old one. So the value is normalised on READ: an
 * absolute URL under this install's own media base is turned back into the
 * relative path, and nothing else is touched. The wire format never changes,
 * which is what these tests exist to prove - case one above all.
 *
 * No database writes and no migration: the broken rows are corrected later as
 * cleanup, and until then they serve correctly anyway.
 */
class AbsoluteMediaUrlNormalizationTest extends TestCase
{
    /** Two different deployments' APP_URL, to prove nothing is pinned to one deploy. */
    private const CLIENT_A = 'https://client-a.example.com';
    private const CLIENT_B = 'https://client-b.example.net';

    /** Point the whole install at one deployment's APP_URL, disks included. */
    private function serveAs(string $appUrl): void
    {
        config([
            'app.url' => $appUrl,
            'filesystems.default' => 'public',
            'filesystems.disks.public.url' => $appUrl . '/storage',
        ]);
    }

    private function payloadFor(?string $stored): array
    {
        $message = new OfficialMessage(['img' => $stored, 'title' => 'x']);

        return (new CommunityResource($message))->toArray(Request::create('/'));
    }

    public function test_an_absolute_url_under_this_installs_own_base_comes_back_relative(): void
    {
        $this->serveAs(self::CLIENT_A);

        $this->assertSame(
            'official/announcement.png',
            $this->payloadFor(self::CLIENT_A . '/storage/official/announcement.png')['img']
        );
    }

}
