<?php

declare(strict_types=1);

namespace Modules\Profile\Uid\Providers;

use App\Models\User;
use App\Admin\Support\PanelSlots;
use App\Support\Identity\IdentityMethods;
use App\Support\UserPayload;
use Encore\Admin\Form;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rule;
use Modules\Profile\Uid\Services\UidGenerator;
use Modules\Profile\Uid\Services\UidIdentity;

/**
 * The UID of the profile: the public number of a person, stored in the existing `users.uid` column. What it plugs into the
 * base: the user payload part `uid` (the base asks it for the number a person is born with; without it the base knows the ID only), the
 * identity method `uid` (what is shown, what a typed number finds), and the draw of the number when an account is made.
 */
class UserUidServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // the number a person is born with (null for an account that has none): the base's own number is the ID
        UserPayload::register('uid', 'profile', fn ($user) => ($uid = $user?->getAttributes()['uid'] ?? null) !== null && $uid !== '' ? (string) $uid : null);

        IdentityMethods::register(new UidIdentity(), 'profile');

        // always server-generated, whatever a client sent
        User::creating(function (User $user): void {
            $user->uid = UidGenerator::draw();
        });
        $this->registerPanelPlaces();
    }

    /** The UID field of the admin user forms and of the quick edit of a user: the base's forms hold the ID only. */
    private function registerPanelPlaces(): void
    {
        $sold = function ($attribute, $value, $fail): void {
            if (app(\App\Contracts\DisplayId::class)->isSoldNumber((string) $value)) {
                $fail(__('You cannot use this special ID'));
            }
        };

        // the line under the ID where the panel shows who a person is (the profile head, the cards of a list): the base knows the ID only
        PanelSlots::register('profile.identity', 'uid', 'profile', [
            'label' => fn (): string => __('UID'),
            'value' => fn (User $user): ?string => ($uid = $user->getAttributes()['uid'] ?? null) !== null && $uid !== '' ? (string) $uid : null,
            'order' => 10,
            'screens' => ['profile', 'portal-profile', 'card'],
            'preload' => fn ($query) => \App\Support\UserColumns::ensure($query, 'uid'),
        ]);

        PanelSlots::register('users.form_field', 'uid', 'profile', [
            'apply' => function (Form $form, string $screen) use ($sold): void {
                $form->text('uid', __('UID'))
                    // the column itself: the model's reader shows the ID of a person who has no UID, and saving that would write the ID over the UID
                    ->customFormat(fn () => $form->model()?->getRawOriginal('uid'))
                    ->creationRules(['required', Rule::unique('users', 'uid'), $sold])
                    // {{id}} is the key of the form's own model: the route parameter of a screen is named by the screen (user, id, free_user, family_user)
                    ->updateRules(['required', 'unique:users,uid,{{id}}', $sold]);
            },
            'screens' => ['users', 'shared-users'],
            'order' => 5,
            'section' => 'contact',
        ]);

    }
}
