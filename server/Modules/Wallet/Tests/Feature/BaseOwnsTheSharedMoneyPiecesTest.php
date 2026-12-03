<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Services\SettingsService;
use App\Support\Money\DollarPots as BaseDollarPots;
use App\Support\Withdrawal\WithdrawalWindow as BaseWithdrawalWindow;
use Illuminate\Support\Facades\Cache;
use Modules\Wallet\Exceptions\NotInfMoneyException as WalletNotInfMoney;
use Modules\Wallet\Support\DollarPots as WalletDollarPots;
use Modules\Wallet\Support\WithdrawalWindow as WalletWithdrawalWindow;
use Tests\TestCase;

/**
 * K1 of "the dollars and the withdrawal belong to the agencies": three pieces the engine of the withdrawal and the features that pay from a pot need are the BASE's,
 * so none of them names the wallet: the refusal of a spend (App\Exceptions\NotInfMoneyException), the days of the month (App\Support\Withdrawal\WithdrawalWindow)
 * and the registry of dollar pots (App\Support\Money\DollarPots). The wallet's names of them are ALIASES, the same classes (not subclasses): a catch, an instanceof
 * or a call by either name is the same thing, in both directions. The wallet registers its own two kinds, `user` and `agency`, in the registry.
 */
class BaseOwnsTheSharedMoneyPiecesTest extends TestCase
{
    protected function tearDown(): void
    {
        BaseDollarPots::flush();
        Cache::forget('all_settings');
        \App\Exceptions\NotInfMoneyException::describeAnEmptyMessageWith(fn (): string => __('wallet::api_responses.insufficient_balance'));
        parent::tearDown();
    }

    public function test_the_wallets_names_are_the_same_classes_as_the_bases(): void
    {
        foreach ([
            [\App\Exceptions\NotInfMoneyException::class, WalletNotInfMoney::class],
            [BaseDollarPots::class, WalletDollarPots::class],
            [BaseWithdrawalWindow::class, WalletWithdrawalWindow::class],
        ] as [$base, $wallet]) {
            $this->assertSame($base, (new \ReflectionClass($wallet))->getName(), "'{$wallet}' is the class '{$base}' itself, not a subclass of it");
        }
    }

    public function test_a_catch_by_either_name_catches_a_throw_by_the_other_in_both_directions(): void
    {
        $caught = [];
        try {
            try {
                throw new \App\Exceptions\NotInfMoneyException('from the base', 50, 20);
            } catch (WalletNotInfMoney $e) {
                $caught[] = 'wallet name caught the base throw: ' . $e->getMessage() . ' ' . $e->required . '/' . $e->available;
                throw new WalletNotInfMoney('from the wallet');
            }
        } catch (\App\Exceptions\NotInfMoneyException $e) {
            $caught[] = 'base name caught the wallet throw: ' . $e->getMessage();
        }

        $this->assertSame(['wallet name caught the base throw: from the base 50/20', 'base name caught the wallet throw: from the wallet'], $caught);
        $this->assertInstanceOf(\App\Admin\Controllers\ToastsItsMessage::class, new WalletNotInfMoney());
    }

    public function test_an_empty_message_is_the_translated_sentence_of_the_wallet_by_either_name_and_the_plain_one_when_nobody_gave_it(): void
    {
        $sentence = __('wallet::api_responses.insufficient_balance');
        $this->assertSame($sentence, (new WalletNotInfMoney(''))->getMessage());
        $this->assertSame($sentence, (new \App\Exceptions\NotInfMoneyException())->getMessage());
        $this->assertSame('not enough', (new WalletNotInfMoney('not enough'))->getMessage());

        \App\Exceptions\NotInfMoneyException::describeAnEmptyMessageWith(null);
        $this->assertSame(\App\Exceptions\NotInfMoneyException::DEFAULT_MESSAGE, (new \App\Exceptions\NotInfMoneyException())->getMessage());
        $this->assertSame([null, null], [(new \App\Exceptions\NotInfMoneyException('x'))->required, (new \App\Exceptions\NotInfMoneyException('x'))->available]);
        $this->assertStringNotContainsString('wallet::', (string) file_get_contents(base_path('app/Exceptions/NotInfMoneyException.php')));
    }

