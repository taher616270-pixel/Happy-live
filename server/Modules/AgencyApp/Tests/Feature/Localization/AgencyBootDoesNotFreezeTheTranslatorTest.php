<?php

namespace Modules\AgencyApp\Tests\Feature\Localization;

use Tests\TestCase;

/**
 * A provider that calls __() in boot() loads the translator's JSON before the base provider adds the features' JSON folders,
 * so the texts of every other feature came back as their keys (banner_request_message was stored as the key).
 * Booted for real in a child process, with every feature on (AgencyApp among them, Banners owns the text), the translator must still carry the Banners text.
 */
final class AgencyBootDoesNotFreezeTheTranslatorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agency-tr-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            is_file($file) ? unlink($file) : null;
        }
        is_dir($this->dir) ? rmdir($this->dir) : null;
        parent::tearDown();
    }

    /** @return array{translated: string, key_returned: bool} */
    private function boot(array $on): array
    {
        $root = dirname(__DIR__, 5);
        $all = [];
        foreach (glob($root . '/Modules/*', GLOB_ONLYDIR) ?: [] as $module) {
            $all[basename($module)] = $on === ['*'] || in_array(basename($module), $on, true);
        }
        $statuses = $this->dir . '/modules_statuses.json';
        file_put_contents($statuses, json_encode($all));

        $script = $this->dir . '/boot.php';
        file_put_contents($script, '<?php
require ' . var_export($root . '/vendor/autoload.php', true) . ';
$app = require ' . var_export($root . '/bootstrap/app.php', true) . ';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$text = __("banner_request_message", ["name" => "N", "id" => 1, "coins" => 2]);
echo "\n#RESULT#", json_encode(["text" => $text]);
');

        $env = array_merge(getenv(), $_SERVER ? array_filter($_SERVER, 'is_string') : [], [...$this->childCacheEnv(), 'MODULES_STATUSES_FILE' => $statuses, 'APP_ENV' => 'testing']);
        $p = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        proc_close($p);

        $this->assertStringContainsString('#RESULT#', $out, 'the app did not boot: ' . substr($err . $out, 0, 600));
        $decoded = json_decode(substr($out, strpos($out, '#RESULT#') + 8), true);

        return ['translated' => $decoded['text'], 'key_returned' => $decoded['text'] === 'banner_request_message'];
    }

    public function test_the_text_of_another_feature_is_translated_after_agency_app_boots(): void
    {
        $with = $this->boot(['*']);

        $this->assertFalse($with['key_returned'], 'banner_request_message came back as its key: the translator was loaded before the features\' JSON folders were added');
        $this->assertStringContainsString('has requested a new banner display worth 2 coins', $with['translated']);
    }
}
