<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\Admin;
use App\Support\Uploads\UploadScope;
use App\Support\Uploads\UploadScopes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Services\LevelBulkImages;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The bulk creation of levels with images: the page, and the endpoint it calls for each batch of files. */
final class LevelBulkImagesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'levels'], ['name' => 'levels', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_levels');
        Storage::fake('public');
        config(['filesystems.disks.public.driver' => 'local']);
        if (! UploadScopes::has('levels_badges')) {
            UploadScopes::register(new UploadScope('levels_badges', 2097152, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], 'levels'));
        }
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        LevelTier::flushLevelCaches();
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_levels');
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'lb-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lb', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function png(string $name): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lbi');
        file_put_contents($tmp, base64_decode(self::PNG));

        return new UploadedFile($tmp, $name, null, null, true);
    }

    private function bulk(array $data, array $files)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->admin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/level-bulk-images', $data + ['files' => $files, '_token' => csrf_token()]);
    }

    private function tier(int $type, int $level): ?object
    {
        return DB::table('level_tiers')->where(['type' => $type, 'level' => $level])->first();
    }

    public function test_the_number_in_the_file_name_is_the_level(): void
    {
        $this->assertSame(12, LevelBulkImages::levelInName('level-12.png'));
        $this->assertSame(7, LevelBulkImages::levelInName('007.webp'));
        $this->assertSame(3, LevelBulkImages::levelInName('lv_3_gold.png'));
        $this->assertNull(LevelBulkImages::levelInName('gold.png'));
    }

    public function test_pictures_go_to_the_levels_that_exist_by_file_name(): void
    {
        DB::table('level_tiers')->insert([['type' => 2, 'level' => 1, 'exp' => 100, 'img' => ''], ['type' => 2, 'level' => 2, 'exp' => 200, 'img' => '']]);

        $response = $this->bulk(['level_type' => 2, 'mode' => 'name'], [$this->png('level-1.png'), $this->png('level-2.png')])->assertOk();

        $this->assertSame(['updated', 'updated'], array_column($response->json('files'), 'result'));
        foreach ([1, 2] as $level) {
            $img = $this->tier(2, $level)->img;
            $this->assertStringStartsWith('levels', $img);
            Storage::disk('public')->assertExists($img);
        }
        $this->assertSame(100, (int) $this->tier(2, 1)->exp, 'the exp of an existing level is not touched');
    }

    public function test_the_order_of_the_files_gives_the_levels_from_the_first_level(): void
    {
        DB::table('level_tiers')->insert([['type' => 1, 'level' => 5, 'exp' => 100, 'img' => ''], ['type' => 1, 'level' => 6, 'exp' => 200, 'img' => '']]);

        $this->bulk(['level_type' => 1, 'mode' => 'order', 'start_level' => 5, 'positions' => [0, 1]], [$this->png('a.png'), $this->png('b.png')])->assertOk();

        $this->assertNotSame('', $this->tier(1, 5)->img);
        $this->assertNotSame('', $this->tier(1, 6)->img);
    }

    public function test_a_level_that_does_not_exist_is_refused_without_a_curve_and_created_with_one(): void
    {
        $refused = $this->bulk(['level_type' => 2, 'mode' => 'name'], [$this->png('3.png')])->assertOk()->json('files.0');
        $this->assertSame('failed', $refused['result']);
        $this->assertNull($this->tier(2, 3));

        $created = $this->bulk(['level_type' => 2, 'mode' => 'name', 'create_missing' => 1, 'levels_count' => 10, 'first_exp' => 1000, 'last_exp' => 5000], [$this->png('3.png')])->assertOk()->json('files.0');
        $this->assertSame('created', $created['result']);
        $row = $this->tier(2, 3);
        $this->assertNotNull($row);
        $this->assertSame((new \Modules\Levels\Services\LevelCurveService())->generateToTarget(10, 1000, 5000)[3], (int) $row->exp);
        Storage::disk('public')->assertExists($row->img);
    }

    public function test_one_bad_file_does_not_stop_the_others(): void
    {
        DB::table('level_tiers')->insert(['type' => 2, 'level' => 1, 'exp' => 100, 'img' => '']);
        $notImage = UploadedFile::fake()->createWithContent('level-2.png', '<?php echo 1;');

        $response = $this->bulk(['level_type' => 2, 'mode' => 'name'], [$this->png('nonumber.png'), $this->png('level-1.png')]);

        $response->assertOk();
        $this->assertSame(['failed', 'updated'], array_column($response->json('files'), 'result'));
        $this->assertNotSame('', $this->tier(2, 1)->img);

        $this->assertSame('failed', $this->bulk(['level_type' => 2, 'mode' => 'name'], [$notImage])->assertOk()->json('files.0.result'));
        $this->assertSame('', $this->tier(2, 2)?->img ?? '');
    }

    public function test_two_files_for_one_level_in_one_selection_keep_the_first(): void
    {
        DB::table('level_tiers')->insert(['type' => 2, 'level' => 1, 'exp' => 100, 'img' => '']);

        $response = $this->bulk(['level_type' => 2, 'mode' => 'name'], [$this->png('1.png'), $this->png('level-1.png')])->assertOk();

        $this->assertSame(['updated', 'failed'], array_column($response->json('files'), 'result'));
    }

    public function test_a_curve_that_would_break_the_order_of_the_ladder_is_reported_not_saved(): void
    {
        DB::table('level_tiers')->insert(['type' => 2, 'level' => 5, 'exp' => 10, 'img' => '']);

        $row = $this->bulk(['level_type' => 2, 'mode' => 'name', 'create_missing' => 1, 'levels_count' => 10, 'first_exp' => 1000, 'last_exp' => 5000], [$this->png('3.png')])->assertOk()->json('files.0');

        $this->assertSame('failed', $row['result']);
        $this->assertNull($this->tier(2, 3));
    }

    public function test_the_page_opens_with_the_form_and_a_ladder_the_feature_does_not_own_is_refused(): void
    {
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/level-bulk-images')->assertOk()->getContent();
        $this->assertStringContainsString('id="levelBulkForm"', $html);
        $this->assertStringContainsString('name="files[]"', $html);

        $this->bulk(['level_type' => 9, 'mode' => 'name'], [$this->png('1.png')])->assertStatus(422);
    }
}
