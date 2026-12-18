<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Contracts\GiftRooms;
use App\Contracts\StreamEngine;
use App\Contracts\StreamPkBattles;
use App\Events\UtdStreamWebhookReceived;
use App\Features\BaseCapabilities;
use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use App\Jobs\PushStreamDataJob;
use App\Support\StreamData;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * The parts the voice rooms and the live streams share (StreamEngine, StreamData, GiftRooms ...) are a base capability: `base:stream_engine@1`.
 * A feature that needs them writes it in `requires`, and a base that does not offer it refuses the install (a plan error) instead of the
 * feature failing at boot. "A base without it" is a BaseCapabilities with a table that has no `stream_engine` (or a lower level).
 */
final class BaseStreamEngineCapabilityTest extends TestCase
{
    use DatabaseTransactions;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/base-stream-engine-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        app()->setLocale('en');
    }

    protected function tearDown(): void
    {
        $this->rm($this->root);
        parent::tearDown();
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    /** @return array<string,array{0:string,1:string}> the two shapes that share the engine: a live-stream feature and a voice-rooms feature */
    public static function shapes(): array
    {
        return ['live stream' => ['JtLive', 'jtlive'], 'voice rooms' => ['JtRooms', 'jtrooms']];
    }

    private function feature(string $dir, string $slug, string $level): void
    {
        mkdir($this->root . "/Modules/{$dir}", 0777, true);
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
            'requires' => ['base:users@1', 'base:stream_engine@' . $level],
        ]));
        FeatureFixture::complete($this->root . "/Modules/{$dir}");
    }

    private function plan(string $slug, ?BaseCapabilities $base): array
    {
        return (new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, FirstPartyCatalogue::none(), null, $base))->plan($slug);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('shapes')]
    public function test_install_refuses_the_feature_on_a_base_that_has_no_stream_engine(string $dir, string $slug): void
    {
        $this->feature($dir, $slug, '1');

        $plan = $this->plan($slug, new BaseCapabilities(['users' => 1, 'notifier' => 2]));

        $this->assertSame(["The feature {$slug} needs stream_engine from the base, and this base has no such component. Update the base first."], $plan['errors']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('shapes')]
    public function test_install_refuses_a_level_the_base_does_not_reach(string $dir, string $slug): void
    {
        $this->feature($dir, $slug, '2');

        $plan = $this->plan($slug, null);

        $this->assertSame(["The feature {$slug} needs stream_engine at level 2 from the base, and this base has level 1. Update the base first."], $plan['errors']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('shapes')]
    public function test_install_accepts_the_feature_when_the_base_offers_stream_engine_1(string $dir, string $slug): void
    {
        $this->feature($dir, $slug, '1');

        $this->assertSame([], $this->plan($slug, new BaseCapabilities(['users' => 1, 'stream_engine' => 1]))['errors']);
        $this->assertSame([], $this->plan($slug, null)['errors'], 'the real table of this base offers it');
    }

    public function test_the_real_table_claims_level_1_and_every_part_of_it_exists(): void
    {
        $this->assertSame(1, (new BaseCapabilities())->level('stream_engine'));
        $this->assertSame(1, BaseCapabilities::LEVELS['stream_engine']);

        foreach ([StreamEngine::class, GiftRooms::class, StreamPkBattles::class, StreamData::class, PushStreamDataJob::class, UtdStreamWebhookReceived::class] as $part) {
            $this->assertTrue(class_exists($part) || interface_exists($part), "{$part} is part of stream_engine@1");
        }
    }
}
