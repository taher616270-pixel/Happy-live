<?php

namespace Modules\Live\Tests\Feature;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Nwidart\Modules\Facades\Module;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * The broadcast and its add-ons talk to the app over UTD Stream. Pusher is not theirs: the one thing they push is the invitation of the
 * team PK (and its answer) on the invited person's own private channel, `user.{id}`. A public channel, a presence channel or a channel of
 * their own would carry the data of a stream (a hidden one too) to anybody who guesses the name.
 *
 * Two ways in are closed: a channel registered with the broadcaster (every registered pattern is another feature's), and a source of
 * the four modules that names a channel (scanned below).
 */
class LiveHasNoPusherChannelsTest extends TestCase
{
    private const ALLOWED = ['/^user\.\{[a-zA-Z]+\}$/', '/^status-user\.\{[a-zA-Z]+\}$/', '/^chat\./', '/^channels\./', '/^groups\./', '/^country\.notifications\./'];

    private const MODULES = ['Live', 'LivePk', 'LiveBeauty', 'TaskStream'];

    /** the only two events of the four modules that open a channel: the invitation and its answer, to the invited person's own channel */
    private const OWN_CHANNEL_EVENTS = [
        'Modules/TaskStream/Events/TaskStreamInvitation.php',
        'Modules/TaskStream/Events/TaskStreamRespondInvitation.php',
    ];

    public function test_the_four_modules_are_switched_on_here(): void
    {
        foreach (self::MODULES as $module) {
            $found = Module::find($module);
            $this->assertNotNull($found, "{$module} is not on disk");
            $this->assertTrue($found->isEnabled(), "{$module} is off in this run (modules_statuses.json): the checks below would pass with nothing registered");
        }
    }

    public function test_every_registered_channel_belongs_to_another_feature(): void
    {
        $driver = app(BroadcastManager::class)->connection();
        $this->assertInstanceOf(Broadcaster::class, $driver);

        foreach (array_keys($driver->getChannels()->all()) as $pattern) {
            $allowed = false;
            foreach (self::ALLOWED as $rule) {
                $allowed = $allowed || preg_match($rule, $pattern) === 1;
            }
            $this->assertTrue($allowed, "channel '{$pattern}' is registered and belongs to no feature but UTD Stream or the allow-list");
        }
    }

    public function test_the_four_modules_have_no_channel_file(): void
    {
        foreach (self::MODULES as $module) {
            $this->assertFileDoesNotExist(base_path("Modules/{$module}/Routes/channels.php"));
        }
    }

    public function test_no_source_names_a_channel_but_the_two_private_invitations(): void
    {
        $hits = [];
        $seen = [];
        foreach (self::MODULES as $module) {
            $root = base_path("Modules/{$module}");
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/')) {
                    continue;
                }
                $source = (string) file_get_contents($path);
                $relative = substr($path, strlen(str_replace('\\', '/', base_path())) + 1);
                if (in_array($relative, self::OWN_CHANNEL_EVENTS, true)) {
                    $seen[] = $relative;
                    $this->assertSame(1, preg_match_all('/new\s+\\\\?(?:Illuminate\\\\Broadcasting\\\\)?\w*Channel\s*\(/', $source), "{$relative} opens one channel");
                    $this->assertMatchesRegularExpression("/new\\s+\\\\?(?:Illuminate\\\\Broadcasting\\\\)?PrivateChannel\\('user\\.' \\. \\\$this->targetUserId\\)/", $source, "{$relative} opens only the invited person's own private channel");

                    continue;
                }
                // a channel opened by name, an event that broadcasts, the channel registry, the app-wide ticker (a public channel of the gifts) or a direct
                // call to the broadcaster: none is the business of a stream
                if (preg_match('/new\s+\\\\?(?:Illuminate\\\\Broadcasting\\\\)?(?:Private|Presence|Encrypted)?Channel\s*\(|implements\s+[^{]*ShouldBroadcast|Broadcast::channel\s*\(|event\s*\(\s*new\s+\\\\?(?:[A-Za-z0-9_\\\\]*\\\\)?\w*Ticker\s*\(|Broadcast::connection\s*\(|->broadcast\s*\(|\bbroadcast\s*\(\s*new\b/', $source) === 1) {
                    $hits[] = $relative;
                }
            }
        }

        $this->assertSame([], $hits, 'the broadcast (or an add-on) opens a channel; it talks to the app over UTD Stream');
        $this->assertEqualsCanonicalizing(self::OWN_CHANNEL_EVENTS, $seen, 'the allow-list names an event that is not on disk any more');
    }
}
