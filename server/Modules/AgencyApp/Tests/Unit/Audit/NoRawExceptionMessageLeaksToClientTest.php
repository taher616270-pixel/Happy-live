<?php

namespace Modules\AgencyApp\Tests\Unit\Audit;

use PHPUnit\Framework\TestCase;

/**
 * voice-room/meow-live-backend#380 - the permanent guard.
 *
 * Batches 1-5 fixed every place a catch block forwarded an internal
 * exception's raw `getMessage()` straight to the client (a QueryException's
 * SQL, a file path, a stack detail...). This test is what stops that class
 * of bug from being reintroduced: it statically scans every catch block in
 * app/ and Modules/ that feeds `getMessage()` into a client-facing response,
 * and fails if that block is not one of the two shapes the audit settled on:
 *
 *  1. The caught type is itself a deliberate, safe, fixed-message exception
 *     (SAFE_EXCEPTION_CLASSES below) - these are thrown ON PURPOSE by our own
 *     services with a message written for the user to read.
 *  2. The caught type is a bare \Exception (or \Throwable), and the block
 *     itself contains a `get_class($e)` (or `get_class($exception)`, etc.)
 *     comparison - the pattern every fix in #380 uses to separate "one of
 *     our own deliberate bare-Exception refusals" from "something internal
 *     leaked up as a plain Exception" before deciding whether getMessage()
 *     is safe to forward.
 *
 * Anything else that reaches for getMessage() inside a catch whose body also
 * builds a client response is a potential leak - either a QueryException, a
 * ModelNotFoundException, or any other internal failure class was never
 * meant to be read by a user, and #380 exists because several of those slipped
 * through for years.
 *
 * This is a static, structural check (PHP's own tokenizer, not string
 * matching against known-fixed files) - it applies to every catch block
 * written from today onward, not just the ones audited so far.
 */
class NoRawExceptionMessageLeaksToClientTest extends TestCase
{
    /**
     * Exception classes thrown deliberately, by our own code, with a fixed
     * or translated message written to be read by the end user. Forwarding
     * ->getMessage() for one of these is not a leak - it is the intended
     * safe path every #380 fix carved out from the generic case around it.
     */
    private const SAFE_EXCEPTION_CLASSES = [
        'CValidationException',
        'ValidationException',
        'NotInfMoneyException',
        'NotInfCoins',
        'WareHasHolder',
        'GiftNotSendableException',
        'RoomPermissionDeniedException',
        'GroupException',
        'LedgerContractException',
        'BannerRequestRefusedException',
        'HttpException',
        'DedicationRefusedException',
        'BaseTableChanged', // feature:install console command (F3): message built from our own structure diff
        'FeatureInstallRefused',
        'ReleaseRefused', // feature:catalogue --sign: the message is built from our own checks
        'AccountForfeitRefused', // deleting an account: a settler or the delete itself refuses on purpose, the sentence is for the admin (app/Support/Account)
        'UpgradeTaskFailed', // feature:upgrade console command: the message is built by UpgradeTasks for the operator who ran it
        'ToastsItsMessage', // the marker interface of the exceptions whose message is written for the screen (SafeHandleController shows only these)
        'AgencyRequestRefused', // charging agency top-up/withdraw: the constructor translates a fixed reason key, never an internal text
        'AgencyMembershipRefused', // agency membership rules: every throw site passes a translated sentence
        'AgencyDeletionRefused', // deleting an agency: every throw site passes a translated sentence (or the text of another refusal of the same kind)
        'BdDeletionRefused', // deleting a BD: every throw site passes a translated sentence (or the text of another refusal of the same kind)
        'BrandLoaderRefused', // the loading-icon settings: the message is a translation key the screen shows to the admin
        'LuckyPoolRefused', // lucky:fund-pool console command: the text is for the operator who ran it
        'EntityWalletRefused', // entity wallet coin moves: every throw site passes a translated sentence for the admin
        'PaymentMethodInUse', // deleting a payment method that withdrawal requests point at: a translated sentence for the admin
    ];

