<?php

// auto_prepend_file for TwoProcessRace (TWO_PROCESS_RACE_PREPEND): defines a COPY of ManagesLedgerWallet whose
// ledgerAdjustPaid does NOT lock the wallet row (and waits 0.4s between its read and its write, to make the race certain),
// so a test can prove what is left standing when the lock is gone. Built from the live trait at start-up, so it follows it.
// It must be the first definition of the trait in the process, which is why it is a prepend and not a test-side class.

$src = file_get_contents(dirname(__DIR__, 4) . '/Modules/Wallet/Concerns/ManagesLedgerWallet.php');
$start = strpos($src, 'private static function ledgerAdjustPaid');
$end = strpos($src, 'private static function', $start + 10);
$body = substr($src, $start, ($end === false ? strlen($src) : $end) - $start);
$mut = str_replace('->lockForUpdate()', '', $body);
$mut = preg_replace('/(\$before = \(float\) wallet_available_by_wallet\(\$wallet\);)/', '$1 usleep(400000);', $mut, 1);
if ($mut === $body || ! str_contains($mut, 'usleep(400000)')) {
    fwrite(STDERR, "NOLOCK PREPEND: the trait changed shape, nothing was removed\n");
    exit(97);
}
eval('?>' . substr($src, 0, $start) . $mut . ($end === false ? '' : substr($src, $end)));
