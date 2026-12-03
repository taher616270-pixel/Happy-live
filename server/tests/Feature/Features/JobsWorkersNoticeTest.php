<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\JobsWorkersNotice;
use Illuminate\Console\Command;
use Tests\TestCase;

final class JobsWorkersNoticeTest extends TestCase
{
    private function run_(bool $hasWorkers, string $locale): array
    {
        $this->app->setLocale($locale);
        $said = [];
        $command = new class($said) extends Command {
            public function __construct(private array &$said)
            {
                parent::__construct();
            }

            public function warn($string, $verbosity = null): void
            {
                $this->said[] = $string;
            }
        };
        (new class($hasWorkers) extends JobsWorkersNotice {
            public function __construct(private bool $has)
            {
            }

            protected function hasWorkers(): bool
            {
                return $this->has;
            }
        })->afterChange($command);

        return $said;
    }

    public function test_it_says_to_restart_the_jobs_container_in_both_languages_when_a_feature_has_workers(): void
    {
        $en = $this->run_(true, 'en');
        $ar = $this->run_(true, 'ar');

        $this->assertCount(1, $en);
        $this->assertStringContainsString('docker compose restart appgo-jobs', $en[0]);
        $this->assertStringContainsString('docker compose restart appgo-jobs', $ar[0]);
        $this->assertNotSame($en[0], $ar[0]);
    }

    public function test_a_base_alone_says_nothing(): void
    {
        $this->assertSame([], $this->run_(false, 'en'));
    }
}
