<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Encore\Admin\Form;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * NO DatabaseTransactions here on purpose: the request runs on a connection with no transaction open, as in production, and the
 * result is read from a SECOND connection (a save that was left open and rolled back at the end of the request is invisible to it).
 */
class AtomicPanelFormSaveOuterTransactionTest extends TestCase
{
    private ?User $user = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        config(['database.connections.second' => config('database.connections.' . config('database.default'))]);

        // a controller that wraps the save itself, like RolePortalTrait / CountryAccountsController / AgencyController
        Route::middleware('web')->put('/_atomic-outer/wrapped/{id}', function ($id) {
            $form = new Form(new User());
            $form->text('name');

            return DB::transaction(fn () => $form->update($id));
        });
        Route::middleware('web')->put('/_atomic-outer/wrapped-refused/{id}', function ($id) {
            $form = new Form(new User());
            $form->text('name');
            $form->saved(fn () => response()->json(['code' => 'refused'], 422));

            return DB::transaction(fn () => $form->update($id));
        });
        Route::middleware('web')->put('/_atomic-outer/plain/{id}', function ($id) {
            $form = new Form(new User());
            $form->text('name');
            $form->saved(function () {
                Cache::forget('atomic.outer.key');
                Cache::put('atomic.outer.key', 'stale-from-a-reader-before-the-commit', 60);
            });

            return $form->update($id);
        });
    }

    protected function tearDown(): void
    {
        if ($this->user) {
            DB::table('users')->where('id', $this->user->id)->delete();
        }
        Cache::forget('atomic.outer.key');
        parent::tearDown();
    }

    private function seeded(): User
    {
        return $this->user = User::factory()->create(['name' => 'Old Name']);
    }

    private function nameFromAnotherConnection(): string
    {
        DB::purge('second');

        return (string) DB::connection('second')->table('users')->where('id', $this->user->id)->value('name');
    }

    private function submitName(string $uri): void
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->withHeaders(['Accept' => 'application/json'])->put($uri, ['name' => 'New Name']);
    }

    public function test_a_save_the_controller_wrapped_in_its_own_transaction_is_not_lost(): void
    {
        $u = $this->seeded();

        $this->submitName("/_atomic-outer/wrapped/{$u->id}");

        $this->assertSame(0, DB::transactionLevel(), 'nothing is left open after the request');
        $this->assertSame('New Name', $this->nameFromAnotherConnection(), 'a second connection sees the saved name');
    }

    public function test_a_refused_save_inside_the_controllers_wrapper_is_still_a_response_the_wrapper_commits_so_the_form_must_not_have_hidden_it(): void
    {
        $u = $this->seeded();

        $this->submitName("/_atomic-outer/wrapped-refused/{$u->id}");

        $this->assertSame(0, DB::transactionLevel());
        // the wrapper owns this transaction and commits a returned response; the middleware must not leave a level open
        $this->assertSame('New Name', $this->nameFromAnotherConnection());
    }

    public function test_a_key_forgotten_in_a_saved_hook_is_forgotten_again_after_the_commit(): void
    {
        $u = $this->seeded();

        $this->submitName("/_atomic-outer/plain/{$u->id}");

        $this->assertSame('New Name', $this->nameFromAnotherConnection());
        $this->assertNull(Cache::get('atomic.outer.key'), 'a reader that refilled the key before the commit left the old value behind');
    }
}
