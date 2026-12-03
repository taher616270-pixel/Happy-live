<?php

namespace App\Http\Middleware;

use Closure;
use Encore\Admin\Form;
use Illuminate\Cache\Events\ForgettingKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;

/**
 * A panel form (Encore) writes the plain fields BEFORE its saved() hooks run, and a hook that refuses the save (422, or a
 * redirect back with errors) used to leave those fields written: a half-saved form. The form opens one transaction when
 * its saving phase starts (see begin()), and this middleware, which wraps the whole request, commits it when the request
 * was accepted and rolls the whole thing back when it was refused or blew up (the router turns an exception into a 500
 * before it reaches here, so a thrown hook is a refusal like any other). Hooks of any feature need no change.
 *
 * Two things the form transaction must respect:
 *  - A controller that wraps the save itself (DB::transaction(fn () => parent::store())) owns its transaction: the form opens
 *    none then, because a second one would be closed by the wrapper's own commit and leave the wrapper's level open, which the
 *    connection then rolls back (a successful save lost).
 *  - A Cache::forget() in a saved() hook runs before the commit, so a reader could re-fill the cache from the old row between
 *    the forget and the commit (ForgettingKey fires whether or not the key existed: a missing key is exactly the one a reader refills). Every key forgotten while the form transaction is open is forgotten again right after the commit.
 */
class AtomicPanelFormSave
{
    private const ATTRIBUTE = 'panel_form_save_tx';

    private const BASE = 'panel_form_save_base';

    private const FORGOTTEN = 'panel_form_save_forgotten';

    /** Registered once, at boot: every Form built from then on opens the transaction first thing in its saving phase. */
    public static function register(): void
    {
        Form::init(function (Form $form): void {
            $form->saving(static fn (Form $form) => self::begin($form));
        });

        Event::listen(ForgettingKey::class, static function (ForgettingKey $event): void {
            $request = request();
            if ($request->attributes->has(self::ATTRIBUTE)) {
                $seen = $request->attributes->get(self::FORGOTTEN, []);
                $seen[] = [$event->storeName, $event->key, $event->tags];
                $request->attributes->set(self::FORGOTTEN, $seen);
            }
        });
    }

    private static function begin(Form $form): void
    {
        $request = request();
        if ($request->attributes->has(self::ATTRIBUTE)) {
            return;
        }

        $connection = $form->model()->getConnection();
        $base = $request->attributes->get(self::BASE)[$connection->getName()] ?? 0;
        if ($connection->transactionLevel() > $base) {
            return;
        }

        $request->attributes->set(self::ATTRIBUTE, [$connection, $connection->transactionLevel()]);
        $connection->beginTransaction();
    }

    public function handle(Request $request, Closure $next): Response
    {
        // what is already open when the request starts (nothing in production; the test's own transaction in a test)
        $request->attributes->set(self::BASE, collect(DB::getConnections())->map(fn ($c) => $c->transactionLevel())->all());

        $response = $next($request);

        $open = $request->attributes->get(self::ATTRIBUTE);
        if ($open === null) {
            return $response;
        }
        $request->attributes->remove(self::ATTRIBUTE);

        [$connection, $level] = $open;
        if ($connection->transactionLevel() <= $level) {
            return $response;
        }

        if (self::refused($request, $response)) {
            $connection->rollBack($level);

            return $response;
        }

        while ($connection->transactionLevel() > $level) {
            $connection->commit();
        }
        foreach ($request->attributes->get(self::FORGOTTEN, []) as [$store, $key, $tags]) {
            $cache = Cache::store($store);
            ($tags ? $cache->tags($tags) : $cache)->forget($key);
        }

        return $response;
    }

    private static function refused(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() >= 400) {
            return true;
        }

        // back()->withErrors(...) / back()->with('error', ...) set during THIS request (not the previous one's leftovers)
        $session = $request->hasSession() ? $request->session() : null;
        $fresh = $session ? (array) $session->get('_flash.new', []) : [];

        return $response->isRedirection() && (in_array('errors', $fresh, true) || in_array('error', $fresh, true));
    }
}
