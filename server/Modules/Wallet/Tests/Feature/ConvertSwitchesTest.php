<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Helpers\Common;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\ConvertRates;
use Modules\Wallet\Tests\Support\NeedsOtherFeatures;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The three switches of the dollar conversions (a host to himself, to a user, to a charging agent) are saved with the three prices, each beside its own, under the names they
 * always had; what reads them (the charge doors, the BD wallet) is not changed. Closing one closes that conversion only.
 */
class ConvertSwitchesTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use NeedsOtherFeatures;
    use ProvisionsAdminRbac;

    private const KEYS = ['charge_user_to_self', 'charge_user_to_user', 'charge_user_to_agent'];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->whereIn('key', self::KEYS)->delete();
        Cache::flush();
    }

    private function save(array $body)
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post('/admin/wallet-settings/convert-rates', $body);
    }

    private function stored(string $key): ?string
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return $value === null ? null : (string) $value;
    }

    public function test_each_conversion_has_the_switch_of_its_old_name(): void
    {
        $this->assertSame(['self' => 'charge_user_to_self', 'user' => 'charge_user_to_user', 'agent' => 'charge_user_to_agent'], ConvertRates::SWITCHES);
    }

    public function test_the_switches_are_saved_with_the_prices_under_the_old_names(): void
    {
        $this->logInPanelAdministrator();

        $this->save([ConvertRates::USER => '90', 'charge_user_to_self' => '1', 'charge_user_to_user' => '0', 'charge_user_to_agent' => '0'])->assertOk()->assertJsonPath('switches.charge_user_to_user', '0');

        $this->assertSame(['1', '0', '0'], [$this->stored('charge_user_to_self'), $this->stored('charge_user_to_user'), $this->stored('charge_user_to_agent')]);
        $this->assertSame(9000, ConvertRates::bp(ConvertRates::USER));
        $this->assertSame('0', (string) Common::getSettingValue('charge_user_to_user'), 'the reader of the old name');
    }

    public function test_only_the_switches_that_are_sent_are_written(): void
    {
        $this->logInPanelAdministrator();
        DB::table('settings')->insert(['key' => 'charge_user_to_self', 'value' => '0', 'created_at' => now(), 'updated_at' => now()]);

        $this->save(['charge_user_to_agent' => '0'])->assertOk();

        $this->assertSame('0', $this->stored('charge_user_to_self'), 'not sent: as it was');
        $this->assertSame('0', $this->stored('charge_user_to_agent'));
        $this->assertNull($this->stored('charge_user_to_user'));
    }

    public function test_a_price_that_is_refused_refuses_the_switches_with_it(): void
    {
        $this->logInPanelAdministrator();

        $this->save([ConvertRates::USER => '101', 'charge_user_to_user' => '0'])->assertStatus(422);

        $this->assertNull($this->stored('charge_user_to_user'), 'nothing of a refused save is written');
    }

    public function test_a_closed_switch_closes_that_conversion_only(): void
    {
        $this->needsFeatures('Bd');
        $this->logInPanelAdministrator();
        $on = new \ReflectionMethod(\Modules\Bd\Http\Controllers\Api\BdWalletController::class, 'settingOn');

        $this->save(['charge_user_to_agent' => '0', 'charge_user_to_user' => '1'])->assertOk();

        $this->assertFalse($on->invoke(null, 'charge_user_to_agent'), 'to a charging agent is closed');
        $this->assertTrue($on->invoke(null, 'charge_user_to_user'));
        $this->assertTrue($on->invoke(null, 'charge_user_to_self'), 'a switch nobody wrote is on, as it always was');
    }

    public function test_the_conversion_tab_shows_each_switch_beside_its_price(): void
    {
        $this->logInPanelAdministrator();
        $this->save(['charge_user_to_user' => '0'])->assertOk();

        $page = $this->get('/admin/wallet-settings?tab=convert')->assertOk();

        foreach (['self', 'user', 'agent'] as $destination) {
            $page->assertSee('convert_' . $destination, false);
            $page->assertSee('convert_switch_' . $destination, false);
        }
        $page->assertDontSee('convert_switch_diamond', false);
    }
}
