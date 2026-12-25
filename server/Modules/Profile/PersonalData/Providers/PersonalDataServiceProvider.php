<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Providers;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\UserPayload;
use Carbon\Carbon;
use Encore\Admin\Form;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Modules\Profile\PersonalData\Rules\AtLeast18;
use Modules\Profile\PersonalData\Services\PersonalDataWriter;

/**
 * The personal data of the profile: date of birth (and the age, 18 or more) and the country (its list, flags, and the mode that decides who picks it).
 *
 * What it plugs into the base and the rest of the profile: the rules and the write of the app's edit-profile request, the user payload part
 * `birthday` the other features read, and the gender the profile cards print (the gender itself is a column of the user, the base's).
 */
class PersonalDataServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(CountryServiceProvider::class);
    }

    public function boot(): void
    {
        // the admin user forms (users, scoped portal users): the date of birth, the province and the city of the profile row
        PanelSlots::register('users.form_field', 'profile', 'profile', [
            'apply' => function (Form $form, string $screen): void {
                $form->date('profile.birthday', __('Date of birth'))->format('YYYY-MM-DD')->rules(['nullable', 'date', new AtLeast18()]);
            },
            'screens' => ['users', 'portal-users'],
            'order' => 30,
        ]);

        // what the other features read: the date of birth
        UserPayload::register('birthday', 'profile', fn ($user) => $user?->profile?->birthday);

        // what the details screen ("tell us about yourself") still lacks of this person: the base asks nothing itself, the profile names it all
        \App\Support\Identity\FirstInfo::register('profile', fn ($user): array => \Modules\Profile\PersonalData\Services\FirstInfoMissing::of($user));

        // the base asks whether a person's gender is already chosen (it asks only when the call carries a gender): it is once a sign-up call named
        // one (gender_chosen), not because it holds the default. A call that names a gender while it is still open is the choice: it is marked here,
        // in the same call the base saves it, so there is no save of the gender without the mark. A call that names none (a name, a photo) marks nothing.
        \App\Support\FeatureCalls::register('user.gender_locked', 'profile', function ($user): ?bool {
            if (! array_key_exists('gender_chosen', $user->getAttributes())) {
                return null;
            }
            if ((bool) $user->getAttributes()['gender_chosen']) {
                return true;
            }
            $named = request()->input('gender');
            if ($named !== null && $named !== '') {
                $user->forceFill(['gender_chosen' => 1])->saveQuietly();
            }

            return false;
        });
    }

    /** the rules that judge the fields of the app's edit-profile request, and the write once the profile's own fields are saved (ProfileParts registers it) */
    public static function editRequest(): array
    {
        return [
            'rules' => fn (User $me, Request $request): array => [
                // only the shape is judged here (the request refuses with a plain 400); the date itself is judged by 'checks', which answers 422 with the field
                'birthday' => ['nullable', 'string', 'max:30'],
                'country' => ['nullable', 'string', 'max:100'],
                'country_id' => ['nullable'],
            ],
            'save' => fn (User $me, array $validated) => app(PersonalDataWriter::class)->save($me, $validated),
            'checks' => fn (User $me, Request $request): array => [
                'country_id' => 'nullable|numeric|exists:countries,id',
                // the sign-up call (the first profile update of an account) cannot skip the date of birth: the 18+ gate has to ask once.
                // A date already stored (the panel writes it too) is that answer, and the details screen then draws no field for it
                'birthday' => [(bool) $me->is_first_login && trim((string) ($me->profile?->birthday ?? '')) === '' ? 'required' : 'nullable', 'string', 'max:30', 'date_format:Y-m-d,d-m-Y,d/m/Y', new AtLeast18()],
            ],
        ];
    }

    /** the keys of the profile the apps read (the profile card, and the one the search lists carry): the same keys and values the profile always printed */
    public static function screens(): array
    {
        return [
            'profile_card' => function ($profile): array {
                $out = ['gender' => UserPayload::value(null, 'gender', $profile->user, null)];
                if (isset($profile->birthday)) {
                    $out['birthday'] = $profile->birthday ? Carbon::parse($profile->birthday)->format('Y-m-d') : '';
                    $out['age'] = $profile->birthday ? Carbon::parse($profile->birthday)->age : null;
                }

                return $out;
            },
            'profile_search_card' => function ($profile): array {
                // no date of birth is age 0 (Carbon 3 reads an empty value as an error, Carbon 2 as now): the list shows 2000 for it
                $age = $profile->birthday ? Carbon::parse($profile->birthday)->age : 0;

                return [
                    'gender' => intval(UserPayload::value(null, 'gender', $profile->user, null)),
                    'age' => $age != 0 ? $age : 2000,
                    'country' => $profile->country ?: '',
                ];
            },
        ];
    }
}