    /**
     * Calls that hand a value to the client (an API body, a view, an HTTP
     * abort). A catch block that calls getMessage() but never reaches one of
     * these is just logging or rethrowing - not a leak.
     */
    private const CLIENT_FACING_SINKS = [
        'apiResponse',
        '->json(',
        'response(',
        '->error(',
        'abort(',
        'view(',
        'withErrors(',
        '->with(',
        'admin_toastr',
        'admin_error',
        '->body(',
        'Response::',
        'flash(',
    ];

    /**
     * `file::method` sites this test found still leaking a raw message the
     * day it was written, OUTSIDE every #380 batch's declared scope (batches
     * 1-5 covered payments/wallet/withdrawals, auth/account, admin portals,
     * rooms/gifts/PK/family/chat, and the rest of the REST API surface -
     * these are Admin actions/controllers, console commands, and a few
     * modules none of the five batches claimed). Grandfathered here so the
     * guard can start blocking NEW leaks today without first fixing fifty
     * pre-existing ones. Tracked for a real fix as its own batch
     * (voice-room/meow-live-backend#380, batch 6) - this list is debt, not
     * an accepted exception, and test_allow_list_has_no_stale_entries()
     * below fails the moment any one of these is actually fixed, so a
     * forgotten row cannot sit here silently.
     *
     * Keyed by method, not line: editing anything else in these files does
     * not shift an entry out from under the guard the way a `file:line` key
     * would. A route file with no named handler falls back to
     * `{closure#N}`, numbered in source order - the one shape here still
     * sensitive to reordering, because an anonymous function has no name to
     * key on.
     *
     * @var array<int, string>
     */
    private const ALLOW_LIST = [
        'Modules\AdminPositions\Admin\Actions\DedicateAdminPackageReward.php::handle',
        'Modules\AgencyApp\Actions\ShippingAgencyChargeAction.php::handle',
        'Modules\Vip\Admin\Actions\VipDedicateAction.php::handle',
        'Modules\VoiceRooms\Admin\Controllers\RoomController.php::updatePinStatus',
        // #406: raw exception text reaches an admin/BD/shipping page (admin_toastr / admin_error / ->with); potential XSS, tracked as its own card.
        'Modules\Games\Http\Controllers\Web\AllGameController.php::importJson',
        // #406
        // Console commands: $this->error() prints to the operator's terminal, never to a client.
        'Modules\Games\Console\AggregateCoinGameUsers.php::handle',
        'Modules\Games\Console\ArchiveCoinGameUsers.php::handle',
        'app\Console\Commands\Audit\PortalCrawlCommand.php::handle',
        'app\Console\Commands\Audit\QueryTraceCommand.php::handle',
        'app\Console\Commands\CheckDatabaseHealth.php::handle',
        'app\Console\Commands\CleanupAdminQueryLogs.php::handle',
        'Modules\VoiceRooms\Console\Commands\CleanupExpiredRoomBans.php::handle',
        'app\Console\Commands\FixImageCacheHeaders.php::handle',
        'Modules\AgencyApp\Console\RemainingDiamondUsersCommand.php::handle',
        'Modules\AgencyApp\Console\ResetUserMonthlyDiamond.php::handle',
        'app\Domain\Repositories\UserRepository.php::updateIsLogout',
        // moved with the Google / phone sign-in into their add-ons (the same blocks as before: log, then a fixed 'Something went wrong')
        'Modules\AgencyApp\Exports\AgencyChargeTransactions.php::view',
        'Modules\VoiceRooms\Http\Controllers\Api\V1\Room\EnteranceController.php::invite_user',
        'Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare.php::handle',
        // #406
        'Modules\AdminPositions\Region\Actions\RegionWalletChargeAction.php::handle',
        'Modules\AgencyApp\Http\Controllers\Api\ExchangeController.php::exchangeCoin',
        'Modules\AgencyApp\Http\Controllers\Api\ExchangeController.php::exchangeSave',
        'Modules\Wallet\Http\Controllers\Api\UsersWalletController.php::handleRequest',
        // #406 (triage: may be a deliberate WareObserver refusal, admin-only)
        'Modules\Vip\Http\Controllers\web\OvipGiftTapController.php::destroy',
    ];

