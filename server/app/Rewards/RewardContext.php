<?php

declare(strict_types=1);

namespace App\Rewards;

use App\Services\Rewards\GrantOrigin;

/**
 * Everything a paying feature says about ONE call of {@see Rewards::give()} besides the items: the name of the payment (`key`), the
 * `receive_type` a kind writes (`origin`), who sends it and the message and picture a kind may show, whether one refusal undoes the whole
 * call (`atomic`) and which pack a ware lands in (`shop` or `event`).
 *
 * It is a {@see GrantOrigin}, so a kind written for the older contract (it takes a GrantOrigin and reads `value()`) works unchanged; a kind that
 * wants the rest asks {@see RewardContext::of()}.
 */
final class RewardContext implements GrantOrigin
{
    /** the kind tells the user itself (the only mode in this version: the engine sends nothing) */
    public const NOTIFY_KIND = 'kind';

    /** nobody tells the user */
    public const NOTIFY_NONE = 'none';

    public function __construct(
        public readonly ?string $key = null,
        public readonly ?string $origin = null,
        public readonly int|string|null $sender = null,
        public readonly ?string $message = null,
        public readonly ?string $image = null,
        public readonly string $notify = self::NOTIFY_KIND,
        public readonly bool $atomic = false,
        public readonly string $pack = 'shop',
        public readonly ?string $surface = null,
    ) {
        if (! in_array($notify, [self::NOTIFY_KIND, self::NOTIFY_NONE], true)) {
            throw new \InvalidArgumentException("not a notify mode: {$notify}");
        }
        if (! in_array($pack, ['shop', 'event'], true)) {
            throw new \InvalidArgumentException("not a pack: {$pack}");
        }
    }

    /** the origin a kind writes: the feature's own `receive_type`, else the surface's, else the surface itself */
    public function value(): string
    {
        return $this->origin ?? app(RewardSurfaces::class)->origin((string) $this->surface) ?? (string) $this->surface;
    }

    /** the reason the wallet logs a coin credit under: the surface's own, else the origin */
    public function coinReason(): string
    {
        return app(RewardSurfaces::class)->coinReason((string) $this->surface) ?? $this->value();
    }

    public function withSurface(string $surface): self
    {
        return new self($this->key, $this->origin, $this->sender, $this->message, $this->image, $this->notify, $this->atomic, $this->pack, $surface);
    }

    /** the context behind an origin a kind was handed (it may be wrapped with the name of one payment), or null for an origin of the older kind */
    public static function of(GrantOrigin $origin): ?self
    {
        if ($origin instanceof KeyedOrigin) {
            $origin = $origin->inner();
        }

        return $origin instanceof self ? $origin : null;
    }
}
