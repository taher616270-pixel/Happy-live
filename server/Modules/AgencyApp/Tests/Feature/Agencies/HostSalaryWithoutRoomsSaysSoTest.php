<?php

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\AgencyApp\Tests\Support\SeedsEarningsWorld;

/**
 * A server without the voice rooms answers nothing for the mic hours: every host reads as never having been on a mic, so the hours and days shares of a
 * target are not earned (the same host is written 40.0000 where the rooms make it 65.0000). That is a decision of the server's owner, but
 * it must not happen in silence: the engine logs one warning per process, not one per host.
 */
class HostSalaryWithoutRoomsSaysSoTest extends AgencyRegressionTestCase
{
    use SeedsEarningsWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEarningsSettings();
        Cache::put('host_agency', true);
        if (property_exists(HostEarningsService::class, 'warnedNoMicHours')) {
            (new \ReflectionProperty(HostEarningsService::class, 'warnedNoMicHours'))->setValue(null, false);
        }
    }

    public function test_without_the_rooms_the_salary_is_cut_and_the_engine_warns(): void
    {
        Log::spy();
        \App\Support\FeatureCalls::flush();

        $agencyId = $this->insertAgency();
        $this->makeEarningLadder();
        $host = $this->seedEarningHost($agencyId, 500000);
        $this->runEarningEngine($host);
        $second = $this->seedEarningHost($agencyId, 500000);
        $this->runEarningEngine($second);

        // all or nothing (owner 11-11, c2444f44ab): with no mic hours the hours of the tier are not met and nothing is paid (it was the
        // diamonds' share alone, 40 of 100, under the percentage model)
        $this->assertSame('0.0000', $this->earningOf($this->earningRow($host->id, $agencyId), 'sallary'), 'the hours are not met: nothing');
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains((string) $message, 'voice rooms are not installed'))->once();
    }

    public function test_with_the_rooms_nothing_is_warned_and_the_host_is_paid_in_full(): void
    {
        Log::spy();

        $agencyId = $this->insertAgency();
        $this->makeEarningLadder();
        $host = $this->seedEarningHost($agencyId, 500000);
        $this->runEarningEngine($host);

        $this->assertSame('65.0000', $this->earningOf($this->earningRow($host->id, $agencyId), 'sallary'));
        Log::shouldNotHaveReceived('warning', [\Mockery::pattern('/voice rooms are not installed/')]);
    }
}
