<?php

namespace Modules\AgencyApp\Tests\Feature\Portal;

use App\Models\Admin;
use Modules\AgencyApp\Entities\Agency;
use Encore\Admin\Form;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #447 step 5, agencies: the country portal's agency and charge-agency forms take the country from PortalScope. The
 * hooks run inside the shared saving() callback, so they are exercised directly on a real Form with a bound
 * store/update route. A forged country is a 403 (never a silent move into another tenant), an account with no country
 * is refused, a sub account stamps its root's country; on edit the charge-agency keeps its STORED country.
 * (#338 is untouched: bd_id is not pinned and the owner/BD derivation of the Region portal is not in here.)
 */
class CountryAgencyCountryPinTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** @var array<string, int> */
    private array $c = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        Cache::flush();
        Cache::put('host_agency', 1);
        config(['auth.defaults.guard' => 'admin']);
    }

    private function admin(array $attrs): Admin
    {
        return Admin::findOrFail(DB::table('admin_users')->insertGetId(array_merge([
            'email' => 'ca_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'ca', 'created_at' => now(), 'updated_at' => now(),
        ], $attrs)));
    }

    private function world(): array
    {
        foreach (['A', 'B'] as $l) {
            $this->c[$l] = (int) DB::table('countries')->insertGetId(['name' => "CA-{$l}-" . uniqid(), 'e_name' => "ca{$l}" . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $country = $this->admin(['type' => 'country', 'country_id' => $this->c['A']]);

        return [
            'country' => $country,
            'sub' => $this->admin(['type' => 'sub_country', 'country_id' => $this->c['A'], 'parent_id' => $country->id]),
            'nocountry' => $this->admin(['type' => 'country', 'country_id' => null]),
            'zero' => $this->admin(['type' => 'country', 'country_id' => 0]),
        ];
    }

    private function form(Admin $as, string $mode, array $posted = [], ?array $stored = null): Form
    {
        $this->app['auth']->forgetGuards();
        session()->flush();
        $this->actingAs($as, 'admin');

        $request = Request::create('/portal/x', $mode === 'create' ? 'POST' : 'PUT', $posted);
        $route = (new \Illuminate\Routing\Route($mode === 'create' ? 'POST' : 'PUT', '/portal/x', []))->name($mode === 'create' ? 'portal.store' : 'portal.update');
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);

        $form = new Form(new Agency());
        if ($stored !== null) {
            $form->model()->forceFill($stored)->syncOriginal();
        }
        foreach ($posted as $key => $value) {
            $form->input($key, $value);
        }

        return $form;
    }

    private function hook(string $class, string $method, Form $form, ...$extra): void
    {
        $controller = app($class);
        $m = new \ReflectionMethod($controller, $method);
        $m->setAccessible(true);
        $m->invoke($controller, $form, ...$extra);
    }

    private function codeOf(callable $call): ?int
    {
        try {
            $call();

            return null;
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
    }

    private const AGENCY = \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController::class;
    private const SHIPPING = \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAppearChargerAgencyController::class;

    public function test_the_agency_form_stamps_the_accounts_own_country_and_refuses_a_forged_one(): void
    {
        $w = $this->world();

        foreach (['create', 'edit'] as $mode) {
            foreach (['country', 'sub'] as $who) {
                $form = $this->form($w[$who], $mode, [], ['country_id' => $this->c['A']]);
                $this->hook(self::AGENCY, 'assignAgencyCountryOnSave', $form);
                $this->assertSame($this->c['A'], $form->input('country_id'), "{$mode}/{$who}: no value stamps the own country");

                $form = $this->form($w[$who], $mode, ['country_id' => (string) $this->c['A']], ['country_id' => $this->c['A']]);
                $this->hook(self::AGENCY, 'assignAgencyCountryOnSave', $form);
                $this->assertSame($this->c['A'], $form->input('country_id'));

                // '' / '0' are "no value": the own country is stamped, never 0
                foreach (['', '0'] as $none) {
                    $form = $this->form($w[$who], $mode, ['country_id' => $none], ['country_id' => $this->c['A']]);
                    $this->hook(self::AGENCY, 'assignAgencyCountryOnSave', $form);
                    $this->assertSame($this->c['A'], $form->input('country_id'), "{$mode}/{$who}: posted " . json_encode($none));
                }

                foreach ([$this->c['B'], "{$this->c['A']}abc", -1, [$this->c['A']]] as $forged) {
                    $form = $this->form($w[$who], $mode, ['country_id' => $forged], ['country_id' => $this->c['A']]);
                    $this->assertSame(403, $this->codeOf(fn () => $this->hook(self::AGENCY, 'assignAgencyCountryOnSave', $form)), "{$mode}/{$who} accepted country " . json_encode($forged));
                }
            }

            foreach (['nocountry', 'zero'] as $who) {
                $form = $this->form($w[$who], $mode, ['country_id' => $this->c['A']]);
                $this->assertSame(403, $this->codeOf(fn () => $this->hook(self::AGENCY, 'assignAgencyCountryOnSave', $form)), "{$mode}/{$who}: an account without a country wrote an agency");
            }
        }
    }

    public function test_the_charge_agency_form_stamps_on_create_and_keeps_the_stored_country_on_edit(): void
    {
        $w = $this->world();

        foreach (['country', 'sub'] as $who) {
            $form = $this->form($w[$who], 'create');
            $this->hook(self::SHIPPING, 'assignShippingAgencyCountryOnSave', $form, null);
            $this->assertSame($this->c['A'], $form->input('country_id'), "create/{$who}");

            foreach ([$this->c['B'], 'abc', -1] as $forged) {
                $form = $this->form($w[$who], 'create', ['country_id' => $forged]);
                $this->assertSame(403, $this->codeOf(fn () => $this->hook(self::SHIPPING, 'assignShippingAgencyCountryOnSave', $form, null)), "create/{$who} accepted " . json_encode($forged));
            }

            // edit: whatever is posted, the stored country stays (the row was authorized on the way in)
            $form = $this->form($w[$who], 'edit', ['country_id' => $this->c['B']], ['country_id' => $this->c['A']]);
            $this->hook(self::SHIPPING, 'assignShippingAgencyCountryOnSave', $form, null);
            $this->assertSame($this->c['A'], $form->input('country_id'), "edit/{$who} moved the agency");

            // and it is the STORED country, not the actor's: an edit never re-homes the row to whoever saves it
            $form = $this->form($w[$who], 'edit', ['country_id' => $this->c['A']], ['country_id' => $this->c['B']]);
            $this->hook(self::SHIPPING, 'assignShippingAgencyCountryOnSave', $form, null);
            $this->assertSame($this->c['B'], $form->input('country_id'), "edit/{$who} re-homed the row to the editor's country");
        }

        foreach (['nocountry', 'zero'] as $who) {
            $form = $this->form($w[$who], 'create', ['country_id' => $this->c['A']]);
            $this->assertSame(403, $this->codeOf(fn () => $this->hook(self::SHIPPING, 'assignShippingAgencyCountryOnSave', $form, null)), "create/{$who}");
        }
    }
}
