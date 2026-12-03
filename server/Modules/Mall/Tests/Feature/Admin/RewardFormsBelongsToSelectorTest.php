<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Eleven reward forms picked a ware, a badge or a gift with `$form->belongsTo('col', Selectable::class, label, function ($form) {...})`.
 * Encore's BelongsTo field reads only the label from its arguments: that fourth closure NEVER runs. Everything in it (a select2 with
 * data-load-url => admin_url('wares-by-id'), a preview div, $this->addWareJs(), a gifts-by-id preview) was dead code, and it pointed at a
 * route that never existed, which is how it looked like a broken picker. The real picker is Encore's modal selector, and it works.
 *
 * Measured before the dead code was deleted (2026-10-04): every one of these create pages answered 200 and carried the modal selector and
 * no data-load-url. This pins that, and pins that the dead pattern cannot come back.
 */
class RewardFormsBelongsToSelectorTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected array $needsFeatures = ['Profile'];

    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        \Modules\Mall\Tests\Support\HostLevelSwitch::open();
        \Modules\Mall\Tests\Support\FixturePackageRewardKinds::install(fn ($end) => $this->beforeApplicationDestroyed($end));

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The reward screens need the MySQL schema.');
        }

        DB::table('admin_users')->where('id', 1)->delete();
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-bt-admin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA belongsTo', 'type' => 'employee',
            ...(\Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');
    }

    public static function forms(): array
    {
        return [
            'super package rewards' => ['/admin/super-package-rewards/create'],
            'ranking types' => ['/admin/ranking-types/create'],
            'host level rewards' => ['/admin/host-level-reward/1/create'],
            'cp level gifts' => ['/admin/cp-level-gifts/1/create'],
            'milestone rewards' => ['/admin/milestone-rewards/1/create?reloaded=1'],
            'pk event gifts' => ['/admin/pk-events-gift/1/1/1/create'],
            'target event gifts' => ['/admin/target-events-gift/1/create'],
            'weekly cp gifts' => ['/admin/weekly-cp-gift/1/1/create'],
            'weekly event gifts' => ['/admin/weekly-events-gift/1/1/create'],
            'role rewards' => ['/admin/role-rewards/1/create'],
            'room boom rewards' => ['/admin/room_boom_rewards/1/create'],
        ];
    }

    #[DataProvider('forms')]
    public function test_the_form_renders_and_carries_the_modal_selector(string $uri): void
    {
        try {
            app('router')->getRoutes()->match(\Illuminate\Http\Request::create($uri));
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
            $this->markTestSkipped("{$uri}: the feature that owns this screen is not installed");
        }

        $response = $this->get($uri);

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('belongsto', $html, "{$uri}: the modal selector (the real picker) is missing");
        $this->assertStringNotContainsString('data-load-url', $html, $uri);
        $this->assertStringNotContainsString('data-image-select', $html, $uri);
    }

    /** @return array<string, list<string>> file => the belongsTo calls that carry a closure as 4th argument */
    private function belongsToCallsWithAClosure(): array
    {
        $root = dirname(__DIR__, 5);
        $found = [];
        $files = (function () use ($root) {
            foreach (['app', 'Modules'] as $dir) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/{$dir}", \FilesystemIterator::SKIP_DOTS)) as $file) {
                    if (! str_contains(str_replace('\\', '/', $file->getPathname()), '/node_modules/')) {
                        yield $file;
                    }
                }
            }
        })();

        foreach ($files as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (! preg_match('#^(app|Modules)/.+\.php$#', $path) || preg_match('#^Modules/[^/]+/(Database|Tests)/#', $path)) {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            $offset = 0;
            while (preg_match('/->belongsTo\(/', $src, $m, PREG_OFFSET_CAPTURE, $offset)) {
                $i = $m[0][1] + strlen($m[0][0]);
                $offset = $i;
                $depth = 1;
                $quote = null;
                $commas = [];
                for ($n = strlen($src); $i < $n; $i++) {
                    $c = $src[$i];
                    if ($quote) {
                        if ($c === '\\') {
                            $i++;
                        } elseif ($c === $quote) {
                            $quote = null;
                        }
                    } elseif ($c === "'" || $c === '"') {
                        $quote = $c;
                    } elseif (strpos('([{', $c) !== false) {
                        $depth++;
                    } elseif (strpos(')]}', $c) !== false) {
                        if (--$depth === 0) {
                            break;
                        }
                    } elseif ($c === ',' && $depth === 1) {
                        $commas[] = $i;
                    }
                }
                if (count($commas) >= 3 && preg_match('/^\s*(static\s+)?(function|fn)\b/', substr($src, $commas[2] + 1, $i - $commas[2] - 1))) {
                    $found[$path][] = 'line ' . (substr_count(substr($src, 0, $m[0][1]), "\n") + 1);
                }
            }
        }

        return $found;
    }

    public function test_no_belongs_to_field_carries_a_closure_as_its_fourth_argument(): void
    {
        $this->assertSame([], $this->belongsToCallsWithAClosure(), 'Encore\'s BelongsTo never runs a 4th-argument closure: whatever is in it is dead. Configure the field by chaining on the returned field instead.');
    }
}
