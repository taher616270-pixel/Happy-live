<?php

namespace App\Repositories\Community;



use Illuminate\Database\Eloquent\Collection;

interface SearchRepositoryInterface
{
    public function saveSearchHistory(int $userId, string $keywords): void;
    public function userSearchHandV2(int $userId, string $keywords,array $blockedUserIds, int $page = 1);
    public function getNotifications(int $userId, int $type);

}
