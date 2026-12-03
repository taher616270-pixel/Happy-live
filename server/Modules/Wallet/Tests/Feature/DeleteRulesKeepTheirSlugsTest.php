<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use Tests\TestCase;

/** The delete rules of the dollar wallet screens: the generic delete asks the same permission as the base list held, and this feature lists them. */
final class DeleteRulesKeepTheirSlugsTest extends TestCase
{
    private const WAS = [
        \Modules\Wallet\Entities\WalletLog::class => ['wallet', 'core-wallet-transactions'],
        \Modules\Wallet\Entities\UserWallet::class => ['wallet', 'users-Wallet'],
        \Modules\Wallet\Entities\WalletField::class => ['wallet', 'wallet-fields'],
        \Modules\Wallet\Entities\WalletTemplate::class => ['wallet', 'wallet-template'],
    ];

    public function test_the_four_rows_keep_their_permission_and_are_listed_by_this_feature(): void
    {
        $rules = HandleActionPolicy::deletePermissions();

        foreach (self::WAS as $model => [$feature, $slug]) {
            $this->assertSame($slug, $rules[$model] ?? null, $model);
            $this->assertSame($feature, HandleActionRegistry::listedBy('deletePermissions', $model), $model);
            $this->assertArrayNotHasKey($model, HandleActionPolicy::DELETE_PERMISSIONS);
        }
    }
}
