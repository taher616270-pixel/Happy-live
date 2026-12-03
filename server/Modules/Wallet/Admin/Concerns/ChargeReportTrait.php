<?php

namespace Modules\Wallet\Admin\Concerns;

use App\Helpers\Common;
use App\Helpers\UserCommon;
use Modules\Wallet\Entities\Charge;
use Modules\Wallet\Entities\ChargeInvoice;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Column;
use Encore\Admin\Layout\Content;
use Encore\Admin\Layout\Row;
use Encore\Admin\Widgets\Box;

/**
 * the user, region and country charge reports were three
 * ~450-line controllers that differed in a handful of places (which rows belong to the account,
 * how the "charged by" tabs are scoped, the header above the grid). Everything they share lives
 * here - the page, the grid, every column, the date filters, the reason modal - and each controller
 * states only what makes its report its own:
 *
 *   chargeReportScope()            which charge rows are this account's, newest first, with their relations
 *   chargeReportHeader()           the account header above the grid
 *   chargeReportChargerTypes()     (optional) how "charged by dash" / "charged by app" split the rows
 *   chargeReportExtraFilters()     (optional) filters beyond the date range
 *   chargeReportReason()           (optional) where a row's reason/invoice comes from
 *   chargeReportBoxTitle()         (optional) a title for the box
 *   chargeReportChargerImageMustExist()  (optional) fall back to the default avatar when the file is gone
 *
 * Each of those is what the old controller did, moved - not reinterpreted: a charge row is shown to
 * exactly the accounts it was shown to before.
 */
trait ChargeReportTrait
{
    /** Apply this report's row scope to the grid's model: the account's rows, ordered, with relations. */
    abstract protected function chargeReportScope($model): void;

    /** The HTML above the grid for the account in the route. */
    abstract protected function chargeReportHeader(): string;

    protected function chargeReportBoxTitle(): ?string
    {
        return null;
    }

    /**
     * Whether this report offers the export of its rows. No by default: a report that offers it on purpose (the user charge report, 4df8afa683)
     * overrides this and says true; every other report refuses `_export_` with a 403 and shows no export button.
     */
    protected function chargeReportAllowsExport(): bool
    {
        return false;
    }

    protected function chargeReportExtraFilters(Grid\Filter $filter): void
    {
    }

    /** "Charged by dash" ($dash) or "charged by app" ($dash = false). */
    protected function chargeReportChargerTypes($model, bool $dash): void
    {
        if ($dash) {
            $model->where('charger_type', 'dash');
        } else {
            $model->where('charger_type', '!=', 'dash');
        }
    }

    protected function chargeReportReason($charge)
    {
        $reasons = request()->attributes->get('charge_report.reasons');

        return $reasons !== null ? ($reasons[$charge->id] ?? null) : ChargeInvoice::where('charge_id', $charge->id)->first();
    }

    /** The invoice of each charge of the page in one query (the first one of a charge, as `first()` gave it). */
    protected function chargeReportPrefetchReasons($charges): void
    {
        $ids = collect($charges)->pluck('id')->filter()->values()->all();
        $reasons = $ids === [] ? collect() : ChargeInvoice::whereIn('charge_id', $ids)->orderBy('id')->get()->unique('charge_id')->keyBy('charge_id');

        request()->attributes->set('charge_report.reasons', $reasons->all());
    }

    protected function chargeReportChargerImageMustExist(): bool
    {
        return false;
    }

    /**
     * The account this report is about: the {id} of its ROUTE, and nothing else. `request('id')`
     * reads the query string first, so `?id=0` would turn /country-charges-report/5 into the
     * aggregate and `?id=7` into somebody else's report. 0 means "no id" (the aggregate
     * route has none); a route id that is not a plain positive integer is a 404.
     */
    protected function chargeReportId(): int
    {
        $id = request()->route('id');

        if ($id === null) {
            return 0;
        }

        if (! is_string($id) || ! preg_match('/^[1-9][0-9]{0,17}$/', $id)) {
            abort(404);
        }

        return (int) $id;
    }

    public function index(Content $content)
    {
        // The permission first: a request for something that does not exist is answered 404 only to an
        // account that may look. Then what the page does not serve (export, array parameters).
        \Encore\Admin\Auth\Permission::check('browse-' . $this->permission_name);
        \App\Admin\Support\ReportRequestGuard::refuse(['id', 'name', 'from_date', 'to_date', 'changes_type', 'charger_id', 'page', 'per_page'], allowExport: $this->chargeReportAllowsExport());

        return parent::index($content
            ->title(trans("Reports"))
            ->row(function (Row $row) {
                $row->column(12, function (Column $column) {
                    $box = new Box();
                    if (($title = $this->chargeReportBoxTitle()) !== null) {
                        $box->title($title);
                    }
                    $box->content($this->combinedContent());
                    $column->append($box);
                });
            }));
    }

    protected function combinedContent()
    {
        $tabs = $this->chargeReportHeader();
        $grid = $this->grid()->render();

        return "<div class='pnl-mb-md'>{$tabs}</div>{$grid}";
    }

    protected function grid()
    {
        $grid = $this->result();
        $grid->disableExport(! $this->chargeReportAllowsExport());
        $grid->disableActions();
        $grid->disableCreateButton();
        $grid->disableColumnSelector();

        return $grid;
    }

    public function form()
    {
        $form = new Form(new Charge);
        return $form;
    }

