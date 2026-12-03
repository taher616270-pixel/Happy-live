<?php

namespace Modules\Chat\Support;

final class UsersByMessages
{
    public static function constrain(object $users, string $kind, ?string $status = null): void
    {
        $withStatus = fn ($q) => $status === null ? $q : $q->where('status', $status);

        match ($kind) {
            'today' => $users->whereHas('chatMessages', fn ($q) => $withStatus($q->whereDate('created_at', today()))),
            'month' => $users->whereHas('chatMessages', fn ($q) => $withStatus($q->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year))),
            'sent' => $users->has('chatMessages'),
            'never' => $users->doesntHave('chatMessages'),
            default => null,
        };
    }
}
