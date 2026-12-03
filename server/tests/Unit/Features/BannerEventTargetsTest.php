<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Support\BannerEventTargets;
use PHPUnit\Framework\TestCase;

/**
 * The kinds of event a banner can open are announced by the features that own the page (BannerEventTargets::announce from their provider):
 * a base alone offers none, and nothing under app/, config/, routes/ or database/ announces one.
 */
final class BannerEventTargetsTest extends TestCase
{
    protected function setUp(): void
    {
        BannerEventTargets::flush();
    }

    protected function tearDown(): void
    {
        BannerEventTargets::flush();
    }

    public function test_a_base_alone_offers_no_kind_and_no_link(): void
    {
        $this->assertSame([], BannerEventTargets::labelKeys(BannerEventTargets::CAROUSEL));
        $this->assertSame([], BannerEventTargets::labelKeys(BannerEventTargets::SPLASH));
        $this->assertSame('', BannerEventTargets::urlFor('anything', (object) ['url' => 'https://example.test/x']));
        $this->assertFalse(BannerEventTargets::carriesPair('anything'));
    }

    public function test_a_kind_is_offered_only_on_the_surfaces_its_owner_named(): void
    {
        BannerEventTargets::announce('kind_a', 'owner_a', 'Kind A');
        BannerEventTargets::announce('kind_b', 'owner_a', 'Kind B', [BannerEventTargets::SPLASH]);
        BannerEventTargets::announce('kind_c', 'owner_a', 'Kind C', [BannerEventTargets::CAROUSEL, BannerEventTargets::SPLASH]);

        $this->assertSame(['kind_a', 'kind_c'], array_keys(BannerEventTargets::labelKeys(BannerEventTargets::CAROUSEL)));
        $this->assertSame(['kind_b', 'kind_c'], array_keys(BannerEventTargets::labelKeys(BannerEventTargets::SPLASH)));
    }

    public function test_the_link_is_the_banners_own_one_the_owners_closure_or_none(): void
    {
        BannerEventTargets::announce('own', 'owner_a', 'Own', url: BannerEventTargets::OWN_URL);
        BannerEventTargets::announce('built', 'owner_a', 'Built', url: fn (object $banner): string => 'https://example.test/' . $banner->id);
        BannerEventTargets::announce('none', 'owner_a', 'None');
        $banner = (object) ['id' => 7, 'url' => 'https://example.test/typed'];

        $this->assertSame('https://example.test/typed', BannerEventTargets::urlFor('own', $banner));
        $this->assertSame('https://example.test/7', BannerEventTargets::urlFor('built', $banner));
        $this->assertSame('', BannerEventTargets::urlFor('none', $banner));
        $this->assertSame('', BannerEventTargets::urlFor('nobody_announced_it', $banner), 'a banner kept for a kind that is gone has no link');
    }

    public function test_a_closure_that_answers_nothing_gives_an_empty_link(): void
    {
        BannerEventTargets::announce('built', 'owner_a', 'Built', url: fn (object $banner): ?string => null);

        $this->assertSame('', BannerEventTargets::urlFor('built', (object) ['url' => 'https://example.test/x']));
    }

    public function test_the_pair_flag_is_the_owners_word(): void
    {
        BannerEventTargets::announce('pair', 'owner_a', 'Pair', pair: true);
        BannerEventTargets::announce('single', 'owner_a', 'Single');

        $this->assertTrue(BannerEventTargets::carriesPair('pair'));
        $this->assertFalse(BannerEventTargets::carriesPair('single'));
    }

    public function test_the_same_owner_announcing_again_replaces_its_announcement(): void
    {
        BannerEventTargets::announce('kind_a', 'owner_a', 'Old', url: BannerEventTargets::OWN_URL);
        BannerEventTargets::announce('kind_a', 'owner_a', 'New');

        $this->assertSame('', BannerEventTargets::urlFor('kind_a', (object) ['url' => 'https://example.test/x']));
        $this->assertSame(['kind_a'], array_keys(BannerEventTargets::labelKeys(BannerEventTargets::CAROUSEL)));
    }

    public function test_another_owner_announcing_the_same_kind_is_refused_and_the_first_stays(): void
    {
        BannerEventTargets::announce('kind_a', 'owner_a', 'First', url: BannerEventTargets::OWN_URL);
        try {
            BannerEventTargets::announce('kind_a', 'owner_b', 'Stolen');
            $this->fail('a second owner must be refused');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('owner_a', $e->getMessage());
        }

        $this->assertSame('https://example.test/x', BannerEventTargets::urlFor('kind_a', (object) ['url' => 'https://example.test/x']));
    }

    /** @dataProvider badAnnouncements */
    public function test_a_wrong_announcement_is_refused(string $key, array $surfaces, string|\Closure|null $url): void
    {
        $this->expectException(\InvalidArgumentException::class);
        BannerEventTargets::announce($key, 'owner_a', 'Label', $surfaces, $url);
    }

    /** @return array<string, array{string, array, string|null}> */
    public static function badAnnouncements(): array
    {
        return [
            'capital' => ['Weekly', ['carousel'], null],
            'dash' => ['a-b', ['carousel'], null],
            'no surface' => ['kind_a', [], null],
            'unknown surface' => ['kind_a', ['rooms'], null],
            'a link that is a word' => ['kind_a', ['carousel'], 'somewhere'],
        ];
    }

    public function test_nothing_in_the_base_announces_a_kind(): void
    {
        $hits = [];
        foreach (['app', 'config', 'routes', 'database'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && $file->getExtension() === 'php' && ! str_ends_with(str_replace('\\', '/', $file->getPathname()), 'app/Support/BannerEventTargets.php')
                    && str_contains((string) file_get_contents($file->getPathname()), 'BannerEventTargets::announce(')) {
                    $hits[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $hits);
    }
}
