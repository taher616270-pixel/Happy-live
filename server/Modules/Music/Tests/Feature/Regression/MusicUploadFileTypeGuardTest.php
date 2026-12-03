<?php

namespace Modules\Music\Tests\Feature\Regression;

use Modules\Music\Entities\Music;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * GUARD: POST /api/music/create validated `url` with 'required' and nothing
 * else, so any authenticated user could register ANY object on the media disk
 * as a track - a .php, an .html, a chat video, another user's uploaded ID card
 * - and MusicController@index hands the whole table to every client, which
 * plays it in the voice room.
 *
 * The bytes never pass through this endpoint: the app PUTs them to the signed
 * URL from /generate-upload-link and posts back only the object NAME, which
 * lands in music.url verbatim. So the check here is on the REFERENCE (shape +
 * audio extension), the same two-part rule the reels publish path uses.
 *
 * Two properties are locked:
 *  1. a non-audio reference is refused and no row is written;
 *  2. the live publish shape ('<folder>/<uid>_<name>.mp3') still passes - a
 *     stricter rule would break music upload on every shipped client.
 */
class MusicUploadFileTypeGuardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs the meow_qa_test MySQL schema.');
        }

        foreach (['music', 'personal_access_tokens'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing; provision meow_qa_test first.");
            }
        }
    }

    /** @return array<string, array{0: string}> */
    public static function nonAudioReferences(): array
    {
        return [
            'php'            => ['pre-sign/9a1b_shell.php'],
            'html'           => ['pre-sign/9a1b_page.html'],
            'video'          => ['pre-sign/9a1b_clip.mp4'],
            'image'          => ['pre-sign/9a1b_pic.png'],
            'pdf'            => ['pre-sign/9a1b_doc.pdf'],
            'no extension'   => ['pre-sign/9a1b_track'],
            'traversal'      => ['../../.env'],
            'absolute path'  => ['/etc/passwd'],
            'remote url'     => ['https://evil.example/payload.mp3'],
        ];
    }

    /**
     * @dataProvider nonAudioReferences
     */
    public function test_a_non_audio_reference_is_refused_and_stores_nothing(string $url): void
    {
        $user = User::factory()->create();

        $response = $this->postJson(
            'api/music/create',
            ['url' => $url, 'name' => 'QA-REJECT'],
            $this->appAuthHeaders($user)
        );

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'), 'POST music/create accepted ' . $url);
        $this->assertSame(
            0,
            Music::where('user_id', $user->id)->count(),
            'a refused upload still wrote a music row for ' . $url
        );
    }

    /**
     * A file posted as `url` (not the object-name shape the app uses) must not
     * slip past either: the column is text, so an UploadedFile there is never
     * a track.
     */
    public function test_a_posted_file_is_refused(): void
    {
        $user = User::factory()->create();
        $tmp = sys_get_temp_dir() . '/music_guard_' . uniqid() . '.bin';
        file_put_contents($tmp, '<?php echo 42; ?>');

        $response = $this->post(
            'api/music/create',
            ['url' => new UploadedFile($tmp, 'shell.php', 'application/x-php', null, true)],
            $this->appAuthHeaders($user)
        );

        $response->assertStatus(422);
        $this->assertSame(0, Music::where('user_id', $user->id)->count());
    }

    /**
     * The refusal must reach the user in their own language: the message is a
     * translation key, not a raw English sentence baked into the controller.
     */
    public function test_the_refusal_message_comes_from_the_translation_files(): void
    {
        $this->assertNotSame(
            'music::api_responses.music_file_not_audio',
            __('music::api_responses.music_file_not_audio', [], 'en'),
            'the English message is missing from resources/lang/en/api_responses.php'
        );

        $this->assertNotSame(
            __('music::api_responses.music_file_not_audio', [], 'en'),
            __('music::api_responses.music_file_not_audio', [], 'ar'),
            'the Arabic translation is missing, so Arabic users would read English'
        );
    }

    /**
     * REGRESSION FLOOR: this is the shape UploadObjectName::build() produces
     * and every shipped client posts. If this fails, music upload is dead.
     */
    public function test_the_live_presigned_audio_shape_is_still_accepted(): void
    {
        $user = User::factory()->create();
        $url = 'pre-sign/0f8fad5b-d9cb-469f-a165-70867728950e_my-track.mp3';

        $response = $this->postJson(
            'api/music/create',
            ['url' => $url, 'name' => 'QA-ACCEPT'],
            $this->appAuthHeaders($user)
        );

        $response->assertOk();
        $this->assertSame(1, Music::where('user_id', $user->id)->where('url', $url)->count());
    }

    /**
     * @dataProvider audioExtensions
     */
    public function test_every_audio_extension_the_receiver_writes_is_accepted(string $extension): void
    {
        $user = User::factory()->create();

        $this->postJson(
            'api/music/create',
            ['url' => 'pre-sign/uid_track.' . $extension],
            $this->appAuthHeaders($user)
        )->assertOk();
    }

    /** @return array<string, array{0: string}> */
    public static function audioExtensions(): array
    {
        // The audio subset of LocalUploadController::ALLOWED_EXTENSIONS: the
        // receiver already wrote these bytes, so refusing them here would strand
        // an upload that has already succeeded.
        return [
            'mp3' => ['mp3'],
            'wav' => ['wav'],
            'm4a' => ['m4a'],
            'aac' => ['aac'],
            'ogg' => ['ogg'],
        ];
    }

    /**
     * A real Sanctum bearer: CheckLatestToken (single-device login) rejects any
     * request whose user has no resolvable newest token, so Sanctum::actingAs()
     * would 401 on every /api route.
     */
    private function appAuthHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('qa-music-type')->plainTextToken];
    }
}
