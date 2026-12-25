<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use Modules\VoiceRooms\Admin\Controllers\RoomSettingsController;
use App\Helpers\Common;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * RoomSettingsController::store wrote every key of the
 * request into `configs`, so any holder of edit-room-settings could create or overwrite
 * any configs row. It now owns an explicit list (the inputs of room_settings.blade.php),
 * refuses the rest with 422 BEFORE anything is uploaded or written, and never accepts a
 * \App\Services\Settings\SensitiveKeyGuard::protectedKeys() key even if it were added to the list.
 */
class RoomSettingsStoreOwnsOnlyItsKeysTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** the media disk of this process only: on the real one, a test process beside this one deletes or lists the same pictures */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(\App\Services\Media\MediaFileService::webDisk());
    }

    private function platformAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i577_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'test admin',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function save(array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->platformAdmin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/room-settings', $data + ['_token' => csrf_token()]);
    }

    private function config(string $name): ?string
    {
        return DB::table('configs')->where('name', $name)->value('value');
    }

    public function test_a_key_the_screen_does_not_own_is_refused_and_not_written(): void
    {
        $name = 'i577_foreign_' . uniqid();

        $response = $this->save([$name => 'pwned']);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse(DB::table('configs')->where('name', $name)->exists(), 'an unowned key was written to configs');
    }

    public function test_a_plain_form_post_is_sent_back_with_the_error_and_nothing_is_written(): void
    {
        $name = 'i577_form_' . uniqid();
        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($this->platformAdmin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/room-settings', [$name => 'x', '_token' => csrf_token()]);

        $response->assertSessionHasErrors($name);
        $this->assertFalse(DB::table('configs')->where('name', $name)->exists());
    }

    public function test_a_foreign_key_next_to_a_legit_one_stops_the_whole_save(): void
    {
        \Modules\VoiceRooms\Entities\RoomRule::write('before');

        $response = $this->save(['room_rule' => 'after', 'i577_foreign' => 'x']);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('before', \Modules\VoiceRooms\Entities\RoomRule::text(), 'the legit half of a refused request was still saved');
    }

    public function test_an_existing_foreign_config_row_cannot_be_overwritten(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'i577_existing'], ['value' => 'original']);

        $this->save(['i577_existing' => 'changed']);

        $this->assertSame('original', $this->config('i577_existing'));
    }

    public function test_protected_money_keys_are_refused(): void
    {
        foreach (\App\Services\Settings\SensitiveKeyGuard::protectedKeys() as $key) {
            $response = $this->save([$key => '1']);

            $this->assertSame(422, $response->getStatusCode(), $key);
            $this->assertFalse(DB::table('configs')->where('name', $key)->exists(), "{$key} reached configs");
        }
    }

    public function test_no_owned_key_is_a_protected_key(): void
    {
        $this->assertSame([], array_values(array_intersect(RoomSettingsController::OWNED_KEYS, \App\Services\Settings\SensitiveKeyGuard::protectedKeys())));
    }

    public function test_the_screens_own_keys_are_still_saved(): void
    {
        $response = $this->save(['room_rule' => 'be kind', 'max_room_admin' => '7', 'show_room' => '0', 'paid_room' => '1', 'paid_room_amount' => '50']);

        $this->assertLessThan(400, $response->getStatusCode());
        $this->assertSame('be kind', \Modules\VoiceRooms\Entities\RoomRule::text());
        $this->assertSame('7', $this->config('max_room_admin'));
        $this->assertSame('0', $this->config('show_room'));
        $this->assertSame('1', $this->config('paid_room'));
    }

    public function test_an_array_value_for_an_owned_key_is_refused(): void
    {
        $response = $this->save(['room_rule' => ['a' => 'b']]);

        $this->assertSame(422, $response->getStatusCode());
    }

    public function test_the_dead_youtube_key_is_ignored_not_refused_and_not_written(): void
    {
        $response = $this->save(['youtube_key' => 'old', 'room_rule' => 'rules']);

        $this->assertLessThan(400, $response->getStatusCode());
        $this->assertFalse(DB::table('configs')->where('name', 'youtube_key')->exists());
        $this->assertSame('rules', \Modules\VoiceRooms\Entities\RoomRule::text());
    }

    // ---- review: key spellings, query string, and what reaches the disk before the check ----

    private function publicFiles(): array
    {
        return Storage::disk(\App\Services\Media\MediaFileService::webDisk())->allFiles('images');
    }

    private function dropNewFiles(array $before): void
    {
        foreach (array_diff($this->publicFiles(), $before) as $file) {
            Storage::disk(\App\Services\Media\MediaFileService::webDisk())->delete($file);
        }
    }

    private function sendRaw(array $data, array $files = [], string $query = '')
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->platformAdmin(), 'admin')->call(
            'POST',
            '/admin/room-settings' . $query,
            $data + ['_token' => csrf_token()],
            [],
            $files,
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );
    }

    public function test_look_alike_key_spellings_sent_as_json_are_refused_and_do_not_touch_the_owned_row(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'paid_room'], ['value' => 'orig']);

        foreach (['Paid_Room', 'PAID_ROOM', ' paid_room', 'paid_room ', "paid_room\0", "paid_room\n", 'paid_room_', 'paid-room', ''] as $key) {
            $this->app['auth']->forgetGuards();
            $response = $this->actingAs($this->platformAdmin(), 'admin')
                ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
                ->postJson('/admin/room-settings', [$key => 'pwn', '_token' => csrf_token()]);

            $this->assertSame(422, $response->getStatusCode(), 'accepted: ' . json_encode($key));
        }

        $this->assertSame('orig', $this->config('paid_room'));
    }

    public function test_a_key_in_the_query_string_is_refused(): void
    {
        $response = $this->sendRaw(['room_rule' => 'a'], [], '?evil_qs=1');

        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse(DB::table('configs')->where('name', 'evil_qs')->exists());
    }

    /** the two checks below say "no file was written": this one says an accepted picture does show on the very disk they list */
    public function test_an_accepted_upload_shows_on_the_disk_the_checks_list(): void
    {
        $before = $this->publicFiles();

        $response = $this->sendRaw([], ['open_mic_image' => UploadedFile::fake()->image('a.png')]);
        $stored = array_values(array_diff($this->publicFiles(), $before));

        $this->assertLessThan(400, $response->getStatusCode());
        $this->assertCount(1, $stored);
        $this->assertSame($stored[0], $this->config('open_mic_image'));
    }

    public function test_an_upload_next_to_a_foreign_key_stores_no_file_at_all(): void
    {
        $before = $this->publicFiles();

        $response = $this->sendRaw(['evil' => 'x'], ['open_mic_image' => UploadedFile::fake()->image('a.png')]);
        $stored = array_values(array_diff($this->publicFiles(), $before));
        $this->dropNewFiles($before);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame([], $stored, 'the file was written before the key check');
        $this->assertNull($this->config('open_mic_image'));
    }

    public function test_an_array_of_files_and_a_php_file_named_png_are_refused_and_stored_nowhere(): void
    {
        $before = $this->publicFiles();

        $many = $this->sendRaw([], ['open_mic_image' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png')]]);

        $tmp = tempnam(sys_get_temp_dir(), 'i577');
        file_put_contents($tmp, '<?php echo 1;');
        $php = $this->sendRaw([], ['close_mic_image' => new UploadedFile($tmp, 's.png', 'image/png', null, true)]);

        $stored = array_values(array_diff($this->publicFiles(), $before));
        $this->dropNewFiles($before);

        $this->assertSame(422, $many->getStatusCode());
        $this->assertSame(422, $php->getStatusCode());
        $this->assertSame([], $stored);
        $this->assertNull($this->config('open_mic_image'));
        $this->assertNull($this->config('close_mic_image'));
    }

    public function test_the_list_is_exactly_the_inputs_the_forms_post_here(): void
    {
        $blade = file_get_contents(base_path('Modules/VoiceRooms/Resources/views/admin/room_settings.blade.php'));
        // the hidden "back to default" forms post to reset-mic-image, not to store()
        $blade = preg_replace('~<form id="reset-[^>]*>.*?</form>~s', '', $blade);
        // the engine form posts to its own route (admin.room-settings.stream, StreamSettings::KEYS), not to store()
        $blade = preg_replace('~<form action="\{\{ route\(\'admin\.room-settings\.stream\'\) \}\}"[^>]*>.*?</form>~s', '', $blade);
        preg_match_all('~name="([a-z_]+)"~', $blade, $m);
        // The two mic inputs are drawn by voice_rooms::admin.partials.mic-image from this literal key list
        preg_match_all("~'((?:open|close)_mic_image)' => \[~", $blade, $mic);
        // the default room background is drawn by the same partial with a literal `'inputName' => '<key>'`
        preg_match_all("~'inputName' => '(default_room_background)'~", $blade, $named);
        $posted = array_values(array_unique(array_merge($m[1], $mic[1], $named[1])));

        $owned = array_merge(RoomSettingsController::OWNED_KEYS, RoomSettingsController::FILE_KEYS);

        $this->assertSame([], array_values(array_diff($owned, $posted)), 'the list names a key no form posts');
        $this->assertSame([], array_values(array_diff($posted, $owned)), 'a form posts a key the list does not own, so saving it would 422');
    }
}
