<?php

declare(strict_types=1);

namespace App\Support\Account;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The one list of balance settlers for a deleted account (the owner's rule: what a deleted user, agency or BD held becomes the app's profit,
 * and everything is recorded). The feature that keeps a balance registers a settler for its owner from its provider:
 * `$this->callAfterResolving(AccountForfeiters::class, fn ($f) => $f->register('wallet', 'user', fn (int $userId): array => [...]))`.
 *
 * A settler takes the id of the entity (user id; agency id; admin_users id of a BD), zeroes its feature's balances itself and records each as
 * given up (through the feature that owns the ledger), and returns what it did: a list of ['kind' => ..., 'unit' => ..., 'amount' => ...].
 * It must be idempotent: a second run on an emptied account does nothing.
 *
 * {@see run()} is called by every path that deletes a user (UserObserver, inside the delete's transaction, before deleted_at is written) and by
 * the deletion of an admin account (BD). A settler that fails refuses the whole delete. The base names no feature.
 *
 * A feature that keeps balances DECLARES it in its feature.json (`"account_settlers": ["user", "agency", "bd"]`): the base reads the declaration from the
 * files (every module on disk, loaded or not) and refuses the delete when a declared feature has its tables here and no settler is registered (its module
 * is not loaded, so nobody would record what the account gives up). The feature's switch (app_features) does NOT matter: the switch closes the
 * use of a feature, not the settling of its balances, so a closed feature never blocks the deletion of accounts.
 *
 * A settler that records what it gives up through another feature's call (the wallet's record_forfeit) uses FeatureCalls::require(), never call() with a
 * default: with the owner absent or switched off, call() would answer the default in silence and the balance would be zeroed with no line. require()
 * throws, the settler fails, and the delete is refused.
 *
 * Two more contexts open for the code that records (the wallet's guard asks current()):
 *  - `feature`: while a settler runs, current()['feature'] is the feature that registered it, and a record is accepted only from that feature's code.
 *  - a LATE settling, late(): a credit that reaches an agency or a BD that is already gone (a payout that lands after the delete) is recorded as the app's
 *    profit in a context of its own (actor 'late'), opened by the feature that owns the entity, and only while that entity is really gone: the owning feature
 *    tells the base how (gone(feature, subject, fn)), the base knows no agency.
 *
 * Every run of a user takes the next number of users.forfeit_round: `round` in current(), constant inside the run and never the same twice for one user
 * (delete, restore, delete again are rounds 1, 2, 3), so a settler can key its ledger line by it.
 */
final class AccountForfeiters
{
    public const SUBJECTS = ['user', 'agency', 'bd'];

    /** who deletes: the person himself from the app, the panel (admin: the users grid, the trashed accounts page, an admin account), or the nightly cleanup */
    public const ACTORS = ['self', 'admin', 'sweep'];

    /** settlers run in ascending priority, ties in registration order: what must give its money back to the balance (a pending withdrawal) goes FIRST, the ledger of the balance after */
    public const FIRST = 10;
    public const DEFAULT = 100;

    /** @var array<string,array{feature:string,subject:string,handler:callable,priority:int}> */
    private array $settlers = [];

    /** @var array<int,string> user id => the actor of the delete that code started for THAT user (a user deleted inside it is the panel's) */
    private array $actors = [];

    /** @var list<array{subject:string,id:int,actor:string,round:int,feature:?string}> the runs in progress, innermost last (deleting an agency can delete its admin inside) */
    private array $settling = [];

    /** @var array<string,\Closure> "feature/subject" => is this entity gone (the owning feature's answer) */
    private array $gone = [];

    /** the features' declarations, read once per process: slug => ['subjects' => [...], 'tables' => [...]] (a test sets its own with declaredBy()) */
    private static ?array $declared = null;

    private static ?\Closure $declaredBy = null;

    public static function declaredBy(?\Closure $declarations): void
    {
        self::$declaredBy = $declarations;
        self::$declared = null;
    }

    /** @return array<string,array{subjects:list<string>,tables:list<string>}> */
    private static function declarations(): array
    {
        if (self::$declaredBy !== null) {
            return (self::$declaredBy)();
        }
        if (self::$declared !== null) {
            return self::$declared;
        }
        $found = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $m = json_decode((string) file_get_contents($file), true);
            if (! is_array($m) || ! is_string($m['slug'] ?? null) || ! is_array($m['account_settlers'] ?? null)) {
                continue;
            }
            $found[$m['slug']] = ['subjects' => array_values(array_filter($m['account_settlers'], 'is_string')), 'tables' => array_values(array_filter((array) ($m['slots']['data']['tables'] ?? []), 'is_string'))];
        }

        return self::$declared = $found;
    }

    /** the features that declare a settler for this subject, have (some of) their tables here, and registered none: nobody would record what the account holds there */
    private function missing(string $subject): array
    {
        $out = [];
        foreach (self::declarations() as $slug => $d) {
            if (in_array($subject, $d['subjects'], true) && ! isset($this->settlers["{$slug}/{$subject}"]) && array_filter($d['tables'], fn ($t) => Schema::hasTable($t)) !== []) {
                $out[] = $slug;
            }
        }

        return $out;
    }

    /**
     * The handler is called with (int $id, string $actor): the entity's id and who is deleting (ACTORS). It may throw
     * {@see AccountForfeitRefused::blocked()} to stop the whole delete with a message the admin reads.
     */
    public function register(string $feature, string $subject, callable $handler, int $priority = self::DEFAULT): void
    {
        if (! preg_match('/^[a-z][a-z0-9_-]*$/D', $feature)) {
            throw new \InvalidArgumentException("not a feature: {$feature}");
        }
        if (! in_array($subject, self::SUBJECTS, true)) {
            throw new \InvalidArgumentException("not a subject of account settling: {$subject}");
        }
        $this->owns($feature);
        $this->settlers["{$feature}/{$subject}"] = ['feature' => $feature, 'subject' => $subject, 'handler' => $handler, 'priority' => $priority];
    }

    /** the settlers of one subject in the order they run */
    private function ordered(string $subject): array
    {
        $mine = array_values(array_filter($this->settlers, fn ($s) => $s['subject'] === $subject));
        usort($mine, fn ($a, $b) => $a['priority'] <=> $b['priority']); // stable: ties keep the registration order

        return $mine;
    }

    /** the features that settle this subject, in the order they run */
    public function featuresFor(string $subject): array
    {
        return array_map(fn ($s) => $s['feature'], $this->ordered($subject));
    }

    /**
     * runs $fn with the actor of the delete of THIS user set (the code that starts a delete says who it is). Another user deleted inside $fn,
     * and any delete nobody labelled, is the panel's.
     */
    public function as(string $actor, int $userId, callable $fn): mixed
    {
        if (! in_array($actor, self::ACTORS, true)) {
            throw new \InvalidArgumentException("not an actor of a delete: {$actor}");
        }
        $before = $this->actors[$userId] ?? null;
        $this->actors[$userId] = $actor;
        try {
            return $fn();
        } finally {
            if ($before === null) {
                unset($this->actors[$userId]);
            } else {
                $this->actors[$userId] = $before;
            }
        }
    }

    /**
     * Is this user being deleted right now, inside this transaction, and by whom ('self', 'admin', 'sweep')? null = no delete is settling him.
     * wallet.record_forfeit asks this to refuse a record that is not made at a delete.
     */
    public function deletingUser(int $userId): ?string
    {
        foreach (array_reverse($this->settling) as $run) {
            if ($run['subject'] === 'user' && $run['id'] === $userId) {
                return $run['actor'];
            }
        }

        return null;
    }

    /**
     * the user's next settling round (1 for a row that does not exist: nothing to key). The increment is the first statement on the row: it takes the
     * row's lock at once, so a second delete or a payout waits for this transaction, and two runs can never read the same number.
     */
    private function takeRound(int $userId): int
    {
        DB::table('users')->where('id', $userId)->increment('forfeit_round');

        return (int) (DB::table('users')->where('id', $userId)->value('forfeit_round') ?? 1);
    }

    /**
     * the feature that owns an entity of this subject says when one is gone (an agency row deleted, a BD account removed): the base cannot know.
     * A late settling of that feature (late()) opens only for an entity this answers true for.
     */
    public function gone(string $feature, string $subject, callable $isGone): void
    {
        if (! in_array($subject, self::SUBJECTS, true)) {
            throw new \InvalidArgumentException("not a subject of account settling: {$subject}");
        }
        $this->owns($feature);
        if (isset($this->gone["{$feature}/{$subject}"])) {
            throw new \LogicException("feature '{$feature}' already registered gone() for '{$subject}': a checker is not overwritten");
        }
        $this->gone["{$feature}/{$subject}"] = \Closure::fromCallable($isGone);
    }

    /**
     * the feature argument of register(), gone() and late() is not free text: when the code that calls lives in a module (the file, or else the class, of the
     * caller), the argument must be the feature that owns that module. Code of the base (and of the tests) has no owner and may name any.
     */
    private function owns(string $feature): void
    {
        // no map of the features (it failed to build at boot, or no feature is installed): no code can be told from the base's, so nobody may act for a feature
        if (\App\Support\FeatureSwitch::manifests() === []) {
            throw new \LogicException('the map of the features is empty: nothing can register, settle or open a late settling for a feature');
        }
        $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12);
        foreach ($frames as $i => $frame) {
            if (($frame['class'] ?? null) === self::class && ($frames[$i + 1]['class'] ?? null) !== self::class) {
                // the file of the call: the frame of the registry's own function has none when an internal function called it (call_user_func, array_map), so the
                // nearest frame outward that has a file is the code that asked
                $file = null;
                for ($j = $i; $j < count($frames); $j++) {
                    if (isset($frames[$j]['file'])) {
                        $file = $frames[$j]['file'];
                        break;
                    }
                }
                $owner = $file !== null ? \App\Support\FeatureSwitch::ownerOfFile($file) : null;
                $class = $frames[$i + 1]['class'] ?? null;
                $owner ??= is_string($class) ? \App\Support\FeatureSwitch::ownerOfClass($class) : null;
                // a file of a module folder the map does not know (a module the registry did not load) is not the base's either
                if ($owner === null && $file !== null && str_starts_with(str_replace(chr(92), '/', $file), str_replace(chr(92), '/', base_path('Modules')) . '/')) {
                    throw new \LogicException('the code of a module the feature map does not know cannot act for a feature');
                }
                if ($owner !== null && $owner !== $feature) {
                    throw new \LogicException("the code of feature '{$owner}' cannot act for feature '{$feature}'");
                }

                return;
            }
        }
    }

    /**
     * A LATE settling: runs $fn in a context (subject, id, actor 'late', round, feature = $feature) for an entity that is already gone, inside a transaction.
     * Opened by the feature that owns the entity, only when it registered gone() for the subject and that answers true for this id; otherwise it throws.
     * A user needs no checker (a deleted or removed row is gone). A late context has no round counter of its own for an agency or a BD (round 1): the
     * line of a late credit is keyed by what identifies that credit.
     *
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public function late(string $feature, string $subject, int $id, callable $fn): mixed
    {
        if (! in_array($subject, self::SUBJECTS, true)) {
            throw new \InvalidArgumentException("not a subject of account settling: {$subject}");
        }
        $this->owns($feature);
        $check = null;
        if ($subject !== 'user') {
            $check = $this->gone["{$feature}/{$subject}"] ?? null;
            if ($check === null) {
                throw new \LogicException("feature '{$feature}' registered no gone() for '{$subject}': it cannot open a late settling");
            }
        }
        $depth = count($this->settling) + 1;
        try {
            return DB::transaction(function () use ($feature, $subject, $id, $fn, $check) {
                // the user's row is locked first (the round takes it), and "gone" is read AFTER that, with a locking read: a restore that came in between has
                // finished and the row is live again (or it waits for this transaction). The owner's checker for an agency or a BD runs inside the transaction too.
                $round = $subject === 'user' ? $this->takeRound($id) : 1;
                if ($subject === 'user') {
                    $row = DB::table('users')->where('id', $id)->lockForUpdate()->first(['deleted_at']);
                    $gone = $row === null || $row->deleted_at !== null;
                } else {
                    $gone = (bool) $check($id);
                }
                if (! $gone) {
                    throw new \LogicException("the {$subject} #{$id} is not gone: nothing is settled late for a live account");
                }
                $this->settling[] = ['subject' => $subject, 'id' => $id, 'actor' => 'late', 'round' => $round, 'feature' => $feature];

                return $fn();
            });
        } finally {
            array_splice($this->settling, $depth - 1);
        }
    }
    /** the delete being settled right now (the innermost run, any subject), or null: the question for a guard that accepts a record made at a delete: ['subject', 'id', 'actor', 'round', 'feature'] */
    public function current(): ?array
    {
        return $this->settling === [] ? null : $this->settling[array_key_last($this->settling)];
    }

    /**
     * settles every registered balance of one entity inside one transaction (the caller's, or its own when there is none)
     *
     * @return list<array<string,mixed>> what the settlers did, each row with its feature
     * @throws AccountForfeitRefused
     */
    public function run(string $subject, int $id): array
    {
        // the same entity is already being settled (a BD's delete runs the settlers, and the panel account delete inside it asks again): once is enough
        foreach ($this->settling as $open) {
            if ($open['subject'] === $subject && $open['id'] === $id) {
                return [];
            }
        }
        $done = [];
        $actor = $subject === 'user' ? ($this->actors[$id] ?? 'admin') : 'admin';
        // a feature that declared balances and is installed here, with no settler registered: the delete waits (its module is not loaded)
        if ($this->missing($subject) !== []) {
            \Illuminate\Support\Facades\Log::error('account settling refused: a feature that keeps balances has no settler', ['subject' => $subject, 'id' => $id, 'features' => $this->missing($subject)]);
            throw AccountForfeitRefused::because();
        }
        $depth = count($this->settling) + 1;
        try {
            DB::transaction(function () use ($subject, $id, $actor, $depth, &$done) {
                // the user row is held while the settlers run (a second delete, a payout, waits for this one) and takes the next round
                $round = $subject === 'user' ? $this->takeRound($id) : 1;
                $this->settling[] = ['subject' => $subject, 'id' => $id, 'actor' => $actor, 'round' => $round, 'feature' => null];
                $at = array_key_last($this->settling);
                foreach ($this->ordered($subject) as $s) {
                    $this->settling[$at]['feature'] = $s['feature'];
                    try {
                        $rows = ($s['handler'])($id, $actor);
                    } finally {
                        $this->settling[$at]['feature'] = null;
                    }
                    if (! is_array($rows)) {
                        throw new \UnexpectedValueException("settler {$s['feature']}/{$subject} must return a list");
                    }
                    foreach ($rows as $row) {
                        $done[] = ['feature' => $s['feature']] + (array) $row;
                    }
                }
            });
        } catch (AccountForfeitRefused $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('account settling failed, the delete is refused', ['subject' => $subject, 'id' => $id, 'error' => $e->getMessage()]);
            throw AccountForfeitRefused::because($e);
        } finally {
            array_splice($this->settling, $depth - 1);
        }

        return $done;
    }
}
