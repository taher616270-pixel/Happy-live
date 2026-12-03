<?php

namespace Modules\PaymentGateways\Providers;

use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\PanelSlots;
use App\Admin\Support\UserGridColumns;
use App\Helpers\CacheHelper;
use Modules\PaymentGateways\Entities\ChargeValue;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Support\CoinPackageCatalog;
use App\Support\FeatureCalls;
use App\Support\SchemaProbe;
use App\Support\SettingsGuard;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Modules\PaymentGateways\Services\GatewayRegistry;
use Modules\PaymentGateways\Support\EloquentCoinPackageCatalog;
use Modules\PaymentGateways\Support\GatewaySettingsRule;

/**
 * Payment gateways: the coin packages, the start of a purchase, its settlement, the gateways' settings and the panel's manual charge
 * buttons. Each gateway is an add-on that registers its driver with GatewayRegistry; this provider never names one.
 */
class PaymentGatewaysServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GatewayRegistry::class);
        $this->app->extend(GatewayRegistry::class, fn (GatewayRegistry $registry) => $registry->register(new \Modules\PaymentGateways\Support\ManualTransferDriver()));
        $this->app->bind(CoinPackageCatalog::class, EloquentCoinPackageCatalog::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(module_path('PaymentGateways', 'Resources/lang'), 'paymentgateways');
        \Modules\PaymentGateways\Support\UserResourceParts::register();
        // a deleted charge agency's coins become the app's profit (AccountForfeiters, subject agency)
        $this->callAfterResolving(\App\Support\Account\AccountForfeiters::class, \Closure::fromCallable([\Modules\PaymentGateways\Support\ChargeAgencyAccountSettler::class, 'register']));
        // the charge switch and level of the shared user form
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserFormFields::PLACE, 'charge', 'payment_gateways', ['apply' => [\Modules\PaymentGateways\Admin\Support\ChargeFormFields::class, 'apply'], 'screens' => ['shared-users'], 'order' => 10]);
        \App\Support\UserExtensions::cast('charge_status', 'boolean', 'payment_gateways');
        $this->loadMigrationsFrom(module_path('PaymentGateways', 'Database/Migrations'));
        // the sidebar row of the refunds page counts the new ones, from a cache (PaymentRefunds::unseenCount)
        \App\Admin\Support\PanelSlots::register('menu.row_badge', 'payment-refunds', 'payment_gateways', ['count' => fn (): int => \Modules\PaymentGateways\Services\PaymentRefunds::unseenCount()]);
        // the panel's secret box (x-panel.secret-input) asks whether a gateway's secret is stored
        \App\Support\FeatureCalls::register('secrets.is_saved', 'payment_gateways', fn (string $key): bool => \Modules\PaymentGateways\Support\GatewaySecrets::isSaved($key));
        // the payout methods, for the features that pay out (the dollar wallet withdrawal asks; none of them requires this feature)
        \App\Support\FeatureCalls::register('withdraw_methods.list', 'payment_gateways', fn (): array => \Modules\PaymentGateways\Support\WithdrawMethodsAnswer::all());
        \App\Support\FeatureCalls::register('withdraw_methods.find', 'payment_gateways', fn (int $id): ?array => \Modules\PaymentGateways\Support\WithdrawMethodsAnswer::find($id));
        // the gateway types and their titles, for the reports of the wallet (types: one per row, sorted; titles: type => title)
        \App\Support\FeatureCalls::register('payments.coin_package_types', 'payment_gateways', fn (): array => ['types' => app(\Modules\PaymentGateways\Support\CoinPackageCatalog::class)->types(), 'titles' => app(\Modules\PaymentGateways\Support\CoinPackageCatalog::class)->titles()]);
        // the coin purchases as numbers, for the finance cards of the dashboard (the wallet's); the caller's closure narrows to the users it may see
        \App\Support\FeatureCalls::register('payments.purchased_coins_total', 'payment_gateways', fn (\Carbon\Carbon $from, \Carbon\Carbon $to, ?\Closure $users = null): float => \Modules\PaymentGateways\Support\PurchasesAnswer::totalCoins($from, $to, $users));
        \App\Support\FeatureCalls::register('payments.recent_purchases', 'payment_gateways', fn (?\Closure $users = null, int $limit = 6): array => \Modules\PaymentGateways\Support\PurchasesAnswer::recent($users, $limit));
        // whether a charger sells coins on: the features that rank or reward chargers leave such a charger out or count them
        \App\Support\FeatureCalls::register('payments.is_charge_reseller', 'payment_gateways', fn (int $userId): bool => \Modules\PaymentGateways\Support\ChargeResellers::is($userId));
        \App\Support\FeatureCalls::register('payments.exclude_charge_resellers', 'payment_gateways', fn (array $userIds): array => \Modules\PaymentGateways\Support\ChargeResellers::without($userIds));
        $this->app['router']->aliasMiddleware('gateway.offered', \Modules\PaymentGateways\Http\Middleware\RequireOfferedGateway::class);
        $this->commands([\Modules\PaymentGateways\Console\CheckCoinLogTrxDuplicates::class]);
        $views = module_path('PaymentGateways', 'Resources/views');
        $this->loadViewsFrom($views, 'payment_gateways');
        // the keys, the mode, the rate and the switch of each gateway are on the edit form of its row in the recharge centre (the add-ons fill the 'payment_gateways.edit_form' slot); the settings page has no payment tab
        View::addLocation($views);

        if (! $this->app->routesAreCached()) {
            Route::prefix('api')->middleware('api')->group(module_path('PaymentGateways', 'Routes/api.php'));
        }

        SettingsGuard::register('payment_gateways', new GatewaySettingsRule());
        // the gateway row switched on or off by the settings page (payment_getaway_id + is_<type>_active)
        SettingsGuard::onSave('payment_gateways', function (array $data): void {
            // the saved page's own values, as the controller judged them (the global request is the same one in the panel, not in a unit call)
            $id = $data['payment_getaway_id'] ?? request()->payment_getaway_id;
            // an array (or any non-integer) here is ignored, not a TypeError in typeOf() and a 500
            if (is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0) {
                $catalog = app(CoinPackageCatalog::class);

                if (($type = $catalog->typeOf((int) $id)) !== null) {
                    $key = "is_{$type}_active";

                    $catalog->setStatus((int) $id, $data[$key] ?? request()->$key);
                }
            }
        });
        self::registerHandleActions();
        // the charge's return row and the coin a coin log is about are this feature's; a base alone answers none (App\Support\NullRelations)
        \Modules\Wallet\Entities\Charge::resolveRelationUsing('returnCharge', fn (\Modules\Wallet\Entities\Charge $c) => $c->hasOne(\Modules\PaymentGateways\Entities\ReturnCharge::class, 'charge_id'));
        \Modules\Wallet\Entities\CoinLog::resolveRelationUsing('coin', fn (\Modules\Wallet\Entities\CoinLog $l) => $l->belongsTo(\Modules\PaymentGateways\Entities\Coin::class, 'coin_id'));
        self::registerUserGridColumns();
        // the settings rows become each gateway's config once everything has booted (the gateways register their drivers while booting)
        $this->app->booted(fn () => self::applyGatewayConfig());
        \App\Support\UserPayload::register('connected_withdraw_methods', 'payment_gateways', fn (\App\Models\User $u): array => \Modules\PaymentGateways\Entities\UserPaymentWithdraw::where('user_id', $u->id)->pluck('payment_withdraw_type_id')->toArray());
    }

    /**
     * Each installed gateway builds the config group it reads from the settings rows (stripe.*, paypal.*, is_<type>_active ...): the
     * ones in the shared settings array, and the secrets it reads row by row. Nothing to do before the settings table exists (an image
     * build or a first migrate), and nothing here may stop a boot.
     */
    public static function applyGatewayConfig(): void
    {
        try {
            if (! SchemaProbe::hasTable('settings')) {
                return;
            }

            $settings = CacheHelper::cacheSettings();
            if (gettype($settings) !== 'array') {
                $settings = $settings->pluck('value', 'key')->toArray();
            }

            foreach (app(GatewayRegistry::class)->all() as $driver) {
                Config::set($driver->settingsToConfig($settings));
                Config::set($driver->secretConfig());
            }
        } catch (\Throwable $e) {
            // database not ready: the env-driven defaults stay
        }
    }

    /**
     * What the panel's shared executors (_handle_action_, the generic Delete) may run for the charging screens. Values are
     * the ones HandleActionPolicy listed before they moved here, word for word (permissions: null stays null).
     */
    public static function registerHandleActions(): void
    {
        // the agency's wallet top-up action moved to the charging agency feature (MovedClasses keeps the old name): it is listed only where that class exists
        $agencyTopUp = 'Modules\\PaymentGateways\\Admin\\Actions\\ChargeAction2';

        HandleActionRegistry::register('payment_gateways', [
            'actions' => array_filter([
                $agencyTopUp => class_exists($agencyTopUp) ? ['models' => null, 'permissions' => null] : null,
                UsersChargeAction::class => ['models' => null, 'permissions' => null],
                // the three-dots line of the users grid that only opens the charge reports page; it shows for the holder of that page's permission and the page checks it again
                \App\Admin\Actions\LinkRowAction::class => ['models' => [\App\Models\User::class], 'permissions' => ['history-switch-charge-to-user']],
                \Modules\PaymentGateways\Admin\Actions\DeliverHeldOrderAction::class => ['models' => [\Modules\Wallet\Entities\CoinLog::class], 'permissions' => null],
                \Modules\PaymentGateways\Admin\Actions\ApproveAgencyTopupAction::class => ['models' => [\Modules\PaymentGateways\Entities\AgencyTopupRequest::class], 'permissions' => null],
                \Modules\PaymentGateways\Admin\Actions\RejectAgencyTopupAction::class => ['models' => [\Modules\PaymentGateways\Entities\AgencyTopupRequest::class], 'permissions' => null],
                \Modules\PaymentGateways\Admin\Actions\ApproveAgencyWithdrawAction::class => ['models' => [\Modules\PaymentGateways\Entities\AgencyWithdrawRequest::class], 'permissions' => null],
                \Modules\PaymentGateways\Admin\Actions\RejectAgencyWithdrawAction::class => ['models' => [\Modules\PaymentGateways\Entities\AgencyWithdrawRequest::class], 'permissions' => null],
            ]),
            'deletePermissions' => [
                ChargeValue::class => 'charge',
                \Modules\PaymentGateways\Entities\AgencyWithdrawMethod::class => 'charge',
                \Modules\Wallet\Entities\Charge::class => 'charge',
                \Modules\Wallet\Entities\CoinLog::class => 'coin-logs',
                Coin::class => 'coins',
                PaymentCoin::class => [
                    'payment-coin' => ['package_type' => ['in' => ['user']]],                              // PaymentCoinController::PACKAGE_TYPE
                    'shipping-agency-payment-coin' => ['package_type' => ['in' => ['shipping_agency']]],  // ShippingAgencyPaymentCoinController::grid()
                ],
            ],
            // the approval records of money (a top-up, a withdrawal, an agent's earnings withdrawal) are never deleted from a screen: platform administrators only, which is what an unlisted model already was
            'platformOnlyModels' => [
                \Modules\PaymentGateways\Entities\AgencyTopupRequest::class,
                \Modules\PaymentGateways\Entities\AgencyWithdrawRequest::class,
                \Modules\PaymentGateways\Entities\AgentEarningWithdrawalRequest::class,
                \Modules\PaymentGateways\Entities\PaymentRefund::class,
            ],
            // the refund log is read-only (a refund tells the admin only): the generic delete refuses it even for a platform administrator
            'neverDeletableModels' => [\Modules\PaymentGateways\Entities\PaymentRefund::class],
        ]);
    }

    /** The coin-charging button on the panel's user list (the column the base screen used to draw itself). */
    public static function registerUserGridColumns(): void
    {
        UserGridColumns::register(
            'charge',
            'payment',
            'Charge',
            function () {
                return (new UsersChargeAction())->setUserId($this->id)->render();
            },
            ['add-switch-charge-to-user'],
            ['users'],
            40,
            'white-space: nowrap;'
        );

        // the charge reports of a user: a line of the three-dots menu (owner 2026-11-16), no longer a link in the charge column
        \App\Admin\Support\UserRowActions::register(
            'charge-reports',
            'payment',
            fn ($row) => new \App\Admin\Actions\LinkRowAction(__('Charge reports'), url('admin/user-charges-report/' . $row->id)),
            null,
            30,
            function ($row) {
                $admin = \Encore\Admin\Facades\Admin::user();

                return $admin !== null && ($admin->can('history-switch-charge-to-user') || $admin->can('*'));
            },
            ['users']
        );
    }
}
