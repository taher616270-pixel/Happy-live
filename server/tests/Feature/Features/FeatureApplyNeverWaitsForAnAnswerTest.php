<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Console\Commands\FeatureInstall;
use App\Console\Commands\FeatureRemove;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Concerns\UsesAFixtureFeature;
use Tests\TestCase;

/**
 * feature:install --apply without --force asks yes/no. A run nobody can answer (no terminal, --no-interaction, </dev/null) used to wait for the
 * answer INSIDE the host-wide install lock, for an hour, and every other install was refused. Now such a run refuses at once and names --force,
 * and the question is asked before the lock is taken.
 */
final class FeatureApplyNeverWaitsForAnAnswerTest extends TestCase
{
    use DatabaseTransactions;
    use UsesAFixtureFeature;

    private $held;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtureFeature('QaAsk', 'qaask');
    }

    protected function tearDown(): void
    {
        if (is_resource($this->held)) {
            flock($this->held, LOCK_UN);
            fclose($this->held);
        }
        parent::tearDown();
    }

    private function holdTheInstallLock(): void
    {
        $this->held = fopen($this->fixtureStatuses . '.lock', 'c');
        $this->assertTrue(flock($this->held, LOCK_EX | LOCK_NB));
    }

    public function test_install_without_force_and_nobody_to_answer_refuses_at_once_naming_force_and_never_touches_the_lock(): void
    {
        $this->holdTheInstallLock();
        $started = microtime(true);

        $buffer = new BufferedOutput();
        $exit = Artisan::call('feature:install', ['feature' => 'qaask', '--apply' => true, '--backup-done' => true, '--no-interaction' => true], $buffer);
        $out = $buffer->fetch();

        $this->assertSame(1, $exit, $out);
        $this->assertStringContainsString('--force', $out);
        $this->assertStringNotContainsString('Another feature install', $out, 'it must refuse before waiting for the lock');
        $this->assertLessThan(5.0, microtime(true) - $started);
        $this->assertFalse(json_decode((string) file_get_contents($this->fixtureStatuses), true)['QaAsk'], 'nothing was installed');
    }

    public function test_remove_without_force_and_nobody_to_answer_refuses_at_once_naming_force(): void
    {
        $this->holdTheInstallLock();
        $buffer = new BufferedOutput();
        $exit = Artisan::call('feature:remove', ['feature' => 'qaask', '--apply' => true, '--no-interaction' => true], $buffer);
        $out = $buffer->fetch();

        $this->assertSame(1, $exit, $out);
        $this->assertStringContainsString('--force', $out);
        $this->assertStringNotContainsString('Another feature install', $out);
    }

    public function test_a_dry_run_still_needs_no_answer_and_no_force(): void
    {
        $buffer = new BufferedOutput();
        $exit = Artisan::call('feature:install', ['feature' => 'qaask', '--no-interaction' => true], $buffer);

        $this->assertSame(0, $exit, $buffer->fetch());
    }

    public function test_when_someone_can_answer_the_question_is_asked_with_the_install_lock_free_and_no_answers_installs_nothing(): void
    {
        $lock = $this->fixtureStatuses . '.lock';
        $freeWhileAsking = null;
        $asked = null;
        $command = new class($lock, $freeWhileAsking, $asked) extends FeatureInstall {
            public function __construct(private string $lock, public &$free, public &$asked)
            {
                parent::__construct();
            }

            protected function someoneCanAnswer(): bool
            {
                return true;
            }

            public function confirm($question, $default = false): bool
            {
                $this->asked = $question;
                $h = fopen($this->lock, 'c');
                $this->free = flock($h, LOCK_EX | LOCK_NB);
                flock($h, LOCK_UN);
                fclose($h);

                return false;
            }
        };
        $command->setLaravel($this->app);

        $exit = $command->run(new ArrayInput(['feature' => 'qaask', '--apply' => true]), new BufferedOutput());

        $this->assertNotNull($asked, 'the question was asked');
        $this->assertTrue($freeWhileAsking, 'the install lock is free while the question waits for an answer');
        $this->assertSame(1, $exit);
        $this->assertFalse(json_decode((string) file_get_contents($this->fixtureStatuses), true)['QaAsk'], 'answering no installs nothing');
    }

    public function test_remove_asks_with_the_lock_free_too(): void
    {
        file_put_contents($this->fixtureStatuses, json_encode(['QaAsk' => true]));
        $lock = $this->fixtureStatuses . '.lock';
        $freeWhileAsking = null;
        $command = new class($lock, $freeWhileAsking) extends FeatureRemove {
            public function __construct(private string $lock, public &$free)
            {
                parent::__construct();
            }

            protected function someoneCanAnswer(): bool
            {
                return true;
            }

            public function confirm($question, $default = false): bool
            {
                $h = fopen($this->lock, 'c');
                $this->free = flock($h, LOCK_EX | LOCK_NB);
                flock($h, LOCK_UN);
                fclose($h);

                return false;
            }
        };
        $command->setLaravel($this->app);

        $exit = $command->run(new ArrayInput(['feature' => 'qaask', '--apply' => true]), new BufferedOutput());

        $this->assertNotNull($freeWhileAsking, 'the question was asked');
        $this->assertTrue($freeWhileAsking);
        $this->assertSame(1, $exit);
    }
}
