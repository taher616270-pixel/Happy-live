<?php

namespace App\Console\Commands;

use App\Support\FailedJobs\FailedJobRules;
use Illuminate\Queue\Console\RetryCommand;

/**
 * Laravel's own `queue:retry`, with the project's never-replay rules applied. The stock command pushes back whatever it is
 * handed - `queue:retry all` included - so a failed job whose replay pays twice (a job that charges...) was one
 * habitual command away from being replayed, whatever queue:retry-safe refuses. Same name, same options, same output; the only
 * difference is that a row of a job in FailedJobRules::denied() is skipped, reported, and left in failed_jobs as the evidence it is.
 */
class RetryFailedJobsGuarded extends RetryCommand
{
    private int $skipped = 0;

    public function handle()
    {
        $this->skipped = 0;

        parent::handle();

        return $this->skipped > 0 ? self::FAILURE : self::SUCCESS;
    }

    protected function getJobIds()
    {
        $ids = parent::getJobIds();
        $denied = FailedJobRules::denied();

        if ($denied === [] || $ids === []) {
            return $ids;
        }

        $allowed = [];
        foreach ($ids as $id) {
            $row = $this->laravel['queue.failer']->find($id);
            $class = $row === null ? null : $this->deniedClass((string) $row->payload, array_keys($denied));

            if ($class === null) {
                $allowed[] = $id;

                continue;
            }

            $this->skipped++;
            $this->components->error('Skipped [' . $id . ']: ' . class_basename($class) . ' is never re-queued - ' . $denied[$class]);
        }

        return $allowed;
    }

    /**
     * The job's own class, not the word anywhere: the payload stores the FQCN JSON-escaped ("...\\Jobs\\ShortName"), so the name is
     * anchored by the escaped backslash before it and the closing quote after it - the same anchoring queue:retry-safe uses, which a
     * request field inside the payload cannot produce.
     *
     * @param list<string> $classes
     */
    private function deniedClass(string $payload, array $classes): ?string
    {
        foreach ($classes as $class) {
            if (str_contains($payload, '\\\\' . class_basename($class) . '"')) {
                return $class;
            }
        }

        return null;
    }
}
