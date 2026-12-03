<?php

namespace Modules\AdvancedLogin\Providers;

use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\AdvancedLogin\Services\BindPlatform;
use Modules\AdvancedLogin\Services\GoogleConfigCheck;
use Modules\AdvancedLogin\Services\GoogleLoginMethod;

/**
 * Sign in. Google is part of this feature itself: its LoginMethod, its client id setting and its panel tab are here. The other methods
 * (login_phone, login_apple, login_huawei and the social ones) are add-ons with this feature as their parent: each registers its own
 * LoginMethod in the base's AuthMethodRegistry and owns its own routes, columns and settings.
 */
class AdvancedLoginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(module_path('AdvancedLogin', 'Config/advanced_login.php'), 'advanced_login');
        $this->mergeConfigFrom(module_path('AdvancedLogin', 'Config/app.php'), 'app');
        $this->app->extend(AuthMethodRegistry::class, function (AuthMethodRegistry $registry, $app): AuthMethodRegistry {
            $registry->register($app->make(GoogleLoginMethod::class));

            return $registry;
        });
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(module_path('AdvancedLogin', 'Resources/lang'), 'advanced_login');
        $this->loadJsonTranslationsFrom(module_path('AdvancedLogin', 'Resources/lang'));
        $this->loadMigrationsFrom(module_path('AdvancedLogin', 'Database/Migrations'));
        $this->loadViewsFrom(module_path('AdvancedLogin', 'Resources/views'), 'advanced_login');

        // the return of an OAuth sign-in (Facebook, TikTok, X, Snapchat) to the app: one relay for every social add-on
        if (! $this->app->routesAreCached()) {
            Route::prefix('api')->middleware('api')->group(module_path('AdvancedLogin', 'Routes/api.php'));
        }

        // the source a new Google account is recorded under (each social add-on records its own)
        \App\Support\UserPayload::extend('registration_sources', 'advanced_login', fn (\App\Models\User $user): array => ['google_id' => 'google']);
        \App\Support\UserPayload::extend('my_data', 'advanced_login', fn (\App\Models\User $user): array => ['google_bind' => (bool) $user->google_id]);

        // the base asks while it binds an identity (POST account/bind): does the request name a platform no open method serves? The field
        // (social_type) is this feature's word, so the answer is too
        \App\Support\FeatureCalls::register('login.bind_asks_missing_method', 'advanced_login', fn (\Illuminate\Http\Request $request): bool => app(BindPlatform::class)->namesNoOpenMethod($request));

        // the image hosts of social sign-in profile pictures, which the base's image fetch refuses unless a feature lists them
        \App\Helpers\UrlValidator::allowDomains(['graph.facebook.com', 'pbs.twimg.com', 'lh3.googleusercontent.com']);

        // Admin-set Google OAuth web client id: the app's GoogleSignIn factory prefers this over the baked google-services.json
        // default, so a panel change takes effect without a rebuild. '' = use baked.
        \App\Support\UserPayload::extend('app_settings', 'advanced_login', fn (): array => ['google_client_id' => \App\Helpers\Common::getSettingValue('google_client_id') ?: '']);
        foreach (['saved', 'deleted'] as $event) {
            \App\Models\Setting::$event(function (\App\Models\Setting $setting): void {
                if (in_array($setting->key, ['google_client_id', 'google_login_enabled'], true)) {
                    \App\Helpers\Common::forgetSettingCaches($setting->key);
                }
            });
        }
        // the settings key admin/update-third-party-settings may write for this feature
        \App\Admin\Support\PanelSlots::register('settings.third_party_key', 'google_client_id', 'advanced_login', ['key' => 'google_client_id']);
        \App\Admin\Support\PanelSlots::register('settings.third_party_key', 'google_login_enabled', 'advanced_login', ['key' => 'google_login_enabled']);
        \App\Support\AuthConfigCheck::register([GoogleConfigCheck::class, 'row']);

        // every sign-in method's Third Party card names this group: they are ONE tab, a section each
        \App\Admin\Support\PanelSlots::register('settings.third_party_group', 'login', 'advanced_login', ['label' => 'Login', 'icon' => 'fa-right-to-bracket', 'icon_family' => 'fas']);
        \App\Admin\Support\PanelSlots::register('settings.third_party', 'google_login', 'advanced_login', ['label' => 'Google Login', 'icon' => 'fa-google', 'icon_family' => 'fab', 'view' => 'advanced_login::settings.google_login', 'kit' => true, 'group' => 'login']);
    }
}
