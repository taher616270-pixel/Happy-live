<?php

namespace Modules\Wallet\Tests\Unit;

use Tests\TestCase;

/**
 * A job already sitting in the queue (or in failed_jobs, waiting for queue:retry) is stored with its class name. The dollar credit job
 * (UpdateUserWalletBalances, queued under Modules\WalletDollars\... while the dollar wallet was an add-on) and the diamond month-bucket job (IncreaseDiamondJob) changed namespace; a payload
 * written by the old build must still unserialize to the new class after the deploy, or the dollars / diamonds it carries are lost
 * (the worker answers "__PHP_Incomplete_Class" and fails the job). The moved features keep the old names alive with class_alias
 * (ChatGroups, Family, the MovedClasses maps); these two have theirs registered by the wallet / the agencies provider.
 */
class JobsQueuedBeforeTheMoveStillRunTest extends TestCase
{
    public static function oldNames(): array
    {
        return [
            'dollar credit (queued while the dollar wallet was the add-on wallet_dollars)' => ['Modules\\WalletDollars\\Jobs\\UpdateUserWalletBalances', \Modules\Wallet\Jobs\UpdateUserWalletBalances::class],
            'diamond month bucket' => ['Modules\\Wallet\\Jobs\\IncreaseDiamondJob', \Modules\AgencyApp\Jobs\IncreaseDiamondJob::class],
        ];
    }

    /** @dataProvider oldNames */
    public function test_the_old_class_name_resolves_to_the_new_job(string $old, string $new): void
    {
        if ($old === 'Modules\\Wallet\\Jobs\\IncreaseDiamondJob' && ! \Nwidart\Modules\Facades\Module::isEnabled('AgencyApp')) {
            $this->markTestSkipped("needs the agencies feature: its provider registers the alias of {$old}");
        }
        $this->assertTrue(class_exists($old), "{$old} does not exist: a payload queued before the deploy cannot be unserialized");

        $payload = 'O:' . strlen($old) . ':"' . $old . '":0:{}';
        $job = unserialize($payload);
        $this->assertInstanceOf($new, $job, 'the old payload did not become the new job class');
    }
}
