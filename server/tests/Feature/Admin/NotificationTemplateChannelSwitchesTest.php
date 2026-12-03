<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\NotificationTemplate;
use App\Services\Notifications\NotificationTemplates;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Notifications > Notification Templates. The three switches (enabled, in the app, email) are columns of the LIST and save by themselves, one request
 * each; a mandatory event cannot lose its in-app channel or be switched off; a dialog and a staff event have no email switch. The edit page has no
 * switch: it is the text, with an email tab (subject, header, logo, message) for an event that can be emailed, the variables as chips and a live preview.
 */
class NotificationTemplateChannelSwitchesTest extends TestCase
{
    use \Tests\Concerns\PlantsASupportTypeEvent;

    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        View::share('errors', new ViewErrorBag());
        config(['app.name_en_from_env' => 'QA App', 'app.name_ar_from_env' => 'QA App', 'app.name_from_env' => 'QA App']);
        NotificationTemplates::plantBase();
        $this->plantSupportEvents();
        $this->loginAs(['*-' . uniqid()], '*');
    }

    /** a panel account that holds exactly these permission slugs (http_path of the first one is '*' when $path says so) */
    private function loginAs(array $slugs, string $path = ''): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-ntc-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-ntc', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $path === '*' ? $this->adminRoleId('administrator') : DB::table('admin_roles')->insertGetId(['name' => 'QA ntc ' . uniqid(), 'slug' => 'qa-ntc-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id') ?: DB::table('admin_permissions')->insertGetId([
                'name' => 'QA ' . $slug . uniqid(), 'slug' => $slug, 'http_method' => '', 'http_path' => $path, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        Cache::flush();
    }

    private function row(string $key): NotificationTemplate
    {
        return NotificationTemplate::query()->where('key', $key)->firstOrFail();
    }

    private function flip(NotificationTemplate $row, string $which, bool $on)
    {
        return $this->put('/admin/notification-templates/' . $row->id . '/switch/' . $which, ['enable' => $on ? 1 : 0], ['Accept' => 'application/json']);
    }

    public function test_every_switch_of_the_list_flips_its_own_value_and_nothing_else(): void
    {
        $row = $this->row('ticket_closed');
        $this->assertSame('in_app,email', $row->channels);
        $this->assertTrue($row->enabled);

        $this->flip($row, 'email', false)->assertOk()->assertJson(['status' => true]);
        $this->assertSame('in_app', $row->fresh()->channels);
        $this->assertTrue($row->fresh()->enabled);

        $this->flip($row, 'in_app', false)->assertOk();
        $this->assertSame('', $row->fresh()->channels);

        $this->flip($row, 'email', true)->assertOk();
        $this->flip($row, 'in_app', true)->assertOk();
        $this->assertSame('in_app,email', $row->fresh()->channels);

        $this->flip($row, 'enabled', false)->assertOk();
        $this->assertFalse($row->fresh()->enabled);
        $this->assertSame('in_app,email', $row->fresh()->channels, 'the enabled switch does not touch the channels');
        $this->flip($row, 'enabled', true)->assertOk();
        $this->assertTrue($row->fresh()->enabled);
    }

    public function test_a_mandatory_event_refuses_to_lose_its_in_app_channel_or_to_be_switched_off(): void
    {
        $row = $this->row('password_changed');
        $this->assertTrue($row->mandatory);

        $this->flip($row, 'in_app', false)->assertStatus(422)->assertJson(['status' => false]);
        $this->flip($row, 'enabled', false)->assertStatus(422)->assertJson(['status' => false]);
        $row = $row->fresh();
        $this->assertTrue($row->enabled);
        $this->assertContains('in_app', $row->channelList());

        $this->flip($row, 'email', false)->assertOk();
        $this->assertSame('in_app', $row->fresh()->channels, 'its email can be switched off');
    }

    public function test_a_dialog_and_a_staff_event_have_no_channel_to_switch(): void
    {
        $dialog = $this->row('session_replaced');
        $this->flip($dialog, 'email', true)->assertStatus(422);
        $this->flip($dialog, 'in_app', true)->assertStatus(422);
        $this->assertSame($dialog->channels, $dialog->fresh()->channels);

        $staff = $this->row('admin_ticket_new');
        $this->flip($staff, 'email', true)->assertStatus(422);
        $this->assertSame('panel', $staff->fresh()->channels);
        $this->flip($staff, 'enabled', false)->assertOk();
        $this->assertFalse($staff->fresh()->enabled, 'a staff event still has its enabled switch');
    }

    public function test_an_unknown_switch_is_not_a_route(): void
    {
        $this->flip($this->row('ticket_closed'), 'push', true)->assertNotFound();
    }

    public function test_an_account_without_the_edit_permission_cannot_flip_a_switch(): void
    {
        $row = $this->row('ticket_closed');
        $this->loginAs(['edit-widgets']);

        $this->flip($row, 'email', false)->assertForbidden();
        $this->assertSame('in_app,email', $row->fresh()->channels);
    }

    public function test_the_list_draws_the_three_switches_and_locks_what_cannot_change(): void
    {
        $page = $this->get('/admin/notification-templates')->assertOk()->getContent();
        $this->assertStringNotContainsString('notification_channel.', $page, 'no raw translation key reaches the screen');
        $closed = $this->row('ticket_closed');
        foreach (['enabled', 'in_app', 'email'] as $which) {
            $this->assertMatchesRegularExpression('#<input type="checkbox" data-ajax-toggle data-url="[^"]*/notification-templates/' . $closed->id . '/switch/' . $which . '"[^>]*checked#', $page, $which);
        }

        $mandatory = $this->row('password_changed');
        $this->assertMatchesRegularExpression('#switch/in_app"[^>]*checked disabled#', $this->cellOf($page, $mandatory->id, 'in_app'));
        $this->assertMatchesRegularExpression('#switch/enabled"[^>]*checked disabled#', $this->cellOf($page, $mandatory->id, 'enabled'));
        $this->assertStringNotContainsString(' disabled', $this->cellOf($page, $mandatory->id, 'email'), 'its email stays switchable');

        $dialog = $this->row('session_replaced');
        $this->assertStringNotContainsString('/' . $dialog->id . '/switch/email', $page, 'a dialog has no email switch');
        $this->assertStringNotContainsString('/' . $dialog->id . '/switch/in_app', $page);
        $this->assertStringContainsString('/' . $dialog->id . '/switch/enabled', $page);
    }

    private function cellOf(string $page, int $id, string $which): string
    {
        preg_match('#<label class="pnl-switch"[^>]*><input[^>]*/' . $id . '/switch/' . $which . '"[^>]*>#', $page, $m);
        $this->assertNotEmpty($m, "no $which switch for row $id");

        return $m[0];
    }

    public function test_the_edit_page_has_no_switch_and_an_email_tab_for_an_event_that_can_be_emailed(): void
    {
        $row = $this->row('ticket_closed');
        $edit = $this->get('/admin/notification-templates/' . $row->id . '/edit')->assertOk()->getContent();

        foreach (['channel_email', 'channel_in_app', 'name="enabled"'] as $gone) {
            $this->assertStringNotContainsString($gone, $edit, $gone . ' moved to the list');
        }
        foreach (['name="title"', 'name="body"', 'name="email_subject"', 'name="email_header"', 'name="email_logo"', 'name="email_body"', 'data-emailprev', 'data-var-chips'] as $present) {
            $this->assertStringContainsString($present, $edit, $present);
        }
        $this->assertStringContainsString('data-pane="nt-email"', $edit);
        foreach ($row->variableList() as $variable) {
            $this->assertStringContainsString('data-insert="{' . $variable . '}"', $edit, 'a chip for {' . $variable . '}');
        }
        $this->assertStringContainsString('multipart/form-data', $edit, 'the logo is uploaded with the form');
    }

    public function test_a_dialog_and_a_staff_event_have_no_email_tab(): void
    {
        $edit = $this->get('/admin/notification-templates/' . $this->row('session_replaced')->id . '/edit')->assertOk()->getContent();
        foreach (['name="email_subject"', 'data-emailprev', 'data-pane="nt-email"'] as $absent) {
            $this->assertStringNotContainsString($absent, $edit, $absent);
        }
        $this->assertStringContainsString(__('notification_channel.dialog'), $edit);

        $edit = $this->get('/admin/notification-templates/' . $this->row('admin_ticket_new')->id . '/edit?tab=panel')->assertOk()->getContent();
        $this->assertStringNotContainsString('name="email_subject"', $edit);
    }

    public function test_the_email_fields_are_saved_and_the_switches_are_left_alone(): void
    {
        $row = $this->row('ticket_closed');
        $this->flip($row, 'email', false);

        $this->put('/admin/notification-templates/' . $row->id, [
            'title' => $row->title, 'body' => $row->body,
            'email_subject' => 'Closed: {app}', 'email_header' => 'Done', 'email_body' => "Line one\nLine two",
        ])->assertRedirect()->assertSessionHasNoErrors();

        $fresh = $row->fresh();
        $this->assertSame(['Closed: {app}', 'Done', "Line one\nLine two"], [$fresh->email_subject, $fresh->email_header, $fresh->email_body]);
        $this->assertSame('in_app', $fresh->channels, 'saving the text does not touch a switch');
    }

    public function test_an_unknown_variable_in_an_email_field_is_refused(): void
    {
        $row = $this->row('ticket_closed');

        $this->put('/admin/notification-templates/' . $row->id, [
            'title' => $row->title, 'body' => $row->body, 'email_subject' => 'S', 'email_header' => '', 'email_body' => 'Hello {nobody}',
        ])->assertSessionHasErrors('email_body');
        $this->assertNotSame('Hello {nobody}', $row->fresh()->email_body);
    }

    public function test_email_text_posted_for_an_event_without_email_is_not_stored(): void
    {
        $row = $this->row('session_replaced');
        $before = $row->email_subject;

        $this->put('/admin/notification-templates/' . $row->id, [
            'title' => $row->title, 'body' => $row->body, 'email_subject' => 'Injected', 'email_body' => 'Injected',
        ])->assertRedirect();

        $this->assertSame($before, $row->fresh()->email_subject);
    }

    public function test_the_preview_fills_the_samples_and_escapes_the_text(): void
    {
        $row = $this->row('account_welcome');
        $this->assertContains('name', $row->variableList());

        $answer = $this->post('/admin/notification-templates/' . $row->id . '/email-preview', [
            'email_subject' => 'Hi {name} from {app}', 'email_header' => 'Welcome {name}', 'email_body' => "<script>alert(1)</script>\n{app} is ready",
        ], ['Accept' => 'application/json'])->assertOk()->json();

        $this->assertStringContainsString(__('notification_sample.name'), $answer['subject']);
        $this->assertStringNotContainsString('{name}', $answer['subject'] . $answer['html']);
        $this->assertStringContainsString('<h1', $answer['html']);
        $this->assertStringContainsString('Welcome ' . __('notification_sample.name'), $answer['html']);
        $this->assertStringNotContainsString('<script>', $answer['html'], 'the message is text, never markup');
        $this->assertStringContainsString('&lt;script&gt;', $answer['html']);
        $this->assertStringContainsString('<br', $answer['html'], 'a new line is a line break');
        $this->assertSame('Hi ' . __('notification_sample.name') . ' from ' . \App\Helpers\CustomNotification::appNameOrBrand(), $answer['subject']);
    }

    public function test_the_preview_is_not_offered_for_an_event_without_email_nor_to_an_account_that_cannot_edit(): void
    {
        $this->post('/admin/notification-templates/' . $this->row('session_replaced')->id . '/email-preview', [], ['Accept' => 'application/json'])->assertNotFound();

        $this->loginAs(['edit-widgets']);
        $this->post('/admin/notification-templates/' . $this->row('ticket_closed')->id . '/email-preview', [], ['Accept' => 'application/json'])->assertForbidden();
    }

    private function saveWith(NotificationTemplate $row, array $extra)
    {
        return $this->put('/admin/notification-templates/' . $row->id, array_merge([
            'title' => $row->title, 'body' => $row->body, 'email_subject' => 'S', 'email_header' => '', 'email_body' => 'B',
        ], $extra));
    }

    public function test_the_logo_upload_takes_a_small_png_and_refuses_an_svg_a_big_file_and_a_non_image(): void
    {
        Storage::fake('admin');
        $row = $this->row('ticket_closed');

        $this->saveWith($row, ['email_logo' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('email_logo');
        $this->saveWith($row, ['email_logo' => UploadedFile::fake()->image('big.png', 200, 200)->size(2048)])->assertSessionHasErrors('email_logo');
        $this->saveWith($row, ['email_logo' => UploadedFile::fake()->create('x.png', 5, 'text/html')])->assertSessionHasErrors('email_logo');
        $this->saveWith($row, ['email_logo' => UploadedFile::fake()->image('anim.gif', 20, 20)])->assertSessionHasErrors('email_logo');
        $this->assertEmpty($row->fresh()->email_logo);

        $this->saveWith($row, ['email_logo' => UploadedFile::fake()->image('ok.png', 60, 60)])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('notification-email-logos/', (string) $row->fresh()->email_logo);
    }

    public function test_the_email_subject_is_required_and_the_header_may_be_empty(): void
    {
        $row = $this->row('ticket_closed');

        $this->saveWith($row, ['email_subject' => ''])->assertSessionHasErrors('email_subject');
        $this->saveWith($row, ['email_header' => ''])->assertSessionHasNoErrors();
        $this->assertSame('', (string) $row->fresh()->email_header);
    }

    public function test_the_preview_reads_no_more_than_five_thousand_characters_of_a_field(): void
    {
        $row = $this->row('ticket_closed');

        $html = $this->post('/admin/notification-templates/' . $row->id . '/email-preview', [
            'email_subject' => 'S', 'email_header' => 'H', 'email_body' => str_repeat('a', 5000) . 'ZZZEND',
        ], ['Accept' => 'application/json'])->assertOk()->json('html');

        $this->assertStringNotContainsString('ZZZEND', $html);
        $this->assertStringContainsString(str_repeat('a', 5000), $html);
    }

    public function test_a_staff_event_never_keeps_email_text_posted_for_it(): void
    {
        $row = $this->row('admin_ticket_new');
        $before = [$row->email_subject, $row->email_header, $row->email_body, $row->email_logo];

        $this->put('/admin/notification-templates/' . $row->id . '?tab=panel', [
            'title' => $row->title, 'body' => $row->body, 'email_subject' => 'X', 'email_header' => 'X', 'email_body' => 'X',
        ])->assertRedirect();

        $fresh = $row->fresh();
        $this->assertSame($before, [$fresh->email_subject, $fresh->email_header, $fresh->email_body, $fresh->email_logo]);
    }

    public function test_the_preview_frame_can_be_measured_so_the_chosen_logo_can_be_shown_before_saving(): void
    {
        $edit = $this->get('/admin/notification-templates/' . $this->row('ticket_closed')->id . '/edit')->assertOk()->getContent();

        $this->assertStringContainsString('sandbox="allow-same-origin"', $edit, 'an empty sandbox hides the frame from the page script that puts the chosen logo in it');
        $this->assertStringNotContainsString('allow-scripts', $edit);
    }
}
