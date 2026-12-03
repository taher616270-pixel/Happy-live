<?php

namespace App\Console\Commands\Audit;

use App\Console\Commands\Audit\Support\AuditArtifact;
use App\Console\Commands\Audit\Support\CoverageFloor;
use App\Console\Commands\Audit\Support\CrawlMatrix;
use App\Console\Commands\Audit\Support\Normalizer;
use App\Console\Commands\Audit\Support\PortalProbe;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tool 2 of 3 - what the database was actually asked, per screen, per portal.
 *
 * Why this one is the strongest of the three
 * ------------------------------------------
 * The refactor's most dangerous possible mistake is dropping a tenant-scope
 * predicate while moving a query out of a controller. Compare rendered HTML and
 * you will not see it: appgo_qa_test has rows in roughly 39 of its 403 tables,
 * and nothing like a spread of areas, so a grid that lost `where area column
 * = 7` renders the same handful of rows - or the same empty table - as the one
 * that kept it. The screenshot matches, the behaviour does not, and the tool
 * says "clean".
 *
 * The query text does not depend on the data. `select ... where area column = ?`
 * disappearing from the trace is visible on an empty table, on a full one, and
 * on a database with a single area in it. That is why this tool exists and
 * why it is worth more than the HTML crawl beside it.
 *
 * What is recorded
 * ----------------
 * For every (portal, screen, matrix cell): the multiset of normalised queries -
 * each distinct statement with the number of times it ran. A multiset, not a
 * sequence, because eager-load and cache-warm ordering is not stable between
 * runs and comparing sequences would produce a diff on every run. Repetition
 * count is kept because "this query now runs 200 times" is a real regression
 * that a plain set would hide.
 *
 * Bindings are inlined into the recorded text after normalisation, so a scope
 * value changing from 7 to NULL reads as a difference. Integers are not blanket-
 * normalised for exactly that reason - see Normalizer.
 *
 * Reading a diff
 * --------------
 * A removed statement is the alarm. Statements arriving and leaving in pairs
 * usually mean a query was rewritten; read both sides. A changed count with
 * identical text is usually an N+1 appearing or disappearing.
 */
class QueryTraceCommand extends Command
{
    protected $signature = 'audit:query-trace
                            {--label=head : Record this run under this baseline name}
                            {--compare= : Also diff this run against a previously recorded label}
                            {--portal=* : Portals to trace (default: admin and every tenant panel)}
                            {--limit=0 : Trace at most this many screens per portal (0 = all)}
                            {--cells= : Comma-separated matrix cells, or "all" (default: plain,page1,filter)}
                            {--out= : Artifact root directory (default: storage/app/audit)}
                            {--show=40 : How many differing cells to print in full}';

    protected $description = 'Trace every SQL statement each admin screen issues, per portal, and diff it against a baseline';

    private const TOOL = 'query-trace';


    /**
     * Statements that are bookkeeping rather than behaviour. Transaction
     * control is emitted by the connection, not by the screen, and its
     * placement shifts with unrelated things.
     */
    private const IGNORED_STATEMENTS = ['start transaction', 'commit', 'rollback', 'savepoint', 'release savepoint'];

    /** @var list<array{sql: string, bindings: array}>|null */
    private ?array $buffer = null;

