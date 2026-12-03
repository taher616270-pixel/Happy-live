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
 * Tool 3 of 3 - the rendered page, normalised and hashed, per portal.
 *
 * Weakest of the three, on purpose stated plainly
 * -----------------------------------------------
 * Rendered HTML is a function of the data as much as of the code, and
 * appgo_qa_test has rows in roughly 39 of its 403 tables. Most grids here render
 * empty. An empty grid looks identical whether or not its WHERE clause still
 * carries the area scope, so this tool cannot see the refactor's most
 * dangerous failure. audit:query-trace can, which is why that one is the
 * gate and this one is the corroboration.
 *
 * What it does catch that the query trace cannot:
 *   - a screen that stops rendering a column, a button, or a whole panel while
 *     issuing exactly the same queries;
 *   - laravel-admin swallowing an exception. Form::render() and Grid::render()
 *     catch \Exception and substitute admin::partials.exception, so a dead
 *     screen answers 200 with a full layout. Every status-code assertion passes
 *     on it. The tenant professional forms were broken from this
 *     repository's first commit behind four green status codes.
 *
 * Because that panel only renders when app.debug is on (the blade is wrapped in
 * `@if($errors->hasBag('exception') && config('app.debug') == true)`), the
 * probe forces debug on. Under a customer's APP_DEBUG=false the same screen is
 * simply blank, with nothing to search for.
 *
 * What is compared
 * ----------------
 * A sha256 of the normalised body, not the body itself: three portals x ~500
 * screens x several cells of raw HTML is hundreds of megabytes per baseline.
 * Status, byte length, <title> and the exception-panel flag are stored beside
 * the hash so a difference says something useful before anyone opens a file.
 *
 * When a hash moves you need the text. `--keep-bodies` writes every normalised
 * body under <out>/portal-crawl/bodies/<label>/, so two labelled runs can be
 * diffed with any ordinary diff tool. It is off by default only because of
 * disk, and it is the right flag to use for a real before/after.
 */
class PortalCrawlCommand extends Command
{
    protected $signature = 'audit:portal-crawl
                            {--label=head : Record this run under this baseline name}
                            {--compare= : Also diff this run against a previously recorded label}
                            {--portal=* : Portals to crawl (default: admin and every tenant panel)}
                            {--limit=0 : Crawl at most this many screens per portal (0 = all)}
                            {--cells= : Comma-separated matrix cells, or "all" (default: plain,page1,filter)}
                            {--keep-bodies : Also write every normalised body, so a hash change can be diffed}
                            {--out= : Artifact root directory (default: storage/app/audit)}
                            {--show=40 : How many differing cells to print}';

    protected $description = 'Crawl every screen of the admin and tenant panels over a fixed filter x page matrix, normalise the HTML and diff it against a baseline';

    private const TOOL = 'portal-crawl';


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

