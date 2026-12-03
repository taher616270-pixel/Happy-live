<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/** The wallet-transactions tab of the user profile is drawn with the panel kit (x-panel.table/badge/field/empty): no inline style, no own colours, a negative amount is a danger badge. */
class ProfileLogsTabKitTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs([], [], ['profile.logs']);
    }

    private function render(array $rows): string
    {
        $user = new User();
        $user->id = 7;
        $paginator = new LengthAwarePaginator($rows, count($rows), 20, 1, ['path' => 'admin/users/7']);

        return view('wallet::profile.logs', ['user' => $user, 'walletLogs' => $paginator])->render();
    }

    private function log(float $amount): object
    {
        return (object) ['operation' => 'charge', 'amount' => $amount, 'before_amount' => 10, 'after_amount' => 10 + $amount, 'created_at' => '2026-10-01 10:00:00'];
    }

    public function test_rows_use_kit_components_and_negative_amount_is_danger(): void
    {
        $html = $this->render([$this->log(-5), $this->log(5)]);

        $this->assertStringContainsString('pnl-table', $html);
        $this->assertStringContainsString('pnl-badge--danger', $html);
        $this->assertStringContainsString('pnl-badge--success', $html);
        $this->assertStringContainsString('data-label=', $html);
        $this->assertStringContainsString('pnl-select', $html);
    }

    public function test_no_inline_style_no_own_colour_no_legacy_card(): void
    {
        $html = $this->render([$this->log(5)]);

        $this->assertStringNotContainsString('style=', $html);
        $this->assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\(/', $html));
        $this->assertStringNotContainsString('class="card"', $html);
        $this->assertStringNotContainsString('data-table', $html);
    }

    public function test_empty_ledger_shows_the_kit_empty_state(): void
    {
        $html = $this->render([]);

        $this->assertStringContainsString('pnl-empty', $html);
        $this->assertStringNotContainsString('<table', $html);
    }
}
