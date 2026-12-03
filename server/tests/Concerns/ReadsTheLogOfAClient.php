<?php

declare(strict_types=1);

namespace Tests\Concerns;

/**
 * The log of a client, for real: a channel that writes to a file and keeps what a client's LOG_LEVEL=error keeps (every client runs it:
 * .env.example, Dockerfile-octana). Log::spy() records that a call was made, not that a line is written: a warning passed every spy and
 * was dropped by every client.
 *
 * Laravel builds the line formatter as `new LineFormatter(null, $dateFormat, true, true, true)`: no trailing ` []`, slashes unescaped in the
 * context JSON, and the framework's own report of an exception is a multi-line entry with the stack, so the file is split by the date that
 * opens every entry.
 */
trait ReadsTheLogOfAClient
{
    private ?string $clientLogFile = null;

    /** the default channel of the application from now on is the one a client has; the file goes with the test */
    protected function theLogOfAClient(string $level = 'error'): string
    {
        $file = storage_path('framework/testing/client-log-' . uniqid() . '.log');
        config([
            'logging.default' => 'x_stack',
            'logging.channels.x_stack' => ['driver' => 'stack', 'channels' => ['x_file'], 'ignore_exceptions' => false],
            'logging.channels.x_file' => ['driver' => 'single', 'path' => $file, 'level' => $level],
        ]);
        $this->app['log']->forgetChannel('x_stack');
        $this->app['log']->forgetChannel('x_file');
        $this->beforeApplicationDestroyed(function () use ($file): void {
            $this->app['log']->forgetChannel('x_stack');
            $this->app['log']->forgetChannel('x_file');
            is_file($file) && unlink($file);
        });

        return $this->clientLogFile = $file;
    }

    /** @return list<string> what the log file received, one string for each entry */
    protected function theClientLogEntries(): array
    {
        $file = (string) $this->clientLogFile;

        return is_file($file) ? preg_split('/^(?=\[\d{4}-\d\d-\d\d )/m', (string) file_get_contents($file), -1, PREG_SPLIT_NO_EMPTY) : [];
    }

    /**
     * The log of the client received exactly one entry that opens with this message at the level `error`, and its line holds every fragment.
     *
     * @param list<string> $fragments pieces of the context JSON, or of the message, the line must carry
     */
    protected function assertTheClientLogHasOneErrorLine(string $message, array $fragments = []): string
    {
        $all = $this->theClientLogEntries();
        $found = array_values(array_filter($all, fn (string $entry): bool => str_contains($entry, '.ERROR: ' . $message)));

        $this->assertCount(1, $found, "the log of a client did not receive exactly one error line '{$message}'. It received " . count($all) . ' entries: ' . implode(' | ', array_map(fn (string $e): string => mb_substr(trim($e), 0, 160), $all)));
        foreach ($fragments as $fragment) {
            $this->assertStringContainsString($fragment, $found[0]);
        }

        return trim($found[0]);
    }
}
