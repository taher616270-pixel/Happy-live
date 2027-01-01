<?php

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The VIP products screen (wares-vips) deletes through Encore's Form::destroy(), which removes the files of the form's own file fields BEFORE it
 * deletes the row, with no way back when the row delete is then refused or fails. The form was built from the request even in a delete, so
 * the one thing in a delete that names a kind (?type=4 in the address, or a type in the body) gave it the picture and animation fields of
 * that kind: a delete another feature's listener refused after that point left the row in the panel without its files. The panel's own
 * delete icon names no kind, so only a request made by hand reached it (the store's WareController closed the same door with isDeleting()).
 *
 * The form of a delete has no file field, whatever the request names: the pictures of a deleted product are removed by the store itself once
 * the delete has committed (Mall 2.1.17 and later, on the product model's deleted event), never by this form ahead of it, so what the cases
 * below pin holds with or without that store version: they look at the moment the row delete begins and at a refused delete, not at the
 * end state of a delete that went through. Every case puts real files on a fake 'admin' disk and looks at the disk. The shapes of one case
 * run inside one test (the app is booted once) and every shape that goes wrong is named in the failure.
 */
class VipProductDeleteTakesNoFileBeforeTheRowTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** a kind the screen may be asked for: one with a privilege row (without it the screen ignores the type in a request) */
    private const KIND = 4;

    /** the panel's own delete icon names no kind; the other two shapes name one, which used to give the form its file fields */
    private const SHAPES = ['the panel as it sends it' => 'plain', 'the kind in the address' => 'address', 'the kind in the body' => 'body'];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');
        Storage::fake('admin');

        DB::table('vip_privileges')->updateOrInsert(['type' => self::KIND], ['name' => 'QA frame', 'created_at' => now(), 'updated_at' => now()]);

        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-vpd-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VPD', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]
            + (Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []));
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($adminId), 'admin');
    }

    protected function tearDown(): void
    {
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');

        parent::tearDown();
    }

    /** @return class-string<\Illuminate\Database\Eloquent\Model> the store's product model, the one the products screen deletes */
    private function wareModel(): string
    {
        return app(\Modules\Vip\Contracts\VipWares::class)->modelClass();
    }

    /** @return array{0:int, 1:string, 2:string} an exclusive VIP row with its picture in images/ and its animation in files/, where the panel's own upload puts them */
    private function product(string $tag): array
    {
        $picture = 'images/qa-vpd-' . $tag . '-' . uniqid() . '.png';
        $animation = 'files/qa-vpd-' . $tag . '-' . uniqid() . '.svga';
        Storage::disk('admin')->put($picture, 'bytes');
        Storage::disk('admin')->put($animation, 'bytes');

        $id = DB::table('wares')->insertGetId([
            'name' => 'qa-vpd-' . $tag . '-' . uniqid(), 'get_type' => 1, 'type' => self::KIND, 'level' => 7, 'price' => 0, 'expire' => 30,
            'show_img' => $picture, 'img2' => $animation, 'is_active_for_vip' => 1, 'enable' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$id, $picture, $animation];
    }

    /** a feature that listens to the product's deleting event after the store did (a reward guard is one), and says no to this row */
    private function refuseTheDeleteOf(int $id): void
    {
        $this->wareModel()::deleting(function ($ware) use ($id): void {
            if ((int) $ware->getKey() === $id) {
                throw new \Exception('QA: another feature holds this product');
            }
        });
    }

    /** @param  array<int, array{0:bool, 1:bool}>  $seen  filled with what the disk held (picture, animation) the moment the delete of the row began */
    private function watchTheDiskWhenTheDeleteOfARowBegins(int $id, string $picture, string $animation, array &$seen): void
    {
        $this->wareModel()::deleting(function ($ware) use ($id, $picture, $animation, &$seen): void {
            if ((int) $ware->getKey() === $id) {
                $seen[$id] = [Storage::disk('admin')->exists($picture), Storage::disk('admin')->exists($animation)];
            }
        });
    }

    private function deleteProducts(string $ids, string $shape): TestResponse
    {
        return match ($shape) {
            'address' => $this->delete("/admin/wares-vips/{$ids}?type=" . self::KIND),
            'body' => $this->delete("/admin/wares-vips/{$ids}", ['type' => self::KIND]),
            default => $this->delete("/admin/wares-vips/{$ids}"),
        };
    }

    public function test_a_delete_another_feature_refuses_keeps_the_row_and_both_files(): void
    {
        $problems = [];
        foreach (self::SHAPES as $label => $shape) {
            [$id, $picture, $animation] = $this->product('refused');
            $this->refuseTheDeleteOf($id);

            $response = $this->deleteProducts((string) $id, $shape);

            if ($response->json('status') !== false) {
                $problems[] = "{$label}: the delete was not answered as refused";
            }
            if (! DB::table('wares')->where('id', $id)->exists()) {
                $problems[] = "{$label}: the row of a refused delete is gone";
            }
            if (! Storage::disk('admin')->exists($picture)) {
                $problems[] = "{$label}: the picture of a product whose delete was refused is gone";
            }
            if (! Storage::disk('admin')->exists($animation)) {
                $problems[] = "{$label}: the animation of a product whose delete was refused is gone";
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_both_files_are_still_there_when_the_delete_of_the_row_begins(): void
    {
        $problems = [];
        foreach (self::SHAPES as $label => $shape) {
            [$id, $picture, $animation] = $this->product('begins');
            $seen = [];
            $this->watchTheDiskWhenTheDeleteOfARowBegins($id, $picture, $animation, $seen);

            $response = $this->deleteProducts((string) $id, $shape);

            if ($response->json('status') !== true) {
                $problems[] = "{$label}: the delete was not answered as done";
            }
            if (DB::table('wares')->where('id', $id)->exists()) {
                $problems[] = "{$label}: the row is still there after its delete";
            }
            if (($seen[$id] ?? null) !== [true, true]) {
                $problems[] = "{$label}: the form of the delete took a file ahead of the row (picture, animation held when the row delete began: " . json_encode($seen[$id] ?? null) . ')';
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_a_batch_whose_last_row_is_refused_keeps_that_rows_files(): void
    {
        $problems = [];
        foreach (self::SHAPES as $label => $shape) {
            [$first] = $this->product('batch-first');
            [$refused, $picture, $animation] = $this->product('batch-refused');
            $this->refuseTheDeleteOf($refused);

            $response = $this->deleteProducts("{$first},{$refused}", $shape);

            if ($response->json('status') !== false) {
                $problems[] = "{$label}: the batch was not answered as refused";
            }
            if (! DB::table('wares')->where('id', $refused)->exists()) {
                $problems[] = "{$label}: the refused row of a batch is gone";
            }
            if (! Storage::disk('admin')->exists($picture) || ! Storage::disk('admin')->exists($animation)) {
                $problems[] = "{$label}: a file of the refused row of a batch is gone";
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_the_create_and_the_edit_screens_still_carry_the_file_fields_of_the_kind(): void
    {
        [$id] = $this->product('screens');

        $create = $this->get('/admin/wares-vips/create?type=' . self::KIND)->assertOk()->getContent();
        $edit = $this->get("/admin/wares-vips/{$id}/edit")->assertOk()->getContent();

        foreach (['create' => $create, 'edit' => $edit] as $screen => $html) {
            $this->assertStringContainsString('name="show_img"', $html, "the {$screen} screen has lost the picture field");
            $this->assertStringContainsString('name="img2"', $html, "the {$screen} screen has lost the animation field");
        }
    }
}
