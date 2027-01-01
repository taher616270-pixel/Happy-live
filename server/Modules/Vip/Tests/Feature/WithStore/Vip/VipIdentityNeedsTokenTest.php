<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/** `GET api/vip/identity` with no token is 401: nobody reads the badges of a list without signing in. */
final class VipIdentityNeedsTokenTest extends RegressionTestCase
{
    protected array $needsFeatures = ['Vip'];

    public function test_no_token_is_401(): void
    {
        DB::table('app_features')->update(['status' => 1]);

        $this->getJson('/api/vip/identity?user_ids[]=1')->assertStatus(401);
    }
}
