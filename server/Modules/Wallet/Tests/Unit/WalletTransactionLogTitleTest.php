<?php

namespace Modules\Wallet\Tests\Unit;

use Illuminate\Container\Container;
use Illuminate\Support\Carbon;
use Modules\Wallet\Entities\WalletLog;
use Modules\Wallet\Http\Resources\TransactionLogsResource;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests — no Laravel app, no DB (a stub translator stands in for
 * `__()` so the assertions read on the translation KEY and its replacements
 * rather than on whatever the language files happen to say today).
 *
 * The second reader of the same broken pointer.
 *
 * `wallet_logs.related_id` on a debit row is the counterpart that was PAID.
 * Nothing in the codebase ever writes an admin id there — every writer stores
 * a user id, an agency id or a target id. This resource nevertheless resolved
 * the integer against `admin_users` and reported the row as a withdrawal
 * performed by whichever admin happened to hold that id.
 *
 * Measured on a client: wallet_logs#12 is user 36's own -$1.00 transfer to user
 * 35, and admin_users#35 is "CountryBd1". The customer's own transfer was
 * therefore attributable to an administrator who had nothing to do with it —
 * the same class of defect as the "Ratul Ahmmed" row, on a second endpoint.
 */
class WalletTransactionLogTitleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $container = new Container();
        $container->instance('translator', new class {
            public function get($key, array $replace = [], $locale = null)
            {
                return $key . '(' . json_encode($replace, JSON_UNESCAPED_UNICODE) . ')';
            }
        });
        Container::setInstance($container);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        parent::tearDown();
    }

    private function log(?string $relatedType, int $relatedId = 35): WalletLog
    {
        $log = new WalletLog();
        $log->setRawAttributes([
            'id'           => 12,
            'user_id'      => 36,
            'amount'       => -1.00,
            'operation'    => 'subtract',
            'type'         => 'user_transaction',
            'before_amount' => 7.00,
            'related_id'   => $relatedId,
            'related_type' => $relatedType,
            'created_at'   => Carbon::parse('2026-09-15 21:12:04'),
        ]);

        $log->setRelation('relatedUser', $this->named('rock star'));
        $log->setRelation('relatedAgency', $this->named('Cool'));
        // admin_users#35 — the bystander this endpoint used to credit.
        $log->setRelation('admin', $this->named('CountryBd1'));

        return $log;
    }

    private function named(string $name): object
    {
        return new class($name) {
            public function __construct(public string $name) {}
        };
    }

    private function title(WalletLog $log): string
    {
        return (new TransactionLogsResource($log))->toArray(null)['title'];
    }

    public function test_a_transfer_out_names_the_recipient_and_never_an_admin(): void
    {
        $title = $this->title($this->log(WalletLog::RELATED_USER));

        $this->assertStringContainsString('transfer_to', $title);
        $this->assertStringContainsString('rock star', $title);
        $this->assertStringNotContainsString(
            'CountryBd1',
            $title,
            'admin_users#35 shares the id with users#35 and had no part in this transfer.'
        );
    }

    public function test_a_transfer_out_to_a_shipping_agency_names_the_agency(): void
    {
        $title = $this->title($this->log(WalletLog::RELATED_AGENCY));

        $this->assertStringContainsString('transfer_to', $title);
        $this->assertStringContainsString('Cool', $title);
        $this->assertStringNotContainsString('CountryBd1', $title);
        $this->assertStringNotContainsString('rock star', $title);
    }

    public function test_an_undiscriminated_legacy_row_credits_nobody(): void
    {
        $title = $this->title($this->log(null));

        $this->assertStringContainsString('withdraw', $title);
        $this->assertStringNotContainsString(
            'CountryBd1',
            $title,
            'An unnamed withdrawal is honest; a named stranger is the defect.'
        );
        $this->assertStringNotContainsString('rock star', $title);
    }
}