    protected function result()
    {
        $dash = request("name") != "app";

        $grid = new Grid(new Charge());

        $grid->filter(function (Grid\Filter $filter) {

            $filter->expand();

            $filter->disableIdFilter();
            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $date = UserCommon::arabicToEnglishNumbers($this->input);
                    $query->whereDate('created_at', '>=', $date);
                }, __('from_date'), 'from_date')->date();
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $date = UserCommon::arabicToEnglishNumbers($this->input);

                    $query->whereDate('created_at', '<=', $date);
                }, __('to_date'), 'to_date')->date();
            });

            $this->chargeReportExtraFilters($filter);
        });

        $this->chargeReportScope($grid->model());
        $this->chargeReportChargerTypes($grid->model(), $dash);

        // Both parties of every row and the reason of every row are read for the page, not per row (a page of 100 charges asked for
        // 100 admin accounts and 100 invoices one by one).
        $grid->model()->with(\Modules\Wallet\Services\Charges\ChargePartyPresenter::pageRelations());
        $grid->model()->collection(function ($charges) {
            \Modules\Wallet\Services\Charges\ChargePartyPresenter::preparePage($charges);
            $this->chargeReportPrefetchReasons($charges);

            return $charges;
        });

        $imageMustExist = $this->chargeReportChargerImageMustExist();
        $reasonOf = fn ($charge) => $this->chargeReportReason($charge);

        $grid->column('id', __('transaction id'));
        $grid->column('charger_id', __("created by"))->display(function () use ($imageMustExist) {

            $sender = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($this);
            $name = e($sender['name']);
            $uid = e($sender['uid']);
            $path = $sender['image'];
            $showUrl = e($sender['url']);

            $defaultImage = asset("images/businessman-icon.jpg");
            $url = $path ?? $defaultImage;
            if ($imageMustExist && !isImageExists($url)) {
                $url = $defaultImage;
            }

            $image = handleShowImageWithTypes($this->id, $url, 40, 40);

            return "
                 <a href='{$showUrl}' class='pnl-plain-link pnl-row-c'>

                <div class='pnl-row-c'>
                    $image
                    <div>
                        <strong>$name</strong><br>
                        <span class='pnl-t-muted pnl-small'>UID: $uid</span>
                    </div>
                </div>
             </a>

            ";
        });
        $grid->column('amount_and_usd', __('coins & USD'))->display(function () {
            $coin = number_format($this->amount); // Assuming 'amount' is the coin value
            $usd = $this->usd;

            $coinIcon = \Modules\Wallet\Support\CoinImageMirror::url();
            $usdIcon = asset('images/dollar.jpg');

            return "
                    <div class='pnl-col-c'>
                        <div class='pnl-row-c pnl-row-c--tight'>
                            <span>{$coin}</span>
                            <img src='{$coinIcon}' alt='Coin' width='20' height='20'>
                        </div>
                        <div class='pnl-row-c pnl-row-c--tight'>
                            <span>{$usd}</span>
                            <img src='{$usdIcon}' alt='USD' width='20' height='20'>
                        </div>
                    </div>
                ";
        });
        $grid->column('change_type', __('change_type'))
            ->display(function () {
                if ($this->amount > 0) {
                    return "<span class='pnl-t-success pnl-t-bold'>" . __('increase') . "</span>";
                } elseif ($this->amount < 0) {
                    return "<span class='pnl-t-danger pnl-t-bold'>" . __('decrease') . "</span>";
                } else {
                    return "<span class='pnl-t-muted'>" . __('no_change') . "</span>";
                }
            });
        $grid->column('balance_before', __("amount before"))->display(function ($coin) {
            $balance_after = $this->balance_before;
            $icon = \Modules\Wallet\Support\CoinImageMirror::url(); // أيقونة نزول إذا كان الرصيد بعد أقل من قبل

            return "<div class='pnl-row-c pnl-row-c--tight'>
                   <span>
                   " . number_format($balance_after) . "</span>
                   <img src='{$icon}' alt='USD' width='20' height='20'>
                   </div>";
        });

        $grid->column('balance_after', __("amount after"))->display(function () {

            $balance_after = $this->amount + $this->balance_before;
            $icon = asset('images/arrows.png'); // أيقونة صعود أو نزول حسب المبلغ

            return "<div class='pnl-row-c pnl-row-c--tight'>
            <span>
            " . number_format($balance_after) . "</span>
            <img src='{$icon}' alt='USD' width='20' height='20'>
            </div>";
        });

        $grid->column('custom_button2', __('Admin note'))->modal(__('Admin note'), function ($model) use ($reasonOf) {
            $reason = $reasonOf($this);

            if (!$reason) {
                return "<table class='table'><tr><td>" . __('No reasons available') . "</td><td>-</td></tr></table>";
            }

            $img = getDriverUrl() . '/' . $reason->invoice;
            $imgHtml = "<img style='--w:50px;--h:50px' src='" . e($img) . "' class='img img-thumbnail pnl-img' />";

            $html = "<table class='table pnl-wrap-cells'>";
            $html .= "<tr><td>" . __('Admin note') . "</td><td>" . htmlspecialchars((string) $reason->admin_note) . "</td></tr>";
            $html .= "<tr><td>" . __('Invoice') . "</td><td>" . $imgHtml . "</td></tr>";
            $html .= "</table>";

            return $html;
        });

        $grid->column('created_at', __('shipping date'));
        $grid->disableRowSelector();

        return $grid;
    }
}
