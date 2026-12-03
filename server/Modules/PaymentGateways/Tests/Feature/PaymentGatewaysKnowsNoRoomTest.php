<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Tests\TestCase;

/**
 * The payment gateways know no room (owner 2026-11-06): a stranger who installs them alone finds no room, no room salary and no room
 * cache in them. Migrations and Replays that already ran on live servers keep their names, the CHANGELOG is history, and a test may
 * name what it proves absent.
 */
final class PaymentGatewaysKnowsNoRoomTest extends TestCase
{
    public function test_no_file_of_the_feature_names_a_room(): void
    {
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/PaymentGateways'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.(php|json|md)$/', $path) || preg_match('#/(Tests|Replays|Migrations|public)/|/signature\.json$|/Database/migrations\.inventory\.json$|/CHANGELOG\.md$#', $path)) {
                continue;
            }
            $text = str_replace('voice-room/', '', (string) file_get_contents($path));
            if (preg_match_all('/(?<![a-z])(?:rooms?|voicerooms?|ownerRoom|room_(?:boom|target|level|salary)|mics?)(?![a-z])|غرف|user_rooms_/iu', $text, $m)) {
                $hits[] = substr($path, strlen(str_replace('\\', '/', base_path())) + 1) . ' : ' . implode(', ', array_unique($m[0]));
            }
        }

        $this->assertSame([], $hits, "words of the rooms in the feature's files:\n" . implode("\n", $hits));
    }

    public function test_the_charge_takes_the_salary_of_the_user_only(): void
    {
        $service = new \ReflectionMethod(\Modules\PaymentGateways\Services\ChargeRepoService::class, 'chargeTo');

        // no `coins` parameter: the coins are worked out inside the transaction from the dollars alone (payment_gateways 1.10.55), a caller's figure is not trusted
        $this->assertSame(['fromUser', 'toUser', 'usd'], array_map(fn ($p) => $p->getName(), $service->getParameters()));
    }
}
