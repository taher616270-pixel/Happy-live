<?php

namespace Modules\PaymentGateways\Admin\Controllers;


use Modules\Wallet\Entities\Charge;
use Encore\Admin\Grid;
use App\Helpers\Common;
use Encore\Admin\Auth\Permission;
use Modules\PaymentGateways\Admin\Support\GridCells;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Encore\Admin\Layout\Content;
use Modules\Wallet\Enum\UserTypeEnum;
use App\Admin\Controllers\MainController;
use App\Models\AdminUser;


class AdminRegionChargeController extends MainController
{
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'Charge';

    public $permission_name = 'coin-recharge';

    /**
     * Make a grid builder.
     *
     * @return Content
     */
    public function index(Content $content): Content
    {
        Permission::check('browse-' . $this->permission_name);
        \App\Admin\Support\ReportRequestGuard::refuse(['name', 'from_date', 'to_date', 'page', 'per_page']);

        // #380: description() repeated the same key as header() - the
        // title rendered twice on the page. admin.description is the
        // generic subtitle every other controller in this codebase uses
        // under a header (see NotificationController, ...).
        $content = $content
            ->header(trans('Charges'))
            ->description(trans('admin.description'));
        $content->row(function ($row) {
            $row->column(12, $this->grid());
        });

        return $content;
    }
    protected function grid()
    {
        $grid = new Grid(new Charge());
        $grid->disableExport();

        // Owner-panel aggregate: every region-related ledger row across BOTH
        // generations, for ALL regions (the same population the per-region
        // report at region-charges-report/{id} shows, unioned):
        //   1. entity-wallet rows  — user_id = regions.id, ENTITY_LEDGER marker
        //   2. legacy top-ups      — user_type region/sub_region, manager-keyed
        //   3. manager spending    — charger_type region/sub_region
        // The previous code scoped by auth()->parent_id: that identity only
        // exists for region-PORTAL accounts, so on the admin panel it resolved
        // to NULL and the page always rendered 0 rows.
        $grid->model()
            ->with(['admin', 'receiverUser', 'receiveragency', 'subRegionAccount', 'regionAccount', 'receiverSubRegion', 'receiverCountryAccount'])
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->where('amount_type', \Modules\Wallet\Entities\Charge::ENTITY_LEDGER)
                        ->where('user_type', UserTypeEnum::REGION);
                })->orWhere(function ($q) {
                    $q->where('amount_type', '!=', \Modules\Wallet\Entities\Charge::ENTITY_LEDGER)
                        ->whereIn('user_type', [UserTypeEnum::REGION, UserTypeEnum::SUB_REGION]);
                })->orWhereIn('charger_type', [
                    UserTypeEnum::REGION,
                    UserTypeEnum::SUB_REGION,
                ]);
            })
            ->orderByDesc('id');

        // the receiver column names a region or a country for each entity-ledger row: one query for the page, not one per row
        $grid->model()->collection(function ($charges) {
            \Modules\Wallet\Services\Charges\ChargePartyPresenter::preparePage($charges);

            return $charges;
        });

        // All filters are OPTIONAL narrowing — no filter input means the full
        // aggregate stays visible (the old page required an identity that the
        // admin panel never has, so it always showed nothing).
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();

            $filter->where(function ($query) {
                if ($this->input) {
                    // Both ledger generations for the picked region: entity rows
                    // are keyed by regions.id, legacy rows by the manager id.
                    $managerId = collect(\App\Support\FeatureCalls::call('regions.all', []))->firstWhere('id', (int) $this->input)['manager_id'] ?? null;
                    $query->where(function ($q) use ($managerId) {
                        $q->where('amount_type', \Modules\Wallet\Entities\Charge::ENTITY_LEDGER)
                            ->where('user_type', UserTypeEnum::REGION)
                            ->where('user_id', $this->input);
                        if ($managerId) {
                            $q->orWhere(function ($qq) use ($managerId) {
                                $qq->where('amount_type', '!=', \Modules\Wallet\Entities\Charge::ENTITY_LEDGER)
                                    ->where(function ($w) use ($managerId) {
                                        $w->where(function ($r) use ($managerId) {
                                            $r->where('user_type', UserTypeEnum::REGION)->where('user_id', $managerId);
                                        })->orWhere(function ($r) use ($managerId) {
                                            $r->where('charger_type', UserTypeEnum::REGION)->where('charger_id', $managerId);
                                        });
                                    });
                            });
                        }
                    });
                }
            }, __('Region'))->select(collect(\App\Support\FeatureCalls::call('regions.all', []))->pluck('name', 'id')->toArray());

            // the agency filter lists charging agents: a server with none (no agencies table) has no such filter
            if (\Modules\PaymentGateways\Support\ChargingAgents::available()) {
                $filter->where(function ($query) {
                    if ($this->input) {
                        $query->where('user_type', 'agency')
                            ->where('user_id', $this->input);
                    }
                }, __('Agency'))->select(ShippingAgency::pluck('name', 'id')->toArray());
            }

            $filter->where(function ($query) {
                if ($this->input) {
                    $query->where('user_type', UserTypeEnum::SUB_REGION)
                        ->where('user_id', $this->input);
                }
            }, __('Sub area manager'))->select(AdminUser::ofType('sub_region')->pluck('name', 'id')->toArray());

            $filter->where(function ($query) {
                if ($this->input) {
                    $query->where('user_type', UserTypeEnum::COUNTRY)
                        ->where('user_id', $this->input);
                }
            }, __('Super Admin'))->select(AdminUser::ofType('country')->pluck('name', 'id')->toArray());
        });


        $grid->column('user_id', __('receiver'))->display(function () {
            $info = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getReceiverInfo($this);

            // Entity-wallet rows: the receiver is the REGION itself (regions.id),
            // not an admin account — same rendering the per-region report uses.
            if ($info['type'] == 'region_entity') {
                return GridCells::person($info['name'], __('Region') . ' #' . $info['id']);
            }

            if ($info['type'] == 'agency') {
                $profileUrl = ! empty($info['uid']) ? url('region/profile-shipping-agency/' . $info['uid']) : null;

                return GridCells::person($info['name'], 'ID: ' . $info['uid'], $profileUrl, self::avatarUrl($info['image'], 'images/icon-agency.jpg'));
            }

            if ($info['type'] == 'sub_area_manager') {
                return GridCells::person($info['name'], 'UID: ' . $info['uid'], null, self::avatarUrl($info['image'], 'images/businessman-icon.jpg'));
            }

            if ($info['type'] == 'super_admin') {
                return GridCells::person($info['name'], 'UID: ' . $info['uid'], url("region/country-users-profile/{$info['id']}"), self::avatarUrl($info['image'], 'images/businessman-icon.jpg'));
            }

            return GridCells::note(__('لا يوجد مستلم'), 'danger');
        });

        $grid->column('user_type', __('User Type'))->display(function ($value) {
            return match ($value) {
                UserTypeEnum::AGENCY => GridCells::note(__('Agency'), 'accent'),
                UserTypeEnum::REGION => GridCells::note(__('Region'), 'info'),
                UserTypeEnum::SUB_REGION => GridCells::note(__('Sub area manager'), 'success'),
                UserTypeEnum::COUNTRY => GridCells::note(__('Super Admin'), 'success'),
                default => GridCells::note(__('Unknown')),
            };
        });

        $grid->column('created_at', __('created_at'))->display(function ($value) {
            return \Carbon\Carbon::parse($value)->translatedFormat('Y-m-d h:i A');
        });

        $grid->column('charger_id', __('created by'))->display(function () {
            $info = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($this);

            return GridCells::person($info['name'], 'UID: ' . $info['uid'], null, self::avatarUrl($info['image'], 'images/businessman-icon.jpg'));
        });

        $grid->column('amount', __('Amount'))->display(function ($coin) {
            return GridCells::amount(truncateAndTrim($coin), \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon());
        });

        $grid->column('usd', __('usd'))->display(function ($coin) {
            return GridCells::amount($coin, asset('images/dollar.jpg'));
        });
        $grid->disableCreateButton();
        $grid->disableRowSelector();
        $grid->disableActions();
        return $grid;
    }

    /** the picture of a person or agency, or the default one when the stored file is missing */
    private static function avatarUrl(?string $path, string $default): string
    {
        $default = asset($default);
        $url = getImagePath($path) ?? $default;

        return isImageExists($url) ? $url : $default;
    }
}
