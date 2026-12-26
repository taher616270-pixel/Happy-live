<?php

declare(strict_types=1);

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\TestCase;

/**
 * The published base has no Modules/ folder, does not ship every file under public/ (the image bakes public/ in) and carries composer files
 * without the packages of the installed features: a `rsync --delete` that does not leave them alone, or an update that does not restore the
 * packages, breaks the server. The base DOES ship resources/views/vendor and part of public/vendor, so nothing called `vendor` may be excluded.
 * The per-server excludes start with `/`: without it Caddyfile also protects a copy inside a folder that is being deleted, and rsync exits
 * non-zero ("cannot delete non-empty directory").
 *
 * The update and the rollback of docs/INSTALL.md are shell blocks: the tests below run them with sh in a scratch folder where rsync, unzip, docker
 * and gzip are stubs, and check what the blocks DO (stop, refuse, keep) and not only what they say.
 *
 * The ZIP of the market holds two folders, server/ and app/. Until 1.1.6 the guide unpacked it as if it were the server's code: a first install stopped at
 * `cp .env.example .env`, and an update next to an older archive that holds the server's code directly deleted the code of the server.
 */
class InstallDocsRsyncKeepsFeaturesTest extends TestCase
{
    private const REQUIRED = [
        '--exclude=/.env', '--exclude=/docker-compose.yml', '--exclude=/docker-compose.override.yml', "--exclude='/Caddyfile*'", '--exclude=/storage/',
        '--exclude=/Modules/', "--exclude='/modules_statuses*.json'", '--exclude=/public/', '--exclude=/vendor/', '--exclude=/bootstrap/cache/', '--exclude-from=update-excludes.txt',
    ];

    private const PUBLISH_TAGS = ['--tag=laravel-admin-assets', '--tag=laravel-admin-grid-sortable', '--force'];

    /** what only this block of INSTALL.md says */
    private const CHECK = 'paths would be deleted"';

    private const SYNC = 'yours.txt is not empty';

    private const ROLLBACK = 'gunzip -c "../backup';

    private const MIGRATE = 'cd appgo                       # from here on';

    private const SERVER = ['artisan', 'composer.json', 'VERSION', 'BUILD_SHA', 'Dockerfile-octana', 'public/index.php', '.env.example', 'docker-compose.example.yml', 'docker/Caddyfile.app.example', 'app/Kernel.php', 'tools/env-check.php'];

    private const TOOLS = ['sh', 'sed', 'grep', 'wc', 'find', 'cmp', 'cut', 'sort', 'cp', 'mkdir', 'mv', 'rm', 'cat', 'dirname', 'touch', 'tr', 'head', 'tail', 'date', 'env'];

    public function test_every_rsync_delete_in_docs_keeps_the_features_and_the_server_files(): void
    {
        $seen = 0;
        $bad = [];
        foreach (self::docs() as $file => $text) {
            foreach (explode("\n", $text) as $n => $line) {
                $missing = self::missing($line);
                if ($missing === null) {
                    continue;
                }
                $seen++;
                if ($missing !== []) {
                    $bad[] = $file.':'.($n + 1).' lacks '.implode(' ', $missing);
                }
            }
        }
        $this->assertGreaterThan(0, $seen, 'no rsync --delete found in docs: the check looks at nothing');
        $this->assertSame([], $bad);
    }

    public function test_public_is_synced_without_delete(): void
    {
        $found = preg_match('#^\s*rsync -a (?!.*--delete)\S*appgo-new/public/ \S*appgo/public/\s*$#m', self::docs()['INSTALL.md']);

        $this->assertSame(1, $found, 'INSTALL.md lacks the rsync of public/ without --delete');
    }

    public function test_the_panel_assets_are_published_with_their_tags(): void
    {
        $this->assertSame([], self::publishMissing(self::docs()['INSTALL.md']), 'INSTALL.md vendor:publish lacks these');
    }

    public function test_the_multi_language_tag_is_not_published_and_its_view_ships_with_the_base(): void
    {
        $this->assertFalse(str_contains(self::docs()['INSTALL.md'], '--tag=multi-language'), 'INSTALL.md publishes the multi-language tag: it publishes nothing (the package has no assets)');
        $this->assertFileExists(dirname(__DIR__, 3).'/resources/views/vendor/multi-language/language-menu.blade.php');
        $this->assertSame([], self::excludesViews(self::docs()['INSTALL.md']), 'the sync must not exclude resources/, the panel views come with the release');
    }

    public function test_the_update_restores_the_composer_packages_of_the_installed_features_after_the_sync(): void
    {
        $text = self::docs()['INSTALL.md'];
        $sync = strpos($text, 'rsync -a --delete --exclude=');
        $restore = strpos($text, 'php tools/feature-packages.php --update', (int) strpos($text, '## Updating an installed server'));

        $this->assertNotFalse($sync);
        $this->assertNotFalse($restore, 'INSTALL.md lacks the php tools/feature-packages.php --update step');
        $this->assertGreaterThan($sync, $restore, 'the packages are restored before the sync replaces composer.lock');
        $this->assertTrue(str_contains($text, 'docker build --target base'), 'the restore does not run on the PHP of the image (the base stage of Dockerfile-octana)');
        $this->assertFalse(str_contains($text, 'COMPOSER_IGNORE_PLATFORM_REQS'), 'the restore runs in the plain composer image: it locks packages that need a newer PHP than the image has');
    }

    public function test_the_guide_says_the_compose_service_may_be_named_differently(): void
    {
        $this->assertTrue(str_contains(self::docs()['INSTALL.md'], 'may call it differently'), 'INSTALL.md does not say that the service can have another name');
    }

