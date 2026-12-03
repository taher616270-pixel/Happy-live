<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Admin\Support\UserRowActions;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The owner removed the "Disable Transfer Earnings" row button from the user lists (2026-11-08). The button, its registration, its
 * confirmation texts and its row-action policy entry are gone from payment_gateways; the column users.earnings_transfer_enabled and
 * the API's refusal while it is set (ChargeController::transferBlocked, with its answer text) stay: they are the agencies' to review.
 */
class EarningsTransferSwitchIsGoneTest extends TestCase
{
    private function module(string $path = ''): string
    {
        return base_path('Modules/PaymentGateways/' . $path);
    }

    public function test_the_button_is_not_registered_on_any_user_list(): void
    {
        $this->assertArrayNotHasKey('charge-switch', UserRowActions::registered());

        $row = new \App\Models\User();
        $admin = new class
        {
            public function can(string $permission): bool
            {
                return true;
            }
        };
        foreach (['users', 'hosts'] as $screen) {
            $collected = new class
            {
                /** @var list<string> */
                public array $buttons = [];

                public function add($button): void
                {
                    $this->buttons[] = is_object($button) ? get_class($button) : (string) $button;
                }
            };
            UserRowActions::apply($collected, $row, $screen, $admin);
            foreach ($collected->buttons as $class) {
                $this->assertStringNotContainsString('ChargeSwitch', $class, "the earnings-transfer button is on the {$screen} list");
            }
        }
    }

    public function test_the_action_class_and_its_texts_are_gone_from_the_feature(): void
    {
        $this->assertFileDoesNotExist($this->module('Admin/Actions/ChargeSwitchAction.php'));

        foreach (['ar', 'en'] as $lang) {
            $json = (string) file_get_contents($this->module("Resources/lang/{$lang}.json"));
            foreach (['Disable Transfer Earnings', 'Enable Transfer Earnings', 'Enabled Transfer Earnings!', 'Disabled Transfer Earnings!'] as $key) {
                $this->assertStringNotContainsString('"' . $key . '"', $json, "{$lang}.json still has \"{$key}\"");
            }
            $dashboard = (string) file_get_contents($this->module("Resources/lang/{$lang}/dashboard.php"));
            $this->assertStringNotContainsString('transfer_earnings', $dashboard);
        }

        $manifest = (string) file_get_contents($this->module('feature.json'));
        $this->assertStringNotContainsString('ChargeSwitchAction', $manifest);
        $this->assertStringNotContainsString('transfer_earnings', (string) file_get_contents($this->module('Resources/lang-moves.json')));
        foreach (File::allFiles($this->module('Providers')) as $file) {
            $this->assertStringNotContainsString('ChargeSwitchAction', (string) file_get_contents($file->getPathname()), $file->getFilename());
        }
    }

    public function test_the_api_still_refuses_a_transfer_while_the_column_is_set(): void
    {
        $controller = (string) file_get_contents($this->module('Http/Controllers/Api/V1/ChargeController.php'));
        $this->assertStringContainsString('transferBlocked', $controller);
        $this->assertStringContainsString('Transfer earnings has been disabled!', $controller);
        $this->assertStringContainsString('"Transfer earnings has been disabled!"', (string) file_get_contents($this->module('Resources/lang/en.json')));
    }
}
