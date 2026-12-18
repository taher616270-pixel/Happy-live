<?php

declare(strict_types=1);

namespace Tests\Feature\Streams;

use App\Contracts\GiftRooms;
use App\Contracts\StreamEngine;
use App\Contracts\StreamPkBattles;
use Tests\TestCase;

/** The base binds a Null answer to each shared port (bindIf: a feature that binds the real one wins, held by the provider's own source below), so a server with nobody behind a port never fails to resolve it. */
final class StreamPortsHaveANullAnswerTest extends TestCase
{
    public function test_the_base_binds_them_with_bindIf_so_a_feature_binding_wins(): void
    {
        $source = (string) file_get_contents(base_path('app/Providers/AppServiceProvider.php'));

        foreach (['StreamEngine' => 'NullStreamEngine', 'GiftRooms' => 'NullGiftRooms', 'StreamPkBattles' => 'NullStreamPkBattles'] as $port => $null) {
            $this->assertStringContainsString('$this->app->bindIf(\\App\\Contracts\\' . $port . '::class, \\App\\Support\\NullPorts\\' . $null . '::class);', $source);
        }
    }

    public function test_each_port_resolves_to_an_object_that_implements_it(): void
    {
        $this->assertInstanceOf(StreamEngine::class, app(StreamEngine::class));
        $this->assertInstanceOf(GiftRooms::class, app(GiftRooms::class));
        $this->assertInstanceOf(StreamPkBattles::class, app(StreamPkBattles::class));
    }
}
