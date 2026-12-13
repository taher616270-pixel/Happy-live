<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use App\Support\FeatureCalls;
use App\Support\FeatureModels;
use Illuminate\Database\Eloquent\Model;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\AgencyApp\Entities\AgencyWallet;
use Modules\AgencyApp\Entities\ExchangeLog;
use Modules\AgencyApp\Repositories\AgencyRepository;
use Modules\AgencyApp\Repositories\UserEarningsRepository;
use Modules\AgencyApp\Services\AgencyWalletHelper;

/**
 * What the payment gateways feature asks of the agencies (a host agency's wallet, the host agency directory, a user's earnings row,
 * the exchange log report), answered through feature calls so that feature names none of our classes. The names, arguments and
 * answers are written in FEATURE.md; the asker keeps its own answer for the case that this feature is absent.
 */
final class PaymentGatewayCalls
{
    private const OWNER = 'agencies';

    public static function register(): void
    {
        $call = static fn (string $name, \Closure $fn) => FeatureCalls::register($name, self::OWNER, $fn);

        $call('host_agency_wallet.available', function (int $agencyId): float {
            $wallet = AgencyWallet::where('agency_id', $agencyId)->first();

            return $wallet ? AgencyWalletHelper::available($wallet) : 0.0;
        });
        $call('host_agency_wallet.reserve', function (int $agencyId, $amount, string $note, $relatedId = null): void {
            AgencyWalletHelper::reserve($agencyId, $amount, $note, $relatedId);
        });
        $call('host_agency_wallet.settle_reservation', function (int $agencyId, $amount, bool $approved, string $note, $relatedId = null): void {
            AgencyWalletHelper::settleReservation($agencyId, $amount, $approved, $note, $relatedId);
        });
        $call('host_agency_wallet.adjust_paid', function (int $agencyId, $amount, string $note, $relatedId = null): void {
            AgencyWalletHelper::adjustPaid($agencyId, $amount, $note, $relatedId);
        });

        $call('host_agencies.search', fn (?string $key, int $page, int $perPage) => AgencyDirectories::current()->hostAgencies($key, $page, $perPage));
        $call('host_agencies.find', fn (int $id) => AgencyDirectories::current()->hostAgencyById($id));
        $call('host_agencies.find_active', fn (int|string|null $id) => app(AgencyRepository::class)->findByStatus($id));
        $call('host_agencies.card', fn (Model $agency) => AgencyDirectories::current()->agencyCardResource($agency));
        $call('host_agencies.average_coins', fn (?\Closure $scope) => AgencyDirectories::current()->averageHostAgencyCoins($scope) ?? 0.0);

        $call('user_earnings.has_row', fn (int $userId): bool => app(UserEarningsRepository::class)->findByUserId($userId) !== null);
        $call('user_earnings.cut', function (int $userId, $usd): void {
            app(UserEarningsRepository::class)->incrementCutAmount($userId, $usd);
        });

        // the "exchange" report of the charge reports screen reads its model by this key
        FeatureModels::register('exchange_log', ExchangeLog::class);
        // the shipping agency entity of payment_gateways reads these two by key
        FeatureModels::register('agency_additional_info', \Modules\AgencyApp\Entities\AdditionalInfo::class);
        FeatureModels::register('agency_freeze_history', \Modules\AgencyApp\Entities\AgencyFreezeHistory::class);
    }

    /**
     * The relations a charging agent's record reads from us: the job rows of an agency (its admins). Registered on whichever class
     * the payment gateways feature registered as 'shipping_agency', once that class is known, so a server without the feature
     * defines nothing.
     *
     * @param class-string<Model> $shippingAgency
     */
    public static function registerShippingAgencyRelations(string $shippingAgency): void
    {
        $shippingAgency::resolveRelationUsing('admins', fn (Model $a) => $a->hasMany(AgencyUserJob::class, 'agency_id')->where('type', 'requestManger'));
    }

    /**
     * The payment methods an agency lists. The gateway model belongs to the payment gateways feature, so the relations exist only
     * when that feature has registered its models.
     */
    public static function registerGatewayRelations(): void
    {
        if (! FeatureModels::has('shipping_agency')) {
            return;
        }
        $gateway = \Modules\PaymentGateways\Entities\PaymentGateway::class;

        Agency::resolveRelationUsing('paymentGateways', fn (Agency $a) => $a->belongsToMany($gateway, 'user_payment_gateways', 'user_id', 'payment_gateway_id')->withTimestamps());
        Agency::resolveRelationUsing('AgencypaymentGateways', fn (Agency $a) => $a->belongsToMany($gateway, 'user_payment_gateways', 'agency_id', 'payment_gateway_id')->withTimestamps());
    }
}
