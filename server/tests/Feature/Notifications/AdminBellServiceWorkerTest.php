<?php

namespace Tests\Feature\Notifications;

use Tests\TestCase;

/**
 * The panel's service worker (public/pwa-sw.js) is the half of the bell that runs while the browser is closed: it must draw the system
 * notification only when no page of the panel is in front, hand the message to every open page, keep a bell-only message off the screen, open
 * the notification on a click and never open a foreign address, and it must still cache nothing. Run in node with a fake worker scope.
 */
class AdminBellServiceWorkerTest extends TestCase
{
    private function runWorker(array $scenarios): array
    {
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(['node', __DIR__ . '/js/pwa_sw_harness.js', public_path('pwa-sw.js')], $descriptors, $pipes);
        $this->assertIsResource($process, 'node must be available to run the worker harness');
        fwrite($pipes[0], json_encode($scenarios));
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        proc_close($process);
        $this->assertNotSame('', $stdout, $stderr);

        return json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
    }

    private function bell(array $extra = []): array
    {
        return $extra + ['kind' => 'admin_bell', 'id' => '41', 'type' => 'qa', 'title' => 'T', 'message' => 'B', 'url' => '/admin/notifications/41', 'silent' => '0'];
    }

    public function test_the_worker_draws_the_notification_only_when_no_page_is_in_front(): void
    {
        $page = fn (string $state) => [['url' => 'https://panel.example.test/admin/', 'visibilityState' => $state]];
        $out = $this->runWorker([
            ['name' => 'closed', 'event' => 'push', 'data' => $this->bell(), 'pages' => []],
            ['name' => 'hidden', 'event' => 'push', 'data' => $this->bell(), 'pages' => $page('hidden')],
            ['name' => 'front', 'event' => 'push', 'data' => $this->bell(), 'pages' => $page('visible')],
            ['name' => 'silent', 'event' => 'push', 'data' => $this->bell(['silent' => '1']), 'pages' => []],
            ['name' => 'other', 'event' => 'push', 'data' => ['kind' => 'something_else', 'title' => 'x'], 'pages' => $page('visible')],
            ['name' => 'corrupt', 'event' => 'push', 'raw' => 'not json', 'pages' => []],
        ]);

        $this->assertSame([], $out['closed']['posted']);
        $this->assertCount(1, $out['closed']['shown']);
        $this->assertSame('T', $out['closed']['shown'][0]['title']);
        $this->assertSame('B', $out['closed']['shown'][0]['options']['body']);
        $this->assertSame('/admin/notifications/41', $out['closed']['shown'][0]['options']['data']['url']);

        $this->assertTrue($out['hidden']['posted'][0]['notification']['quiet'], 'a page in the background only moves its dot');
        $this->assertCount(1, $out['hidden']['shown'], 'and the system notification is drawn');

        $this->assertFalse($out['front']['posted'][0]['notification']['quiet'], 'the page in front rings and shows its toast');
        $this->assertSame('41', $out['front']['posted'][0]['notification']['id']);
        $this->assertSame([], $out['front']['shown'], 'no system notification over a page that is in front');

        $this->assertSame([], $out['silent']['shown'], 'a bell-only message draws nothing');
        $this->assertSame([], $out['other']['shown']);
        $this->assertSame([], $out['other']['posted'], 'a push of another kind is not the bell');
        $this->assertSame([], $out['corrupt']['shown']);
        $this->assertArrayNotHasKey('error', $out['corrupt']);
    }

    public function test_a_click_opens_the_notification_on_the_panels_own_origin_only(): void
    {
        $open = [['url' => 'https://panel.example.test/admin/users', 'visibilityState' => 'hidden']];
        $out = $this->runWorker([
            ['name' => 'no-page', 'event' => 'notificationclick', 'notificationData' => ['url' => '/admin/notifications/41'], 'pages' => []],
            ['name' => 'page-open', 'event' => 'notificationclick', 'notificationData' => ['url' => '/admin/notifications/41'], 'pages' => $open],
            ['name' => 'foreign', 'event' => 'notificationclick', 'notificationData' => ['url' => 'https://evil.example.test/x'], 'pages' => []],
            ['name' => 'empty', 'event' => 'notificationclick', 'notificationData' => ['url' => ''], 'pages' => []],
        ]);

        $this->assertSame(['https://panel.example.test/admin/notifications/41'], $out['no-page']['opened']);
        $this->assertSame(1, $out['no-page']['closed']);
        $this->assertSame(['https://panel.example.test/admin/notifications/41'], $out['page-open']['navigated'], 'an open panel page is reused');
        $this->assertSame([], $out['page-open']['opened']);
        $this->assertSame([], $out['foreign']['opened'], 'an address on another origin opens nothing');
        $this->assertSame([], $out['foreign']['navigated']);
        $this->assertSame([], $out['empty']['opened']);
    }

    public function test_the_worker_caches_nothing(): void
    {
        $source = (string) file_get_contents(public_path('pwa-sw.js'));

        $this->assertStringNotContainsString('caches.open', $source);
        $this->assertStringNotContainsString("addEventListener('fetch'", $source);
    }
    public function test_a_push_with_a_notification_block_is_drawn_whatever_page_is_open_and_its_click_opens_click_action(): void
    {
        $front = [['url' => 'https://panel.example.test/country/', 'visibilityState' => 'visible']];
        $out = $this->runWorker([
            ['name' => 'closed', 'event' => 'push', 'message' => ['notification' => ['title' => 'Country', 'body' => 'Body'], 'data' => ['click_action' => '/country/notifications/9']], 'pages' => []],
            ['name' => 'front', 'event' => 'push', 'message' => ['notification' => ['title' => 'Country', 'body' => 'Body'], 'data' => ['click_action' => '/country/notifications/9']], 'pages' => $front],
            ['name' => 'no-title', 'event' => 'push', 'message' => ['notification' => ['body' => 'x']], 'pages' => []],
        ]);

        foreach (['closed', 'front'] as $name) {
            $this->assertCount(1, $out[$name]['shown'], $name);
            $this->assertSame('Country', $out[$name]['shown'][0]['title']);
            $this->assertSame('/country/notifications/9', $out[$name]['shown'][0]['options']['data']['url']);
        }
        $this->assertSame([], $out['no-title']['shown']);
    }

}
