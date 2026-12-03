<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Admin\Controllers\MainController;
use Encore\Admin\Form;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Mall\Http\Middleware\WareInUseDeleteGuard;
use Modules\Mall\Models\Ware;
use Modules\Mall\Support\WareUsage;
use Modules\Mall\Tests\Support\LogsInAsWareDeleter;
use Modules\Mall\Tests\Support\RequiresFeatures;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner decision 2026-11-04: a product another feature still gives as a prize cannot be deleted, and the refusal comes BEFORE the panel
 * touches a row or a file (Encore's Form::destroy loops a batch with no transaction and wipes a product's pictures ahead of its row).
 *
 * WareInUseDeleteTest holds the rule on /admin/wares. This file holds what that one cannot:
 *  - the whole batch: a used product in any place of a comma-separated list, and every row and every file of every id still there;
 *  - a guard that must not reach a screen that only shares the NUMBER of a used product;
 *  - every other door of the panel that deletes a product, found in the router the way a future door will be (a delete route of a panel
 *    controller whose form is built over the product model), not named by hand. Doors of other features run when those are installed
 *    (wares-vips and ware-gifts are the VIP screens); special-wares no longer deletes a product (its form is the special ID number) and
 *    ware-management only redirects.
 *
 * Two shapes of the delete are sent: the panel's own (it names no kind) and one that names the kind (?type=4). A product's pictures are removed
 * by the store once its row is gone (WarePictures, WarePicturesGoWithTheProductTest), never ahead of it, so "the files are still there" after a
 * refusal is the guard's doing in both shapes, and the control test shows the files really go when nothing is used.
 */
class WareInUseDeleteDoorsTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInAsWareDeleter;
    use ProvisionsAdminRbac;
    use RequiresFeatures;

    private const OWNER = 'qa_doors_feature';

    /** the kind that carries both picture fields of a product form (WareFormFields::BY_TYPE) */
    private const NAMING_THE_KIND = '?type=4';

    /** @var list<int> the products the pretend feature still hands out */
    private array $inUse = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        $this->openTheStoreAndLogInAsSuperAdmin();
        Storage::fake('admin');

        WareUsage::register(
            self::OWNER,
            fn (): string => 'QA prize screen',
            fn (array $ids): array => array_map(
                fn (int $id): array => ['ware_id' => $id, 'reward' => 'Weekly top 1', 'url' => 'https://example.test/qa-prizes/' . $id],
                array_values(array_intersect($ids, $this->inUse))
            )
        );
    }

    protected function tearDown(): void
    {
        WareUsage::forget(self::OWNER);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');
        parent::tearDown();
    }

    /** @return array{0:int, 1:list<string>} a product that has its two pictures on the disk where the panel's upload puts them (images/, files/), and where they are */
    private function wareWithFiles(): array
    {
        $tag = uniqid();
        $files = ['show_img' => "images/qa-doors-show-{$tag}.png", 'img2' => "files/qa-doors-anim-{$tag}.svga"];
        foreach ($files as $path) {
            Storage::disk('admin')->put($path, 'bytes');
        }

        return [$this->qaWare($files), array_values($files)];
    }

    /** @param list<array{0:int, 1:list<string>}> $wares */
    private function assertEveryRowAndFileStays(array $wares, string $where): void
    {
        foreach ($wares as [$id, $files]) {
            $this->assertDatabaseHas('wares', ['id' => $id]);
            foreach ($files as $path) {
                $this->assertTrue(Storage::disk('admin')->exists($path), "{$where}: the file {$path} of product #{$id} was wiped");
            }
        }
    }

    /** @return array<string, array{0:int, 1:string}> where the used product stands in a batch of three, and the shape of the request */
    public static function batches(): array
    {
        return [
            'used first, as the panel sends it' => [0, ''],
            'used in the middle, as the panel sends it' => [1, ''],
            'used last, as the panel sends it' => [2, ''],
            'used first, naming the kind' => [0, self::NAMING_THE_KIND],
            'used in the middle, naming the kind' => [1, self::NAMING_THE_KIND],
            'used last, naming the kind' => [2, self::NAMING_THE_KIND],
        ];
    }

    /** @dataProvider batches */
    public function test_a_batch_keeps_every_row_and_every_file_wherever_the_used_product_stands(int $position, string $shape): void
    {
        $wares = [$this->wareWithFiles(), $this->wareWithFiles(), $this->wareWithFiles()];
        $used = $wares[$position][0];
        $this->inUse = [$used];

        $response = $this->delete('/admin/wares/' . implode(',', array_column($wares, 0)) . $shape);

        $response->assertStatus(200);
        $response->assertJson(['status' => false]);
        $this->assertStringContainsString("#{$used}", $response->json('message'));
        $this->assertEveryRowAndFileStays($wares, 'a batch with a used product');
    }

    /** the control of the test above: with nothing used the panel deletes the rows and their pictures, in both shapes of the request */
    public function test_the_same_batch_without_a_used_product_deletes_the_rows_and_wipes_the_files(): void
    {
        foreach (['', self::NAMING_THE_KIND] as $shape) {
            $this->assertTheBatchGoesWithItsFiles($shape);
        }
    }

    private function assertTheBatchGoesWithItsFiles(string $shape): void
    {
        $wares = [$this->wareWithFiles(), $this->wareWithFiles(), $this->wareWithFiles()];

        $this->delete('/admin/wares/' . implode(',', array_column($wares, 0)) . $shape)->assertJson(['status' => true]);

        foreach ($wares as [$id, $files]) {
            $this->assertDatabaseMissing('wares', ['id' => $id]);
            foreach ($files as $path) {
                $this->assertFalse(Storage::disk('admin')->exists($path), "the file {$path} of the deleted product #{$id} is still on the disk");
            }
        }
    }

    /**
     * The form a delete route's controller builds, the way the guard builds it: inside a request that is bound to that route (the form asks the
     * route for its name), with a fresh controller so the route keeps none of this.
     */
    private function formOf(Route $route): ?Form
    {
        $class = $route->getControllerClass();
        if (! is_string($class) || ! is_subclass_of($class, MainController::class) || ! method_exists($class, 'form')) {
            return null;
        }

        $outer = app('request');
        $request = Request::create('/' . preg_replace('~\{[^/}]+\??\}~', '1', $route->uri()), 'DELETE');
        $request->setRouteResolver(static fn () => $route);
        app()->instance('request', $request);
        try {
            $route->bind($request);
            $controller = app()->make($class);
            $form = new \ReflectionMethod($controller, 'form');
            $form->setAccessible(true);
            $built = $form->getNumberOfParameters() > 0 ? $form->invoke($controller, null) : $form->invoke($controller);

            return $built instanceof Form ? $built : null;
        } catch (\Throwable) {
            return null;
        } finally {
            app()->instance('request', $outer);
        }
    }

    /**
     * The delete routes of the panel whose controller builds its form over the product model: the same question the guard asks, put to the
     * router, so a screen added tomorrow is found without a line here.
     *
     * @return list<array{uri:string, route:Route}>
     */
    private function productDoors(): array
    {
        $doors = [];
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (! in_array('DELETE', $route->methods(), true) || $route->getActionMethod() !== 'destroy' || ! str_starts_with($route->uri(), 'admin/')) {
                continue;
            }
            if ($this->formOf($route)?->model() instanceof Ware) {
                $doors[] = ['uri' => $route->uri(), 'route' => $route];
            }
        }

        return $doors;
    }

    /** the address of a door without its last placeholder: admin/wares/{ware} -> admin/wares */
    private function base(string $uri): string
    {
        return preg_replace('~/\{[^/}]+\??\}$~', '', $uri);
    }

    /** @return list<string> */
    private function doorBases(): array
    {
        return array_map(fn (array $door): string => $this->base($door['uri']), $this->productDoors());
    }

    public function test_the_router_shows_the_doors_that_delete_a_product_today(): void
    {
        $bases = $this->doorBases();

        $this->assertContains('admin/wares', $bases, 'the products screen is a door');
        $this->assertNotContains('admin/backgrounds', $bases, 'a screen of another model is not');
        $this->assertNotContains('admin/ware-management', $bases, 'the retired screen only redirects');
    }

    public function test_the_vip_screens_are_doors_when_the_vip_feature_is_installed(): void
    {
        $this->requireFeatures('Vip');

        $bases = $this->doorBases();

        $this->assertContains('admin/wares-vips', $bases);
        $this->assertContains('admin/ware-gifts', $bases);
    }

    public function test_the_guard_stands_before_every_door(): void
    {
        $doors = $this->productDoors();
        $this->assertNotSame([], $doors);

        foreach ($doors as $door) {
            $this->assertContains(WareInUseDeleteGuard::class, $door['route']->controllerMiddleware(), $door['uri'] . ' does not run the guard before its action');
        }
    }

    public function test_every_door_refuses_a_used_product_alone_and_in_a_batch_and_keeps_every_row_and_file(): void
    {
        $doors = $this->productDoors();
        $this->assertNotSame([], $doors);

        foreach ($doors as $door) {
            $base = '/' . $this->base($door['uri']);
            $wares = [$this->wareWithFiles(), $this->wareWithFiles(), $this->wareWithFiles()];
            [$first, $middle, $last] = array_column($wares, 0);
            $this->inUse = [$middle];

            foreach (["{$middle}", "{$middle},{$first}", "{$first},{$middle},{$last}", "{$last},{$first},{$middle}"] as $ids) {
                foreach (['', self::NAMING_THE_KIND] as $shape) {
                    $response = $this->delete("{$base}/{$ids}{$shape}");

                    $response->assertStatus(200);
                    $this->assertFalse((bool) $response->json('status'), "{$base}/{$ids}{$shape}: " . $response->getContent());
                    $this->assertStringContainsString("#{$middle}", (string) $response->json('message'), "{$base}/{$ids}{$shape}");
                    $this->assertEveryRowAndFileStays($wares, "{$base}/{$ids}{$shape}");
                }
            }
        }
    }

    public function test_the_retired_ware_management_screen_deletes_nothing_and_cuts_a_batch_to_its_first_id(): void
    {
        $wares = [$this->wareWithFiles(), $this->wareWithFiles()];
        [$used, $free] = array_column($wares, 0);
        $this->inUse = [$used];

        $this->delete("/admin/ware-management/{$used},{$free}")->assertStatus(308)->assertRedirect(url("admin/wares/{$used}"));
        $this->assertEveryRowAndFileStays($wares, 'ware-management, used first');

        $this->delete("/admin/ware-management/{$free},{$used}")->assertStatus(308)->assertRedirect(url("admin/wares/{$free}"));
        $this->assertEveryRowAndFileStays($wares, 'ware-management, used last');

        // and the products screen the redirect lands on refuses the used one
        $this->delete("/admin/wares/{$used}")->assertJson(['status' => false]);
        $this->assertEveryRowAndFileStays($wares, 'the screen the redirect lands on');
    }
}
