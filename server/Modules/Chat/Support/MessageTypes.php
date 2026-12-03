<?php

namespace Modules\Chat\Support;

use App\Admin\Support\PanelSlots;

/**
 * The kinds of message the chat itself knows (words, a picture, a video, a voice note, a file) and the place `chat.message_types` where a
 * feature that wants a kind of its own sends it: it registers the key and, if the body must have a shape, the Laravel rules the body ('message')
 * has to pass. A key nobody registered is refused, so the chat carries no other feature's kind of message.
 */
final class MessageTypes
{
    public const PLACE = 'chat.message_types';

    /** The kinds of the messaging itself: what the app sends (text, image, audio, video) and what the server stores for them. */
    public const CORE = ['message', 'text', 'image', 'img', 'gif', 'audio', 'voice', 'video', 'file', 'pdf'];

    /**
     * A feature's kind: its [key], the [feature] that owns it and the [rules] its body must pass (none: any words). A kind that is a share card
     * also gives its [share] wire: the body starts with [prefix], ends with the [end] word before the target id, and shows as the translated [label]
     * in a push or a list preview; the chat announces a sent share of it with the SharedToChats event.
     *
     * @param array{prefix: string, end: string, label: string}|null $share
     */
    public static function register(string $key, string $feature, array $rules = [], ?array $share = null): void
    {
        PanelSlots::register(self::PLACE, $key, $feature, ['rules' => $rules, 'share' => $share]);
    }

    /** @return array<string, array{prefix: string, end: string, label: string}> the share cards the installed features registered, by kind */
    public static function shares(): array
    {
        $out = [];
        foreach (PanelSlots::all(self::PLACE) as $key => $entry) {
            if (is_array($entry['share'] ?? null)) {
                $out[(string) $key] = $entry['share'];
            }
        }

        return $out;
    }

    /** @return list<string> every kind a send may name now: the core ones and the ones an installed feature registered */
    public static function accepted(): array
    {
        return array_values(array_unique(array_merge(self::CORE, array_keys(PanelSlots::all(self::PLACE)))));
    }

    /** The rules the body of a message of [key] must pass; empty for the core kinds and a kind registered without any. */
    public static function bodyRules(?string $key): array
    {
        if ($key === null || in_array($key, self::CORE, true)) {
            return [];
        }
        $entry = PanelSlots::get(self::PLACE, $key);

        return is_array($entry['rules'] ?? null) ? $entry['rules'] : [];
    }
}
