<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature\Country;

use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Admin\Controllers\CountryHomeCarouselController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Regression\RegressionTestCase;

/** A country account touches its own banners only: edit and delete, alone or inside a '<own>,<foreign>' list (the list used to pass on its first id). */
final class BannerIdorGuardTest extends RegressionTestCase
{

    private int $a;
    private int $b;
    private int $acctA;
    private int $own;
    private int $foreign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->mkCountry();
        $this->b = $this->mkCountry();
        $this->acctA = $this->mkAccount($this->a);
        $this->own = $this->mkBanner($this->a);
        $this->foreign = $this->mkBanner($this->b);
        Cache::flush();
    }

    private function mkCountry(): int
    {
        return DB::table('countries')->insertGetId(['name' => 'IG-' . uniqid(), 'e_name' => 'IG', 'coins' => 1000, 'phone_code' => '000', 'language' => 'en', 'iso' => 'I-' . uniqid(), 'iso3' => 'I3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function mkAccount(int $country): int
    {
        $id = max((int) DB::table('users')->max('id'), (int) DB::table('admin_users')->max('id')) + 1000 + random_int(1, 500);
        DB::table('users')->insert(['id' => $id, 'name' => 'IG-user', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_users')->insert(['id' => $id, 'email' => 'ig-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'IG-c', 'type' => 'country', 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function mkBanner(int ...$countries): int
    {
        $id = DB::table('home_carousels')->insertGetId(['img' => 'q.png', 'type' => 'normal', 'input' => 0, 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($countries as $country) {
            DB::table('banner_country')->insert(['home_carousel_id' => $id, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function ctl(): CountryHomeCarouselController
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($this->acctA), 'admin');

        return app(CountryHomeCarouselController::class);
    }

    private function codeOf(callable $call): int
    {
        try {
            $call();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }

        return 200;
    }

    private function assertNothingPaidOrRemoved(): void
    {
        $this->assertSame(1000, (int) DB::table('countries')->where('id', $this->a)->value('coins'));
        $this->assertSame(0, DB::table('superadmin_banner_requests')->count());
        $this->assertSame(2, DB::table('home_carousels')->whereIn('id', [$this->own, $this->foreign])->count());
    }

    public function test_editing_and_deleting_a_foreign_banner_is_404(): void
    {
        foreach (['update', 'destroy'] as $method) {
            $this->assertSame(404, $this->codeOf(fn () => $this->ctl()->$method((string) $this->foreign)), $method);
        }

        $this->assertNothingPaidOrRemoved();
    }

    public function test_editing_and_deleting_own_and_foreign_ids_together_is_404(): void
    {
        foreach (['update', 'destroy'] as $method) {
            $this->assertSame(404, $this->codeOf(fn () => $this->ctl()->$method($this->own . ',' . $this->foreign)), $method);
        }

        $this->assertNothingPaidOrRemoved();
    }

    public function test_editing_and_deleting_a_banner_shared_with_another_country_is_403(): void
    {
        $shared = $this->mkBanner($this->a, $this->b);

        foreach (['update', 'destroy'] as $method) {
            $this->assertSame(403, $this->codeOf(fn () => $this->ctl()->$method((string) $shared)), $method);
        }

        $this->assertTrue(DB::table('home_carousels')->where('id', $shared)->exists());
    }
}