    public function test_a_dry_run_lists_what_the_sync_would_delete_before_the_sync_and_flags_what_the_old_release_never_shipped(): void
    {
        $text = self::docs()['INSTALL.md'];
        $dry = strpos($text, 'rsync -a --delete --dry-run');
        $sync = strpos($text, 'rsync -a --delete --exclude=');

        $this->assertNotFalse($dry, 'INSTALL.md lacks the rsync --delete --dry-run step');
        $this->assertNotFalse($sync);
        $this->assertLessThan($sync, $dry, 'the dry run comes after the sync');
        $this->assertTrue(str_contains($text, '[ -e "appgo-old/$p" ] || echo "$p"') && str_contains($text, '> yours.txt'), 'INSTALL.md does not list the paths the old release never shipped');
    }

    public function test_the_check_block_names_what_is_yours_alone_and_stops(): void
    {
        $r = $this->runBlock(self::block(self::CHECK), ['itemize' => "*deleting   shipped/f.php\n*deleting   realtime/reverse-proxy/Caddyfile\n*deleting   realtime/reverse-proxy/\n*deleting   realtime/\n"]);

        $this->assertNotSame(0, $r['exit'], 'the check ends with success although a path is yours');
        $this->assertSame(['realtime'], array_slice(explode("\n", trim($r['out'])), -2, 1), 'the top-level names are not printed alone, one per line');
        $this->assertSame("realtime/reverse-proxy/Caddyfile\nrealtime/reverse-proxy/\nrealtime/\n", $r['yours'], 'yours.txt does not hold the paths alone');
    }

    public function test_the_check_block_keeps_a_copy_of_the_public_files_the_release_writes_over(): void
    {
        $r = $this->runBlock(self::block(self::CHECK), [
            'itemize' => '',
            'files' => [
                'archive:appgo-new/public/favicon.ico' => 'new', 'archive:appgo-old/public/favicon.ico' => 'old', 'appgo/public/favicon.ico' => 'mine',
                'archive:appgo-new/public/logo.png' => 'new', 'appgo/public/logo.png' => 'mine too',
                'archive:appgo-new/public/js/app.js' => 'x', 'archive:appgo-old/public/js/app.js' => 'x', 'appgo/public/js/app.js' => 'x',
            ],
            'read' => ['public-mine/favicon.ico', 'public-mine/logo.png', 'public-mine/js/app.js'],
        ]);

        $this->assertSame(0, $r['exit']);
        $this->assertSame('mine', $r['files']['public-mine/favicon.ico'], 'the changed favicon was not copied to public-mine/');
        $this->assertSame('mine too', $r['files']['public-mine/logo.png'], 'a file of yours that the release ships for the first time was not copied');
        $this->assertNull($r['files']['public-mine/js/app.js'], 'an untouched file was copied');
    }

    public function test_the_sync_block_puts_your_public_files_back_after_the_release_wrote_over_them(): void
    {
        $r = $this->runBlock(self::block(self::SYNC), [
            'yours' => '',
            'files' => ['appgo-new/public/favicon.ico' => 'new', 'appgo/public/favicon.ico' => 'mine', 'public-mine/favicon.ico' => 'mine'],
            'read' => ['appgo/public/favicon.ico'],
        ]);

        $this->assertSame(0, $r['exit']);
        $this->assertSame('mine', $r['files']['appgo/public/favicon.ico'], 'your favicon is not back after the sync');
    }

    public function test_a_failed_dry_run_does_not_look_like_nothing_to_delete(): void
    {
        $check = $this->runBlock(self::block(self::CHECK), ['itemize' => '', 'rsyncFails' => true]);
        $this->assertNotSame(0, $check['exit'], 'the check ends with success although the dry run failed');
        $this->assertNull($check['yours'], 'yours.txt exists after a failed dry run');

        $sync = $this->runBlock(self::block(self::SYNC), []);
        $this->assertNotSame(0, $sync['exit'], 'the sync starts without a finished check');
        $this->assertSame(0, self::realDeletes($sync['log']), 'rsync --delete ran without a finished check');
    }

    public function test_an_rsync_older_than_3_does_not_look_like_nothing_to_delete(): void
    {
        $r = $this->runBlock(self::block(self::CHECK), ['itemize' => "deleting realtime/Caddyfile\ndeleting realtime/\n"]);

        $this->assertNotSame(0, $r['exit'], 'the check goes on with an rsync that prints the old form');
        $this->assertNull($r['yours'], 'yours.txt exists after an output the check cannot read');
    }

    public function test_the_check_block_stops_when_a_tool_is_missing(): void
    {
        $r = $this->runBlock(self::block(self::CHECK), ['itemize' => '', 'noUnzip' => true]);

        $this->assertNotSame(0, $r['exit'], 'the check goes on without unzip');
        $this->assertStringContainsString('install unzip', $r['out'], 'the check does not name the missing tool');
        $this->assertSame(0, self::realDeletes($r['log']));
    }

    public function test_the_check_block_reads_the_env_file_with_the_parser_first_and_stops_on_a_line_it_refuses(): void
    {
        $refused = $this->runBlock(self::block(self::CHECK), ['itemize' => '', 'envCheckFails' => true]);
        $this->assertNotSame(0, $refused['exit'], 'the check goes on although the parser refuses a line of .env');
        $this->assertStringContainsString('RES_OPTIONS', $refused['out'], 'what the env check prints is not shown');
        $this->assertStringContainsString('stop: appgo/.env did not pass the check', $refused['out']);
        $this->assertNull($refused['yours'], 'yours.txt exists after a refused .env: the sync would start');
        $this->assertStringNotContainsString('rsync', $refused['log'], 'the dry run ran although .env was refused');
        $this->assertSame(0, self::realDeletes($this->runBlock(self::block(self::SYNC), [])['log']), 'the sync ran without a finished check');

        $passed = $this->runBlock(self::block(self::CHECK), ['itemize' => '']);
        $this->assertSame(0, $passed['exit'], 'the check stops on a .env the parser reads');
        $check = strpos($passed['log'], 'env-check.php');
        $this->assertNotFalse($check, 'the check block does not read .env');
        $this->assertLessThan(strpos($passed['log'], 'rsync -a --delete --dry-run'), $check, 'the env check runs after the dry run');
        $line = strtok(substr($passed['log'], (int) strrpos(substr($passed['log'], 0, $check), "\n")), "\n");
        $this->assertStringContainsString('/appgo-new/tools/env-check.php:/tmp/env-check.php:ro', $line, 'the check is not the tool of the new release, read-only');
        $this->assertStringContainsString('/.env:/tmp/env-check.env:ro', $line, '.env is not mounted read-only');
        $this->assertStringContainsString('--entrypoint php', $line, 'the check runs through the entrypoint of the image');
    }

