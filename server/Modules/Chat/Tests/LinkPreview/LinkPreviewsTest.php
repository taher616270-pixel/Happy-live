<?php

namespace Modules\Chat\Tests\LinkPreview;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Modules\Chat\Support\LinkPreview\LinkPreviews;
use Modules\Chat\Support\LinkPreview\PreviewImage;
use Modules\Chat\Tests\Support\FakeWeb;
use Tests\TestCase;

/** The card of a link: where the address is found, what the server opens for it, what is cached and limited, and what is stored of the picture. */
final class LinkPreviewsTest extends TestCase
{
    private FakeWeb $web;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $this->web = FakeWeb::install();
    }

    protected function tearDown(): void
    {
        FakeWeb::uninstall();
        parent::tearDown();
    }

    private function previews(): LinkPreviews
    {
        return app(LinkPreviews::class);
    }

    private function png(int $w = 40, int $h = 20): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    private function page(string $url = 'https://news.example.com/story', string $image = 'https://news.example.com/cover.png'): void
    {
        $this->web->page($url, '<head><meta property="og:title" content="Big story"><meta property="og:description" content="What happened"><meta property="og:image" content="' . $image . '"></head>');
        $this->web->routes[$image] = ['status' => 200, 'type' => 'image/png', 'body' => $this->png()];
    }

    public function test_the_first_address_in_a_text_is_found_without_the_punctuation_that_ends_a_sentence(): void
    {
        $this->assertSame('https://a.example.com/x?y=1', LinkPreviews::firstUrl('look https://a.example.com/x?y=1, and https://b.example.com'));
        $this->assertSame('https://a.example.com/x', LinkPreviews::firstUrl('(see https://a.example.com/x).'));
        $this->assertSame('https://a.example.com/x', LinkPreviews::firstUrl('شوف https://a.example.com/x،'));
        $this->assertSame('http://a.example.com', LinkPreviews::firstUrl('http://a.example.com'));
        $this->assertSame('https://www.example.com/page', LinkPreviews::firstUrl('go to www.example.com/page now'));
        $this->assertNull(LinkPreviews::firstUrl('no link here, just example.com'));
        $this->assertNull(LinkPreviews::firstUrl('mail me at a@www.example.com'));
        $this->assertNull(LinkPreviews::firstUrl('ftp://a.example.com/file javascript:alert(1)'));
    }

    public function test_a_page_gives_a_card_with_its_picture_stored_by_us_as_a_small_jpeg(): void
    {
        $this->page();

        $card = $this->previews()->preview('https://news.example.com/story', 1);

        $this->assertSame('Big story', $card['title']);
        $this->assertSame('What happened', $card['description']);
        $this->assertSame('news.example.com', $card['domain']);
        $this->assertSame('https://news.example.com/story', $card['url']);
        $this->assertStringStartsWith(PreviewImage::FOLDER . '/', $card['image']);
        $this->assertStringEndsNotWith('cover.png', $card['image'], 'the card does not point at the site picture');
        $stored = Storage::disk('public')->get($card['image']);
        $this->assertSame('image/jpeg', getimagesizefromstring($stored)['mime']);
    }

    public function test_a_wide_picture_is_made_smaller(): void
    {
        $this->page();
        $this->web->routes['https://news.example.com/cover.png']['body'] = $this->png(2000, 1000);

        $card = $this->previews()->preview('https://news.example.com/story', 1);

        $size = getimagesizefromstring(Storage::disk('public')->get($card['image']));
        $this->assertSame(PreviewImage::WIDTH, $size[0]);
        $this->assertSame(320, $size[1]);
    }

    public function test_the_second_ask_for_the_same_address_opens_nothing(): void
    {
        $this->page();
        $this->previews()->preview('https://news.example.com/story', 1);
        $opened = count($this->web->opened);

        $again = $this->previews()->preview('https://news.example.com/story', 2);

        $this->assertSame('Big story', $again['title']);
        $this->assertCount($opened, $this->web->opened, 'cached by address, for any person');
    }

    public function test_a_failure_is_cached_too_so_a_dead_address_is_not_hammered(): void
    {
        $this->assertNull($this->previews()->preview('https://dead.example.com/x', 1));
        $opened = count($this->web->opened);

        $this->assertNull($this->previews()->preview('https://dead.example.com/x', 1));
        $this->assertCount($opened, $this->web->opened);
    }

    public function test_fetches_over_the_network_are_limited_per_person_and_cached_ones_are_free(): void
    {
        RateLimiter::clear('chat-link-preview-fetch:7');
        for ($i = 0; $i < LinkPreviews::FETCHES_PER_MINUTE; $i++) {
            $this->web->page("https://s{$i}.example.com/", '<title>Site ' . $i . '</title>');
            $this->assertNotNull($this->previews()->preview("https://s{$i}.example.com/", 7), (string) $i);
        }
        $this->web->page('https://over.example.com/', '<title>One too many</title>');
        $opened = count($this->web->opened);

        $this->assertNull($this->previews()->preview('https://over.example.com/', 7), 'the person is over the limit: no card, nothing opened');
        $this->assertCount($opened, $this->web->opened);
        $this->assertNotNull($this->previews()->preview('https://s0.example.com/', 7), 'a card already cached costs nothing');
        $this->assertNotNull($this->previews()->preview('https://over.example.com/', 8), 'another person has their own count');
    }

    public function test_a_youtube_link_asks_the_oembed_endpoint_and_takes_the_thumbnail_through_the_same_guard(): void
    {
        $watch = 'https://www.youtube.com/watch?v=abc123';
        $oembed = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode($watch);
        $this->web->routes[$oembed] = ['status' => 200, 'type' => 'application/json', 'body' => json_encode([
            'title' => 'A video <b>title</b>', 'author_name' => 'Some channel', 'thumbnail_url' => 'https://i.ytimg.com/vi/abc123/hqdefault.jpg',
        ])];
        $this->web->routes['https://i.ytimg.com/vi/abc123/hqdefault.jpg'] = ['status' => 200, 'type' => 'image/jpeg', 'body' => $this->png()];

        $card = $this->previews()->preview($watch, 1);

        $this->assertSame('A video title', $card['title']);
        $this->assertSame('Some channel', $card['description']);
        $this->assertSame('youtube.com', $card['domain']);
        $this->assertNotNull($card['image']);
        $this->assertSame([$oembed, 'https://i.ytimg.com/vi/abc123/hqdefault.jpg'], $this->web->urls(), 'the video page itself is never opened');
    }

    public function test_a_youtube_thumbnail_on_a_private_host_gets_no_picture_but_the_card_stays(): void
    {
        $watch = 'https://youtu.be/abc123';
        $oembed = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode($watch);
        $this->web->routes[$oembed] = ['status' => 200, 'type' => 'application/json', 'body' => json_encode(['title' => 'Video', 'thumbnail_url' => 'http://169.254.169.254/latest/meta-data/'])];

        $card = $this->previews()->preview($watch, 1);

        $this->assertSame('Video', $card['title']);
        $this->assertNull($card['image']);
        $this->assertSame([$oembed], $this->web->urls());
    }

    public function test_a_picture_on_a_host_that_resolves_privately_is_not_fetched_and_the_card_has_no_picture(): void
    {
        $this->web->dns['internal-cdn.example.com'] = ['10.0.0.9'];
        $this->page('https://news.example.com/story', 'https://internal-cdn.example.com/cover.png');

        $card = $this->previews()->preview('https://news.example.com/story', 1);

        $this->assertSame('Big story', $card['title']);
        $this->assertNull($card['image']);
        $this->assertSame(['https://news.example.com/story'], $this->web->urls());
    }

    public function test_a_file_that_says_it_is_a_picture_but_is_not_one_is_never_kept(): void
    {
        $this->page();
        $this->web->routes['https://news.example.com/cover.png']['body'] = '<?php echo "not a picture"; ?>';

        $card = $this->previews()->preview('https://news.example.com/story', 1);

        $this->assertNull($card['image']);
        $this->assertSame([], Storage::disk('public')->allFiles(PreviewImage::FOLDER));
    }

    public function test_a_picture_of_another_content_type_or_over_the_size_is_not_taken(): void
    {
        $this->page();
        $this->web->routes['https://news.example.com/cover.png'] = ['status' => 200, 'type' => 'image/svg+xml', 'body' => '<svg onload="alert(1)"/>'];
        $this->assertNull($this->previews()->preview('https://news.example.com/story', 1)['image']);

        Cache::flush();
        $this->web->routes['https://news.example.com/cover.png'] = ['status' => 200, 'type' => 'image/png', 'body' => str_repeat('x', PreviewImage::MAX_BYTES + 10)];
        $this->assertNull($this->previews()->preview('https://news.example.com/story', 1)['image'], 'a picture over the size is cut, so it is refused whole');
    }

    public function test_a_picture_with_too_many_pixels_is_refused(): void
    {
        $this->assertNull(PreviewImage::asJpeg($this->png(6000, 5000)));
        $this->assertNotNull(PreviewImage::asJpeg($this->png(10, 10)));
        $this->assertNull(PreviewImage::asJpeg('GIF89a not really'));
    }

    public function test_the_payload_gives_the_apps_the_relative_picture_path_and_nothing_else(): void
    {
        $payload = LinkPreviews::payload(['url' => 'https://a.example.com/', 'title' => 'T', 'description' => 'D', 'image' => 'chat/link-previews/ab/x.jpg', 'domain' => 'a.example.com', 'secret' => 'no']);

        $this->assertSame(['url', 'title', 'description', 'image', 'domain'], array_keys($payload));
        $this->assertSame('chat/link-previews/ab/x.jpg', $payload['image']);
        $this->assertNull(LinkPreviews::payload(null));
        $this->assertNull(LinkPreviews::payload(['title' => 'no url']));
    }
}