    public function test_no_catch_block_forwards_a_raw_exception_message_to_the_client(): void
    {
        $violations = [];

        foreach ($this->phpFilesToScan() as $file) {
            $relative = $this->relativePath($file);

            foreach ($this->findLeakySites(file_get_contents($file)) as $leak) {
                $site = "{$relative}::{$leak['method']}";
                if (in_array($site, self::ALLOW_LIST, true)) {
                    continue;
                }
                $violations[] = "{$site} (line {$leak['line']})";
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Found catch block(s) that forward a raw exception message to the client "
            . "without the #380 safe-exception-class check (voice-room/meow-live-backend#380):\n"
            . implode("\n", $violations)
            . "\n\nEither: throw/catch one of the SAFE_EXCEPTION_CLASSES for a deliberate, "
            . "user-facing refusal, or add a `get_class(\$e) === Exception::class` style guard "
            . "and log the internal case before returning a generic message. If this site is "
            . "genuinely pre-existing debt outside the current change, add it to ALLOW_LIST with "
            . "a comment - do not weaken the sinks/guards above to make it pass."
        );
    }

    /**
     * ALLOW_LIST is debt, not a permanent exception - the moment a listed
     * site is actually fixed (or the method renamed/removed), it stops
     * matching anything findLeakySites() reports and must come out, the same
     * contract DuplicateHeaderDescriptionTest::test_known_exceptions_has_no_stale_entries()
     * enforces. Without this, a fixed row sits here forever as dead weight
     * that nobody notices needs deleting.
     */
    public function test_allow_list_has_no_stale_entries(): void
    {
        $current = [];
        foreach ($this->phpFilesToScan() as $file) {
            $relative = $this->relativePath($file);
            foreach ($this->findLeakySites(file_get_contents($file)) as $leak) {
                $current[] = "{$relative}::{$leak['method']}";
            }
        }

        $stale = array_values(array_diff(self::ALLOW_LIST, $current));

        $this->assertSame(
            [],
            $stale,
            "These ALLOW_LIST entries no longer match a real leak - the fix landed (or the "
            . "method was renamed/removed). Remove the stale row(s):\n" . implode("\n", $stale)
        );
    }

    private function inCatch(string $body, string $type = '\Exception', string $var = '$e'): string
    {
        return "<?php\nclass F {\n public function m() {\n  try { work(); } catch ({$type} {$var}) {\n{$body}\n  }\n }\n}\n";
    }

    /**
     * The scanner is itself code: these fixtures prove each leaking shape is
     * caught, so weakening a rule (e.g. dropping stripLogCalls) turns THIS
     * red instead of silently leaving the real guard green.
     *
     * @return array<string, array{0: string}>
     */
    public static function leakingShapes(): array
    {
        return [
            'direct apiResponse' => ['return Common::apiResponse(0, $e->getMessage(), null, 422);'],
            'log mentioning get_class is no guard' => [
                "\\Log::error('x', ['class' => get_class(\$e), 'error' => \$e->getMessage()]);\n"
                . 'return $this->response()->error($e->getMessage())->refresh();',
            ],
            'log with instanceof text is no guard' => [
                "Log::error('x', ['is' => \$e instanceof \\RuntimeException]);\n"
                . 'return response()->json(["m" => $e->getMessage()]);',
            ],
            'intermediate variable' => ['$m = $e->getMessage(); return response()->json($m);'],
            'variable of a variable' => ['$m = $e->getMessage(); $n = "x" . $m; return response()->json($n);'],
            'array push taint' => ['$errs[] = $e->getMessage(); return response()->json($errs);'],
            'array key taint' => ["\$errs['k'] = \$e->getMessage(); return response()->json(\$errs);"],
            'bare response()' => ['return response($e->getMessage(), 500);'],
            'bare ->json()' => ['return $this->json($e->getMessage());'],
            'bare ->error()' => ['$this->error($e->getMessage());'],
            'bare ->body()' => ['return $r->body($e->getMessage());'],
            'abort' =>['abort(500, $e->getMessage());'],
            'withErrors' => ['return redirect()->back()->withErrors($e->getMessage());'],
            'view' => ["return view('err', ['m' => \$e->getMessage()]);"],
            'back()->with' =>["return back()->with('error', \$e->getMessage());"],
            'admin_toastr' => ["admin_toastr(\$e->getMessage(), 'error'); return back();"],
            'admin_error' => ['admin_error($e->getMessage()); return back();'],
            'response body' => ['return $this->response()->body($e->getMessage());'],
            'Response:: any case' => ['return RESPONSE::make($e->getMessage());'],
            'flash' => ["session()->flash('e', \$e->getMessage());"],
            'guard on a different variable' => [
                'if ($other instanceof \\RuntimeException) { $x = 1; } return response()->json($e->getMessage());',
            ],
            'get_class on a different variable' => [
                'if (get_class($other) === \\Exception::class) { $x = 1; } return response()->json($e->getMessage());',
            ],
        ];
    }

    /**
     * @return array<string, array{0: string, 1?: string, 2?: string}>
     */
    public static function safeShapes(): array
    {
        return [
            'generic message, log has the message' => [
                "Log::error('x', ['error' => \$e->getMessage()]);\nreturn Common::apiResponse(0, 'Something went wrong');",
            ],
            'get_class comparison guard' => [
                'if (get_class($e) === \\Exception::class) { return response()->json($e->getMessage()); } return response()->json("generic");',
            ],
            '::class comparison guard' => [
                'if ($e::class === \\Exception::class) { return response()->json($e->getMessage()); } return response()->json("generic");',
            ],
            'in_array(get_class) guard' => [
                'if (in_array(get_class($e), [\\DomainException::class], true)) { return response()->json($e->getMessage()); } return response()->json("generic");',
            ],
            'reversed comparison guard' => [
                'if (\\Exception::class === get_class($e)) { return response()->json($e->getMessage()); } return response()->json("generic");',
            ],
            'instanceof guard' => [
                'if ($e instanceof \\DomainException) { return response()->json($e->getMessage()); } return response()->json("generic");',
            ],
            'guard on a renamed catch variable' => [
                'if ($ex instanceof \\DomainException) { return response()->json($ex->getMessage()); } return response()->json("g");',
                '\Exception',
                '$ex',
            ],
            'safe exception class' => [
                'return response()->json($e->getMessage());',
                '\Modules\Wallet\Exceptions\NotInfMoneyException',
            ],
            'message only logged' => ["Log::warning(\$e->getMessage());\nreturn null;"],
            'tainted var never reaches a sink' => ['$m = $e->getMessage(); Log::error($m); return response()->json("generic");'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('leakingShapes')]
    public function test_scanner_flags_every_leaking_shape(string $body): void
    {
        $this->assertCount(1, $this->findLeakySites($this->inCatch($body)), "not flagged:\n{$body}");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('safeShapes')]
    public function test_scanner_leaves_safe_shapes_alone(string $body, string $type = '\Exception', string $var = '$e'): void
    {
        $this->assertSame([], $this->findLeakySites($this->inCatch($body, $type, $var)), "wrongly flagged:\n{$body}");
    }

    /**
     * Without this, an empty file list would let the guard above pass while
     * scanning nothing at all.
     */
    public function test_the_scanner_still_reads_the_codebase(): void
    {
        $this->assertGreaterThan(
            500,
            count($this->phpFilesToScan()),
            'the file walker found suspiciously few .php files - app/ or Modules/ likely moved'
        );
    }

    /**
     * @return array<int, array{method: string, line: int}>
     */
    private function findLeakySites(string $source): array
    {
        $tokens = token_get_all($source);
        $count = count($tokens);
        $methodNameAt = $this->enclosingMethodNames($tokens);
        $leaks = [];

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token) || $token[0] !== T_CATCH) {
                continue;
            }

            // Collect the caught type name(s) between `catch (` and the `$var`.
            $catchTypes = [];
            $j = $i + 1;
            // a catch with no variable ends its type list at the closing parenthesis; otherwise the scan reads on into the next catch
            while ($j < $count && $tokens[$j] !== ')' && !(is_array($tokens[$j]) && $tokens[$j][0] === T_VARIABLE)) {
                if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                    $parts = explode('\\', $tokens[$j][1]);
                    $catchTypes[] = end($parts);
                }
                $j++;
            }
            $catchVar = $j < $count && is_array($tokens[$j]) ? $tokens[$j][1] : '$e';

            // Find the opening `{` of the catch body, then its matching `}`.
            while ($j < $count && $tokens[$j] !== '{') {
                $j++;
            }
            if ($j >= $count) {
                continue;
            }
            $bodyStartLine = is_array($tokens[$i]) ? $tokens[$i][2] : 0;

            $depth = 0;
            $bodyTokens = [];
            for (; $j < $count; $j++) {
                $t = $tokens[$j];
                if ($t === '{') {
                    $depth++;
                    if ($depth === 1) {
                        continue;
                    }
                } elseif ($t === '}') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                }
                $bodyTokens[] = $t;
            }

