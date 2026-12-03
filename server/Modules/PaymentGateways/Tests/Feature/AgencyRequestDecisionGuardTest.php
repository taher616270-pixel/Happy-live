<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Modules\PaymentGateways\Admin\Actions\ApproveAgencyTopupAction;
use Modules\PaymentGateways\Admin\Actions\ApproveAgencyWithdrawAction;
use Modules\PaymentGateways\Admin\Actions\RejectAgencyTopupAction;
use Modules\PaymentGateways\Admin\Actions\RejectAgencyWithdrawAction;
use Modules\PaymentGateways\Entities\AgencyTopupRequest;
use Modules\PaymentGateways\Entities\AgencyWithdrawRequest;
use Tests\TestCase;

/**
 * Who may press the four decision buttons of the charging agencies' requests (approve / reject a top-up, approve / reject a withdraw). The guard is
 * AgencyRequestDecision::mayDecide, shared by the four actions: the admin panel's own staff only (a country, region, sub, agency or BD account never,
 * whatever it holds), holding the permission of that kind of request or the all-powerful '*', and the model the button is drawn on is of the right kind.
 * The actions are called as the panel calls them (authorize($user, $model)) with a plain stand-in for the user: only its type and can() matter.
 */
final class AgencyRequestDecisionGuardTest extends TestCase
{
    private const TOPUP = 'payment_gateways.agency-topup-approve';

    private const WITHDRAW = 'payment_gateways.agency-withdraw-approve';

    private function user(?string $type, array $permissions): object
    {
        return new class($type, $permissions) {
            public function __construct(public ?string $type, private array $permissions) {}

            public function can(string $ability): bool
            {
                return in_array($ability, $this->permissions, true);
            }
        };
    }

    /** @return array<string, array{0:class-string,1:string,2:string,3:class-string}> action, its permission, the other kind's permission, its model */
    public static function actions(): array
    {
        return [
            'approve top-up' => [ApproveAgencyTopupAction::class, self::TOPUP, self::WITHDRAW, AgencyWithdrawRequest::class],
            'reject top-up' => [RejectAgencyTopupAction::class, self::TOPUP, self::WITHDRAW, AgencyWithdrawRequest::class],
            'approve withdraw' => [ApproveAgencyWithdrawAction::class, self::WITHDRAW, self::TOPUP, AgencyTopupRequest::class],
            'reject withdraw' => [RejectAgencyWithdrawAction::class, self::WITHDRAW, self::TOPUP, AgencyTopupRequest::class],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function test_the_holder_of_the_permission_and_the_all_powerful_may_decide(string $action, string $own): void
    {
        $a = new $action();

        $this->assertTrue($a->authorize($this->user('employee', [$own])), 'the permission of this kind of request');
        $this->assertTrue($a->authorize($this->user('employee', ['*'])), 'the all-powerful');
        $this->assertTrue($a->authorize($this->user('employee', [$own]), null), 'no model given (the button is drawn before a row)');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function test_without_the_permission_of_this_kind_of_request_nobody_may_decide(string $action, string $own, string $other): void
    {
        $a = new $action();

        $this->assertFalse($a->authorize($this->user('employee', [])), 'no permission');
        $this->assertFalse($a->authorize($this->user('employee', [$other])), 'the permission of the other kind of request');
        $this->assertFalse($a->authorize($this->user('employee', ['payment_gateways.deliver-held-orders'])), 'an unrelated permission');
        $this->assertFalse($a->authorize(null), 'nobody signed in');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function test_an_account_of_another_panel_may_not_decide_even_holding_the_permission(string $action, string $own): void
    {
        $a = new $action();

        foreach (['country', 'region', 'sub', 'agency', 'bd', '', null, 'Employee'] as $type) {
            $this->assertFalse($a->authorize($this->user($type, [$own, '*'])), 'type ' . var_export($type, true));
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function test_the_button_drawn_on_the_wrong_kind_of_request_is_refused(string $action, string $own, string $other, string $wrongModel): void
    {
        $a = new $action();

        $this->assertFalse($a->authorize($this->user('employee', [$own, '*']), new $wrongModel()), 'the other kind of request, even for the all-powerful');
    }
}
