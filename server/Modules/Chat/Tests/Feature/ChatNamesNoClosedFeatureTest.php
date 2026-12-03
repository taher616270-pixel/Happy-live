<?php

namespace Modules\Chat\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * The chat and its add-ons (groups, channels, status, customer service) name no feature that is not theirs: no voice room, live, gift,
 * agency, family, game or CP. A feature that wants something in a conversation adds it through a slot or a card type of its own.
 * An exception is a line that means something else with the same letters, and it is written here with the reason.
 */
final class ChatNamesNoClosedFeatureTest extends TestCase
{
    private const MODULES = ['Chat', 'ChatGroups', 'ChatChannels', 'ChatStories', 'CustomerService'];

    private const SKIP_PATH = '#/(Tests|Database/Migrations|vendor)/|CHANGELOG\.md$|signature\.json$|migrations\.inventory\.json$#';

    private const ENGLISH = '/\b(voice[_ -]?rooms?|invite_room|sendRoomInvite|send_room_invite|in_room|room_owner_id|enter my room|live|gifts?|agency|agencies|family|families|games?|cp)\b/i';

    private const ARABIC = '/(?<![\p{Arabic}])(ال)?(غرفتي|الغرفه|غرفة صوتية|الغرف الصوتية|لايف|البث المباشر|بث مباشر|هدية|هدايا|وكالة|وكالات|الوكالات|عائلة|عائلات|العائلة|العائلات|لعبة|ألعاب|الألعاب)(?![\p{Arabic}])/u';

    /**
     * path => the words it may keep, with the reason.
     * Support/ChatGiftPlace.php is the one file of the chat that names the gifts: it registers the conversation as the place a gift can be sent at
     * (`gift_place.chat`, the gifts' own contract) and writes the card of the payment; the rest of the chat calls it and says no "gift".
     * ChatStories, CustomerService: "live" is the English adjective (a story not yet expired, a conversation followed live), not the feature.
     * The portal Send Notification form of CustomerService draws the audiences agencies, families, BDs and shipping agencies already; they are
     * drawn only when the feature registered the audience. The forms move into the features that own them (deferred-to-closed-features-2026-11-04.md,
     * section "chat"); until then the controller and its texts are the one place that may name them.
     */
    private const ALLOWED = [
        '#^Modules/Chat/Support/ChatGiftPlace\.php$#'                                      => '/^gifts?$/i',
        '#^Modules/ChatStories/#'                                                          => '/^live$/i',
        '#^Modules/CustomerService/#'                                                      => '/^live$/i',
        '#^Modules/CustomerService/Admin/Controllers/Portal/PortalOfficialMessagesController\.php$#' => '/^(agency|agencies|family|families)$/i',
        '#^Modules/CustomerService/Resources/lang/(ar|en)\.json$#'                          => '/^(agency|agencies|family|families|الوكالات|وكالة|العائلات|العائلة)$/iu',
    ];

    public function test_the_chat_and_its_add_ons_name_no_feature_that_is_not_theirs(): void
    {
        $root = dirname(__DIR__, 4);
        $hits = [];
        foreach (self::MODULES as $module) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/Modules/' . $module, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                $rel = substr($path, strlen(str_replace('\\', '/', $root)) + 1);
                if (! $file->isFile() || preg_match(self::SKIP_PATH, '/' . $rel) || ! preg_match('/\.(php|json|md|blade\.php)$/', $rel)) {
                    continue;
                }
                foreach (file($path) as $n => $line) {
                    if ((preg_match(self::ENGLISH, $line, $m) || preg_match(self::ARABIC, $line, $m)) && ! $this->allowed($rel, $line, $m[0])) {
                        $hits[] = $rel . ':' . ($n + 1) . ' [' . $m[0] . '] ' . trim(mb_substr($line, 0, 110));
                    }
                }
            }
        }

        $this->assertSame([], $hits, "the chat names a feature that is not its own:\n" . implode("\n", $hits));
    }

    private function allowed(string $rel, string $line, string $word): bool
    {
        foreach (self::ALLOWED as $path => $words) {
            if (preg_match($path, $rel) && preg_match($words, $word)) {
                return true;
            }
        }

        return false;
    }
}
