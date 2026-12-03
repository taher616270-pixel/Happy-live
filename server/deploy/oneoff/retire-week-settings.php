<?php

/*
 * One-off: takes the retired week_start / week_end rows out of `settings` and `configs` (#1314), after copying them verbatim into
 * retired_week_settings_backup_20261023. Run by Salim, once per database, AFTER the code is deployed AND the freeze command has run
 * (ranking:freeze-legacy-week, salary:freeze-legacy-week). NOT a migration: it must not run on a deploy by itself.
 *
 *   php deploy/oneoff/retire-week-settings.php            dry run: says whether it may run and how many rows it would move, writes nothing
 *   php deploy/oneoff/retire-week-settings.php --apply    copies and deletes in one transaction
 *
 * It refuses (exit 1, changes nothing) until BOTH freeze commands have written their row into `settings`: week_freeze_done_at.ranking (the ranking command) and week_freeze_done_at.salary (the salary command).
 */

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$result = App\Support\RetireWeekSettings::run(in_array('--apply', $argv, true));

switch ($result['status']) {
    case 'refused':
        if (! empty($result['readers'])) {
            echo "REFUSED: these features still read the week setting, and would fall to Monday without it:
  " . implode("
  ", $result['readers']) . "
Nothing was changed.
";
            exit(1);
        }
        if (! empty($result['backup'])) {
            echo "REFUSED: the backup table already holds the old week and " . $result['rows'] . " row(s) were planted after it. Look at them by hand; nothing was changed.
";
            exit(1);
        }
        if (App\Support\RetireWeekSettings::deployedAt() === null) {
            echo "REFUSED: no deploy stamp: storage/" . App\Support\RetireWeekSettings::DEPLOY_STAMP . " is missing or is not a date (Y-m-d H:i:s, UTC). The deploy writes it. Nothing was changed.\n";
            exit(1);
        }
        echo "REFUSED: the freeze has not been done (missing settings row(s): " . implode(', ', App\Support\RetireWeekSettings::missingMarks()) . "). Nothing was changed.\n";
        exit(1);
    case 'nothing':
        echo "nothing to do: the two rows are already gone\n";
        exit(0);
    case 'dry':
        echo "dry run: {$result['rows']} row(s) would be copied to the backup and deleted. Run with --apply.\n";
        exit(0);
    default:
        echo "moved {$result['rows']} row(s) to the backup and deleted them\n";
        exit(0);
}
