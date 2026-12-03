<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Controllers\SafeHandleController;
use App\Admin\Support\UniqueViolationAsFieldError;
use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Actions\Action;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * A panel form checks its `unique` rules against what was typed, and a value is stored in its normal form (a feature's model hook writes a number
 * without its spaces, an address without its +tag): the second account typed the other way passed the rule, met the database's unique index and ended
 * in a 500 page. It is now the field's own error, worded by the framework's `unique` text in the panel's language, whichever column and whichever feature.
 *
 * The base has no such field of its own, so the test plays a feature's part: the model writes an address without its +tag, the form's rule compares
 * the typed one - the same shape as a phone number written without its spaces.
 */
final class UniqueViolationBecomesAFieldErrorTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private ?string $logFile = null;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        User::saving(function (User $user): void {
            if ($user->email !== null) {
                $user->email = preg_replace('/\+[^@]*(?=@)/', '', (string) $user->email);
            }
        });
    }

    protected function tearDown(): void
    {
        if ($this->logFile !== null) {
            $this->app['log']->forgetChannel('x_stack');
            $this->app['log']->forgetChannel('x_file');
            is_file($this->logFile) && unlink($this->logFile);
        }

        parent::tearDown();
    }

    private function administrator(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-uv-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    /** the unique violation the database raises when a second row takes a value of a unique column */
    private function violationOf(string $column, string $value): UniqueConstraintViolationException
    {
        User::factory()->create([$column => $value]);
        try {
            User::factory()->create([$column => $value]);
        } catch (UniqueConstraintViolationException $e) {
            return $e;
        }
        $this->fail("a second user with the same {$column} was stored: the column has no unique index in this schema");
    }

    private function panelWrite(array $input, string $url = '/admin/users', string $method = 'POST', array $server = []): Request
    {
        return Request::create($url, $method, $input, [], [], $server);
    }

    /** the request the panel's executor of actions receives for an action, made the request of the application the way the framework does */
    private function actionRequest(array $input): Request
    {
        $request = $this->panelWrite(array_merge(['_action' => 'Tests_Feature_Admin_TakesTheSameEmailTwiceAction'], $input), '/admin/_handle_action_');
        $this->app->instance('request', $request);

        return $request;
    }

    /**
     * The context of the one error line the log received, after checking that the line says nothing of the failed statement and of what was typed.
     * It is the only call: the framework's own report of the exception, which carries the statement, is stopped.
     *
     * @return array<string, mixed>
     */
    private function theOneErrorLine(): array
    {
        $line = null;
        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context = []) use (&$line): bool {
            $line = ['message' => $message, 'context' => $context];

            return true;
        });

        $text = json_encode($line);
        foreach (['insert into', 'SQLSTATE', 'dup@example.test', 'dup+x@example.test', 'typed@example.test', 'taken-twice@example.test'] as $private) {
            $this->assertStringNotContainsStringIgnoringCase($private, $text, 'the line carries neither the SQL nor a value that was written');
        }

        return $line['context'];
    }

    /**
     * What the log received when the exception was left to the framework: one error call, and it is the framework's own report, which names the
     * statement that failed - not the short line of a typed duplicate, which is an error call too and says nothing of the statement.
     */
    private function theFrameworksOwnReport(): void
    {
        Log::shouldHaveReceived('error')->once();
        Log::shouldHaveReceived('error')->withArgs(fn (string $message): bool => str_contains($message, 'SQLSTATE'))->once();
    }

    /**
     * The log of a client, for real: a channel that writes to a file and keeps what a client's LOG_LEVEL=error keeps. Log::spy() records the call and
     * not whether the line is written, so a warning passed every spy and was dropped by every client.
     */
    private function theLogOfAClient(): string
    {
        $this->logFile = storage_path('framework/testing/unique-violation-' . uniqid() . '.log');
        config([
            'logging.default' => 'x_stack',
            'logging.channels.x_stack' => ['driver' => 'stack', 'channels' => ['x_file'], 'ignore_exceptions' => false],
            'logging.channels.x_file' => ['driver' => 'single', 'path' => $this->logFile, 'level' => 'error'],
        ]);
        $this->app['log']->forgetChannel('x_stack');
        $this->app['log']->forgetChannel('x_file');

        return $this->logFile;
    }

    /** @return list<string> what the log file received, one string for each entry (the framework's own report spans many lines: it carries the stack) */
    private function entriesOf(string $file): array
    {
        return is_file($file) ? preg_split('/^(?=\[\d{4}-\d\d-\d\d )/m', (string) file_get_contents($file), -1, PREG_SPLIT_NO_EMPTY) : [];
    }

    // ------------------------------------------------------------ through the panel's own forms

    public function test_a_new_user_typed_with_another_spelling_of_a_taken_email_gets_the_field_error_not_a_500(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);
        $before = User::count();

        $res = $this->actingAs($this->administrator(), 'admin')->from('/admin/users/create')
            ->post('/admin/users', ['name' => 'Typed Twice', 'email' => 'taken+again@example.test', 'password' => 'secret-pass-1']);

        $res->assertRedirect('/admin/users/create');
        $res->assertSessionHasErrors('email');
        $this->assertSame($before, User::count(), 'nothing was written');
        $this->assertSame(1, User::where('email', 'taken@example.test')->count());
    }

    public function test_an_edit_to_another_spelling_of_a_taken_email_gets_the_field_error_and_changes_nothing(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);
        $me = User::factory()->create(['email' => 'mine@example.test', 'name' => 'Before']);

        $res = $this->actingAs($this->administrator(), 'admin')->from("/admin/users/{$me->id}/edit")
            ->put("/admin/users/{$me->id}", ['name' => 'After', 'email' => 'taken+again@example.test']);

        $res->assertRedirect("/admin/users/{$me->id}/edit");
        $res->assertSessionHasErrors('email');
        $this->assertSame(['mine@example.test', 'Before'], [$me->fresh()->email, $me->fresh()->name], 'nothing was written');
    }

    public function test_the_same_edit_sent_by_script_is_a_422_with_the_field_under_errors(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);
        $me = User::factory()->create(['email' => 'mine@example.test']);

        $res = $this->actingAs($this->administrator(), 'admin')
            ->putJson("/admin/users/{$me->id}", ['name' => 'After', 'email' => 'taken+again@example.test']);

        $res->assertStatus(422);
        $this->assertNotEmpty($res->json('errors.email.0'));
        $this->assertSame('mine@example.test', $me->fresh()->email);
    }

    // ------------------------------------------------------------ the words

    public function test_the_message_is_the_frameworks_taken_text_in_the_language_of_the_panel(): void
    {
        $violation = $this->violationOf('email', 'dup@example.test');
        $request = $this->panelWrite(['email' => 'dup+x@example.test']);

        app()->setLocale('en');
        $this->assertSame(['email' => ['The Email has already been taken.']], UniqueViolationAsFieldError::messages($violation, $request), 'the label the panel forms give the column');

        app()->setLocale('ar');
        $arabic = UniqueViolationAsFieldError::messages($violation, $request)['email'][0];
        $this->assertSame('البريد الإلكتروني تم أخذه بالفعل.', $arabic);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $arabic);
    }

    public function test_a_column_with_only_the_label_of_the_forms_is_named_by_it_in_both_languages(): void
    {
        // uid has no entry in validation.attributes, but the panel's forms label the field with the translation whose key is `uid`
        $violation = $this->violationOf('uid', '12345678');
        $request = $this->panelWrite(['uid' => '012345678']);

        app()->setLocale('en');
        $this->assertSame(['uid' => ['The '.__('uid').' has already been taken.']], UniqueViolationAsFieldError::messages($violation, $request));

        app()->setLocale('ar');
        $this->assertSame(['uid' => [__('uid').' تم أخذه بالفعل.']], UniqueViolationAsFieldError::messages($violation, $request));
    }

    public function test_a_column_the_language_has_no_word_for_is_read_as_words(): void
    {
        // firebase_uid has a unique index and no entry in validation.attributes
        $violation = $this->violationOf('firebase_uid', '11111111-1111-1111-1111-111111111111');

        app()->setLocale('en');
        $this->assertSame(['firebase_uid' => ['The firebase uid has already been taken.']], UniqueViolationAsFieldError::messages($violation, $this->panelWrite(['firebase_uid' => 'x'])));
    }

    // ------------------------------------------------------------ what is not the administrator's typing keeps its answer

    public function test_a_violation_in_a_column_the_request_did_not_carry_is_not_answered_as_a_field(): void
    {
        $violation = $this->violationOf('email', 'dup@example.test');

        $this->assertNull(UniqueViolationAsFieldError::messages($violation, $this->panelWrite(['name' => 'only a name'])));
    }

    public function test_a_read_request_is_not_answered_as_a_field(): void
    {
        $violation = $this->violationOf('email', 'dup@example.test');

        foreach (['GET', 'HEAD'] as $method) {
            $this->assertNull(UniqueViolationAsFieldError::messages($violation, $this->panelWrite(['email' => 'dup@example.test'], '/admin/users', $method)), "a {$method} is a read");
        }
    }

    public function test_the_key_is_found_by_the_name_mysql_8_gives_it_too(): void
    {
        // MariaDB words the violation "for key 'users_email_unique'", MySQL 8 "for key 'users.users_email_unique'" (table.index): the database of this run is
        // one of them, the client's may be the other, and the answer must be the same
        $mariadb = $this->violationOf('email', 'dup@example.test');
        $mysql8 = new UniqueConstraintViolationException(
            $mariadb->getConnectionName(),
            $mariadb->getSql(),
            $mariadb->getBindings(),
            new \PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'dup@example.test' for key 'users.users_email_unique'")
        );
        $this->assertStringContainsString("for key 'users.users_email_unique'", $mysql8->getMessage(), 'the shape of this test: the key is named with its table');
        $request = $this->panelWrite(['email' => 'dup+x@example.test']);

        app()->setLocale('en');
        $this->assertSame(['email' => ['The Email has already been taken.']], UniqueViolationAsFieldError::messages($mysql8, $request));
        $this->assertSame(UniqueViolationAsFieldError::messages($mariadb, $request), UniqueViolationAsFieldError::messages($mysql8, $request));
    }

    public function test_a_primary_key_is_not_answered_as_a_field_even_when_the_request_carries_it(): void
    {
        $first = User::factory()->create();
        try {
            User::factory()->make()->forceFill(['id' => $first->id])->save();
            $this->fail('a second user took the same id');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertNull(UniqueViolationAsFieldError::messages($e, $this->panelWrite(['id' => (string) $first->id])));
        }
    }

    public function test_a_failure_that_is_not_a_unique_violation_is_not_answered_as_a_field(): void
    {
        try {
            DB::select('select * from qa_no_such_table_for_this_test');
            $this->fail('the table exists');
        } catch (QueryException $e) {
            $this->assertNotInstanceOf(UniqueConstraintViolationException::class, $e);
            $this->assertNull(UniqueViolationAsFieldError::messages($e, $this->panelWrite(['email' => 'x@example.test'])));
        }
        $this->assertNull(UniqueViolationAsFieldError::messages(new \RuntimeException('Duplicate entry'), $this->panelWrite(['email' => 'x@example.test'])));
    }

    public function test_only_the_panel_gets_it_the_api_and_the_public_pages_keep_their_own_500(): void
    {
        $violation = $this->violationOf('email', 'dup@example.test');
        $handler = app(ExceptionHandler::class);
        $answer = fn (string $url) => $handler->render($this->panelWrite(['email' => 'dup+x@example.test'], $url, 'POST', ['HTTP_ACCEPT' => 'application/json']), $violation);

        $this->assertSame(422, $answer('/admin/users')->getStatusCode());
        $this->assertSame(500, $answer('/api/users')->getStatusCode());
        $this->assertSame(500, $answer('/deeplink')->getStatusCode());
    }

    // ------------------------------------------------------------ the log

    public function test_a_duplicate_the_form_answers_is_logged_as_the_short_line_not_with_its_statement_and_any_other_is_reported_in_full(): void
    {
        $violation = $this->violationOf('email', 'dup@example.test');
        Log::spy();

        $this->app->instance('request', $this->panelWrite(['email' => 'dup+x@example.test']));
        report($violation);
        $this->theOneErrorLine();

        // the same failure from a request that is not a typed duplicate of the panel is reported by the framework, with the statement that failed:
        // the second error call, and the only one of the two that names it (and shows the spy sees the calls of the framework's report)
        $this->app->instance('request', $this->panelWrite(['name' => 'only a name']));
        report($this->violationOf('email', 'other@example.test'));
        Log::shouldHaveReceived('error')->twice();
        Log::shouldHaveReceived('error')->withArgs(fn (string $message): bool => str_contains($message, 'SQLSTATE'))->once();
    }

    public function test_a_duplicate_the_form_answers_leaves_one_error_line_of_where_and_who_and_none_of_what_was_typed(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin, 'admin');
        Auth::shouldUse('web'); // actingAs made the panel's guard the default one: the line must name it, not read whichever guard is the default
        $violation = $this->violationOf('email', 'dup@example.test');
        Log::spy();

        $this->app->instance('request', $this->panelWrite(['email' => 'dup+x@example.test']));
        report($violation);

        $this->assertSame(
            ['table' => 'users', 'column' => 'email', 'path' => 'admin/users', 'action' => null, 'user_id' => $admin->id],
            $this->theOneErrorLine()
        );
        Log::shouldNotHaveReceived('warning');
    }

    public function test_the_name_of_the_action_is_cut_to_what_a_line_holds(): void
    {
        // every action of the panel posts to the same path: the name is what tells which one wrote. It is what the request says, so it is bounded.
        $violation = $this->violationOf('email', 'dup@example.test');
        Log::spy();

        $this->app->instance('request', $this->panelWrite(['email' => 'dup+x@example.test', '_action' => str_repeat('A', 300)]));
        report($violation);

        $this->assertSame(str_repeat('A', 200), $this->theOneErrorLine()['action']);
    }

    public function test_an_action_that_is_not_a_text_is_not_a_name(): void
    {
        $violation = $this->violationOf('email', 'dup@example.test');
        Log::spy();

        $this->app->instance('request', $this->panelWrite(['email' => 'dup+x@example.test', '_action' => ['not', 'a', 'name']]));
        report($violation);

        $this->assertNull($this->theOneErrorLine()['action']);
    }

    public function test_a_duplicate_an_action_meets_in_its_own_write_is_not_lost_from_the_log_when_the_operator_is_given_the_plain_toast(): void
    {
        // An action's form can have a field with the name of a unique column (BanUser's `uid`): the request carries it, so the handler would let the report of
        // the duplicate go. But handle() is run by SafeHandleController, which catches what it throws, reports it itself and answers a plain toast: the exception
        // never reaches render() and no field error ever comes out. The line is then the only trace there is of what the operator saw as "something went wrong".
        $admin = $this->administrator();
        $this->actingAs($admin, 'admin');
        Auth::shouldUse('web');
        Log::spy();

        $response = (new SafeHandleController())->handleAction($this->actionRequest(['email' => 'typed@example.test']));

        $toast = $response->getData(true);
        $this->assertFalse($toast['status'], 'the action did not work');
        $this->assertStringContainsString(e(__('api_responses.something_went_wrong')), json_encode($toast, JSON_UNESCAPED_UNICODE), 'the operator is told in the plain words, there is no field error to show');
        $this->assertSame(
            ['table' => 'users', 'column' => 'email', 'path' => 'admin/_handle_action_', 'action' => 'Tests_Feature_Admin_TakesTheSameEmailTwiceAction', 'user_id' => $admin->id],
            $this->theOneErrorLine()
        );
        Log::shouldNotHaveReceived('warning');
    }

    public function test_the_line_of_a_duplicate_an_action_meets_is_written_by_a_log_that_keeps_only_errors(): void
    {
        // Every client runs LOG_LEVEL=error (.env.example, Dockerfile-octana), which drops every level below it. The tests above see the call through a spy;
        // this one sees what a client's log file receives, for the same action: the line is the only trace of what the operator saw as "something went wrong".
        $admin = $this->administrator();
        $this->actingAs($admin, 'admin');
        Auth::shouldUse('web');
        $file = $this->theLogOfAClient();

        (new SafeHandleController())->handleAction($this->actionRequest(['email' => 'typed@example.test']));

        $entries = $this->entriesOf($file);
        $this->assertCount(1, $entries, 'the log of a client received one entry, and not the framework\'s own report with the statement and the stack');
        $line = rtrim($entries[0]);
        $this->assertStringNotContainsString("\n", $line, 'one line');
        foreach (['users', 'email', 'admin/_handle_action_', '"action":"Tests_Feature_Admin_TakesTheSameEmailTwiceAction"', '"user_id":' . $admin->id] as $says) {
            $this->assertStringContainsString($says, $line);
        }
        foreach (['insert into', 'SQLSTATE', 'typed@example.test', 'taken-twice@example.test'] as $private) {
            $this->assertStringNotContainsStringIgnoringCase($private, $line, 'the line carries neither the SQL nor a value that was written');
        }
    }

    public function test_the_same_action_with_a_request_that_does_not_carry_the_column_is_logged_as_an_error(): void
    {
        Log::spy();

        (new SafeHandleController())->handleAction($this->actionRequest(['name' => 'no email in this form']));

        $this->theFrameworksOwnReport();
        Log::shouldNotHaveReceived('warning');
    }

    public function test_a_duplicate_of_an_index_of_two_columns_is_not_taken_for_the_field_of_its_first_column_and_is_logged_as_an_error(): void
    {
        $user = User::factory()->create();
        $row = ['user_id' => $user->id, 'day' => '2026-11-04', 'platform' => 'android', 'created_at' => now()];
        DB::table('user_activity_days')->insert($row);
        try {
            DB::table('user_activity_days')->insert($row);
            $this->fail('the same user and day were stored twice: the table has no unique index on the two');
        } catch (UniqueConstraintViolationException $violation) {
        }

        $index = collect(Schema::getIndexes('user_activity_days'))->first(fn (array $i) => $i['name'] === 'user_activity_days_user_id_day_unique');
        $this->assertTrue($index['unique'] && ! $index['primary']);
        $this->assertSame(['user_id', 'day'], $index['columns'], 'the shape of this test: the violated index is one of two columns');

        // the request carries a field named like the first column, and it is not the user that is taken: it is the pair
        $request = $this->panelWrite(['user_id' => (string) $user->id, 'day' => '2026-11-04']);
        $this->assertNull(UniqueViolationAsFieldError::messages($violation, $request));

        Log::spy();
        $this->app->instance('request', $request);
        report($violation);
        $this->theFrameworksOwnReport();
        Log::shouldNotHaveReceived('warning');
    }

    public function test_a_duplicate_on_a_request_that_is_not_the_panels_is_reported_as_an_error_even_when_the_request_carries_the_column(): void
    {
        $violation = $this->violationOf('email', 'dup@example.test');
        Log::spy();

        // the same request body as a typed duplicate of the panel, to a public page
        $this->app->instance('request', $this->panelWrite(['email' => 'dup+x@example.test'], '/deeplink'));
        report($violation);

        $this->theFrameworksOwnReport();
        Log::shouldNotHaveReceived('warning');
    }
}

/** a panel action whose own write meets a unique index: the address is taken once, then taken again */
final class TakesTheSameEmailTwiceAction extends Action
{
    public function handle(Request $request)
    {
        User::factory()->create(['email' => 'taken-twice@example.test']);
        User::factory()->create(['email' => 'taken-twice@example.test']);
    }
}