    public function test_without_an_env_file_the_check_block_mounts_none(): void
    {
        $r = $this->runBlock(self::block(self::CHECK), ['itemize' => '', 'noEnv' => true]);

        $this->assertSame(0, $r['exit']);
        $this->assertStringNotContainsString('env-check', $r['log'], 'docker would make a folder of the missing .env it is told to mount');
    }

    public function test_the_check_block_runs_again_over_the_folders_of_the_first_run(): void
    {
        $r = $this->runBlock(self::block(self::CHECK), ['itemize' => '', 'files' => ['appgo-old/stale.txt' => 'left over by the last run'], 'read' => ['appgo-old/stale.txt']]);

        $this->assertSame(0, $r['exit']);
        $this->assertStringContainsString('unzip -q', $r['log'], 'the archives are not unpacked again');
        $this->assertNull($r['files']['appgo-old/stale.txt'], 'the folders of the last run are not removed before the unzip');
    }

    public function test_the_sync_block_refuses_while_yours_is_not_empty_and_runs_when_it_is(): void
    {
        $refused = $this->runBlock(self::block(self::SYNC), ['yours' => "realtime/\n"]);
        $this->assertNotSame(0, $refused['exit'], 'the sync goes on although yours.txt is not empty');
        $this->assertSame(0, self::realDeletes($refused['log']), 'rsync --delete ran although yours.txt is not empty');

        $clean = $this->runBlock(self::block(self::SYNC), ['yours' => '']);
        $this->assertSame(0, $clean['exit'], 'the sync fails on a clean check');
        $this->assertSame(1, self::realDeletes($clean['log']), 'the sync did not run on a clean check');
    }

    public function test_the_rollback_stops_on_a_path_the_release_you_leave_never_shipped(): void
    {
        $r = $this->runBlock(self::block(self::ROLLBACK), ['cwd' => 'appgo', 
            'itemize' => "*deleting   shipped/g.php\n*deleting   realtime/reverse-proxy/Caddyfile\n",
            'files' => ['appgo-new/shipped/g.php' => 'x'],
        ]);

        $this->assertNotSame(0, $r['exit'], 'the rollback goes on although a path is yours');
        $this->assertSame(0, self::realDeletes($r['log']), 'the rollback deleted before it stopped');
        $this->assertStringNotContainsString('compose up', $r['log'], 'the rollback started the services');
        $this->assertStringNotContainsString('gunzip', $r['log'], 'the rollback restored the database although the code did not go back');
    }

