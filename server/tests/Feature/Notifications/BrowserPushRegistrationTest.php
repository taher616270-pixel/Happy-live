<?php

namespace Tests\Feature\Notifications;

use Tests\TestCase;

/**
 * The browser side of the panel bell (public/js/firebase-notification.js): it keeps one flag per tab that "this account's browser is registered", and
 * a sign-out forgets the browser on the server, so the flag must go with it or the next sign-in in the same tab would never register again.
 * And the country panel's own script must register on the panel service worker, since the old firebase-messaging-sw.js is gone.
 */
class BrowserPushRegistrationTest extends TestCase
{
    private function load(array $input): array
    {
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(['node', __DIR__ . '/js/push_register_harness.js', public_path('js/firebase-notification.js')], $descriptors, $pipes);
        $this->assertIsResource($process);
        fwrite($pipes[0], json_encode($input));
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        proc_close($process);
        $this->assertNotSame('', $stdout, $stderr);

        return json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_an_account_that_is_already_registered_in_this_tab_is_not_registered_again(): void
    {
        $this->assertSame(0, $this->load(['permission' => 'granted', 'synced' => '7', 'admin' => 7])['registered']);
        $this->assertSame(1, $this->load(['permission' => 'granted', 'synced' => null, 'admin' => 7])['registered']);
        $this->assertSame(1, $this->load(['permission' => 'granted', 'synced' => '8', 'admin' => 7])['registered'], 'another account in the same tab registers its own');
    }

    public function test_signing_out_clears_the_flag_so_the_next_sign_in_registers_again(): void
    {
        $out = $this->load(['permission' => 'granted', 'synced' => '7', 'admin' => 7, 'clickLogout' => true]);

        $this->assertNull($out['synced']);
        $this->assertSame(1, $out['registered'], 'the page after a sign-out in this tab registers the browser again');
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_the_country_script_registers_on_the_panel_service_worker(): void
    {
        $js = (string) file_get_contents(base_path('Modules/AdminPositions/Resources/public/js/country-firebase-notification.js'));

        $this->assertStringContainsString("register('/pwa-sw.js'", $js);
        $this->assertStringContainsString('serviceWorkerRegistration: registration', $js);
        $this->assertFileDoesNotExist(public_path('firebase-messaging-sw.js'));
    }
}
