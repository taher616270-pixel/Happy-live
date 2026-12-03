<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Services\Social;

use App\Domain\Repositories\UserRepository;
use App\Domain\Services\AuthService;
use App\Models\User;

/**
 * Finding or creating the account of a verified platform id. Opening the session (the device guard of a NEW account, the ban, the api token)
 * stays the base's: AuthService / AccountSession.
 */
class SocialAccounts
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly UserRepository $users,
    ) {
    }

    /**
     * @param  array<string, mixed>  $fields  iso
     *
     * @throws \Throwable
     */
    public function findOrCreate(string $column, SocialIdentity $identity, array $fields): User
    {
        // BINARY: the column's collation ignores case, and a platform id that differs only by case is another person
        $existing = User::withTrashed()->whereRaw('BINARY ' . (new User)->getConnection()->getQueryGrammar()->wrap($column) . ' = ?', [$identity->id])->first();
        if ($existing) {
            return $this->auth->restoreDeleted($existing);
        }

        $name = $identity->name !== null && trim($identity->name) !== '' ? mb_substr(trim($identity->name), 0, 60) : 'user ' . random_int(1000, 9999);
        $email = $identity->email;
        if ($email && User::withTrashed()->where('email', $email)->exists()) {
            $email = null;
        }

        $data = [
            'name' => $name,
            'email' => $email,
            $column => $identity->id,
            'status' => true,
        ];
        $data = array_merge($data, \App\Support\UserPayload::extras(null, 'new_account_fields', ['iso' => $fields['iso'] ?? null]));

        $deviceToken = $this->auth->guardNewAccountDevice();
        if ($deviceToken !== null) {
            $data['device_token'] = $deviceToken;
        }

        return $this->users->create($data);
    }

    public function takenByAnother(string $column, int $userId, string $id): bool
    {
        return User::withTrashed()->where($column, $id)->where('id', '!=', $userId)->exists();
    }
}
