<?php

declare(strict_types=1);

namespace Modules\Mall\Services;

use App\Models\User;
use App\Rewards\Contracts\RevocableKind;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RevokeOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureSwitch;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Modules\Mall\Support\Packs\PackGrant;

/**
 * The event-prize product as a reward kind: the pack writer the events and the couple prizes always used (addEvintsWareToUser). It is a kind of
 * its own, not the 'ware' kind with a flag, because the two writers do not give the same thing: the shop's writer stacks a product the user
 * already holds onto the one pack and puts it on when asked, this one writes a NEW pack row tagged with the event (so the event can take back
 * exactly its own rows), never stacks, never wears. Never picked on a form (no item screen), so it is not listed as a choice, but payable on every surface.
 */
final class EventWareKind implements RevocableKind
{
    public function key(): string
    {
        return 'event_ware';
    }

    public function label(): string
    {
        return (string) __('Event prize products');
    }

    public function available(): bool
    {
        return FeatureSwitch::isOn('mall');
    }

    public function offeredAt(string $surface): bool
    {
        return true;
    }

    public function isAmount(): bool
    {
        return false;
    }

    public function selectable(): ?array
    {
        return null;
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        if (! $this->available()) {
            return SkipReason::FeatureClosed;
        }

        $id = WareKind::productId($spec->target);

        return $id !== null && Ware::query()->whereKey($id)->exists() ? null : SkipReason::TargetMissing;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        if (($skip = $this->check($spec)) !== null) {
            return GrantOutcome::skipped($skip);
        }
        $ware = Ware::query()->find((int) WareKind::productId($spec->target));
        $user = User::query()->find($userId);
        if (! $ware || ! $user) {
            return GrantOutcome::skipped(SkipReason::TargetMissing);
        }

        // a duration of the product (null) reaches the writer as 0, which its own resolver reads as "the product's days"
        return app(PackGrant::class)->addEvintsWareToUser($user, $ware, $spec->duration->inDays() ?? 0, null, $origin->value())
            ? GrantOutcome::granted()
            : GrantOutcome::skipped(SkipReason::NoDuration);
    }

    /** takes back the rows this origin wrote (same tag, same user, same product and kind): a purchased copy of the product is never touched */
    public function revoke(int $userId, int|string|null $target, GrantOrigin $origin): RevokeOutcome
    {
        $id = is_int($target) || is_string($target) ? WareKind::productId($target) : null;
        $ware = $id === null ? null : Ware::query()->find($id);
        $user = $ware ? User::query()->find($userId) : null;
        if (! $ware || ! $user) {
            return RevokeOutcome::nothingToRevoke();
        }
        $rows = Pack::query()->where('receive_type', $origin->value())->where('user_id', $userId)->where('target_id', $ware->id)->where('type', $ware->type)->count();
        app(PackGrant::class)->removeEventsWareFromUser($user, $ware->id, $origin->value(), $ware->type);

        return RevokeOutcome::revoked($rows);
    }

    public function labels(array $targets): array
    {
        $ids = [];
        foreach ($targets as $target) {
            if (($id = is_int($target) || is_string($target) ? WareKind::productId($target) : null) !== null) {
                $ids[] = $id;
            }
        }
        $out = [];
        foreach ($ids === [] ? [] : Ware::query()->whereIn('id', $ids)->get() as $ware) {
            $out[$ware->id] = ['name' => $ware->name, ...WareKind::pictures($ware), 'preview' => $ware->show_img, 'type' => (int) $ware->type];
        }

        return $out;
    }
}
