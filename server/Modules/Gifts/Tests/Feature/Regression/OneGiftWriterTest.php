<?php

namespace Modules\Gifts\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\SendGiftService;
use Modules\Gifts\Services\GiftContext;
use App\Support\FeatureCalls;
use ReflectionClass;
use ReflectionMethod;

/**
 * There is one gift writer, and adding a place to send from cannot skip the
 * questions that place has to answer.
 *
 * The four copies of sendGift were not a style problem. They had drifted: only
 * one of them clamped the price, only three fed the leaderboards, and the fifth
 * writer — inside the Moment controller — wrote a different row shape
 * altogether. Every one of those differences arrived the same way: someone
 * needed a case the current signature could not express, so they copied it.
 *
 * This guard closes that door. gift_logs is written from SendGiftService and
 * nowhere else, with a ledger of the non-send writers that remain and why.
 */
class OneGiftWriterTest extends RegressionTestCase
{
    /**
     * Writers that are not gift sends. Each entry is a reason, not a waiver:
     * the list may shrink, and anything new appearing outside it fails here.
     */
    private const NON_SEND_WRITERS = [
        'Modules/Gifts/Services/EloquentGiftLedger.php' =>
            'carry-forward through the GiftLedger port (recordCarry): the one legitimate (giftId=0, sender_id=0) row. '
            . 'The port method is the writer of that row in the gifts feature; RemainingDiamondUsersCommand calls it (clean-r3).',
    ];

    /** One-off scripts of 2026-08-31 that name gift_logs while purging dead schema; they write no gift. */
    private const OLD_REPLAYS = [
        'Modules/AgencyApp/Database/Replays/2026_08_31_190000_purge_dead_schema_batch_b.php',
        'Modules/Games/Database/Replays/2026_08_31_190000_purge_dead_schema_batch_b.php',
        'Modules/Gifts/Database/Replays/2026_08_31_190000_purge_dead_schema_batch_b.php',
    ];

    private const WRITE_PATTERN =
        '/GiftLog::\s*(query\(\)\s*->\s*)?(create|insert|insertGetId|firstOrCreate|updateOrCreate)\s*\('
        . '|table\(\s*[\'"]gift_logs[\'"]\s*\)\s*->\s*(insert|insertOrIgnore|insertGetId|updateOrInsert)\s*\(/';

    /** gift_logs is written by the gift core, the two repair commands, and nothing else. */
    public function test_gift_logs_is_written_from_one_place(): void
    {
        $root    = base_path();
        $writers = [];

        foreach (['app', 'Modules'] as $tree) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . DIRECTORY_SEPARATOR . $tree)
            );

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

                // a test seeds rows, and a migration or a seeder edits the schema or its data once: none of them is a gift send. Only those
                // folders are skipped (a writer put in any other folder named Database is still caught), and the three old replays by name.
                if (str_contains($relative, '/Tests/')
                    || preg_match('#/Database/(migrations|Migrations|Seeders|seeders)/#', $relative) === 1
                    || in_array($relative, self::OLD_REPLAYS, true)) {
                    continue;
                }

                if (preg_match(self::WRITE_PATTERN, (string) file_get_contents($file->getPathname()))) {
                    $writers[] = $relative;
                }
            }
        }

        sort($writers);

        $expected = array_merge(
            ['Modules/Gifts/Services/SendGiftService.php'],
            array_keys(self::NON_SEND_WRITERS)
        );
        sort($expected);

        $this->assertSame(
            $expected,
            $writers,
            "Every gift send writes gift_logs through Modules\\Gifts\\Services\\SendGiftService::send().\n"
            . "A new writer here is the start of a fifth copy of sendGift — express the case as a "
            . "GiftContext instead."
        );
    }

    /** One public entry point, so "I need one more argument" cannot become one more method. */
    public function test_the_gift_service_has_a_single_send_entry_point(): void
    {
        $sendMethods = array_values(array_filter(
            array_map(
                fn (ReflectionMethod $m) => $m->getName(),
                (new ReflectionClass(SendGiftService::class))->getMethods(ReflectionMethod::IS_PUBLIC)
            ),
            fn (string $name) => str_starts_with(strtolower($name), 'sendgift') || $name === 'send'
        ));

        $this->assertSame(
            ['send'],
            $sendMethods,
            'SendGiftService exposes exactly one send. sendGift/sendGift2/sendGift3/'
            . 'sendGift3ForLuckyGift were the same method four times.'
        );
    }

    /**
     * A new place to send from is a registration in that place's own provider, never a second send method: a kind nobody registered is
     * refused, and a registered one books what it declared.
     */
    public function test_a_place_is_what_its_owner_registered(): void
    {
        try {
            GiftContext::at('nowhere', 1);
            $this->fail('a kind nobody owns must be refused');
        } catch (\Modules\Gifts\Exceptions\GiftNotSendableException) {
            $this->assertTrue(true);
        }

        FeatureCalls::register('gift_place.somewhere', 'gifts', fn () => ['id_column' => 'real_id', 'attribution' => true, 'bucket' => 'somewhere_bucket']);
        $context = GiftContext::at('somewhere', 7);

        $this->assertSame('somewhere', $context->place->kind);
        $this->assertSame('real_id', $context->place->idColumn);
        $this->assertTrue($context->place->recordsAttribution);
        $this->assertSame('somewhere_bucket', $context->place->bucket);
        $this->assertSame(7, $context->placeId);
    }
}