        try {
            return $this->crawl($probe);
        } finally {
            $probe->finish();
        }
    }

    private function crawl(PortalProbe $probe): int
    {
        $portals = $this->option('portal') ?: ['admin', ...\App\Http\Middleware\AuthenticateWeb::tenantPortalKeys()];
        $cells = CrawlMatrix::cells($this->cellNames());
        $limit = (int) $this->option('limit');
        $label = (string) $this->option('label');

        $artifacts = new AuditArtifact($this->option('out') ?: storage_path('app/audit'));
        $bodyDir = ($this->option('out') ?: storage_path('app/audit')) . '/' . self::TOOL . '/bodies/' . $label;

        if ($this->option('keep-bodies') && ! is_dir($bodyDir)) {
            mkdir($bodyDir, 0775, true);
        }

        $coverage = new CoverageFloor('screens rendered', CoverageFloor::DEFAULT_MIN_RATIO);
        $payload = [];
        $panels = [];
        $loggedOut = [];

        $this->line('');
        $this->info('Portal crawl');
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

                $normalizer = new Normalizer();
                $probe->registerRunScopedValues($normalizer);

                $this->line('');
                $this->line(sprintf('  /%s : %d screen(s) x up to %d cell(s)', $portal, count($screens), count($cells)));

                $bar = $this->output->createProgressBar(count($screens) * count($cells));
                $bar->start();

                foreach ($screens as $screen) {
                    $primaryBody = '';

                    foreach ($cells as $cellName => $spec) {
                        if ($cellName !== CrawlMatrix::PRIMARY
                            && ! CrawlMatrix::isApplicable($cellName, $primaryBody)) {
                            $bar->advance();
                            $coverage->addNotApplicable($cellName . ': grid has no second page');

                            continue;
                        }

                        $coverage->addTarget();
                        $bar->advance();

                        $key = $portal . ' | ' . $screen . ' | ' . $cellName;

                        try {
                            $response = $probe->get($screen, $spec['query']);
                        } catch (Throwable $e) {
                            $coverage->addSkipped('request threw out of the kernel');

                            continue;
                        }

                        $status = $response->getStatusCode();
                        $raw = (string) $response->getContent();

                        if ($cellName === CrawlMatrix::PRIMARY) {
                            $primaryBody = $raw;
                        }

                        if (PortalProbe::isLoginRedirect($response)) {
                            $loggedOut[] = $key;
                            $coverage->addSkipped('redirected to a login page (session lost)');

                            continue;
                        }

                        if ($reason = $this->skipReason($status)) {
                            $coverage->addSkipped($reason);

                            // Recorded without a body hash: not inspected, but
                            // a screen that starts refusing after the refactor
                            // must read as drift rather than as a silent gap.
                            $payload[$key] = [
                                'status'    => $status,
                                'inspected' => false,
                                'refused'   => $reason,
                            ];

                            continue;
                        }

                        $coverage->addSeen();

                        $normalised = $normalizer->html($raw);
                        $hasPanel = str_contains($raw, 'laravel-admin-exception-trace');

                        if ($hasPanel) {
                            $panels[$key] = $this->panelMessage($raw);
                        }

                        if ($this->option('keep-bodies')) {
                            file_put_contents(
                                $bodyDir . '/' . preg_replace('/[^A-Za-z0-9._-]/', '_', $key) . '.html',
                                $normalised
                            );
                        }

                        $payload[$key] = [
                            'status'    => $status,
                            'inspected' => true,
                            'sha256'    => hash('sha256', $normalised),
                            'bytes'     => strlen($normalised),
                            'title'     => $this->title($raw),
                            'panel'     => $hasPanel,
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

        $this->line('');
        $this->line('  coverage       : ' . $coverage->summary());
        $this->line('  cells rendered : ' . $coverage->seen() . ' inspected, ' . count($payload) . ' recorded (refusals included)');
        $this->line('  exception panels: ' . count($panels));
        $this->line($coverage->skippedBreakdown());

        $written = $artifacts->write(self::TOOL, $label, $payload, $coverage, [
            'portals'  => array_values($portals),
            'cells'    => array_keys($cells),
            'database' => DB::connection()->getDatabaseName(),
            'bodies'   => $this->option('keep-bodies') ? $bodyDir : null,
        ]);

        $this->line('  recorded       : ' . $written);

        $failed = false;

        // A walk that lost its session stopped inspecting and started
        // collecting redirects. Never let that pass quietly - it is how a
        // previous sweep skipped 170 of 523 screens and called the surface clean.
        if ($loggedOut !== []) {
            $this->line('');
            $this->error('The crawl was signed out on ' . count($loggedOut) . ' request(s):');
            foreach (array_slice($loggedOut, 0, 20) as $key) {
                $this->line('  ' . $key);
            }
            $failed = true;
        }

        if (! $coverage->passed()) {
            $this->line('');
            $this->error($coverage->failureMessage());
            $failed = true;
        }

        if ($panels !== []) {
            $this->line('');
            $this->warn(count($panels) . ' screen(s) answered 2xx with laravel-admin\'s exception panel in place of the content.');
            $this->line('  These are 200s that show nothing. Under APP_DEBUG=false they are blank with no message.');
            foreach (array_slice($panels, 0, 20, true) as $key => $message) {
                $this->line('  ' . $key);
                $this->line('      ' . $message);
            }
        }

        if ($compare = $this->option('compare')) {
            $failed = $this->compare($artifacts, (string) $compare, $payload) || $failed;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function skipReason(int $status): ?string
    {
        return match (true) {
            $status === 403 => 'forbidden (actor lacks portal access)',
            $status === 429 => 'rate limited (a throttle is still armed)',
            $status >= 200 && $status < 300 => null,
            $status >= 500 => 'HTTP ' . $status . ' (screen is fatal)',
            default => 'HTTP ' . $status,
        };
    }

    private function title(string $body): string
    {
        if (! preg_match('/<title>(.*?)<\/title>/s', $body, $m)) {
            return '';
        }

        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[1]))));
    }

    private function panelMessage(string $body): string
    {
        if (! preg_match('/&nbsp;&nbsp;(.*?)<\/a><\/p>/s', $body, $m)) {
            return '(panel present, message not extractable)';
        }

        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[1]))));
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

    /** @param  array<string, array<string, mixed>>  $payload */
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
            $this->info('  RENDERED OUTPUT IDENTICAL on every screen, after normalisation.');

            return false;
        }

        $this->line('');
        $this->error(sprintf(
            'RENDER DRIFT: %d cells added, %d removed, %d changed.',
            count($diff['added']),
            count($diff['removed']),
            count($diff['changed'])
        ));

        foreach ($diff['removed'] as $key) {
            $this->line('  - ' . $key);
        }

        foreach ($diff['added'] as $key) {
            $this->line('  + ' . $key);
        }

        $show = (int) $this->option('show');
        $shown = 0;

        foreach ($diff['changed'] as $key => $pair) {
            if ($shown++ >= $show) {
                $this->line(sprintf('  ... and %d more (raise --show)', count($diff['changed']) - $show));
                break;
            }

            $before = $pair['before'];
            $after = $pair['after'];

            $this->line('  ~ ' . $key);

            foreach (['status', 'bytes', 'title', 'panel'] as $field) {
                if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                    $this->line(sprintf(
                        '      %-6s %s -> %s',
                        $field,
                        var_export($before[$field] ?? null, true),
                        var_export($after[$field] ?? null, true)
                    ));
                }
            }

            if (($before['sha256'] ?? null) !== ($after['sha256'] ?? null)
                && ($before['bytes'] ?? null) === ($after['bytes'] ?? null)) {
                $this->line('      body changed with identical length - re-run both labels with --keep-bodies and diff them.');
            }
        }

        return true;
    }
}
