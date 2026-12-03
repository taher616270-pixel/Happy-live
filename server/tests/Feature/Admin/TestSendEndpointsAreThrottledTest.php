<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The «send a test» buttons of Third Party (a test email, a test push) deliver to a destination the admin types. Without a limit the screen
 * is a mail cannon: five a minute, the sixth is refused with 429.
 */
final class TestSendEndpointsAreThrottledTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        View::share('errors', new ViewErrorBag());
        $this->logInPanelAdministrator();
        Mail::fake();
    }

    private function sixTimes(string $uri, array $body): array
    {
        $codes = [];
        for ($i = 0; $i < 6; $i++) {
            $codes[] = $this->post(admin_url($uri), $body)->getStatusCode();
        }

        return $codes;
    }

    public function test_the_sixth_test_email_in_a_minute_is_refused(): void
    {
        $codes = $this->sixTimes('mail-settings/test', ['test_to' => 'owner@example.test']);

        $this->assertNotContains(429, array_slice($codes, 0, 5), 'five test emails go through: ' . json_encode($codes));
        $this->assertSame(429, $codes[5], 'the sixth is refused: ' . json_encode($codes));
    }

}
