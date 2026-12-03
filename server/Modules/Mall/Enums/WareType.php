<?php

namespace Modules\Mall\Enums;

use Modules\Mall\Enums\WareKind;

/**
 * The one place that names a ware type / VIP privilege type (voice-room/meow-live-backend#710).
 *
 * The panel used to read these names from five places: vip_privileges.name (a row that held «VIP ??????» on the demo and
 * «مركبة» for the entrance), the ware_types arrays in WareController, WareTypes, VipPrivilegeController and
 * VipPrivilegeFormService. Every screen now asks label() and the approved vocabulary lives in the 20 lang files.
 */
enum WareType: int
{
    case Gemstone = 1;
    case CardScroll = 3;
    case AvatarFrame = 4;
    case ChatBubble = 5;
    case Entrance = 6;
    case Badge = 8;
    case KickProtection = 9;
    case VipIcon = 10;
    case Wabble = 12;
    case HideCountry = 13;
    case VipGifts = 14;
    case BanProtection = 15;
    case AnonymousEntry = 17;
    case ColoredName = 18;
    case HideProfileVisits = 19;
    case HideLastSeen = 20;
    case GifImage = 22;
    case ProfileFrame = 28;

    /** keys that existed before this enum (#693, #674): kept so no lang file carries the same word twice */
    private const LEGACY_KEYS = [];

    public function key(): string
    {
        return self::LEGACY_KEYS[$this->value] ?? 'ware_type_' . $this->value;
    }

    public function label(?string $locale = null): string
    {
        $key = $this->key();
        $line = __($key, [], $locale);

        // the words of some kinds ship with another feature: while it is not installed the kind is named by its case, never by its key
        return $line === $key ? \Illuminate\Support\Str::headline($this->name) : $line;
    }

    /** the name of a type in the panel's language, or $fallback for a type this enum does not know */
    public static function labelFor(int|string|null $type, ?string $fallback = null): string
    {
        $case = is_numeric($type) ? self::tryFrom((int) $type) : null;

        if ($case) {
            return $case->label();
        }

        return (string) ($fallback ?? $type);
    }

    /** @param int[]|null $only @return array<int,string> type => name, in type order */
    public static function options(?array $only = null): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            if ($only === null || in_array($case->value, $only, true)) {
                $out[$case->value] = $case->label();
            }
        }

        return $out;
    }

    /** behaviours are flags on a VIP level read from PrivilegeGate (#735); everything else is a thing the user wears */
    private const BEHAVIOURS = [9, 13, 14, 15, 17, 18, 19, 20, 22];

    public function kind(): WareKind
    {
        return in_array($this->value, self::BEHAVIOURS, true) ? WareKind::Behaviour : WareKind::Item;
    }

    /** @return int[] */
    public static function behaviourTypes(): array
    {
        return self::BEHAVIOURS;
    }
}
