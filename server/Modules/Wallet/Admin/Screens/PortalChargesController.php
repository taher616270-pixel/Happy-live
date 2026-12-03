<?php

namespace Modules\Wallet\Admin\Screens;

use Modules\Wallet\Admin\Concerns\ChargePortalTrait;
use Modules\Wallet\Admin\Concerns\CoinMovementFilterTrait;
use App\Admin\Controllers\MainController;
use App\Contracts\AdminRecordScope;
use Modules\Wallet\Entities\Charge;
use Modules\Wallet\Services\Charges\CoinMovementQuery;
use Modules\Wallet\Services\Charges\CoinMovementScope;
use Modules\Wallet\Support\EntityLedger;
use App\Support\Scope\PortalScope;
use Encore\Admin\Form;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The wallet-movements ("charges") screen of the country and region portals: one class. The two ChargeControllers
 * were the same page - the entity's balance card, then that entity's own coin movements - over a different entity.
 *
 * Money behaviour is unchanged: the card is EntityWalletService::balanceFor(), the list is a CoinMovementQuery over the ledger scope of the
 * account's own entity (CoinMovementScope::forCountryEntity / forRegionEntity), and nothing here writes a balance. The record routes
 * (show/edit/update/destroy, ChargePortalTrait) are all gated by PortalScope::tenantTeam() - the charger tree of the signed-in account.
 *
 * What is left per portal is data: the entity the account belongs to, the ledger scope and the movement types its wallet can ever show
 * (a country also buys from a region and sells to a charge agency; a region only buys from the admin and sells to a country), the
 * wallet card view, and the sub-account type the search box looks for. index() always checks the browse permission.
 *
 * The portal is a property of the CLASS, never read from the request or the account: a subclass that forgets it fails on first use
 * (match without a default) instead of showing one portal's ledger on the other. Pinned by ChargesScreensCharacterizationTest.
 */
abstract class PortalChargesController extends MainController
{
    use ChargePortalTrait;
    use CoinMovementFilterTrait;

    protected $title = 'Charge';

    public $permission_name = 'coin-recharge';

    /** 'country' or 'region' */
    protected string $portalKey;

    /**
     * The balance card + the entity's OWN movements only: the admin/region top-up legs and, for a country, the leg that sells to a
     * charge agency (`shipping_admin_transactions`).
     */
    public function index(Content $content): Content
    {
        // the browse permission first: a refused account never gets as far as reading a ledger row
        $content = parent::index($content);

        $authUser = auth()->user();
        $entity = $this->entityAccount($authUser);

        // Entity wallet (owner redesign 2026-08-18): the balance lives on countries.coins / regions.coins - shared by the whole team,
        // unaffected by account re-linking.
        $finalEarning = EntityLedger::balanceOf($authUser) ?? 0;

        $filters = $this->movementFilters();
        $movements = (new CoinMovementQuery())->paginate(
            $this->ledgerScope($entity, $authUser),
            $filters,
            (int) request('page', 1)
        );

        return $content
            ->header(trans('Charges'))
            ->description(trans('admin.description'))
            ->row(fn ($row) => $row->column(12, view("admin_positions::grid.{$this->portalKey}.wallet", ['finalEarning' => $finalEarning])))
            ->row(fn ($row) => $row->column(12, view('wallet::admin.charges.coin_movements', [
                'movements' => $movements,
                'typeOptions' => $this->movementTypeOptions(),
                'filters' => $filters,
            ])));
    }

    /** The territory of the entity the account belongs to: its own for a manager, its parent's for a sub account (404 when that root is not of this portal). */
    private function entityAccount($authUser): array
    {
        $id = (int) ($authUser->type === $this->portalKey ? $authUser->id : $authUser->parent_id);

        $entity = app(AdminRecordScope::class)->accountScope($id);
        abort_unless(in_array($entity['kind'], [$this->portalKey, 'sub_' . $this->portalKey], true) && $entity[$this->portalKey . '_account_id'] === $id, 404);

        return $entity;
    }

    /**
     * The ledger is the ledger of the wallet the balance card shows and the debits take: for a country that wallet is
     * EntityWalletService::countryFor($authUser), so the ledger reads the same country (never a second derivation of it).
     */
    private function ledgerScope(array $entity, $authUser): CoinMovementScope
    {
        return match ($this->portalKey) {
            'country' => CoinMovementScope::forCountryEntity($entity, EntityLedger::countryIdOf($authUser)),
            'region' => CoinMovementScope::forRegionEntity($entity),
        };
    }

    /** The only movement types the portal's OWN wallet can ever show - see CoinMovementScope::forCountryEntity() / forRegionEntity(). */
    private function movementTypeOptions(): array
    {
        return match ($this->portalKey) {
            'country' => [
                'admin_to_country' => __('admin_to_country'),
                'region_to_country' => __('region_to_country'),
                'country_to_shipping_agency' => __('country_to_shipping_agency'),
                'country_to_shipping_admin' => __('country_to_shipping_admin'),
            ],
            'region' => [
                'admin_to_region' => __('admin_to_region'),
                'region_to_country' => __('region_to_country'),
            ],
        };
    }

    /**
     * An account may only act on a Charge whose charger is in its own team (404, not 403, so another tenancy's charge is not disclosed).
     * The charger tree is PortalScope::tenantTeam()'s - the same predicate CoinMovementScope builds for the wallet page, kept as its own
     * call here because this also gates edit/update/destroy, which must never depend on a query-layer class.
     */
    protected function authorizeChargeForPortal($id): void
    {
        $team = PortalScope::current()->tenantTeam();

        \App\Support\Ids::each($id, function ($one) use ($team) {
            $inScope = \App\Support\FeatureModels::of('charge')::query()
                ->where('id', $one)
                ->whereIn('charger_type', $team['types'])
                ->whereIn('charger_id', $team['ids'])
                ->exists();

            if (! $inScope) {
                abort(404, __('Charge not found'));
            }
        });
    }

    protected function form()
    {
        $form = new Form(new Charge());

        $form->text('charger_type', __('Charger type'));
        $form->text('user_charger_type', __('User charger type'));
        $form->number('user_id', __('user id'));
        $form->switch('amount_type', __('Amount type'))->default(1);
        $form->switch('is_used_transferred', __('Is used transferred'));
        $form->decimal('usd', __('usd'));
        $form->number('agency_id', __('Agency id'));

        return $form;
    }

    /** The sub-account search box of the portal's charge form (a country's sub admins; routed as `getSubAdmins` on the country portal). */
    public function getSubAdmins(Request $request)
    {
        return $this->searchSubAccounts($request);
    }

    /** The same search for a region's sub area managers (routed as `subRegionAccounts` on the region portal). */
    public function subRegionAccounts(Request $request)
    {
        return $this->searchSubAccounts($request);
    }

    /** Only the signed-in manager's own sub accounts: the parent is the account itself, never a request value. */
    private function searchSubAccounts(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);

        $query = DB::table('admin_users')
            ->where('type', \App\Http\Middleware\AuthenticateWeb::tenantPortalOfKind($this->portalKey)['types'][1] ?? abort(403, __('not allowed')))
            ->where('parent_id', auth('admin')->id());

        if ($key) {
            $query->where(function ($q) use ($key) {
                $q->where('name', 'like', "%{$key}%")
                    ->orWhere('email', 'like', "%{$key}%")
                    ->orWhere('id', $key);
            });
        }

        $users = $query->select('id', 'name', 'email')
            ->paginate(10, ['*'], 'page', $page);

        return response()->json([$users]);
    }
}