    public function test_the_rollback_keeps_what_update_excludes_names_and_restores_code_then_database_then_services(): void
    {
        $r = $this->runBlock(self::block(self::ROLLBACK), ['cwd' => 'appgo', 'itemize' => "*deleting   shipped/g.php\n", 'files' => ['appgo-new/shipped/g.php' => 'x']]);

        $this->assertSame(0, $r['exit'], 'the rollback fails on a clean check');
        $this->assertMatchesRegularExpression('#^rsync -a --delete (?!--dry-run).*--exclude-from=update-excludes\.txt appgo-back/ appgo/$#m', $r['log'], 'the rollback sync does not read update-excludes.txt');
        $order = array_map(fn ($needle) => strpos($r['log'], $needle), ['feature-packages.php --update', 'compose build', 'compose stop', 'gunzip', 'compose up']);
        $this->assertNotContains(false, $order, 'a step of the rollback did not run');
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order, 'the rollback runs its steps in the wrong order');
    }

    public function test_the_rollback_puts_your_public_files_back_after_the_old_release_wrote_over_them(): void
    {
        $r = $this->runBlock(self::block(self::ROLLBACK), [
            'cwd' => 'appgo',
            'itemize' => '',
            'files' => ['archive:appgo-back/public/favicon.ico' => 'old release', 'appgo/public/favicon.ico' => 'mine', 'public-mine/favicon.ico' => 'mine'],
            'read' => ['appgo/public/favicon.ico'],
        ]);

        $this->assertSame(0, $r['exit']);
        $this->assertSame('mine', $r['files']['appgo/public/favicon.ico'], 'your favicon is not back after the rollback');
    }

    public function test_a_failing_step_of_the_rollback_stops_everything_after_it(): void
    {
        $unzip = $this->runBlock(self::block(self::ROLLBACK), ['cwd' => 'appgo', 'itemize' => '', 'unzipFails' => true]);
        $this->assertNotSame(0, $unzip['exit']);
        $this->assertStringNotContainsString('gunzip', $unzip['log'], 'the database was restored although the old archive did not unpack');
        $this->assertStringNotContainsString('compose up', $unzip['log'], 'the services were started although the old archive did not unpack');

        $backup = $this->runBlock(self::block(self::ROLLBACK), ['cwd' => 'appgo', 'itemize' => '', 'noBackup' => true]);
        $this->assertNotSame(0, $backup['exit'], 'the rollback goes on without a readable backup');
        $this->assertSame(0, self::realDeletes($backup['log']), 'the code went back although there is no backup to restore');
    }

    public function test_the_rollback_run_from_the_parent_folder_stops_before_it_touches_the_database(): void
    {
        $r = $this->runBlock(self::block(self::ROLLBACK), ['itemize' => '', 'files' => ['appgo-new/shipped/g.php' => 'x']]);

        $this->assertNotSame(0, $r['exit'], 'the rollback goes on when it is run from the folder above appgo/');
        $this->assertStringContainsString('inside appgo/', $r['out'], 'the rollback does not tell where to run it');
        $this->assertSame('', $r['log'], 'the rollback touched something although it was run from the wrong folder');
    }

    public function test_the_rollback_stops_when_the_services_do_not_stop(): void
    {
        $r = $this->runBlock(self::block(self::ROLLBACK), ['cwd' => 'appgo', 'itemize' => '', 'stopFails' => true]);

        $this->assertNotSame(0, $r['exit'], 'the rollback goes on although the services did not stop');
        $this->assertStringNotContainsString('gunzip', $r['log'], 'the database was restored under services that are still running');
        $this->assertStringNotContainsString('compose up', $r['log'], 'the old code was started on the new database');
    }

    public function test_the_rollback_restores_the_composer_packages_too(): void
    {
        $block = self::block(self::ROLLBACK);

        $this->assertTrue(str_contains($block, 'php tools/feature-packages.php --update'), 'the rollback does not restore the packages of the installed features');
    }

    /** @dataProvider goodArchives */
    public function test_the_update_puts_only_the_servers_code_on_the_server(string $new, string $old): void
    {
        $r = $this->runBlock(self::block(self::CHECK)."\n".self::block(self::SYNC), ['shape' => ['appgo-new' => $new, 'appgo-old' => $old], 'read' => self::ON_THE_SERVER]);

        $this->assertSame(self::theServerRuns('appgo-new'), $r['files'], $r['out']);
        $this->assertSame(0, $r['exit'], $r['out']);
        $this->assertSame(1, self::realDeletes($r['log']));
    }

    public function test_an_older_archive_that_is_a_tgz_works_too(): void
    {
        $tgz = fn (string $needle): string => str_replace('app-go-old.zip', 'old-code.tgz', self::block($needle));
        $update = $this->runBlock($tgz(self::CHECK)."\n".self::block(self::SYNC), ['shape' => ['appgo-old' => 'flat'], 'read' => self::ON_THE_SERVER]);
        $back = $this->runBlock($tgz(self::ROLLBACK), ['cwd' => 'appgo', 'shape' => ['appgo-back' => 'flat'], 'read' => self::ON_THE_SERVER]);

        $this->assertStringContainsString('tar -xzf old-code.tgz', $update['log']);
        $this->assertSame(self::theServerRuns('appgo-new'), $update['files'], $update['out']);
        $this->assertSame(self::theServerRuns('appgo-back'), $back['files'], $back['out']);
        $this->assertSame([0, 0], [$update['exit'], $back['exit']]);
    }

    /** the new release does not ship the file any more, so only the rollback writes over it */
    public function test_the_check_block_keeps_a_copy_of_the_public_files_only_the_older_release_ships(): void
    {
        $r = $this->runBlock(self::block(self::CHECK), [
            'files' => ['archive:appgo-old/public/favicon.ico' => 'old release', 'appgo/public/favicon.ico' => 'mine', 'archive:appgo-old/public/js/app.js' => 'x', 'appgo/public/js/app.js' => 'x'],
            'read' => ['public-mine/favicon.ico', 'public-mine/js/app.js'],
        ]);

        $this->assertSame(0, $r['exit'], $r['out']);
        $this->assertSame(['public-mine/favicon.ico' => 'mine', 'public-mine/js/app.js' => null], $r['files']);

        $none = $this->runBlock(str_replace('take_server app-go-old.zip appgo-old', 'mkdir appgo-old', self::block(self::CHECK)), []);
        $this->assertSame(0, $none['exit'], 'the check fails without an older archive: '.$none['out']);
    }

    public function test_the_backup_the_rollback_uses_is_taken_after_the_services_stop_and_before_the_migrate(): void
    {
        $r = $this->runBlock(self::block(self::MIGRATE), []);

        $this->assertSame(['compose build', 'compose stop', 'mysqldump', 'gunzip', 'artisan migrate', 'compose up'], self::steps($r['log']));
        $this->assertSame(0, $r['exit'], $r['out']);
        preg_match('#\.\./(backup-stopped-\S+\.sql\.gz)#', $r['out'], $name);
        $this->assertNotEmpty($name, 'the block does not name the backup');
        $rollback = self::block(self::ROLLBACK);
        $this->assertStringContainsString('gzip -t "backup-stopped-f.sql.gz"', $rollback);
        $this->assertStringContainsString('gunzip -c "../backup-stopped-f.sql.gz"', $rollback, 'the rollback restores the backup of step 1, which lacks what was paid during the build');
    }

    public function test_a_backup_that_is_not_complete_starts_the_old_release_again_and_migrates_nothing(): void
    {
        foreach (['' => 'empty', "CREATE TABLE `users` (\n" => 'cut in the middle'] as $dump => $what) {
            $r = $this->runBlock(self::block(self::MIGRATE), ['dump' => $dump]);

            $this->assertSame(['compose build', 'compose stop', 'mysqldump', 'gunzip', 'compose start'], self::steps($r['log']), $what);
            $this->assertNotSame(0, $r['exit'], $what);
        }
    }

    public function test_a_build_or_a_migrate_that_fails_starts_nothing_new(): void
    {
        $build = $this->runBlock(self::block(self::MIGRATE), ['buildFails' => true]);
        $this->assertSame(['compose build'], self::steps($build['log']), 'the old release does not go on after a failed build');
        $this->assertNotSame(0, $build['exit']);

        $migrate = $this->runBlock(self::block(self::MIGRATE), ['migrateFails' => true]);
        $this->assertNotContains('compose up', self::steps($migrate['log']), 'the new code was started on a database that is not migrated');
        $this->assertNotSame(0, $migrate['exit']);
    }

    /** @dataProvider goodArchives */
    public function test_the_rollback_puts_only_the_servers_code_on_the_server(string $new, string $old): void
    {
        $r = $this->runBlock(self::block(self::ROLLBACK), ['cwd' => 'appgo', 'shape' => ['appgo-back' => $old], 'read' => self::ON_THE_SERVER]);

        $this->assertSame(self::theServerRuns('appgo-back'), $r['files'], $r['out']);
        $this->assertSame(0, $r['exit'], $r['out']);
    }

    public static function goodArchives(): array
    {
        return [
            'both ZIPs hold server/ and app/' => ['nested', 'nested'],
            'the older one holds the code directly' => ['nested', 'flat'],
            'both hold the code directly' => ['flat', 'flat'],
        ];
    }

    /**
     * `: > yours.txt` is what the guide tells a reader to do when he accepts the list: the sync must not trust that the check passed.
     *
     * @dataProvider badTrees
     */
    public function test_an_update_with_a_wrong_folder_deletes_nothing(array $fx): void
    {
        $r = $this->runBlock(self::block(self::CHECK)."\n: > yours.txt\n".self::block(self::SYNC), $fx + ['read' => self::CUSTOMER]);

        $this->assertSame(0, self::realDeletes($r['log']), "rsync --delete ran:\n".$r['log']);
        $this->assertSame(self::customer($fx), $r['files']);
        $this->assertNotSame(0, $r['exit'], $r['out']);
        $this->assertStringContainsString('stop: ', $r['out'], 'the block does not say why it stopped');
    }

    public static function badTrees(): array
    {
        return [
            'the new ZIP is empty' => [['shape' => ['appgo-new' => 'empty']]],
            'the new ZIP has no VERSION' => [['shape' => ['appgo-new' => 'no VERSION']]],
            'the new ZIP has no composer.json' => [['shape' => ['appgo-new' => 'no composer.json']]],
            'the new ZIP is the mobile app' => [['shape' => ['appgo-new' => 'mobile']]],
            'the whole ZIP was unpacked into appgo/' => [['nestedServer' => true, 'shape' => ['appgo-new' => 'nested', 'appgo-old' => 'nested']]],
        ];
    }

    public function test_an_older_archive_that_is_not_a_server_stops_the_check(): void
    {
        foreach (['empty', 'mobile', 'no artisan'] as $shape) {
            $r = $this->runBlock(self::block(self::CHECK), ['shape' => ['appgo-old' => $shape]]);

            $this->assertNotSame(0, $r['exit'], $shape.': the check goes on');
            $this->assertNull($r['yours'], $shape.': yours.txt lets the sync run');
        }
    }

    /** the folder of the last unpack is still there and whole, and the sync runs alone */
    public function test_the_sync_alone_refuses_a_new_folder_that_holds_the_whole_zip(): void
    {
        $r = $this->runBlock(self::block(self::SYNC), ['yours' => '', 'files' => ['appgo-new/server/artisan' => 'x', 'appgo-new/app/pubspec.yaml' => 'x'], 'read' => self::CUSTOMER]);

        $this->assertSame(0, self::realDeletes($r['log']), $r['log']);
        $this->assertSame(self::customer([]), $r['files']);
    }

    /** @dataProvider badRollbacks */
    public function test_a_rollback_that_refuses_leaves_the_services_running_and_the_files_in_place(array $fx): void
    {
        $r = $this->runBlock(self::block(self::ROLLBACK), $fx + ['cwd' => 'appgo', 'read' => self::CUSTOMER]);

        $this->assertStringNotContainsString('compose stop', $r['log'], 'the services were stopped before the block refused');
        $this->assertSame(0, self::realDeletes($r['log']), $r['log']);
        $this->assertStringNotContainsString('gunzip', $r['log']);
        $this->assertSame(self::customer($fx), $r['files']);
        $this->assertNotSame(0, $r['exit'], $r['out']);
    }

    public function test_a_rollback_whose_build_fails_leaves_the_services_and_the_database_alone(): void
    {
        $r = $this->runBlock(self::block(self::ROLLBACK), ['cwd' => 'appgo', 'buildFails' => true]);

        $this->assertNotSame(0, $r['exit']);
        $this->assertStringNotContainsString('compose stop', $r['log'], 'the services were stopped before the old image was there');
        $this->assertStringNotContainsString('gunzip', $r['log']);
    }

    public static function badRollbacks(): array
    {
        return [
            'the older ZIP is empty' => [['shape' => ['appgo-back' => 'empty']]],
            'the older ZIP has no VERSION' => [['shape' => ['appgo-back' => 'no VERSION']]],
            'the older ZIP is the mobile app' => [['shape' => ['appgo-back' => 'mobile']]],
            'the older ZIP does not unpack' => [['unzipFails' => true]],
            'the whole ZIP was unpacked into appgo/' => [['nestedServer' => true]],
            'there is no readable backup' => [['noBackup' => true]],
            'a path is yours' => [['itemize' => "*deleting   realtime/Caddyfile\n"]],
        ];
    }

    public function test_the_first_install_gets_the_servers_code_into_appgo(): void
    {
        $block = self::block('')."\n".self::block('cp .env.example .env');
        $want = ['fresh/appgo/artisan' => 'code of appgo', 'fresh/appgo/.env' => 'code of appgo', 'fresh/appgo/Caddyfile' => 'code of appgo', 'fresh/appgo/server/artisan' => null, 'fresh/appgo/app/pubspec.yaml' => null];
        foreach (['nested', 'flat'] as $shape) {
            $r = $this->runBlock($block, ['cwd' => 'fresh', 'shape' => ['appgo' => $shape], 'read' => array_keys($want)]);

            $this->assertSame($want, $r['files'], $shape.': '.$r['out']);
            $this->assertSame(0, $r['exit'], $r['out']);
        }

        $r = $this->runBlock(self::block(''), ['read' => self::CUSTOMER]);
        $this->assertSame(self::customer([]), $r['files'], 'the first install wrote over a server that is already there');
        $this->assertNotSame(0, $r['exit'], 'the first install goes on over a server that is already there');
    }

    public function test_the_guide_names_the_zip_of_the_market_and_every_block_carries_the_same_guard(): void
    {
        $text = self::docs()['INSTALL.md'];
        $this->assertStringNotContainsString('appgo-server-<', $text, 'the ZIP of the market is called app-go-<release>.zip');

        $guards = $takes = [];
        foreach (['', self::CHECK, self::SYNC, self::ROLLBACK] as $needle) {
            preg_match_all('/^(is_server|take_server)\(\) \{.*?^\}$/ms', preg_replace('/^ +/m', '', self::block($needle)), $m);
            $guards[] = $m[0][0] ?? 'none';
            $takes[] = $m[0][1] ?? 'none';
        }
        $this->assertCount(1, array_unique($guards), 'the blocks do not check the folders in the same way');
        $this->assertSame('none', $takes[2], 'the sync block unpacks nothing');
        $this->assertCount(2, array_unique($takes), 'the blocks do not unpack the ZIP in the same way');
    }

    public function test_only_the_generated_part_of_bootstrap_is_excluded_from_the_sync(): void
    {
        $text = self::docs()['INSTALL.md'];
        $root = dirname(__DIR__, 3);

        $this->assertFileExists($root.'/bootstrap/app.php', 'bootstrap/app.php is part of the release: the sync must update it');
        $this->assertStringContainsString('/bootstrap/cache/*', (string) file_get_contents($root.'/.gitignore'), 'bootstrap/cache/ is no longer a folder of generated files only');
        $this->assertFalse(str_contains($text, '--exclude=/bootstrap/ '), 'the sync excludes the whole of bootstrap/, whose app.php is part of the release');
    }

    public function test_no_docs_command_excludes_a_folder_called_vendor(): void
    {
        $bad = [];
        foreach (self::docs() as $file => $text) {
            foreach (explode("\n", $text) as $n => $line) {
                if (self::excludesBareVendor($line)) {
                    $bad[] = $file.':'.($n + 1);
                }
            }
        }
        $this->assertSame([], $bad);
    }

    public function test_the_checks_catch_the_broken_shapes(): void
    {
        $this->assertSame(self::REQUIRED, self::missing('rsync -a --delete new/ old/'));
        $this->assertSame(["--exclude='/Caddyfile*'"], self::missing("rsync -a --delete --exclude=/.env --exclude=/docker-compose.yml --exclude=/docker-compose.override.yml --exclude=Caddyfile --exclude=/storage/ --exclude=/Modules/ --exclude='/modules_statuses*.json' --exclude=/public/ --exclude=/vendor/ --exclude=/bootstrap/cache/ --exclude-from=update-excludes.txt new/ old/"));
        $this->assertNull(self::missing('rsync it as in step 2'));

        $this->assertTrue(self::excludesBareVendor('rsync -a --exclude vendor src/ dst/'));
        $this->assertTrue(self::excludesBareVendor('rsync -a --exclude=vendor/ src/ dst/'));
        $this->assertFalse(self::excludesBareVendor('rsync -a --exclude=/vendor src/ dst/'));

        $this->assertSame(self::PUBLISH_TAGS, self::publishMissing('nothing here'));
        $this->assertSame([], self::publishMissing("php artisan vendor:publish --tag=laravel-admin-assets --tag=laravel-admin-grid-sortable \\\n --force"));
        $this->assertSame(['--exclude=/resources/'], self::excludesViews('rsync -a --delete --exclude=/resources/ a/ b/'));
        $this->assertSame(1, self::realDeletes("rsync -a --delete --dry-run x\nrsync -a --delete --exclude=/.env x\nrsync -a y\n"));
    }

    /** @return array<string,string> file name => text */
    private static function docs(): array
    {
        $out = [];
        foreach (glob(dirname(__DIR__, 3).'/docs/*.md') as $file) {
            $out[basename($file)] = str_replace("\r\n", "\n", file_get_contents($file));
        }

        return $out;
    }

    /** the body of the first fenced bash block of INSTALL.md that holds $needle, dedented, with the release placeholders filled. */
    private static function block(string $needle): string
    {
        preg_match_all('/```bash\n(.*?)```/s', self::docs()['INSTALL.md'], $m);
        foreach ($m[1] as $body) {
            if (str_contains($body, $needle)) {
                return str_replace(['<new release>', '<old release>', '<release>', '<the file from step 1>', '<the time of step 3>'], ['new', 'old', 'new', 'f', 'f'], preg_replace('/^   /m', '', $body));
            }
        }
        self::fail("INSTALL.md has no bash block with: {$needle}");
    }

    /** what is read after an update or a rollback that ended well */
    private const ON_THE_SERVER = ['appgo/artisan', 'appgo/app/Kernel.php', 'appgo/server/artisan', 'appgo/app/pubspec.yaml', 'appgo/.env', 'appgo/storage/photo', 'appgo/Modules/Wallet/feature.json'];

    /** @return array<string,?string> the server runs the code of this archive, holds nothing of the mobile app, and what is the customer's is untouched */
    private static function theServerRuns(string $archive): array
    {
        return array_combine(self::ON_THE_SERVER, ["code of $archive", "code of $archive", null, null, 'secret', 'photo', 'wallet']);
    }

    /** what is read after a block that refused */
    private const CUSTOMER = ['appgo/artisan', 'appgo/.env', 'appgo/storage/photo', 'appgo/Modules/Wallet/feature.json', 'appgo/server/artisan', 'appgo/server/.env', 'appgo/server/storage/photo'];

    /** @return array<string,?string> what the fixture put there */
    private static function customer(array $fx): array
    {
        return array_combine(self::CUSTOMER, empty($fx['nestedServer']) ? ['running', 'secret', 'photo', 'wallet', null, null, null] : [null, 'secret', 'photo', 'wallet', 'running', 'secret', 'photo']);
    }

    /** writes the tree of an archive: nested (server/ and app/, as on the market), flat, mobile, empty, or a nested one that lacks a file ("no VERSION"). */
    private static function tree(string $dir, string $shape, string $code): void
    {
        $files = [];
        foreach ($shape === 'mobile' || $shape === 'empty' ? [] : self::SERVER as $f) {
            $files[($shape === 'flat' ? '' : 'server/').$f] = $f === 'public/index.php' ? 'index' : $code;
        }
        unset($files['server/'.substr($shape, 3)]);
        if ($shape !== 'flat' && $shape !== 'empty') {
            $files[($shape === 'mobile' ? '' : 'app/').'pubspec.yaml'] = 'mobile';
        }
        @mkdir($dir, 0777, true);
        foreach ($files as $f => $content) {
            @mkdir(dirname($dir.'/'.$f), 0777, true);
            file_put_contents($dir.'/'.$f, $content);
        }
    }

    /** @return list<string> the steps of step 3 in the order they ran */
    private static function steps(string $log): array
    {
        preg_match_all('/compose (?:build|stop|start|up)|mysqldump|gunzip|artisan migrate/', $log, $m);

        return $m[0];
    }

    /** the number of rsync --delete commands of the log that are not dry runs. */
    private static function realDeletes(string $log): int
    {
        return preg_match_all('/^rsync -a --delete (?!--dry-run)/m', $log);
    }

    /**
     * Runs the block with sh in a scratch folder (the folder that holds appgo/) where rsync, unzip, docker, gzip and gunzip are stubs.
     * $fx: shape (archive => see tree(); by default every ZIP holds server/ and app/), nestedServer (the whole ZIP was unpacked into appgo/), cwd (the folder to run in, under the scratch folder), itemize (what the dry run prints), yours (a yours.txt left by the check), files (path => content; "archive:" paths are in the server's code of what unzip unpacks),
     * read (paths whose content is returned), rsyncFails, unzipFails, noUnzip, noBackup, stopFails, buildFails, migrateFails, envCheckFails (the env check refuses a line),
     * noEnv (appgo/ has no .env), dump (what mysqldump writes).
     *
     * @return array{exit:int,out:string,yours:?string,log:string,files:array<string,?string>}
     */
    private function runBlock(string $block, array $fx): array
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('the block is run with sh');
        }
        $dir = sys_get_temp_dir().'/install-docs-'.getmypid().'-'.bin2hex(random_bytes(3));
        $bin = $dir.'/bin';
        mkdir($bin, 0777, true);
        mkdir($dir.'/fresh');
        foreach (['appgo', 'appgo-new', 'appgo-old', 'appgo-back'] as $archive) {
            self::tree($dir.'/archives/'.$archive, $fx['shape'][$archive] ?? 'nested', 'code of '.$archive);
        }
        self::tree($dir.'/appgo-new', 'flat', 'code of appgo-new');
        self::tree($dir.'/appgo', empty($fx['nestedServer']) ? 'flat' : 'nested', 'running');
        foreach (['appgo', ...(empty($fx['nestedServer']) ? [] : ['appgo/server'])] as $d) {
            mkdir($dir.'/'.$d.'/storage');
            file_put_contents($dir.'/'.$d.'/storage/photo', 'photo');
            if (empty($fx['noEnv'])) {
                file_put_contents($dir.'/'.$d.'/.env', 'secret');
            }
            file_put_contents($dir.'/'.$d.'/docker-compose.yml', '');
        }
        mkdir($dir.'/appgo/Modules/Wallet', 0777, true);
        file_put_contents($dir.'/appgo/Modules/Wallet/feature.json', 'wallet');
        @mkdir($dir.'/archives/appgo-old/server/shipped', 0777, true);
        file_put_contents($dir.'/archives/appgo-old/server/shipped/f.php', '');
        foreach ($fx['files'] ?? [] as $path => $content) {
            $to = $dir.'/'.(str_starts_with($path, 'archive:') ? preg_replace('#^archive:([^/]+)/#', 'archives/$1/server/', $path) : $path);
            @mkdir(dirname($to), 0777, true);
            file_put_contents($to, $content);
        }
        file_put_contents($dir.'/fixture-itemize', $fx['itemize'] ?? '');
        if (array_key_exists('yours', $fx)) {
            file_put_contents($dir.'/yours.txt', $fx['yours']);
        }
        foreach (self::TOOLS as $tool) {
            $path = trim((string) shell_exec('command -v '.$tool));
            if ($path !== '') {
                symlink($path, $bin.'/'.$tool);
            }
        }
        $stubs = [
            'rsync' => "#!/bin/sh\necho \"rsync \$*\" >> \"\$STUB_LOG\"\ncase \" \$* \" in *\" --dry-run \"*) [ -n \"\$RSYNC_FAILS\" ] && exit 23; cat \"\$STUB_FIXTURE\"; exit 0;; *\" --delete \"*) real=1;; esac\nshift \$((\$# - 2))\ncase \"\$1\" in */public/) cp -R \"\$1.\" \"\$2\";; esac\n"
                // --delete: the top level of the target becomes the source's, without what the guide excludes
                ."[ -n \"\$real\" ] || exit 0\nkept() { case \"\${1##*/}\" in docker-compose.yml|Caddyfile*|storage|Modules|public|vendor) return 0;; esac; return 1; }\n"
                ."for p in \"\$2\"*; do kept \"\$p\" || rm -rf \"\$p\"; done\nfor p in \"\$1\"*; do kept \"\$p\" || [ ! -e \"\$p\" ] || cp -R \"\$p\" \"\$2\"; done\nexit 0\n",
            'unzip' => "#!/bin/sh\necho \"unzip \$*\" >> \"\$STUB_LOG\"\n[ -n \"\$UNZIP_FAILS\" ] && exit 9\nwhile [ \$# -gt 0 ]; do if [ \"\$1\" = -d ]; then mkdir -p \"\$2\"; cp -R \"\$STUB_ARCHIVES/\${2%.unzip}/.\" \"\$2/\"; break; fi; shift; done\nexit 0\n",
            'tar' => "#!/bin/sh\necho \"tar \$*\" >> \"\$STUB_LOG\"\ncp -R \"\$STUB_ARCHIVES/\${4%.unzip}/.\" \"\$4/\"\n",
            'docker' => "#!/bin/sh\necho \"docker \$*\" >> \"\$STUB_LOG\"\ncase \"\$*\" in \"compose stop\"*) [ -n \"\$STOP_FAILS\" ] && exit 1;; \"compose build\"*) [ -n \"\$BUILD_FAILS\" ] && exit 1;; *\"artisan migrate\"*) [ -n \"\$MIGRATE_FAILS\" ] && exit 1;; *mysqldump*) printf %s \"\$DUMP\";; *env-check*) [ -n \"\$ENVCHECK_FAILS\" ] && { echo 'stop: .env line 4, the value of RES_OPTIONS: unexpected whitespace.'; exit 1; };; esac\nexit 0\n",
            'gzip' => "#!/bin/sh\n[ \"\$1\" = -t ] || exec cat\n[ -n \"\$NO_BACKUP\" ] && exit 1\nexit 0\n",
            'gunzip' => "#!/bin/sh\necho \"gunzip \$*\" >> \"\$STUB_LOG\"\n[ ! -f \"\$2\" ] || cat \"\$2\"\nexit 0\n",
        ];
        foreach ($stubs as $name => $body) {
            if ($name === 'unzip' && ! empty($fx['noUnzip'])) {
                continue;
            }
            file_put_contents($bin.'/'.$name, $body);
            chmod($bin.'/'.$name, 0755);
        }

        $env = 'STUB_LOG='.escapeshellarg($dir.'/log').' STUB_FIXTURE='.escapeshellarg($dir.'/fixture-itemize').' STUB_ARCHIVES='.escapeshellarg($dir.'/archives')
            .(! empty($fx['rsyncFails']) ? ' RSYNC_FAILS=1' : '').(! empty($fx['unzipFails']) ? ' UNZIP_FAILS=1' : '').(! empty($fx['noBackup']) ? ' NO_BACKUP=1' : '').(! empty($fx['stopFails']) ? ' STOP_FAILS=1' : '').(! empty($fx['buildFails']) ? ' BUILD_FAILS=1' : '').(! empty($fx['migrateFails']) ? ' MIGRATE_FAILS=1' : '').(! empty($fx['envCheckFails']) ? ' ENVCHECK_FAILS=1' : '')
            .' DUMP='.escapeshellarg($fx['dump'] ?? "CREATE TABLE `users` (id int);\n-- Dump completed on 2026-12-14\n");
        $out = (string) shell_exec('cd '.escapeshellarg($dir.(isset($fx['cwd']) ? '/'.$fx['cwd'] : '')).' && env PATH='.escapeshellarg($bin).' '.$env.' sh -c '.escapeshellarg($block).' 2>&1; echo "EXIT=$?"');
        preg_match('/EXIT=(\d+)\s*$/', $out, $e);
        $files = [];
        foreach ($fx['read'] ?? [] as $path) {
            $files[$path] = is_file($dir.'/'.$path) ? file_get_contents($dir.'/'.$path) : null;
        }
        $res = [
            'exit' => (int) ($e[1] ?? -1),
            'out' => preg_replace('/EXIT=\d+\s*$/', '', $out),
            'yours' => is_file($dir.'/yours.txt') ? file_get_contents($dir.'/yours.txt') : null,
            'log' => is_file($dir.'/log') ? file_get_contents($dir.'/log') : '',
            'files' => $files,
        ];
        shell_exec('rm -rf '.escapeshellarg($dir));

        return $res;
    }

    /** null: not an rsync --delete line; otherwise the exclusions it lacks. */
    private static function missing(string $line): ?array
    {
        if (! preg_match('/\brsync\b.*--delete\b/', $line)) {
            return null;
        }

        return array_values(array_filter(self::REQUIRED, fn ($e) => ! str_contains($line, $e)));
    }

    private static function excludesBareVendor(string $line): bool
    {
        return (bool) preg_match('#--exclude[= ]\'?"?vendor/?(\s|\'|"|$)#', $line);
    }

    /** the excludes of resources/ that an rsync line carries. */
    private static function excludesViews(string $text): array
    {
        preg_match_all('#--exclude[= ]\'?"?/?resources/?\S*#', $text, $m);

        return array_map(fn ($x) => rtrim($x, "'\""), $m[0]);
    }

    /** the tags the `vendor:publish` command (it may continue on the next line) lacks; all of them when there is no such command. */
    private static function publishMissing(string $text): array
    {
        if (! preg_match_all('/artisan vendor:publish(?:[^\n]*\\\\\n)*[^\n]*/', $text, $m)) {
            return self::PUBLISH_TAGS;
        }

        $best = self::PUBLISH_TAGS;
        foreach ($m[0] as $command) {
            $lacks = array_values(array_filter(self::PUBLISH_TAGS, fn ($t) => ! str_contains($command, $t)));
            $best = count($lacks) < count($best) ? $lacks : $best;
        }

        return $best;
    }
}
