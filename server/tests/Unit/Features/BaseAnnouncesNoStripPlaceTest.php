<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Support\StripPlaces;
use PHPUnit\Framework\TestCase;

/**
 * A banner shows in the list pages that installed features announce (StripPlaces::announce from their provider). The base owns no such page:
 * a base alone answers no place, and nothing under app/, config/, routes/ or database/ announces one.
 */
final class BaseAnnouncesNoStripPlaceTest extends TestCase
{
    protected function setUp(): void
    {
        StripPlaces::flush();
    }

    protected function tearDown(): void
    {
        StripPlaces::flush();
    }

    /** @return array<string, array{owner: string, label: string, country: bool}> */
    private function kept(): array
    {
        return (new \ReflectionProperty(StripPlaces::class, 'places'))->getValue();
    }

    public function test_a_base_alone_answers_no_place(): void
    {
        $this->assertSame([], StripPlaces::ids());
        $this->assertNull(StripPlaces::countryPlace());
    }

    public function test_a_place_exists_only_after_a_feature_announces_it_and_the_country_one_is_the_one_that_says_so(): void
    {
        StripPlaces::announce('first', 'owner_a', 'First');
        StripPlaces::announce('second', 'owner_a', 'Second', country: true);

        $this->assertSame(['first', 'second'], StripPlaces::ids());
        $this->assertSame('second', StripPlaces::countryPlace());
    }

    public function test_nothing_in_the_base_announces_a_place(): void
    {
        $hits = [];
        foreach (['app', 'config', 'routes', 'database'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && $file->getExtension() === 'php' && ! str_ends_with(str_replace('\\', '/', $file->getPathname()), 'app/Support/StripPlaces.php')
                    && str_contains((string) file_get_contents($file->getPathname()), 'StripPlaces::announce(')) {
                    $hits[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $hits);
    }

    public function test_a_second_country_place_is_refused(): void
    {
        StripPlaces::announce('first', 'owner_a', 'First', country: true);

        $this->expectException(\LogicException::class);
        StripPlaces::announce('second', 'owner_b', 'Second', country: true);
    }

    public function test_a_second_country_place_leaves_the_first_one_as_it_was(): void
    {
        StripPlaces::announce('first', 'owner_a', 'First', country: true);
        try {
            StripPlaces::announce('second', 'owner_a', 'Second', country: true);
        } catch (\LogicException) {
        }

        $this->assertSame(['first'], StripPlaces::ids());
        $this->assertSame('first', StripPlaces::countryPlace());
    }

    public function test_the_same_owner_announcing_again_replaces_its_announcement(): void
    {
        StripPlaces::announce('first', 'owner_a', 'Old label', country: true);
        StripPlaces::announce('first', 'owner_a', 'New label');
        StripPlaces::announce('other', 'owner_a', 'Other', country: true);

        $this->assertSame(['first', 'other'], StripPlaces::ids());
        $this->assertSame('other', StripPlaces::countryPlace(), 'the replaced one no longer says it is the country one');
    }

    public function test_the_same_owner_announcing_the_country_place_again_is_not_a_second_one(): void
    {
        StripPlaces::announce('first', 'owner_a', 'First', country: true);
        StripPlaces::announce('first', 'owner_a', 'First again', country: true);

        $this->assertSame('first', StripPlaces::countryPlace());
        $this->assertSame('First again', $this->kept()['first']['label']);
    }

    public function test_another_owner_announcing_the_same_id_is_refused_and_the_first_stays(): void
    {
        StripPlaces::announce('first', 'owner_a', 'First');
        try {
            StripPlaces::announce('first', 'owner_b', 'Stolen');
            $this->fail('a second owner must be refused');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('owner_a', $e->getMessage());
        }

        $this->assertSame(['owner_a', 'First'], [$this->kept()['first']['owner'], $this->kept()['first']['label']]);
    }

    /** @dataProvider badIds */
    public function test_an_id_that_is_not_a_lowercase_word_is_refused(string $id): void
    {
        $this->expectException(\InvalidArgumentException::class);
        StripPlaces::announce($id, 'owner_a', 'Label');
    }

    /** @return array<string, array{string}> */
    public static function badIds(): array
    {
        return ['empty' => [''], 'capital' => ['Rooms'], 'starts with a digit' => ['1list'], 'dash' => ['a-b'], 'space' => ['a b'], 'newline at the end' => ["list
"], 'dot' => ['a.b']];
    }
}
