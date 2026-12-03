<?php

namespace Tests\Feature\Bans;

use App\Helpers\Common;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The evidence image of a ban, posted the way the drawer posts it (multipart to
 * _handle_action_): a bad file is a validation message, never a 500 and never a
 * ban; a good one is stored with the extension its CONTENT says.
 */
class BanEvidenceUploadTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        config(['queue.default' => 'sync']);
        Storage::fake(Common::webDisk());
    }

    private function postEvidence(\App\Models\User $user, UploadedFile $file)
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->banOperator(), 'admin');

        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/' . trim(config('admin.route.prefix'), '/') . '/_handle_action_', [
                '_action' => 'App_Admin_Actions_BanUser',
                'uid' => $user->uid, 'duration' => '1d', 'description' => 'x',
                'restrictions' => [$this->testRestriction()], 'img' => $file,
            ]);
    }

    /** A real file on disk, so the mime is sniffed from its bytes (a fake upload reports the mime of its NAME). */
    private function realFile(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ev');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function bans(\App\Models\User $user): int
    {
        return DB::table('bans')->where('user_id', $user->id)->count();
    }

    public function test_a_php_file_renamed_to_png_is_refused(): void
    {
        $user = $this->appUser();

        $response = $this->postEvidence($user, $this->realFile('proof.png', '<?php echo 1;'));

        $this->assertLessThan(500, $response->getStatusCode());
        $this->assertSame(0, $this->bans($user));
        $this->assertSame([], Storage::disk(Common::webDisk())->allFiles('bans'));
    }
}