    public function handle(): int
    {
        $probe = new PortalProbe();

        try {
            $probe->acquireSuiteLock();
            $probe->assertSafeDatabase();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $probe->arm();
        $this->installListener();

        try {
            return $this->trace($probe);
        } finally {
            // Stands the shutdown guard down on every path that reaches PHP
            // again - including a thrown exception, which the console kernel
            // already reports properly. What it cannot stand down on is a bare
            // exit(), which is precisely the case the guard is there for.
            $probe->finish();
        }
    }

    private function trace(PortalProbe $probe): int
    {
        $portals = $this->option('portal') ?: ['admin', ...\App\Http\Middleware\AuthenticateWeb::tenantPortalKeys()];
        $cells = CrawlMatrix::cells($this->cellNames());
        $limit = (int) $this->option('limit');

        $coverage = new CoverageFloor('screens traced', CoverageFloor::DEFAULT_MIN_RATIO);
        $payload = [];
        $emptyTraces = 0;
        $totalQueries = 0;

        $this->line('');
        $this->info('Query trace');
        $this->line('  portals : ' . implode(', ', $portals));
        $this->line('  cells   : ' . implode(', ', array_keys($cells)));

        try {
            foreach ($portals as $portal) {
                $screens = $probe->screensUnder($portal);

                if ($limit > 0) {
                    $screens = array_slice($screens, 0, $limit);
                }

                $probe->loginAs($portal);
                $probe->stabilise($portal);

                $this->line('');
                $this->line(sprintf('  /%s : %d screen(s) x %d cell(s)', $portal, count($screens), count($cells)));

                $bar = $this->output->createProgressBar(count($screens) * count($cells));
                $bar->start();

                foreach ($screens as $screen) {
                    // The primary cell runs first and its body decides whether
                    // the conditional cells may be requested at all. Asking for
                    // page 2 of a one-page grid does not fail - it ends the
                    // process. See CrawlMatrix.
                    $primaryBody = '';

                    foreach ($cells as $cellName => $spec) {
                        if ($cellName !== CrawlMatrix::PRIMARY
                            && ! CrawlMatrix::isApplicable($cellName, $primaryBody)) {
                            $bar->advance();
                            $coverage->addNotApplicable($cellName . ': grid has no second page');

                            continue;
                        }

                        $coverage->addTarget();

                        $key = $portal . ' | ' . $screen . ' | ' . $cellName;

                        [$status, $queries, $body] = $this->traceOne($probe, $screen, $spec['query']);

                        if ($cellName === CrawlMatrix::PRIMARY) {
                            $primaryBody = $body;
                        }

                        $bar->advance();

                        $reason = $this->skipReason($status);

                        if ($reason !== null) {
                            $coverage->addSkipped($reason);

                            // Recorded even though it was not inspected. A cell
                            // that answers 200 today and 403 after the refactor
                            // is a behaviour change of the first order - moving
                            // logic between controllers is exactly how a gate
                            // gets attached to, or detached from, a screen. If
                            // refusals were dropped here that change would be
                            // invisible, and the coverage line would be the only
                            // hint. The queries are omitted because a refused
                            // request did not run the screen.
                            $payload[$key] = [
                                'status'    => $status,
                                'inspected' => false,
                                'refused'   => $reason,
                            ];

                            continue;
                        }

                        $coverage->addSeen();
                        $totalQueries += array_sum($queries);

                        if ($queries === []) {
                            $emptyTraces++;
                        }

                        $payload[$key] = [
                            'status'    => $status,
                            'inspected' => true,
                            'total'     => array_sum($queries),
                            'queries'   => $queries,
                        ];
                    }
                }

                $bar->finish();
                $this->line('');
            }
        } finally {
            if ($warning = $probe->cleanup()) {
                $this->line('');
                $this->warn($warning);
            }
        }

        $normalizerNote = 'bindings inlined and normalised; integers preserved except run-scoped fixture ids';

        $this->line('');
        $this->line('  coverage      : ' . $coverage->summary());
        $this->line('  cells traced  : ' . $coverage->seen() . ' inspected, ' . count($payload) . ' recorded (refusals are recorded too, so a 200 -> 403 shows up as drift)');
        $this->line('  queries seen  : ' . $totalQueries);
        $this->line('  empty traces  : ' . $emptyTraces);
        $this->line($coverage->skippedBreakdown());

        $artifacts = new AuditArtifact($this->option('out') ?: storage_path('app/audit'));

        $written = $artifacts->write(self::TOOL, (string) $this->option('label'), $payload, $coverage, [
            'portals'    => array_values($portals),
            'cells'      => array_keys($cells),
            'database'   => DB::connection()->getDatabaseName(),
            'normaliser' => $normalizerNote,
            'queries'    => $totalQueries,
        ]);

        $this->line('  recorded      : ' . $written);

        $failed = false;

        if (! $coverage->passed()) {
            $this->line('');
            $this->error($coverage->failureMessage());
            $failed = true;
        }

        // If nothing at all was captured the listener is not attached, and every
        // cell would compare equal to every other - a perfect, meaningless pass.
        if ($totalQueries === 0 && $payload !== []) {
            $this->line('');
            $this->error(
                'COVERAGE FAILURE: ' . count($payload) . ' cells were traced and not one SQL statement '
                . 'was captured. The DB::listen hook is not attached, so every comparison this run '
                . 'produces would be a comparison of empty sets.'
            );
            $failed = true;
        }

        if ($compare = $this->option('compare')) {
            $failed = $this->compare($artifacts, (string) $compare, $payload) || $failed;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * One request, with its statements captured.
     *
     * @return array{0: int, 1: array<string, int>, 2: string}
     */
    private function traceOne(PortalProbe $probe, string $screen, array $query): array
    {
        $normalizer = new Normalizer();
        $probe->registerRunScopedValues($normalizer);

        $this->buffer = [];
        $body = '';

        try {
            $response = $probe->get($screen, $query);
            $status = $response->getStatusCode();
            $body = (string) $response->getContent();

            if (PortalProbe::isLoginRedirect($response)) {
                $status = -302;
            }
        } catch (Throwable $e) {
            // The kernel renders almost everything, so reaching here means the
            // failure escaped the handler entirely. Record it rather than
            // letting the run die on one screen.
            $this->buffer = null;

            return [-500, ['<<threw ' . get_class($e) . '>>' => 1], ''];
        }

        $captured = $this->buffer ?? [];
        $this->buffer = null;

        $counts = [];

        foreach ($captured as $entry) {
            $head = strtolower(strtok(ltrim($entry['sql']), " \t\n("));

            if (in_array($head, self::IGNORED_STATEMENTS, true)) {
                continue;
            }

            $line = $normalizer->query($entry['sql'], $entry['bindings']);
            $counts[$line] = ($counts[$line] ?? 0) + 1;
        }

        ksort($counts);

        return [$status, $counts, $body];
    }

    /**
     * Registered once. DB::listen cannot be detached, so capture is gated on
     * the buffer being non-null; the probe's own fixture inserts happen while
     * it is null and stay out of the trace.
     */
    private function installListener(): void
    {
        DB::listen(function ($query): void {
            if ($this->buffer === null) {
                return;
            }

            $this->buffer[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
        });
    }

    /** null means "this response counts as inspected". */
    private function skipReason(int $status): ?string
    {
        return match (true) {
            $status === -302 => 'redirected to a login page (session lost)',
            $status === -500 => 'request threw out of the kernel',
            $status === 403  => 'forbidden (actor lacks portal access)',
            $status === 429  => 'rate limited (a throttle is still armed)',
            $status >= 200 && $status < 300 => null,
            $status >= 500   => null,
            default          => 'HTTP ' . $status,
        };
    }

    /** @return list<string>|null */
    private function cellNames(): ?array
    {
        $raw = (string) $this->option('cells');

        if (trim($raw) === '') {
            return CrawlMatrix::QUICK;
        }

        if (strtolower(trim($raw)) === 'all') {
            return null;
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /** @param  array<string, array{status: int, total: int, queries: array<string, int>}>  $payload */
    private function compare(AuditArtifact $artifacts, string $label, array $payload): bool
    {
        $base = $artifacts->read(self::TOOL, $label);
        $diff = AuditArtifact::diff($base['payload'], $payload);

        $this->line('');
        $this->info("Comparing against baseline '{$label}'");
        $this->line(sprintf('  baseline cells : %d', count($base['payload'])));
        $this->line(sprintf('  current  cells : %d', count($payload)));

        if (AuditArtifact::isClean($diff)) {
            $this->line('');
            $this->info('  QUERY TRACE IDENTICAL - every screen asked the database exactly the same things.');

            return false;
        }

        $this->line('');
        $this->error(sprintf(
            'QUERY TRACE DRIFT: %d cells added, %d removed, %d changed.',
            count($diff['added']),
            count($diff['removed']),
            count($diff['changed'])
        ));

        foreach ($diff['removed'] as $key) {
            $this->line('  - ' . $key . '   (screen no longer reachable)');
        }

        foreach ($diff['added'] as $key) {
            $this->line('  + ' . $key . '   (screen newly reachable)');
        }

        $shown = 0;
        $show = (int) $this->option('show');

        foreach ($diff['changed'] as $key => $pair) {
            if ($shown++ >= $show) {
                $this->line(sprintf('  ... and %d more changed cells (raise --show to see them)', count($diff['changed']) - $show));
                break;
            }

            $this->line('');
            $this->line('  ~ ' . $key);

            $before = $pair['before'];
            $after = $pair['after'];

            if (($before['status'] ?? null) !== ($after['status'] ?? null)) {
                $this->line(sprintf('      status  %s -> %s', $before['status'] ?? '?', $after['status'] ?? '?'));
            }

            $this->reportQueryDelta($before['queries'] ?? [], $after['queries'] ?? []);
        }

        return true;
    }

    /**
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     */
    private function reportQueryDelta(array $before, array $after): void
    {
        foreach ($before as $sql => $count) {
            if (! array_key_exists($sql, $after)) {
                $this->line('      GONE   x' . $count . '  ' . $this->clip($sql));
            } elseif ($after[$sql] !== $count) {
                $this->line('      COUNT  x' . $count . ' -> x' . $after[$sql] . '  ' . $this->clip($sql));
            }
        }

        foreach ($after as $sql => $count) {
            if (! array_key_exists($sql, $before)) {
                $this->line('      NEW    x' . $count . '  ' . $this->clip($sql));
            }
        }
    }

    private function clip(string $sql): string
    {
        return mb_strlen($sql) > 220 ? mb_substr($sql, 0, 220) . ' ...' : $sql;
    }
}
