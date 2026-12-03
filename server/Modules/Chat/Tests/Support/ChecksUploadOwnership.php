<?php

namespace Modules\Chat\Tests\Support;

use App\Helpers\Common;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Support\ChatUploads;

/**
 * The same four questions for every place a message can name a stored file: whose it is, what it is, where it is, and that a delete leaves other people's files alone.
 */
trait ChecksUploadOwnership
{
    /** the way the app does it: ask /chatVideo for a link, put the bytes, send the returned name as a string */
    private function mint(User $by, string $name, string $mime): string
    {
        Sanctum::actingAs($by);
        $stored = $this->postJson('api/chatVideo', ['name' => $name, 'type' => $mime, 'folder' => 'chat'])->assertOk()->json('name');
        Storage::disk(Common::webDisk())->put($stored, str_repeat('a', 2048));

        return $stored;
    }

    /**
     * @param  callable(User, array): \Illuminate\Testing\TestResponse  $send
     * @param  callable(): int  $messageCount
     */
    private function assertOnlyYourOwnUploadIsAccepted(callable $send, User $me, User $other, callable $messageCount): void
    {
        Storage::fake(Common::webDisk());

        $victims = $this->mint($other, 'secret.m4a', 'audio/mp4');
        $mine = $this->mint($me, 'mine.m4a', 'audio/mp4');
        $before = $messageCount();

        $this->assertSame(422, $send($me, ['type' => 'voice', 'file' => $victims])->getStatusCode(), 'a file somebody else uploaded');

        Storage::disk(Common::webDisk())->put('uploads/x.php', str_repeat('a', 2048));
        ChatUploads::record($me->id, 'uploads/x.php');
        $this->assertSame(422, $send($me, ['type' => 'voice', 'file' => 'uploads/x.php'])->getStatusCode(), 'a script, even one the sender uploaded');

        Storage::disk(Common::webDisk())->put('private/b_secret_doc.pdf', str_repeat('a', 2048));
        $this->assertSame(422, $send($me, ['type' => 'voice', 'file' => 'private/b_secret_doc.pdf'])->getStatusCode(), 'a file nobody uploaded through the chat');

        $photo = $this->mint($me, 'p.png', 'image/png');
        $this->assertSame(422, $send($me, ['type' => 'voice', 'file' => $photo])->getStatusCode(), 'a picture sent as a voice note');
        $this->assertSame(422, $send($me, ['type' => 'video', 'file' => $mine])->getStatusCode(), 'a voice note sent as a video');

        $this->assertSame(422, $send($me, ['type' => 'voice', 'file' => 'https://evil.example/storage/' . $mine])->getStatusCode(), 'a link to another host, even with the name of your own upload');

        $this->assertSame(422, $send($me, ['type' => 'voice', 'file' => $mine . '?v=2'])->getStatusCode(), 'a name with a query');
        $this->assertSame(422, $send($me, ['type' => 'voice', 'file' => ['a.m4a', 'b.m4a']])->getStatusCode(), 'a list of strings is not a file');
        $this->assertSame(422, $send($me, ['type' => 'voice', 'file' => ['x' => 'y']])->getStatusCode(), 'a map is not a file');

        $real = $this->app['request'];
        $this->app->instance('request', \Illuminate\Http\Request::create('http://evil.example/api/x'));
        $this->assertNull(ChatUploads::ownedPath($me->id, 'https://evil.example/storage/' . $mine, 'audio'), 'a forged Host header does not make another host ours');
        $this->app->instance('request', $real);

        $this->assertSame($before, $messageCount(), 'nothing of the refused was stored');

        $this->assertContains($send($me, ['type' => 'voice', 'file' => $mine, 'duration' => '00:03'])->getStatusCode(), [200, 201], 'your own upload, as the app sends it');
        $this->assertContains($send($me, ['type' => 'image', 'file' => $photo])->getStatusCode(), [200, 201], 'your own picture');
        $this->assertSame($before + 2, $messageCount());
        $send($me, ['type' => 'voice', 'file' => strtoupper($mine)]);
        $this->assertEqualsCanonicalizing([$mine, $photo], \Illuminate\Support\Facades\DB::table('message_albums')->whereIn('user_id', [$me->id])->pluck('file')->unique()->values()->all(), 'what is stored is the registered name, however it was written');
    }

    /** a delete removes what the chat's upload route made and nothing used by another message, never a file it does not know */
    private function assertADeleteTouchesOnlyUnusedUploads(array $refs, array $keep): void
    {
        $deletable = ChatUploads::deletable($refs, []);
        foreach ($keep as $ref) {
            $this->assertNotContains($ref, $deletable, $ref . ' must survive');
        }
    }
}