    public function test_the_day_window_is_one_class_and_clamps_and_wraps(): void
    {
        $day = (int) date('j');
        foreach ([BaseWithdrawalWindow::class, WalletWithdrawalWindow::class] as $class) {
            $this->assertTrue($class::isWithinDayWindow(1, 31), 'a full window is open');
            $this->assertTrue($class::isWithinDayWindow($day, $day), 'today is inside a window of today');
            $this->assertFalse($class::isWithinDayWindow($day % 31 + 1, $day % 31 + 1), 'tomorrow only is closed today');
            $this->assertTrue($class::isWithinDayWindow($day % 31 + 1, $day), 'a window that wraps the month end holds today: from tomorrow to today');
            $this->assertTrue($class::isWithinDayWindow(0, 99), 'values are held to 1..31');
        }
    }

    public function test_a_day_setting_is_clamped_and_an_unset_or_blank_or_text_one_is_the_default(): void
    {
        $settings = app(SettingsService::class);
        foreach ([['45', 31], ['0', 1], ['12', 12], ['', 7], ['abc', 7]] as [$stored, $expected]) {
            $settings->set('k1_day_probe', $stored);
            Cache::forget('all_settings');
            $this->assertSame($expected, BaseWithdrawalWindow::dayWindowValue('k1_day_probe', 7), "stored '{$stored}'");
            $this->assertSame($expected, WalletWithdrawalWindow::dayWindowValue('k1_day_probe', 7), "stored '{$stored}' through the wallet's name");
        }
        $this->assertSame(9, BaseWithdrawalWindow::dayWindowValue('k1_day_probe_not_set', 9));
        $this->assertSame(['open', 'from', 'to'], array_keys(BaseWithdrawalWindow::withdrawWindow()));
    }

    public function test_the_wallets_own_two_kinds_are_in_the_registry_and_user_and_agency_are_reserved_to_it_whatever_the_boot_order(): void
    {
        $this->assertSame(['user', 'agency'], array_slice(BaseDollarPots::kinds(), 0, 2));
        $this->assertSame(BaseDollarPots::kinds(), WalletDollarPots::kinds(), 'one registry');

        // a feature that boots BEFORE the wallet (nothing registered yet) is refused the same: the kinds are the wallet's by name, not by who came first
        $kinds = new \ReflectionProperty(BaseDollarPots::class, 'kinds');
        $kinds->setValue(null, []);
        foreach (['user', 'agency'] as $own) {
            try {
                BaseDollarPots::register($own, fn (int $id) => true, 'qa_feature');
                $this->fail("a feature took '{$own}' before the wallet booted");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([], BaseDollarPots::kinds(), 'the refused registrations left nothing');

        BaseDollarPots::flush();
        foreach (['user', 'agency'] as $own) {
            try {
                BaseDollarPots::register($own, fn (int $id) => true, 'qa_feature');
                $this->fail("a feature took '{$own}' after the wallet booted");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(['user', 'agency'], BaseDollarPots::kinds());
    }

    public function test_a_kind_registered_through_the_wallets_name_is_in_the_base_registry_and_the_other_way_round(): void
    {
        WalletDollarPots::register('partner_a', fn (int $id) => $id === 1, 'qa');
        BaseDollarPots::register('partner_b', fn (int $id) => $id === 2, 'qa');

        foreach ([BaseDollarPots::class, WalletDollarPots::class] as $class) {
            $this->assertTrue($class::has('partner_a'));
            $this->assertTrue($class::has('partner_b'));
            $this->assertTrue($class::lock('partner_a', 1));
            $this->assertFalse($class::lock('partner_a', 2));
            $this->assertTrue($class::lock('partner_b', 2));
        }
    }

    public function test_the_base_registry_names_no_table_and_no_feature_class_and_a_flush_puts_the_registrars_kinds_back(): void
    {
        $source = (string) file_get_contents(base_path('app/Support/Money/DollarPots.php'));
        foreach (['users_wallets', 'agency_wallets', 'Modules\\', 'bd_monthly_earnings'] as $named) {
            $this->assertStringNotContainsString($named, $source, "the base registry names '{$named}'");
        }

        BaseDollarPots::register('partner_a', fn (int $id) => true, 'qa');
        BaseDollarPots::flush();
        $this->assertSame(['user', 'agency'], BaseDollarPots::kinds(), 'a flush forgets what a test registered and puts the wallet\'s own back');
    }
}
