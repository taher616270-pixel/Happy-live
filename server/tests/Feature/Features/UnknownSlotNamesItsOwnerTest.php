<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureValidator;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * A slot a required feature declares (manifest_slots) is registered only when that feature is loaded. Signing or validating a feature that uses it
 * while the owner is stale or off said "'x' is not an official slot" (resign-dev voice_rooms, wallet_charge_types, 2026-11-30), which reads as a
 * typo. The message names the owner, says why it is not loaded, and what to run.
 */
final class UnknownSlotNamesItsOwnerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/unknown-slot-' . bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($this->root . '/Modules');
        config(['modules.activators.file.statuses-file' => $this->root . '/modules_statuses.json']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function module(string $dir, string $slug, array $extra): array
    {
        $m = array_merge([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => $slug . '::feature.name'], 'description' => ['key' => $slug . '::feature.description'],
        ], $extra);
        File::ensureDirectoryExists($this->root . '/Modules/' . $dir);
        file_put_contents($this->root . '/Modules/' . $dir . '/feature.json', json_encode($m));

        return $m;
    }

    /** @return list<string> the unknown_slot messages of JtUser, validated the way the signer does (no declared slots handed in) */
    private function unknownSlots(array $user): array
    {
        $v = (new FeatureValidator($this->root . '/Modules/JtUser', null, false))->validate($user);

        return array_values(array_column(array_filter($v, static fn (array $x): bool => $x['code'] === 'unknown_slot'), 'message'));
    }

    private function scene(string $statuses, array $requires = ['jtowner@^1']): array
    {
        file_put_contents($this->root . '/modules_statuses.json', $statuses);
        $this->module('JtOwner', 'jtowner', ['manifest_slots' => ['jt_charge_types' => ['shape' => 'list']]]);

        return $this->module('JtUser', 'jtuser', ['requires' => $requires, 'slots' => ['jt_charge_types' => [['type' => 'x']]]]);
    }

    public function test_an_owner_that_is_on_but_not_loaded_gets_the_possible_causes_and_what_to_run(): void
    {
        $messages = $this->unknownSlots($this->scene('{"JtOwner":true,"JtUser":true}'));

        $this->assertCount(1, $messages);
        $this->assertStringContainsString("'jt_charge_types' is declared by jtowner (Modules/JtOwner), which this feature requires", $messages[0]);
        // the validator does not check the signature: it gives the causes, it does not pick one
        $this->assertStringContainsString('jtowner is on, so something else kept it out: a stale signature', $messages[0]);
        $this->assertStringContainsString('a refusal of the registry, or a broken feature.json', $messages[0]);
        $this->assertStringContainsString('php artisan feature:validate jtowner', $messages[0]);
        $this->assertStringContainsString('if its signature is stale, re-sign it first, then this feature: resign-dev.sh jtowner jtuser', $messages[0], 'the owner first, then the feature');
    }

    public function test_a_switch_file_that_cannot_be_read_is_said_so_not_taken_for_on(): void
    {
        $messages = $this->unknownSlots($this->scene('not json'));

        $this->assertCount(1, $messages);
        $this->assertStringContainsString('modules_statuses.json could not be read', $messages[0]);
        $this->assertStringContainsString('whether jtowner is on is not known', $messages[0]);
        $this->assertStringContainsString('php artisan feature:validate jtowner', $messages[0]);
        $this->assertStringNotContainsString('is on, so', $messages[0]);
        $this->assertStringNotContainsString('is off in', $messages[0]);
    }

    public function test_an_owner_that_is_off_is_named_as_off_with_the_command_that_opens_it(): void
    {
        $messages = $this->unknownSlots($this->scene('{"JtOwner":false,"JtUser":true}'));

        $this->assertCount(1, $messages);
        $this->assertStringContainsString('declared by jtowner', $messages[0]);
        $this->assertStringContainsString('jtowner is off in modules_statuses.json', $messages[0]);
        $this->assertStringContainsString('php artisan feature:open jtowner', $messages[0]);
        $this->assertStringNotContainsString('stale', $messages[0]);
        $this->assertStringNotContainsString('could not be read', $messages[0]);
    }

    public function test_a_slot_no_required_feature_declares_stays_a_plain_unknown_slot(): void
    {
        $this->scene('{"JtOwner":true,"JtUser":true}');
        $typo = $this->module('JtUser', 'jtuser', ['requires' => ['jtowner'], 'slots' => ['jt_charge_typos' => [['type' => 'x']]]]);
        $stranger = $this->module('JtUser', 'jtuser', ['slots' => ['jt_charge_types' => [['type' => 'x']]]]);

        $this->assertSame(["'jt_charge_typos' is not an official slot"], $this->unknownSlots($typo));
        $this->assertSame(["'jt_charge_types' is not an official slot"], $this->unknownSlots($stranger), 'declared by a feature it does not require');
    }
}
