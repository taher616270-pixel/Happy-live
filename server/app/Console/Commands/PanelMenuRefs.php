<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\MenuRefs;
use Illuminate\Console\Command;

/**
 * Report (and with --apply fix) the menu records of feature_panel_rows whose id is no longer the row of their page.
 *
 * A rebuild of admin_menu hands the ids out again; the record keeps the old one. The sidebar gate follows the uri, so nothing shows wrong, but the record is
 * the feature's claim on the row (feature:remove, the audit and the seeders read it by id). Only a record whose uri names exactly one row is rewritten, and
 * only its ref_id column; a record with several or no row is listed and left alone. Safe to run any number of times.
 */
class PanelMenuRefs extends Command
{
    protected $signature = 'panel:menu-refs {--apply : Write the new ids (default: report only)}';

    protected $description = 'Point the menu records of feature_panel_rows whose id moved at the row of their page (dry run unless --apply)';

    public function handle(): int
    {
        $all = MenuRefs::all();
        $moved = [];
        $left = [];
        foreach ($all as $r) {
            if ($r['state'] === MenuRefs::MOVED) {
                $moved[] = $r;
            } elseif ($r['state'] !== MenuRefs::OK) {
                $left[] = $r;
            }
        }
        $this->line('  menu records: ' . count($all) . ', moved: ' . count($moved) . ', left alone (several rows, a section or none): ' . count($left));
        foreach ($moved as $r) {
            $this->line(sprintf('    %s  %s  id %s -> %d', $r['feature_slug'], $r['ref_key'], $r['ref_id'] ?? 'null', $r['ids'][0]));
        }
        foreach ($left as $r) {
            $this->line(sprintf('    %s  %s  id %s  %s  rows now=%s', $r['feature_slug'], $r['ref_key'], $r['ref_id'] ?? 'null', $r['state'], implode(',', $r['ids']) ?: '-'));
        }
        if (! $this->option('apply')) {
            $this->line($moved === [] ? '  nothing to change.' : '  dry run: nothing changed. Run with --apply to write the new ids.');

            return self::SUCCESS;
        }
        MenuRefs::rebind(true);
        $this->info('  rebound ' . count($moved) . ' record(s)');

        return self::SUCCESS;
    }
}
