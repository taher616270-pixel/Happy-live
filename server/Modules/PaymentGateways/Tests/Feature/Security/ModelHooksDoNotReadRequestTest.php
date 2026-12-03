<?php

namespace Modules\PaymentGateways\Tests\Feature\Security;

use Tests\Feature\Security\ShippingAgencyHookRootFixTest;

use Modules\AgencyApp\Entities\Agency;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\ChargeAgency;
use Tests\TestCase;

/**
 * Eloquent write hooks must not read the current HTTP request.
 *
 * A `saving` hook fires on every save of the model, from every entry point in
 * the application. If the hook sources its decision from request() instead of
 * from the model, the decision is made by whoever composed the request body -
 * and on a user-facing endpoint that is the user.
 *
 * `charge_agencies` is the flag that makes an agency a paid shipping agency
 * (ShippingAgencyRepository:305, Agency.php:445). The admin panel is the only
 * intended writer. `agencies.is_frozen` is the switch that stops an agency
 * transacting at all (ChargeRepoService:171,240,285). Neither is a field a
 * host may set for their own agency.
 *
 * The cases below separate the two audiences that share these hooks: a host
 * hitting an ordinary authenticated endpoint must move neither flag, whatever
 * they put in the body; the admin panel, which saves Agency/ShippingAgency,
 * must keep working exactly as before.
 */
class ModelHooksDoNotReadRequestTest extends TestCase
{
    use DatabaseTransactions;

