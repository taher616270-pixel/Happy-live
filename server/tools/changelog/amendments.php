<?php

/*
 * The released CHANGELOG blocks of one module against its signed ledger (App\Features\ChangelogAmendments, which the release signer asks too).
 *
 *   php tools/changelog/amendments.php --module=<X>                          read-only: exit 1 when an old block changed and is not declared
 *   php tools/changelog/amendments.php --module=<X> --write --reason="..."   declares every such change in Modules/<X>/CHANGELOG.amendments.json
 *
 * Commit the file with the change: the reviewer reads the edit and its reason in the same PR. The file ships with the module, so the reason is for
 * a buyer to read (no client name, no internal note).
 */

use App\Features\Changelog;
use App\Features\ChangelogAmendments;
use App\Features\ReleaseSignature;

$root = dirname(__DIR__, 2);
foreach (['ReleaseRefused', 'Changelog', 'ReleaseSignature', 'ChangelogAmendments'] as $class) {
    require_once "{$root}/app/Features/{$class}.php";
}

$opt = getopt('', ['module:', 'write', 'reason:']);
$stop = static function (string $why, int $code): never {
    fwrite(STDERR, $why . "\n");
    exit($code);
};
$module = $opt['module'] ?? null;
if (! is_string($module) || preg_match('/^[A-Za-z][A-Za-z0-9]*$/D', $module) !== 1) {
    $stop('usage: php tools/changelog/amendments.php --module=<X> [--write --reason="..."]', 2);
}
$dir = "{$root}/Modules/{$module}";
if (! is_file("{$dir}/CHANGELOG.md")) {
    $stop("Modules/{$module}/CHANGELOG.md does not exist.", 2);
}
$signature = "{$dir}/" . ReleaseSignature::FILE;
if (! is_file($signature)) {
    echo "{$module}: never signed, no released block to compare.\n";
    exit(0);
}
$doc = json_decode((string) file_get_contents($signature), true);
if (($why = ReleaseSignature::problem($doc, ReleaseSignature::publicKey(), $module)) !== null) {
    $stop("Modules/{$module}/" . ReleaseSignature::FILE . ": {$why}.", 1);
}

try {
    $entries = ChangelogAmendments::read($dir);
} catch (RuntimeException $e) {
    $stop("Modules/{$module}/{$e->getMessage()}", 1);
}
$markdown = (string) file_get_contents("{$dir}/CHANGELOG.md");
$result = ChangelogAmendments::check($doc['changelog'], $markdown, $entries);

if ($result['problems'] === []) {
    echo "{$module}: every signed block is as it was signed or declared.\n";
    exit(0);
}
if (! isset($opt['write'])) {
    $stop("{$module}: released CHANGELOG blocks changed and are not declared:\n  " . implode("\n  ", $result['problems'])
        . "\nPut the old text back, or declare the change: " . ChangelogAmendments::command($module), 1);
}
$reason = trim(is_string($opt['reason'] ?? null) ? $opt['reason'] : '');
if ($reason === '' || $reason === '...') {
    $stop('--write needs --reason="why the released text changed" (it ships with the module).', 2);
}
foreach (array_keys($result['problems']) as $version) {
    $block = Changelog::release($markdown, (string) $version);
    $entries[] = ['version' => (string) $version, 'before' => $doc['changelog'][$version], 'after' => $block === null ? null : Changelog::blockHash($block), 'reason' => $reason];
}
file_put_contents("{$dir}/" . ChangelogAmendments::FILE, json_encode(['amendments' => $entries], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
echo "{$module}: " . count($result['problems']) . ' change(s) declared in Modules/' . $module . '/' . ChangelogAmendments::FILE . ': ' . implode(', ', array_keys($result['problems'])) . "\n";
