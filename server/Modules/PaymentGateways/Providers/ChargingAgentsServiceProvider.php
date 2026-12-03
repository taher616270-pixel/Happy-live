<?php

namespace Modules\PaymentGateways\Providers;

use App\Admin\Support\HandleActionRegistry;
use Modules\PaymentGateways\Entities\PaymentGateway;
use App\Models\User;
use Modules\PaymentGateways\Entities\ChargeAgency;
use Modules\PaymentGateways\Entities\ChargeCountry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The charging agents of the payment gateways feature: the agents who sell coins. It brings the two reads of the charging screens (who can be
 * picked to charge, the list of charging agents), the payout methods an agent lists (and their panel page), and the user relation
 * that carries them. The base never names it: the relation is resolved here, the routes are mounted here.
 */
class ChargingAgentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // the flag the app reads in the version check: the shipping agencies are shown (a server with no agents has none to show)
        \App\Support\VersionPayload::register('is_show_shipping_agencies', 'payment_gateways', fn (): bool => \Modules\PaymentGateways\Support\ChargingAgents::available());
        $this->app->bind(\Modules\PaymentGateways\Contracts\ChargeAgencyGrants::class, \Modules\PaymentGateways\Services\EloquentChargeAgencyGrants::class);
        // the base asks for "the shipping agency" by a key (a charge's sender, a shipping super admin's agencies): this feature owns the model
        \App\Support\FeatureModels::register('shipping_agency', \Modules\PaymentGateways\Entities\ShippingAgency::class);
        // a row names its owner by a fixed key, not by a class that can move (not enforced: the other morph columns keep their class names)
        \Illuminate\Database\Eloquent\Relations\Relation::morphMap([
            'shipping_agency' => \Modules\PaymentGateways\Entities\ShippingAgency::class,
        ], true);
    }

    public function boot(): void
    {
        $router = $this->app['router'];
        $router->aliasMiddleware('charging-agents', \Modules\PaymentGateways\Http\Middleware\RequireChargingAgents::class);

        // the feature's panel routes that are not registry screens (closures, legacy aliases), moved out of the base route files
        $this->loadRoutesFrom(module_path('PaymentGateways', 'Routes/admin.php'));

        // a country sells coins to a charge agency (the POST lives under the country portal's /country prefix)
        $this->loadRoutesFrom(module_path('PaymentGateways', 'Routes/country_sale.php'));

        self::registerFeatureRegistrations();
        $this->loadMigrationsFrom(module_path('PaymentGateways', 'Database/Migrations'));
        $this->loadViewsFrom(module_path('PaymentGateways', 'Resources/views'), 'payment_gateways');

        // the payment methods a user lists as a charger, and the ones an agency lists (the agency models carried them through a trait of the base)
        User::resolveRelationUsing('paymentGateways', fn (User $u) => $u->belongsToMany(PaymentGateway::class, 'user_payment_gateways', 'user_id', 'payment_gateway_id')->withTimestamps());
        foreach ([\Modules\PaymentGateways\Entities\ShippingAgency::class] as $agencyModel) {
            $agencyModel::resolveRelationUsing('paymentGateways', fn ($a) => $a->belongsToMany(PaymentGateway::class, 'user_payment_gateways', 'user_id', 'payment_gateway_id')->withTimestamps());
            $agencyModel::resolveRelationUsing('AgencypaymentGateways', fn ($a) => $a->belongsToMany(PaymentGateway::class, 'user_payment_gateways', 'agency_id', 'payment_gateway_id')->withTimestamps());
        }

        self::registerHandleActions();

        \Modules\PaymentGateways\Entities\ShippingAgency::observe(\Modules\PaymentGateways\Observers\ShippingAgencyObserver::class);
        // the charge agency a user owns (app_owner_id) is a row of this feature's agencies table: the relation is told to the base's User
        // a server with no agents has no agencies table: the relation stays unregistered and the base sees the "nothing related" twin of Config/null_relations.php
        if (\Modules\PaymentGateways\Support\ChargingAgents::available()) {
            foreach (['shippingAgency', 'hasShippingAgencyV2'] as $relation) {
                User::resolveRelationUsing($relation, fn (User $user) => $user->hasOne(\Modules\PaymentGateways\Entities\ShippingAgency::class, 'app_owner_id'));
            }
        }

        // the dashboard's average agency wallet (agencies.coins is the charging agent's balance)
        \App\Support\FeatureCalls::register('earnings.agency_avg_wallet', 'payment_gateways', function (?\Closure $scope) {
            return \Modules\PaymentGateways\Support\HostAgencies::averageCoins($scope);
        });

        // what a transfer of dollars to a charge agency gives and costs (coins, usd, cost_usd): the BD's wallet quotes it through this, never through this feature's class
        \App\Support\FeatureCalls::register('charge_agency.quote', 'payment_gateways', fn (mixed $usd): array => app(\Modules\PaymentGateways\Services\ChargeRepoService::class)->agencyQuote($usd));

        // the agencies a country account may sell to (its own country, not frozen: trust is a mark, never a condition): the country wallet page draws its select from it
        \App\Support\FeatureCalls::register('charge_agency.sellable', 'payment_gateways', function (object $countryAccount): array {
            if (! \Modules\PaymentGateways\Support\ChargingAgents::available() || (int) ($countryAccount->country_id ?? 0) <= 0) {
                return [];
            }

            return \Modules\PaymentGateways\Entities\ShippingAgency::query()
                ->where('country_id', (int) $countryAccount->country_id)
                ->where(fn ($q) => $q->where('is_frozen', 0)->orWhereNull('is_frozen'))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($agency) => ['id' => (int) $agency->id, 'name' => (string) $agency->name])
                ->values()
                ->all();
        });

        // the country -> agency sales (and the old position's rows, kept as history) in the coin-movement feed of the wallet
        \Modules\Wallet\Services\Charges\CoinMovementSources::register('shipping_admin_transactions', new \Modules\PaymentGateways\Services\ShippingCoinMovements(), 'payment_gateways');

        // the countries an agent pays in (charge_countries): the relation of a country, resolved here so the base never names the entity
        // the profile's country model is asked by key once every provider booted (the profile may boot after this one); without the profile there is no country to relate
        $this->app->booted(function () {
            if (\App\Support\FeatureModels::has('country')) {
                \App\Support\FeatureModels::of('country')::resolveRelationUsing('chargeCountry', fn ($c) => $c->hasMany(ChargeCountry::class, 'country_id'));
            }
        });

        if (! $this->app->routesAreCached()) {
            Route::prefix('api')->middleware('api')->group(module_path('PaymentGateways', 'Routes/agency_api.php'));
            Route::group([
                'prefix' => config('admin.route.prefix'),
                'middleware' => ['web', 'admin', 'adminIp', 'multiLanguage'],
                'as' => config('admin.route.prefix') . '.',
            ], module_path('PaymentGateways', 'Routes/web.php'));
        }
    }

    /** What the panel generic Delete may remove for the payout methods page: the permission it needs, as HandleActionPolicy listed it before. */
    public static function registerHandleActions(): void
    {
        HandleActionRegistry::register('payment_gateways', [
            'actions' => [],
            'deletePermissions' => [
                PaymentGateway::class => 'agency-manger-setting',
                ChargeAgency::class => 'charge-agency',
                ChargeCountry::class => 'earning-payout-countries',
                \Modules\PaymentGateways\Entities\ShippingAgency::class => 'coin-recharge',
            ],
        ]);
    }

    /** what the base needs to know about this feature by name: told to the base, not held by it */
    public static function registerFeatureRegistrations(): void
    {
        \App\Support\FeatureRegistrations::writeGate('payment_gateways', 'charger-reports', ['charge system', ['create', 'delete', 'edit'], ['admin']]);
        \App\Support\FeatureRegistrations::writeGate('payment_gateways', 'coin-recharge', ['charge system', ['delete', 'edit'], ['admin']]);
    }
}
