<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Encore\Admin\Form;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A panel form writes its plain fields before the saved() hooks run; a hook that refuses the save used to leave the name
 * written (half-saved form). The refused save must leave NOTHING behind, and an accepted one must still save.
 */
class AtomicPanelFormSaveTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        foreach (['json422' => fn () => response()->json(['code' => 'refused'], 422),
                  'backErrors' => fn () => back()->withInput()->withErrors(['x' => 'no']),
                  'accept' => fn () => null,
                  'boom' => function () { throw new \RuntimeException('hook blew up'); }] as $name => $hook) {
            Route::middleware('web')->put('/_atomic-form/' . $name . '/{id}', function ($id) use ($hook) {
                $form = new Form(new User());
                $form->text('name');
                $form->saved($hook);

                return $form->update($id);
            });
        }
    }

    private function submit(string $door, User $u, string $name)
    {
        return $this->put2("/_atomic-form/$door/{$u->id}", $name);
    }

    private function put2(string $uri, string $name)
    {
        return $this->withHeaders(['Accept' => 'application/json'])->put($uri, ['name' => $name]);
    }

    private function nameOf(User $u): string
    {
        return (string) \DB::table('users')->where('id', $u->id)->value('name');
    }

    public function test_a_refused_json_save_keeps_the_old_name(): void
    {
        $u = User::factory()->create(['name' => 'Old Name']);

        $this->submit('json422', $u, 'New Name')->assertStatus(422);

        $this->assertSame('Old Name', $this->nameOf($u));
    }

    public function test_a_redirect_back_with_errors_keeps_the_old_name(): void
    {
        $u = User::factory()->create(['name' => 'Old Name']);

        $this->put2("/_atomic-form/backErrors/{$u->id}", 'New Name');

        $this->assertSame('Old Name', $this->nameOf($u));
    }

    public function test_a_hook_that_throws_keeps_the_old_name(): void
    {
        $u = User::factory()->create(['name' => 'Old Name']);

        $this->submit('boom', $u, 'New Name');

        $this->assertSame('Old Name', $this->nameOf($u));
    }

    public function test_an_accepted_save_still_saves(): void
    {
        $u = User::factory()->create(['name' => 'Old Name']);
        $level = \DB::transactionLevel();

        $this->submit('accept', $u, 'New Name');

        $this->assertSame('New Name', $this->nameOf($u));
        $this->assertSame($level, \DB::transactionLevel(), 'the form transaction was closed');
    }
}
