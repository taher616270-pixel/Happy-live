<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Services\Notifications\FirebaseNotificationService;
use App\Support\PanelColors;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A push the system draws itself (the app closed or in the background) paints its small icon with android.notification.color. The app used to
 * carry that colour as a constant; now the server sends it: the light look's primary of the six the panel owns, #RRGGBB, no alpha.
 */
final class PushColorTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.projectName' => 'qa-color']);
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
    }

    private function setPrimary(string $hex): void
    {
        $this->assertSame([], PanelColors::save(['primary' => $hex]), 'the panel took the colour');
    }

    /**
     * @param  list<array<string, mixed>>  $pushes  the data each single-device push is sent with
     * @return list<array<string, mixed>> the `message` of each push as FCM received it
     */
    private function sendAndCapture(array $pushes): array
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'm'], 200)]);
        foreach ($pushes as $i => $data) {
            FirebaseNotificationService::send_firebase_notification(['tok-color-' . $i . '-aaaaaaaa'], 'T', 'B', '', $data);
        }

        $messages = [];
        Http::assertSent(function (Request $request) use (&$messages) {
            $messages[] = $request->data()['message'] ?? [];

            return true;
        });
        $this->assertCount(count($pushes), $messages);

        return $messages;
    }

    public function test_the_color_is_the_light_primary_of_the_panel_as_six_hex_digits_without_alpha(): void
    {
        $this->setPrimary('#7B1FA2');

        $color = FirebaseNotificationService::notificationColor();

        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/D', $color);
        $this->assertSame(PanelColors::resolved()['light']['primary'], $color);
        $this->assertNotSame(PanelColors::resolved()['dark']['primary'], $color, 'the dark look has its own primary: the push takes the light one');
        $this->assertNotSame('#059669', $color, 'the colour the app used to carry as a constant');
    }

    public function test_the_single_device_push_carries_the_color_next_to_the_image_and_the_tag(): void
    {
        $this->setPrimary('#7B1FA2');

        [$message] = $this->sendAndCapture([['image' => 'https://x.test/storage/a.png', 'tag' => 'chat_user_9']]);

        $this->assertSame(PanelColors::resolved()['light']['primary'], $message['android']['notification']['color']);
        $this->assertSame('https://x.test/storage/a.png', $message['android']['notification']['image'], 'the picture is where it was');
        $this->assertSame('chat_user_9', $message['android']['notification']['tag'], 'the tag is where it was');
        $this->assertSame('T', $message['notification']['title']);
    }

    public function test_a_push_with_no_image_and_no_tag_still_carries_the_color(): void
    {
        $this->setPrimary('#7B1FA2');

        [$message] = $this->sendAndCapture([['x' => '1']]);

        $this->assertSame(PanelColors::resolved()['light']['primary'], $message['android']['notification']['color'] ?? null);
        $this->assertArrayNotHasKey('tag', $message['android']['notification']);
    }

    public function test_the_color_follows_the_panel_at_the_next_push(): void
    {
        $this->setPrimary('#7B1FA2');
        $first = FirebaseNotificationService::notificationColor();
        $this->setPrimary('#E64A19');
        $second = FirebaseNotificationService::notificationColor();

        $this->assertNotSame($first, $second, 'a change in the panel reaches the next push');
        [$message] = $this->sendAndCapture([['x' => '1']]);
        $this->assertSame($second, $message['android']['notification']['color']);
    }

    public function test_with_color_adds_only_the_color_and_keeps_what_the_payload_has(): void
    {
        $payload = ['token' => 't', 'android' => ['notification' => ['image' => 'i', 'tag' => 'g']]];

        $this->assertSame(
            ['token' => 't', 'android' => ['notification' => ['image' => 'i', 'tag' => 'g', 'color' => '#112233']]],
            FirebaseNotificationService::withColor($payload, '#112233'),
        );
        $this->assertSame(['android' => ['notification' => ['color' => '#112233']]], FirebaseNotificationService::withColor([], '#112233'));
    }

    public function test_the_queued_multi_device_job_reads_the_color_once_and_puts_it_on_every_payload(): void
    {
        // the job sends through its own Guzzle client, which a test cannot stand in for: its source is what is checked (as PushTagTest does for the tag)
        $src = (string) file_get_contents(base_path('app/Jobs/SendFirebaseNotificationJob.php'));

        $this->assertSame(1, substr_count($src, 'FirebaseNotificationService::notificationColor()'));
        $this->assertStringContainsString('FirebaseNotificationService::withColor($payload, $color)', $src);
        $this->assertLessThan(strpos($src, 'foreach ($users as $user)'), strpos($src, 'FirebaseNotificationService::notificationColor()'), 'read before the loop over the devices, not once per device');
        $this->assertLessThan(strpos($src, "'json' => ['message' => \$payload]"), strpos($src, 'FirebaseNotificationService::withColor($payload, $color)'), 'put on the payload before it is sent');
    }
}
