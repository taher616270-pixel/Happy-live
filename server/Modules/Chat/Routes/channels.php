<?php

use Illuminate\Support\Facades\Broadcast;

$chatPairMember = function ($user, $pair): bool {
    if (! preg_match('/^(\d+)_(\d+)$/', (string) $pair, $m)) {
        return false;
    }
    [$a, $b] = [(int) $m[1], (int) $m[2]];
    if ($a <= 0 || $b <= 0 || $a >= $b || ! in_array((int) $user->id, [$a, $b], true)) {
        return false;
    }

    return ! \App\Support\AccessGates::denies('dm.open', (int) $user->id, $a === (int) $user->id ? $b : $a);
};

Broadcast::channel('chat.dm.{pair}', function ($user, $pair) use ($chatPairMember) {
    if (! $chatPairMember($user, $pair)) {
        return false;
    }

    if (str_starts_with((string) request()->input('channel_name', ''), 'presence-') && \Modules\Chat\Support\ChatPrivacy::hidesLastSeen($user)) {
        return false;
    }

    return ['id' => (int) $user->id];
});

Broadcast::channel('chat.typing.{pair}', function ($user, $pair) use ($chatPairMember) {
    return $chatPairMember($user, $pair) ? ['id' => (int) $user->id] : false;
});
