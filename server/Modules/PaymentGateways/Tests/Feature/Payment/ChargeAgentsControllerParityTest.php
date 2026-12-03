<?php

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use App\Http\Controllers\Api\V1\UserController;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeAgentsController;
use Tests\Feature\Regression\RegressionTestCase;

/** The two charging reads moved out of Api\V1\UserController answer exactly what they answered there (while the old methods still exist), and keep their shape after */
class ChargeAgentsControllerParityTest extends RegressionTestCase
{
    private function new(): ChargeAgentsController
    {
        return app(ChargeAgentsController::class);
    }

    private function old(): ?UserController
    {
        return method_exists(UserController::class, 'charges') ? app(UserController::class) : null;
    }

    private function request(array $q): Request
    {
        $r = Request::create('/api/v1/search/charges', 'GET', $q);
        app()->instance('request', $r);

        return $r;
    }

    public function test_charges_with_an_unknown_type_is_a_400_with_the_same_message(): void
    {
        $res = $this->new()->charges($this->request(['type' => 'nope', 'q' => 'x']));

        $this->assertSame(400, $res->status());
        $this->assertSame(['message' => 'Invalid type'], $res->getData(true));
    }

    public function test_charges_by_user_returns_the_picked_users_in_the_old_shape(): void
    {
        $u = $this->makeUser(['name' => 'zzchargepick' . random_int(1000, 9999)]);

        $res = $this->new()->charges($this->request(['type' => 'user', 'q' => $u->name]));
        $data = $res->getData(true);

        $this->assertSame(200, $res->status());
        $this->assertSame($u->id, $data['data'][0]['id']);
        $this->assertSame($u->name . ' - ' . $u->uid, $data['data'][0]['name']);
        $this->assertSame(10, $data['per_page']);

        if ($old = $this->old()) {
            $this->assertSame($old->charges($this->request(['type' => 'user', 'q' => $u->name]))->getContent(), $res->getContent());
        }
    }

    public function test_the_second_page_is_the_eleventh_user(): void
    {
        $tag = 'zzpage' . random_int(100000, 999999);
        foreach (range(1, 11) as $i) {
            $this->makeUser(['name' => $tag . sprintf('%02d', $i)]);
        }

        $page1 = $this->new()->charges($this->request(['type' => 'user', 'q' => $tag]))->getData(true);
        $page2 = $this->new()->charges($this->request(['type' => 'user', 'q' => $tag, 'page' => 2]))->getData(true);

        $this->assertCount(10, $page1['data']);
        $this->assertCount(1, $page2['data']);
        $this->assertSame(2, $page2['current_page']);
    }
}
