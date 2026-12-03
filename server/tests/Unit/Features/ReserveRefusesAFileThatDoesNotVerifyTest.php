<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Console\Commands\FeatureCatalogue;
use App\Features\FirstPartyCatalogue;
use App\Features\ReservedSlugs;
use Illuminate\Console\OutputStyle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * `feature:catalogue --reserve` keeps the names the list already holds and adds the ones in the tree. A list that is there but does not verify reads
 * as empty, so going on used to write the tree's names alone and lose the rest (26 first-party names went that way, 11-24): the command now stops
 * and writes nothing. The command is driven through its private reserve() with a list of its own and a key pair of the test.
 */
final class ReserveRefusesAFileThatDoesNotVerifyTest extends TestCase
{
    private string $dir;

    private string $pub;

    private string $secret;

    private ?string $envBefore;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/reserve-refuses-' . bin2hex(random_bytes(5));
        mkdir($this->dir . '/Modules', 0777, true);
        $kp = sodium_crypto_sign_keypair();
        $this->pub = sodium_crypto_sign_publickey($kp);
        $this->secret = base64_encode(sodium_crypto_sign_secretkey($kp));
        file_put_contents($this->dir . '/key', $this->secret);
        $this->envBefore = getenv('FEATURE_SIGNING_KEY') === false ? null : (string) getenv('FEATURE_SIGNING_KEY');
        putenv('FEATURE_SIGNING_KEY=' . $this->dir . '/key');
    }

    protected function tearDown(): void
    {
        $this->envBefore === null ? putenv('FEATURE_SIGNING_KEY') : putenv('FEATURE_SIGNING_KEY=' . $this->envBefore);
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            is_dir($f) ? @rmdir($f) : @unlink($f);
        }
        @rmdir($this->dir);
    }

    /** @return array{0:int,1:string} exit code and what the command said */
    private function reserve(string $file): array
    {
        $out = new BufferedOutput();
        $command = new FeatureCatalogue();
        $command->setOutput(new OutputStyle(new ArrayInput([]), $out));
        $method = new \ReflectionMethod($command, 'reserve');
        $method->setAccessible(true);
        $code = $method->invoke($command, FirstPartyCatalogue::fromModules($this->dir . '/Modules', $this->pub, null), $this->dir . '/Modules', $file, $this->pub);

        return [$code, $out->fetch()];
    }

    private function signedList(array $slugs, array $switches, ?string $secret = null): string
    {
        $file = $this->dir . '/list-' . bin2hex(random_bytes(3)) . '.json';
        file_put_contents($file, json_encode(ReservedSlugs::sign($slugs, $switches, $secret ?? $this->secret), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        return $file;
    }

    public function test_a_list_signed_by_another_key_stops_the_command_and_is_left_as_it_was(): void
    {
        $file = $this->signedList(['wallet_dollars', 'login_google'], ['login_google' => 'login_google'], base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));
        $before = file_get_contents($file);

        [$code, $said] = $this->reserve($file);

        $this->assertSame(1, $code);
        $this->assertSame($before, file_get_contents($file), 'nothing was written');
        $this->assertStringContainsString('does not verify', $said);
        $this->assertStringContainsString('nothing was written', $said);
    }

    public function test_a_list_edited_by_hand_stops_the_command_and_keeps_its_names(): void
    {
        $file = $this->signedList(['wallet_dollars', 'login_google'], ['login_google' => 'login_google']);
        $doc = json_decode((string) file_get_contents($file), true);
        $doc['slugs'][] = 'room_mode_star20';   // a name added by hand: one changed byte does not verify
        file_put_contents($file, json_encode($doc));
        $before = file_get_contents($file);

        [$code] = $this->reserve($file);

        $this->assertSame(1, $code);
        $this->assertSame($before, file_get_contents($file));
    }

    public function test_a_malformed_list_stops_the_command_too(): void
    {
        $file = $this->dir . '/junk.json';
        file_put_contents($file, '{"version": 1, "slugs": "no"');

        [$code, $said] = $this->reserve($file);

        $this->assertSame(1, $code);
        $this->assertSame('{"version": 1, "slugs": "no"', file_get_contents($file));
        $this->assertStringContainsString('malformed', $said);
    }

    public function test_a_list_that_verifies_is_kept_whole_and_written_again(): void
    {
        $file = $this->signedList(['wallet_dollars', 'login_google'], ['login_google' => 'login_google']);

        [$code] = $this->reserve($file);

        $this->assertSame(0, $code);
        $read = ReservedSlugs::read($file, $this->pub);
        $this->assertNull($read['problem']);
        $this->assertSame(['login_google', 'wallet_dollars'], array_keys($read['slugs']));
        $this->assertSame(['login_google' => 'login_google'], $read['switches']);
    }

    public function test_with_no_list_at_all_the_command_starts_from_the_tree_as_it_always_did(): void
    {
        $file = $this->dir . '/none.json';

        [$code] = $this->reserve($file);

        $this->assertSame(0, $code);
        $this->assertNull(ReservedSlugs::read($file, $this->pub)['problem']);
    }
}