            $body = '';
            foreach ($bodyTokens as $t) {
                $body .= is_array($t) ? $t[1] : $t;
            }

            if (!str_contains($body, 'getMessage(')) {
                continue;
            }

            $isSafeType = false;
            foreach ($catchTypes as $type) {
                if (in_array($type, self::SAFE_EXCEPTION_CLASSES, true)) {
                    $isSafeType = true;
                    break;
                }
            }
            if ($isSafeType) {
                continue;
            }

            // A guard counts only if it is an actual comparison / instanceof
            // in the code that is NOT a log call: `Log::error('x', ['class' =>
            // get_class($e)])` mentions the class but decides nothing, and
            // used to disarm the guard (PayEarningsAction, 2026-10-01).
            // The guard must be on THIS catch's own variable: an instanceof /
            // get_class on some other variable decides nothing about the
            // exception being caught.
            $codeBody = $this->stripLogCalls($body);
            $v = preg_quote($catchVar, '/');
            $hasClassGuard = (bool) preg_match('/get_class\s*\(\s*' . $v . '\s*\)\s*[!=]==?/', $codeBody)
                || (bool) preg_match('/[!=]==?\s*get_class\s*\(\s*' . $v . '\s*\)/', $codeBody)
                || (bool) preg_match('/in_array\s*\(\s*get_class\s*\(\s*' . $v . '\s*\)/', $codeBody)
                || (bool) preg_match('/' . $v . '\s*::class\s*[!=]==?/', $codeBody)
                || (bool) preg_match('/' . $v . '\s+instanceof\s+/', $codeBody);
            if ($hasClassGuard) {
                continue;
            }

