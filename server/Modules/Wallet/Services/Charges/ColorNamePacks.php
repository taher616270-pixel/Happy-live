<?php

namespace Modules\Wallet\Services\Charges;

use App\Support\UserPayload;

/**
 * "Does this user wear a coloured-name pack" (pack type 18, in use, not expired), which ChargePartyPresenter asks for every party of
 * every charge row it draws. Asked row by row it is one query a row; a screen that knows its page calls prefetch() once with the users on
 * it and the presenter's questions are answered from that one query. A user that was not prefetched is asked the way it always was, so
 * the answer never changes, only the number of queries.
 *
 * The answer comes from the part 'worn_item_flags' (subject: the user ids; context: the item type and whether it must be in use) that the
 * store registers; without a store nobody wears anything.
 *
 * Held on the request (not in a static): under Octane one worker serves many requests.
 */
final class ColorNamePacks
{
    private const KEY = 'charge_party.color_name_packs';

    /** the store's item type of the coloured name */
    private const TYPE = 18;

    /** @param  iterable<int|string|null>  $userIds */
    public static function prefetch(iterable $userIds): void
    {
        $ids = collect($userIds)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        if ($ids === []) {
            return;
        }

        $worn = self::wornFlags($ids);

        $known = request()->attributes->get(self::KEY, []);
        foreach ($ids as $id) {
            $known[$id] = $worn[$id] ?? false;
        }
        request()->attributes->set(self::KEY, $known);
    }

    /**
     * Prefetch for a page of Charge rows: every user a row names (as payer or payee) and the owner of every agency it carries.
     *
     * @param  iterable<\Modules\Wallet\Entities\Charge>  $charges
     */
    public static function prefetchForCharges(iterable $charges): void
    {
        $ids = [];
        foreach ($charges as $charge) {
            $ids[] = $charge->user_type === 'user' ? $charge->user_id : null;
            $ids[] = $charge->charger_type === 'user' ? $charge->charger_id : null;
            foreach (['senderAgency', 'senderShippingAgency', 'receiveragency', 'receiverAgency'] as $relation) {
                $ids[] = $charge->relationLoaded($relation) ? $charge->{$relation}?->app_owner_id : null;
            }
        }

        self::prefetch($ids);
    }

    public static function has($userId): bool
    {
        $known = request()->attributes->get(self::KEY, []);

        return $known[(int) $userId] ?? (self::wornFlags([(int) $userId], true)[(int) $userId] ?? false);
    }

    /** @param list<int> $ids @return array<int,bool> */
    private static function wornFlags(array $ids, bool $single = false): array
    {
        return UserPayload::value(null, 'worn_item_flags', $ids, array_fill_keys($ids, false), ['type' => self::TYPE, 'only_used' => true, 'single' => $single]);
    }
}
