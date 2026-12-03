<?php

namespace Modules\Chat\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The chat and its add-ons are built on Pusher Channels the official way and on nothing else: no Centrifugo word anywhere (the
 * CHANGELOGs are history and stay), none of the events the old double publishing used, no `chat.room` channel, no client
 * events sent from the server.
 */
final class ChatIsPusherOnlyTest extends TestCase
{
    /** @return iterable<string, string> path => content */
    private function files(): iterable
    {
        $root = dirname(__DIR__, 3);
        foreach (['Chat', 'ChatGroups'] as $module) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $module, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (! $f->isFile() || ! preg_match('/\.(php|md|json|blade\.php)$/', $f->getFilename())) {
                    continue;
                }
                if ($f->getFilename() === 'CHANGELOG.md' || $f->getFilename() === basename(__FILE__) || str_contains($f->getPathname(), DIRECTORY_SEPARATOR . 'Database' . DIRECTORY_SEPARATOR)) {
                    continue;
                }
                yield $f->getPathname() => (string) file_get_contents($f->getPathname());
            }
        }
    }

    public function test_the_word_centrifugo_does_not_appear(): void
    {
        $hits = [];
        foreach ($this->files() as $path => $content) {
            if (stripos($content, 'centrifug') !== false) {
                $hits[] = $path;
            }
        }
        $this->assertSame([], $hits);
    }

    public function test_the_old_double_publishing_is_gone(): void
    {
        foreach (['Chat', 'OpenChat', 'Conversation', 'ConversationUpdate', 'Chatupdate', 'UnreadMessageCounter'] as $event) {
            $this->assertFileDoesNotExist(dirname(__DIR__, 2) . '/Events/' . $event . '.php', $event);
        }
        foreach ($this->files() as $path => $content) {
            if (! str_ends_with($path, '.php') || str_contains($path, DIRECTORY_SEPARATOR . 'Tests' . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $this->assertStringNotContainsString('new OpenChat(', $content, $path);
            $this->assertStringNotContainsString("'chat.room.", $content, $path);
            $this->assertStringNotContainsString("'update-conversation-list'", $content, $path);
        }
    }

    public function test_the_conversation_publishes_on_the_encrypted_and_the_user_channels_only(): void
    {
        $channels = (string) file_get_contents(dirname(__DIR__, 2) . '/Support/ChatChannels.php');
        $this->assertStringContainsString('EncryptedPrivateChannel', $channels);
        $this->assertStringContainsString('PresenceChannel', $channels);
        $this->assertStringNotContainsString("new Channel(", $channels, 'no public channel');
    }

    public function test_a_group_message_is_one_encrypted_publication_not_a_copy_per_member(): void
    {
        $job = (string) file_get_contents(dirname(__DIR__, 3) . '/ChatGroups/Jobs/BroadcastGroupMessage.php');
        $this->assertStringContainsString('GroupChannels::messages', $job);
        $this->assertStringNotContainsString('getGroupMessageBloc', $job);
    }
}