            // A bare \Exception with no class guard: only a genuine leak if
            // some STATEMENT in the body both calls getMessage() AND feeds it
            // to a client-facing sink in the same statement - a sibling
            // Log::error('...', ['error' => $e->getMessage()]) statement
            // right next to a `return ...generic message...;` is not a leak,
            // even though the body as a whole contains both substrings.
            // A variable that received the message (`$m = $e->getMessage();`,
            // or `$n = $m . '!'`) carries it to a later sink in the same catch.
            $tainted = [];
            foreach ($this->splitTopLevelStatements($bodyTokens) as $statement) {
                if (preg_match('/^\s*\\\\?Log::/i', $statement)) {
                    continue;
                }
                $carriesMessage = str_contains($statement, 'getMessage(');
                foreach ($tainted as $var) {
                    if (preg_match('/' . preg_quote($var, '/') . '(?!\w)/', $statement)) {
                        $carriesMessage = true;
                        break;
                    }
                }
                if (!$carriesMessage) {
                    continue;
                }
                $leaked = false;
                foreach (self::CLIENT_FACING_SINKS as $sink) {
                    if (stripos($statement, $sink) !== false) {
                        $leaked = true;
                        break;
                    }
                }
                if ($leaked) {
                    $leaks[] = [
                        'method' => $methodNameAt[$i] ?? '{global}',
                        'line' => $bodyStartLine,
                    ];
                    break;
                }
                if (preg_match('/^\s*(\$\w+)(?:\s*\[[^\]]*\])*\s*\.?=(?!=)/', $statement, $m)) {
                    $tainted[] = $m[1];
                }
            }
        }

        return $leaks;
    }

    /**
     * Removes every `Log::x(...)` call (and a chained `->y(...)` after it)
     * from a catch body, balanced-paren aware, so a class name that only
     * appears inside a log call is not mistaken for a guard.
     */
    private function stripLogCalls(string $body): string
    {
        return (string) preg_replace(
            '/\\\\?\bLog::\w+\s*(\((?:[^()]++|(?1))*\))(?:\s*->\w+\s*(?1))*/',
            '',
            $body
        );
    }

    /**
     * For every token index, the name of the function/method whose body
     * contains it (null outside any function). Anonymous functions get a
     * stable `{closure#N}` name, numbered in the order they appear in the
     * file - the only part of ALLOW_LIST's keys still sensitive to a file
     * being reordered, because a closure genuinely has no name.
     *
     * @param array<int, mixed> $tokens
     * @return array<int, string|null>
     */
    private function enclosingMethodNames(array $tokens): array
    {
        $count = count($tokens);
        $depth = 0;
        $stack = [];
        $anonCounter = 0;
        $pendingName = null;
        $funcNameAt = array_fill(0, $count, null);

        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];

            if (is_array($t) && $t[0] === T_FUNCTION) {
                $name = null;
                for ($k = $i + 1; $k < $count; $k++) {
                    $tt = $tokens[$k];
                    $ttText = is_array($tt) ? $tt[1] : $tt;
                    if ($ttText === '(') {
                        break;
                    }
                    if (is_array($tt) && $tt[0] === T_STRING) {
                        $name = $tt[1];
                        break;
                    }
                }
                if ($name === null) {
                    $anonCounter++;
                    $name = '{closure#' . $anonCounter . '}';
                }
                $pendingName = $name;
            }

            $text = is_array($t) ? $t[1] : $t;

            if ($text === ';') {
                // A function declaration with no body (an interface method,
                // an abstract method) - nothing to attach the pending name to.
                $pendingName = null;
            }

            if ($text === '{') {
                $depth++;
                if ($pendingName !== null) {
                    $stack[] = ['depth' => $depth, 'name' => $pendingName];
                    $pendingName = null;
                }
            } elseif ($text === '}') {
                if (!empty($stack) && end($stack)['depth'] === $depth) {
                    array_pop($stack);
                }
                $depth--;
            }

            $funcNameAt[$i] = empty($stack) ? null : end($stack)['name'];
        }

        return $funcNameAt;
    }

    /**
     * Splits catch-body tokens into statements on top-level `;` only -
     * semicolons inside a nested (), [] or {} (an array literal, a closure
     * body, a match arm...) do not end the enclosing statement.
     *
     * @param array<int, mixed> $bodyTokens
     * @return array<int, string>
     */
    private function splitTopLevelStatements(array $bodyTokens): array
    {
        $statements = [];
        $current = '';
        $depth = 0;

        foreach ($bodyTokens as $t) {
            $text = is_array($t) ? $t[1] : $t;

            if ($text === '(' || $text === '[' || $text === '{') {
                $depth++;
            } elseif ($text === ')' || $text === ']' || $text === '}') {
                $depth--;
            }

            if ($text === ';' && $depth === 0) {
                $statements[] = $current;
                $current = '';
                continue;
            }

            $current .= $text;
        }

        if (trim($current) !== '') {
            $statements[] = $current;
        }

        return $statements;
    }

    private static function base(): string
    {
        return dirname(__DIR__, 5);
    }

    /**
     * @return array<int, string>
     */
    private function phpFilesToScan(): array
    {
        $roots = [self::base() . '/app', self::base() . '/Modules'];
        $files = [];

        foreach ($roots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $path = $file->getPathname();
                // Generated views/build output, never hand-written catch blocks.
                if (str_contains($path, DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR)
                    || str_contains($path, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)
                    || str_contains($path, DIRECTORY_SEPARATOR . 'node_modules' . DIRECTORY_SEPARATOR)
                ) {
                    continue;
                }
                $files[] = $path;
            }
        }

        return $files;
    }

    private function relativePath(string $absolute): string
    {
        return ltrim(str_replace([self::base(), '/'], ['', '\\'], $absolute), '\\');
    }
}
