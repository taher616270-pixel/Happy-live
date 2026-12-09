<?php

namespace Modules\AgencyApp\Tests\Unit\Wallet;

use Illuminate\Container\Container;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Modules\AgencyApp\Transformers\WalletLogResource;
use Modules\Wallet\Entities\WalletLog;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests — no Laravel, no DB.
 *
 * ── The incident this pins (a client, customer-visible, 2026-09-22) ──────────
 * A user transferred $10 and their wallet log named a third person who had
 * nothing to do with the movement.
 *
 * The measured row on a live client database:
 *
 *   wallet_logs#13  user_id=35  amount=-10.00  operation='subtract'
 *                   type='user_transaction'  related_id=5
 *                   created_at='2026-09-15 21:34:38'
 *
 *   charges#15      charger_id=35  charger_type='user'
 *                   user_id=5  user_type='agency'  usd=10  amount=240000
 *
 * The charge row is the authority on who was paid: `user_type='agency'`, so
 * `related_id=5` is `agencies.id = 5` ("Cool", 240000 coins credited). But
 * `WalletLogResource::counterpart()` resolved `related_id` through the User
 * model unconditionally, so it rendered `users.id = 5` — "Ratul Ahmmed"
 * (since renamed to ᗰᗩᑎᗩᗰᏆ), a person with no part in the transfer.
 *
 * Nothing threw. Both ids are plain integers and both rows exist, so the
 * wrong name arrives silently on a money screen the customer reads.
 *
 * ── Why the stored row is not enough on its own ───────────────────────────
 * `related_id` carries no companion type. Both a transfer to a user and a
 * transfer to a shipping agency are written as type='user_transaction',
 * operation='subtract', so the two are indistinguishable after the fact —
 * even though the writer knew which it was (ChargeRepoService passes
 * `['receiver_id' => ...]` for a user and `['agency_id' => ...]` for an
 * agency, and UserWalletService::storeTransaction threw that distinction
 * away when it collapsed both keys into one `related_id`).
 *
 * So the contract has two halves, and both are tested here:
 *   1. the writer must record WHICH kind of id it stored (`related_type`);
 *   2. the reader must resolve strictly by that discriminator, and must
 *      never guess a name for a row that does not carry one.
 */
class WalletLogCounterpartTest extends TestCase
{
    /**
     * The resource labels come from the agencies' own Resources/lang (the resource is theirs) beside resources/lang (#242), as the app's translator reads them
     * while the agencies are enabled. Only the translator is bound - still no application and no database - and it reads Arabic, the
     * language these assertions were written in.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $container = new Container();
        $loader = new FileLoader(new Filesystem(), dirname(__DIR__, 5) . '/resources/lang');
        $loader->addJsonPath(dirname(__DIR__, 5) . '/Modules/AgencyApp/Resources/lang');
        $container->instance('translator', new Translator($loader, 'ar'));
        Container::setInstance($container);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);

        parent::tearDown();
    }

    /**
     * The exact live row, with the two same-id candidates attached: the agency
     * that was really paid, and the unrelated user who shares the id.
     */
    private function log(?string $relatedType): WalletLog
    {
        $log = new WalletLog();
        // setRawAttributes, not fill(): casting `created_at` on the way IN asks
        // the connection for its date grammar, and these tests deliberately
        // have no database.
        $log->setRawAttributes([
            'id'            => 13,
            'user_id'       => 35,
            'amount'        => -10.00,
            'operation'     => 'subtract',
            'type'          => 'user_transaction',
            'related_id'    => 5,
            'related_type'  => $relatedType,
            // Already a Carbon: casting a date STRING back out asks the
            // connection for its date format, and there is no database here.
            'created_at'    => Carbon::parse('2026-09-15 21:34:38'),
        ]);

        // users.id = 5 — the bystander the screen named.
        $log->setRelation('relatedUser', $this->named('Ratul Ahmmed'));
        // agencies.id = 5 — the shipping agency that was actually paid.
        $log->setRelation('relatedAgency', $this->named('Cool'));

        return $log;
    }

    private function named(string $name): object
    {
        return new class($name) {
            public function __construct(public string $name) {}
        };
    }

    private function render(WalletLog $log): array
    {
        return (new WalletLogResource($log))->toArray(null);
    }

    public function test_a_transfer_to_a_shipping_agency_names_the_agency_not_the_user_sharing_its_id(): void
    {
        $row = $this->render($this->log('agency'));

        $this->assertSame('تحويل صادر', $row['title']);
        $this->assertSame('out', $row['direction']);
        $this->assertSame(10.0, $row['amount']);

        $this->assertSame(
            'Cool',
            $row['counterpart'],
            'related_id=5 on an agency transfer is agencies.id=5 ("Cool"), the party the charges row shows was paid.'
        );
        $this->assertNotSame(
            'Ratul Ahmmed',
            $row['counterpart'],
            'This is the customer-visible defect: users.id=5 is a bystander, not the recipient.'
        );
    }

    public function test_a_transfer_to_a_user_still_names_that_user(): void
    {
        $row = $this->render($this->log('user'));

        $this->assertSame('تحويل صادر', $row['title']);
        $this->assertSame('Ratul Ahmmed', $row['counterpart']);
    }

    /**
     * Rows written before `related_type` existed cannot be told apart. Naming
     * the User is a coin flip that has already shipped a wrong name to a
     * customer, so an undiscriminated row must say nothing rather than
     * assert something it cannot support. Backfill (see
     * wallet-log:backfill-related-type) is what turns these back into names.
     */
    public function test_a_legacy_row_without_a_discriminator_never_guesses_a_name(): void
    {
        $row = $this->render($this->log(null));

        $this->assertSame(
            '-',
            $row['counterpart'],
            'An ambiguous related_id must render as unknown, never as whichever user happens to hold that id.'
        );
    }

    /**
     * The writer half. ChargeRepoService already distinguishes the two cases by
     * the array key it passes; this is the mapping that must survive into the
     * row instead of being discarded.
     */
    public function test_the_writer_maps_each_call_site_key_to_its_own_related_type(): void
    {
        $this->assertSame([5, 'agency'], WalletLog::resolveRelated(['agency_id' => 5]));
        $this->assertSame([5, 'user'], WalletLog::resolveRelated(['receiver_id' => 5]));
        $this->assertSame([3, 'target'], WalletLog::resolveRelated(['target_id' => 3]));
    }

    public function test_the_writer_records_no_type_when_it_has_no_counterpart(): void
    {
        $this->assertSame([null, null], WalletLog::resolveRelated([]));
        $this->assertSame([null, null], WalletLog::resolveRelated(['note' => 'something else']));
    }

    /**
     * A user transfer and an agency transfer reach storeTransaction with the
     * same type and operation and differ ONLY in this key, which is exactly why
     * dropping it made the two rows indistinguishable on the screen.
     */
    public function test_receiver_and_agency_keys_do_not_collapse_to_the_same_row(): void
    {
        $user = WalletLog::resolveRelated(['receiver_id' => 5]);
        $agency = WalletLog::resolveRelated(['agency_id' => 5]);

        $this->assertSame($user[0], $agency[0], 'Both really do carry the id 5 — that is the trap.');
        $this->assertNotSame($user[1], $agency[1], 'and the stored row must still be able to tell them apart.');
    }
}
