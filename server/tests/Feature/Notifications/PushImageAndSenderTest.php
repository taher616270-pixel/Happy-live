<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Services\Notifications\FirebaseNotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The picture of an official message reaches the phone: FCM v1 reads it from notification.image and android.notification.image,
 * for the single-device send and for the queued multi-device job alike; a relative url would make FCM refuse the whole message.
 */
final class PushImageAndSenderTest extends TestCase
{
    use DatabaseTransactions;

    public function test_an_absolute_image_is_on_both_places(): void
    {
        $payload = FirebaseNotificationService::withImage(['token' => 't', 'notification' => ['title' => 'a']], ['image' => 'https://x.test/storage/images/a.png']);

        $this->assertSame('https://x.test/storage/images/a.png', $payload['notification']['image']);
        $this->assertSame('https://x.test/storage/images/a.png', $payload['android']['notification']['image']);
    }

    public function test_an_svg_image_never_goes_out(): void
    {
        foreach (['https://x.test/img/brand-placeholder.svg', 'https://x.test/a.SVG?v=2'] as $url) {
            $payload = FirebaseNotificationService::withImage(['notification' => ['title' => 'a']], ['image' => $url]);
            $this->assertNotSame($url, $payload['notification']['image'] ?? null, $url);
            $this->assertStringEndsNotWith('.svg', strtolower((string) parse_url($payload['notification']['image'] ?? '', PHP_URL_PATH)), $url);
        }
    }

    public function test_a_png_whose_query_mentions_svg_still_goes_out(): void
    {
        $payload = FirebaseNotificationService::withImage(['notification' => ['title' => 'a']], ['image' => 'https://x.test/a.png?f=x.svg']);
        $this->assertSame('https://x.test/a.png?f=x.svg', $payload['notification']['image']);
    }

    public function test_a_relative_image_never_goes_out(): void
    {
        $payload = FirebaseNotificationService::withImage(['notification' => ['title' => 'a']], ['image' => 'images/a.png']);

        $image = $payload['notification']['image'] ?? null;
        $this->assertNotSame('images/a.png', $image);
        $this->assertTrue($image === null || str_starts_with($image, 'http'));
    }

    public function test_the_image_is_a_flat_data_key_of_the_push(): void
    {
        $this->assertSame(['image' => 'https://x.test/a.png'], FirebaseNotificationService::inboxKeys(['image' => 'https://x.test/a.png']));
        $this->assertSame([], FirebaseNotificationService::inboxKeys(['image' => null]));
    }

    public function test_the_queued_job_puts_the_image_on_the_android_block_too(): void
    {
        $src = (string) file_get_contents(base_path('app/Jobs/SendFirebaseNotificationJob.php'));

        $this->assertStringContainsString('FirebaseNotificationService::withImage($payload, $this->data)', $src);
    }
}