    private function agency(int $type, int $frozen = 0): int
    {
        return DB::table('agencies')->insertGetId([
            'name'       => 'hooks-adam-' . $type . '-' . uniqid(),
            'type'       => $type,
            'is_frozen'  => $frozen,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function host(int $agencyId): User
    {
        $id = DB::table('users')->insertGetId([
            'name'       => 'hooks-adam-host',
            'uid'       => (string) random_int(1000000, 9999999),
            'agency_id'  => $agencyId,
            'is_host'    => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::find($id);
    }

    /**
     * Bind the container request the way the framework does for a real POST,
     * so the hooks see exactly what they would see in production.
     */
    private function asRequest(string $uri, array $body): void
    {
        $this->app->instance('request', Request::create($uri, 'POST', $body));
    }

    /**
     * THE EXPLOIT.
     *
     * /api/v1/auth/logout (UserController:867) does `$user->is_logout = 1;
     * $user->save();` and validates nothing. That save is enough: the saving
     * hook reads charge_agency straight out of the body and grants the
     * caller's own agency charge rights.
     *
     * Any of the other `$user->save()` sites on authenticated routes behaves
     * identically; logout is simply the one with no validation in front of it.
     */
    public function test_an_ordinary_user_save_cannot_grant_their_agency_charge_rights(): void
    {
        $agencyId = $this->agency(1);
        $user     = $this->host($agencyId);

        $this->assertSame(0, ChargeAgency::where('agency_id', $agencyId)->count(), 'precondition');

        $this->asRequest('/api/v1/auth/logout', ['charge_agency' => 1]);

        $user->is_logout = 1;
        $user->save();

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'logging out must not turn the agency into a paid shipping agency'
        );

        $this->assertEquals(1, DB::table('users')->where('id', $user->id)->value('is_logout'), 'logout still worked');
    }

    /**
     * The delete half of the same hook: charge_agency=0 revokes. A host moved
     * into a charging agency could strip its charge rights on the way out.
     */
    public function test_an_ordinary_user_save_cannot_revoke_charge_rights(): void
    {
        $agencyId = $this->agency(1);
        $user     = $this->host($agencyId);
        ChargeAgency::create(['agency_id' => $agencyId]);

        $this->asRequest('/api/v1/auth/logout', ['charge_agency' => 0]);

        $user->is_logout = 1;
        $user->save();

        $this->assertSame(
            1,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'an ordinary save must not revoke the charge rights'
        );
    }

    /**
     * The freeze half. A frozen agency unfreezing itself through any user
     * endpoint defeats the control entirely.
     */
    public function test_an_ordinary_user_save_cannot_unfreeze_their_agency(): void
    {
        $agencyId = $this->agency(1, 1);
        $user     = $this->host($agencyId);

        $this->asRequest('/api/v1/auth/logout', ['is_frozen' => 0]);

        $user->is_logout = 1;
        $user->save();

        $this->assertEquals(
            1,
            DB::table('agencies')->where('id', $agencyId)->value('is_frozen'),
            'an ordinary save must not unfreeze the agency'
        );
    }

    /**
     * And the reverse: freezing the agency is a denial of service on every
     * host in it - charging, salaries and withdrawals all stop.
     */
    public function test_an_ordinary_user_save_cannot_freeze_their_agency(): void
    {
        $agencyId = $this->agency(1, 0);
        $user     = $this->host($agencyId);

        $this->asRequest('/api/v1/auth/logout', ['is_frozen' => 1]);

        $user->is_logout = 1;
        $user->save();

        $this->assertEquals(
            0,
            DB::table('agencies')->where('id', $agencyId)->value('is_frozen'),
            'an ordinary save must not freeze the agency'
        );
    }

    // ---------------------------------------------------------------
    // The legitimate writers. These must keep working after the fix.
    // ---------------------------------------------------------------

    // Two tests stood here asserting the host-agency grid grants charge rights
    // through an inline `charge_agency` switch. It has no such column - six
    // columns, none of them this one - so they proved the hook existed, not
    // that any screen used it. `Agency`'s hooks are gone (1ddbe189) and the
    // shipping grid below is the real caller.

    /**
     * ShippingAgency's saving hook is gone: the read moved onto the two
     * controllers that own the switch screens, matching what Agency already
     * did. A bare save() therefore applies nothing, whatever the request
     * carries -- and that is the point. The panel paths that must keep
     * working are covered end-to-end in ShippingAgencyHookRootFixTest, which
     * drives the real controllers instead of calling save() directly.
     */
    public function test_a_bare_shipping_agency_save_no_longer_reads_the_switch(): void
    {
        $agencyId = $this->agency(2);

        $this->asRequest('/admin/shipping-agency/' . $agencyId, ['charge_agency' => 1]);

        ShippingAgency::withoutGlobalScopes()->find($agencyId)->save();

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'a bare save must not grant charge rights from the request'
        );
    }

    /**
     * The is_frozen switch on both grids writes the agencies column directly
     * through the Agency form. It never needed the User hook.
     */
    public function test_the_admin_panel_can_still_freeze_an_agency(): void
    {
        $agencyId = $this->agency(1, 0);

        $this->asRequest('/admin/agency/' . $agencyId, ['is_frozen' => 1]);

        $agency = Agency::withoutGlobalScopes()->find($agencyId);
        $agency->is_frozen = 1;
        $agency->save();

        $this->assertEquals(1, DB::table('agencies')->where('id', $agencyId)->value('is_frozen'));
    }

    // ---------------------------------------------------------------
    // The standing guard.
    // ---------------------------------------------------------------

    /**
     * The baseline: every BASE model that still reads the request inside a write
     * hook, and how many reads each one has. The sweep walks the base (app/) only:
     * a feature's models are that feature's to keep clean, and the base lists none of them.
     *
     * A count, not a file name, because a bare file-level exemption would let
     * the next hook be added to an already-listed model unnoticed - which is
     * exactly how User.php grew three of these. Any new read fails the test;
     * so does removing one, which is the prompt to edit this list.
     *
     * What is left divides into two kinds, and neither is the user-reachable
     * kind that User.php was:
     *
     *  - Agency and ShippingAgency (Agency.php:440, ShippingAgency.php:323)
     *    share the exact shape User.php had, but the only routes that save
     *    them are the admin agency resources, so the body is already an
     *    administrator's. They are the two worth fixing next.
     *
     *  - The reward/target models are laravel-admin form plumbing: the panel
     *    renders target1..target5 as alternative inputs and the hook folds the
     *    one that was filled into a single column. They have no non-admin
     *    writer at all - no API controller creates or saves any of them.
     *
     *  - User.php:2162 is handleProfilePhoto, which is a live admin mechanism:
     *    `photo` is not a users column, so $form->image('photo') on the user
     *    form (UserController:849, ManagesPortalUserForm:85) reaches the model
     *    only through the request. Rewriting it is a panel change, not a
     *    security fix, and is reported separately.
     */
    private const BASELINE = [
    ];

    /**
     * Every base model write hook, checked for request() reads.
     *
     * This is the rule the two User hooks broke, stated once so the next one
     * cannot be added quietly. A hook runs for every caller of save(); the
     * request belongs to one caller. Reading it inside a hook hands the
     * model's behaviour to whoever is on the other end of the socket.
     */
    public function test_no_model_write_hook_reads_the_request(): void
    {
        $files = [];

        foreach ([base_path('app')] as $root) {
            if (!is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
            foreach ($it as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $p = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());
                if (str_contains($p, '/Models/') || str_contains($p, '/Entities/')) {
                    $files[] = $file->getPathname();
                }
            }
        }

        $this->assertNotEmpty($files, 'the model sweep found no files - the sweep itself is broken');

        $hooks     = 'saving|creating|updating|deleting|saved|created|updated|deleted|restoring|restored';
        $offenders = [];

        foreach ($files as $path) {
            $rel   = str_replace(DIRECTORY_SEPARATOR, '/', str_replace(base_path() . DIRECTORY_SEPARATOR, '', $path));
            $lines = file($path);
            $n     = count($lines);

            for ($i = 0; $i < $n; $i++) {
                if (!preg_match('/(?:self|static|\w+)::(?:' . $hooks . ')\s*\(\s*function/', $lines[$i])) {
                    continue;
                }

                // Walk the registered closure by brace depth.
                $depth   = 0;
                $started = false;

                for ($j = $i; $j < $n; $j++) {
                    $code = preg_replace('#//.*$#', '', $lines[$j]);

                    if (preg_match('/\brequest\s*\(|Request::(?:input|get|has|all|post|query|file)/', $code)) {
                        $offenders[$rel][] = ($j + 1) . ': ' . trim($code);
                    }

                    $open = substr_count($code, '{');
                    $depth += $open - substr_count($code, '}');
                    $started = $started || $open > 0;

                    if ($started && $depth <= 0) {
                        break;
                    }
                }
            }
        }

        // Hooks call out to private helpers; a helper reached only from a hook
        // is part of the hook. User::boot delegates that way, so follow one level.
        foreach ($files as $path) {
            $rel  = str_replace(DIRECTORY_SEPARATOR, '/', str_replace(base_path() . DIRECTORY_SEPARATOR, '', $path));
            $src  = file_get_contents($path);
            $body = $src;

            if (!preg_match('/function boot\s*\(/', $src)) {
                continue;
            }

            if (!preg_match_all('/(?:self|static)::(\w+)\s*\(\s*\$\w+\s*\)\s*;/', $body, $m)) {
                continue;
            }

            foreach (array_unique($m[1]) as $helper) {
                if (!preg_match('/function\s+' . preg_quote($helper, '/') . '\s*\([^)]*\)[^{]*\{/', $body, $hm, PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                $start = $hm[0][1];
                $depth = 0;
                $len   = strlen($body);
                for ($k = $start; $k < $len; $k++) {
                    if ($body[$k] === '{') {
                        $depth++;
                    } elseif ($body[$k] === '}') {
                        if (--$depth === 0) {
                            break;
                        }
                    }
                }
                $chunk = substr($body, $start, $k - $start);
                if (preg_match('/\brequest\s*\(|Request::(?:input|get|has|all|post|query|file)/', $chunk)) {
                    $line = substr_count(substr($body, 0, $start), "\n") + 1;
                    $offenders[$rel][] = $line . ': ' . $helper . '() - reached from boot(), reads the request';
                }
            }
        }

        $actual = [];
        foreach ($offenders as $file => $hits) {
            $actual[$file] = count(array_unique($hits));
        }
        ksort($actual);

        $expected = self::BASELINE;
        ksort($expected);

        $detail = [];
        foreach ($offenders as $file => $hits) {
            if (($expected[$file] ?? 0) === count(array_unique($hits))) {
                continue;
            }
            foreach (array_unique($hits) as $hit) {
                $detail[] = $file . ':' . $hit;
            }
        }
        foreach ($expected as $file => $count) {
            if (!isset($actual[$file])) {
                $detail[] = $file . ': no longer reads the request - drop it from BASELINE';
            }
        }

        $this->assertSame(
            $expected,
            $actual,
            "A model write hook reads the HTTP request, and it is not one of the known ones.\n"
            . "The hook fires for every caller of save(); the request is composed by one of them,\n"
            . "so the model does whatever that one caller asked for - including on endpoints the\n"
            . "value has no business on. Put the value on the model and have the hook read the model.\n\n"
            . implode("\n", $detail) . "\n"
        );
    }
}
