<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Domain\Repositories\UserRepository;
use App\Http\Controllers\Api\V1\EmailAuthController;
use App\Models\User;
use App\Services\Auth\EmailCodes;
use App\Support\UserPayload;
use App\Admin\Support\PanelSlots;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * An administrator adds an app user by email and password (and a name): the base's own fields only, under the rules a sign-up by email has
 * (a plain address that has no account yet - a deleted one counts -, a password of 8 or more characters stored hashed, the word filter on the
 * name). What a feature adds to a new account comes from the place `new_account_fields` (none installed: nothing). The caller checks the
 * administrator's permission.
 */
final class AdminCreatesUser
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    /**
     * @param  array<string,mixed>  $input  email, password, name?
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $validator = Validator::make($input, [
            'email' => EmailAuthController::emailRules(),
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);
        $validator->after(function ($validator) use ($input) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $email = EmailCodes::normalize((string) $input['email']);
            if (User::withTrashed()->where('email', $email)->exists()) {
                $validator->errors()->add('email', __('This email already has an account'));
            }
            $name = trim((string) ($input['name'] ?? ''));
            foreach ($name === '' ? [] : PanelSlots::all('text.check') as $check) {
                if (is_string($refusal = $check['refuses']($name))) {
                    $validator->errors()->add('name', $refusal);
                    break;
                }
            }
        });
        $validator->validate();

        $data = [
            'email' => EmailCodes::normalize((string) $input['email']),
            'password' => (string) $input['password'],
            'status' => 1,
        ];
        $name = trim((string) ($input['name'] ?? ''));
        if ($name !== '') {
            $data['name'] = $name;
        }
        $data = array_merge($data, UserPayload::extrasStrict(null, 'new_account_fields', []));

        return DB::transaction(function () use ($data) {
            $user = $this->users->create($data);
            $user->email_verified_at = now();
            $user->save();

            return $user;
        });
    }
}
