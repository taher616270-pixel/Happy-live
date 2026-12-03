<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;

use Encore\Admin\Auth\Permission;
use Carbon\Carbon;
use Modules\Wallet\Entities\Charge;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use App\Helpers\Common;
use Modules\Wallet\Entities\CoinLog;
use Encore\Admin\Admin;
use App\Helpers\UserCommon;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Encore\Admin\Layout\Row;
use Encore\Admin\Layout\Column;
use Encore\Admin\Layout\Content;
use Encore\Admin\Controllers\HasResourceActions;

class ChargeReportController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    public $permission_name = 'charger-reports';
    use HasResourceActions;

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans("Reports"))
            ->row(function (Row $row) {
                $row->column(12, function (Column $column) {
                    $column->append(\Illuminate\Support\Facades\Blade::render('<x-panel.card :title="$title">{!! $content !!}</x-panel.card>', ['title' => __('Fields'), 'content' => $this->combinedContent()]));
                });
            }));
    }

    private function combinedContent()
    {
        // The grid is rendered FIRST: rendering applies its filters, and the tiles read the very query it ran (#charge-tiles).
        $grid = $this->grid();
        $gridHtml = $grid->render();
        $tabs = $this->tabsComponent($grid);

        return $tabs . $gridHtml;
    }

    protected function grid()
    {
        $name = "result";
        if (request("name") == "stripe") {
            $name = "stripe";
        }
        if (request("name") == "in-app-purchas") {
            $name = "in_app_purchas";
        }
        if (request("name") == "exchange") {
            $name = "exchange";
        }

        $grid = $name;
        $grid = $this->{$grid}();
        $grid->disableexport();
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
        $charger_type = "";
        if (request("name") == "shipping-agency-activity") {
            $charger_type = "shipping-agency-activity";
        } elseif (request("name") == "host") {
            $charger_type = "host";
        } else {
            $charger_type = "dash";
        }

        $grid = new Grid(new Charge());
        $countryID = Common::filteredAreaIds();

        $grid->disableRowSelector();
        $grid->model()
            ->when($countryID, fn($q) =>
            $q->where(function ($q) use ($countryID) {
                $q->whereHas('receiver', fn($q) => $q->whereIn('country_id', $countryID))
                    ->orWhereHas('agency', fn($q) => $q->whereIn('country_id', $countryID));
            }))
            ->orderByDesc('created_at')->with([
                // 'sender',
                // 'sender.profile:id,user_id,avatar',
                'receiver',
                'receiver.profile:id,user_id,avatar',
                'admin',
                'admin.agency',
                'senderUser',
                'senderUser.profile:id,user_id,avatar',
                'receiveragency',

            ]);

        if ($charger_type == "dash") {
            $grid->model()->where('charger_type', "dash");
        } elseif (request("name") == "host") {

            $grid->model()->where('charger_type', 'host_agency')->with([
                'senderAgency',
                'senderAgency.owner',
                ...\App\Support\UserPayload::value(null, 'bag_eager', 'senderAgency.owner', [], ['shape' => 'packs'])
            ]);
        } else {
            $grid->model()->where(function ($query) {
                $query->where('charger_type', 'agency')
                    ->orWhere('user_type', 'agency');
            });
        }
        if ($charger_type == "shipping-agency-activity") {
            $this->filterShipping($grid);
        }

        if ($charger_type != "shipping-agency-activity") {
            $this->filterChargeDash($grid);
        }
        $grid->model()->when(request('from_date') && request('to_date'), function ($query,) {

            $start = Carbon::parse(convertArabicToEnglishNumbers(request('from_date')))->startOfDay();
            $end = Carbon::parse(convertArabicToEnglishNumbers(request('to_date')))->endOfDay();
            $query->whereBetween('created_at', [$start, $end]);
        })->when(!request('from_date'), function ($query,) {

            $start = now()->startOfMonth();
            $end = $end = now()->endOfMonth();
            $query->whereBetween('created_at', [$start, $end]);
        });
        // the recipient/sender cells ask each row's user for its name-colour pack (two queries a row): read the page's packs once
        $grid->model()->collection(function ($charges) {
            \Modules\Wallet\Services\Charges\ChargePartyPresenter::preparePage($charges);
            return $charges;
        });
        $grid->column('id', __('transaction id'));
        $grid->column('charger_id', __("sender"))->display(function () use ($charger_type) {

            $sender = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($this);
            if (empty($sender['name']) && empty($sender['uid'])) {
                return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Unknown'));
            }

            $name = e($sender['name']);
            $userUid = e($sender['uid']);
            $path = $sender['image'];
            $showUrl = e($sender['url']);
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            // Check if the image exists
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            return \Modules\PaymentGateways\Admin\Support\GridCells::person(html_entity_decode((string) $name, ENT_QUOTES), 'UID: ' . html_entity_decode((string) $userUid, ENT_QUOTES), $showUrl, $url);
        });
        $grid->column('user_id', __('recipient'))->display(function ($recever) {

            $sender = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getReceiverInfo($this);
            if (empty($sender['name']) && empty($sender['uid'])) {
                return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Unknown'));
            }
            $name = e($sender['name']);
            $uid = e($sender['uid']);
            $path = $sender['image'];
            $defaultImage = asset("images/businessman-icon.jpg");
            $showUrl = e($sender['url']);
            $url = getImagePath($path) ?? $defaultImage;

            // Check if the image exists
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            return \Modules\PaymentGateways\Admin\Support\GridCells::person(html_entity_decode((string) $name, ENT_QUOTES), 'UID: ' . html_entity_decode((string) $uid, ENT_QUOTES), $showUrl, $url);
        });

        if (request("name") == "dash") {
            $grid->column('agency_id', __('Agency'))->display(function () {
                if (!$this->agency) {
                    return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('No Agency'));
                }

                $name = e($this->agency->name ?? 'Unknown Agency');
                $coins = number_format($this->agency->coins ?? 0);
                $path = $this->agency->img ?? '';
                $defaultImage = asset("images/agency-icon.jpg");
                $url = getImagePath($path) ?? $defaultImage;
                $icon = \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon(); // تأكد من وجود الصورة في هذا المسار

                if (!isImageExists($url)) {
                    $url = $defaultImage;
                }

                $image = handleShowImageWithTypes($this->id, $url, 40, 40);

                return \Modules\PaymentGateways\Admin\Support\GridCells::person(html_entity_decode((string) $name, ENT_QUOTES), __('Coins') . ': ' . $coins, null, $url);
            });
        }

        $grid->column('usd', __('amount $'))->display(function ($coin) {
            $icon = asset('images/dollar.jpg'); // تأكد من وجود الصورة في هذا المسار
            return \Modules\PaymentGateways\Admin\Support\GridCells::amount(number_format($coin), $icon);
        });

        $image = \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon();
        $grid->column('amount', __('coins'))
            ->display(function ($coin) {
                $image = \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon(); // تأكد من أن الصورة موجودة

                return \Modules\PaymentGateways\Admin\Support\GridCells::amount($coin, $image);
            });

        if ($charger_type == "dash") {
            $grid->column('status', __('Status'))->display(function () {
                if ($this->amount > 1) {
                    return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Increment'), 'success');
                } elseif ($this->amount < 0) {
                    return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Decrement'), 'danger');
                }
            });
        }

        $grid->column('created_at', __('shipping date'));
        if (request("name") == "host" || request("name") == null) {
            $grid->tools(function (Grid\Tools $tools) {
                $query = http_build_query([
                    'from_date' => request('from_date') ? convertArabicToEnglishNumbers(request('from_date')) : '',
                    'to_date' => request('from_date') ? convertArabicToEnglishNumbers(request('to_date')) : '',
                    'filter_type' => request('filter_type'),
                    'filtering' => request('filtering'),
                    'name' => request("name"),
                ]);

                $tools->append(\Modules\PaymentGateways\Admin\Support\GridCells::button(url('/admin/exchange-charge-history') . '?' . $query, __('paymentgateways::admin.exportExcel'), 'fa fa-download', 'secondary', 'sm', '_blank'));
            });
        }

        $this->extendGrid($grid);
        return $grid;
    }

    public function filterShipping($grid)
    {
        $grid->filter(function (Grid\Filter $filter) {

            if (!request()->has('filter_type')) {
                request()->merge(['filter_type' => 'shipping']);
            }
            $filter->disableIdFilter();
            $filter->expand();

            $filter->column(1 / 4, function ($filter) {
                $filter->where(function () {}, __('Type'), 'filter_type')
                    ->select([
                        'user' => 'User',
                        'shipping' => 'Shipping Agency',
                    ])->default('shipping');
            });

            $filter->column(3 / 4, function ($filter) {
                $filter->where(function ($query) {
                    $type = request('filter_type');
                    $value = trim($this->input);

                    if ($type === 'user') {
                        $query->whereHas('senderUser', fn($q) => $q->where('uid', $value))
                            ->orWhereHas('receiverUser', fn($q) => $q->where('uid', $value));
                    } elseif ($type === 'shipping') {
                        $query->whereHas('senderShippingAgency', fn($q) => $q->where('id', $value))
                            ->orWhereHas('shippingAgency', fn($q) => $q->where('id', $value));
                    }
                }, __('Dynamic Sender/Receiver Filter'));
            });

            $filter->column(1 / 4, function ($filter) {
                $filter->where(function () {}, __('sender type'), 'sender_type')
                    ->select([
                        'user' => 'User',
                        'shipping' => 'Shipping Agency',
                    ])->default('shipping');
            });

            $filter->column(3 / 4, function ($filter) {
                $filter->where(function ($query) {
                    $type = request('sender_type');
                    $value = trim($this->input);

                    if ($type === 'user') {
                        $query->whereHas('senderUser', fn($q) => $q->where('uid', $value));
                    } elseif ($type === 'shipping') {
                        $query->whereHas('senderShippingAgency', fn($q) => $q->where('id', $value));
                    }
                }, __('Sender UID or Shipping Agency ID'));
            });

            $filter->column(1 / 4, function ($filter) {
                $filter->where(function () {}, __('receiver type'), 'receiver_type')
                    ->select([
                        'user' => 'User',
                        'shipping' => 'Shipping Agency',
                    ])->default('shipping');
            });

            $filter->column(3 / 4, function ($filter) {
                $filter->where(function ($query) {
                    $type = request('receiver_type');
                    $value = trim($this->input);

                    if ($type === 'user') {
                        $query->whereHas('receiverUser', fn($q) => $q->where('uid', $value));
                    } elseif ($type === 'shipping') {
                        $query->whereHas('shippingAgency', fn($q) => $q->where('id', $value));
                    }
                }, __('Receiver UID or Shipping Agency ID'));
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $from = request('from_date');
                }, __('From Date'), 'from_date')->date()->default(now()->startOfMonth()->toDateString());
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $to = request('to_date');
                }, __('To Date'), 'to_date')->date()->default(convertArabicToEnglishNumbers(request('to_date')));
            });
        });
    }
    public function filterChargeDash($grid)
    {
        $grid->filter(function (Grid\Filter $filter) {
            $filter->disableIdFilter();
            $filter->expand();
            $filter->column(1 / 4, function ($filter) {
                $filter->where(function () {}, __('Type'), 'filter_type')
                    ->select([
                        'user' => 'User',
                        'shipping' => 'Shipping Agency',
                    ])->default('shipping');
            });

            $filter->column(3 / 4, function ($filter) {
                $filter->where(function ($query) {
                    $input = $this->input;
                    $type = request('filter_type');
                    if ($type == 'user') {
                        $query->whereHas('receiverUser', function ($q) use ($input) {
                            $q->where('uid', $input)
                                ->orWhere('name', 'like', "%$input%");
                        });
                    } else {
                        $query->whereHas('receiver', function ($q) use ($input) {
                            $q->where('id', $input)
                                ->orWhere('name', 'like', "%$input%");
                        });
                    }
                }, __('Receiver UID or Shipping Agency ID'), 'filtering');
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {}, __('From Date'), 'from_date')->date()->default(now()->startOfMonth()->toDateString());
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {}, __('To Date'), 'to_date')->date()->default(convertArabicToEnglishNumbers(request('to_date')));
            });
        });
    }

    protected function stripe()
    {
        $grid = new Grid(new CoinLog());
        $countryID = Common::filteredAreaIds();

        $grid->disableRowSelector();

        $grid->model()->when(!request('from_date'), function ($query,) {

            $start =   now()->startOfMonth();

            $end = $end = now()->endOfMonth();
            $query->where('created_at', '>=', $start);
        })->with([
            'user',
            ...(\App\Support\KnownRelations::of(\App\Models\User::class, ['profile']) !== [] ? ['user.profile'] : []),
        ])
            ->when($countryID, fn($q) => $q->whereHas('user', fn($q) => $q->whereIn('country_id', $countryID)))
            ->orderByDesc('created_at');

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
             $filter->disableIdFilter();
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('user.uid', __('charger'));
                $filter->equal('trx', __('trx'));
                 $filter->equal('id', __('transaction id'));

                $filter->where(function ($query) {
                    if ($this->input !== '') {
                        $query->where('method', $this->input);
                    }
                }, __('Select type'), 'method')->select(
                    ['' => __('All')] + PaymentCoin::orderBy('type')->pluck('title', 'type')->toArray()
                );

                $filter->equal('status', __('Status'))->select([
                    '' => __('All'),
                    1 => __('success'),
                    0 => __('failed'),
                ]);
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $from = request('from_date')
                        ? Carbon::parse(convertArabicToEnglishNumbers(request('from_date')))
                        : now()->startOfMonth();
                    $query->where('created_at', '>=', $from->startOfDay());
                }, __('From Date'), 'from_date')->date()->default(now()->startOfMonth()->toDateString());

                $filter->where(function ($query) {
                    if ($to = request('to_date')) {
                        $end = Carbon::parse(convertArabicToEnglishNumbers($to))->endOfDay();
                        $query->where('created_at', '<=', $end);
                    }
                }, __('To Date'), 'to_date')->date();
            });
        });



        // The stripe tab's own "Total success charges" header summed CoinLog with no country scope (a country-scoped operator saw every country's
        // total there). The tile above the grid says the same thing (paid dollars of the successful rows), from the grid's own query.

        $grid->column('id', __('transaction id'));

        $grid->column('user_id', __('charger'))->display(function () {
            $user = $this->user;
            if (!$user) {
                return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Unknown'));
            }

            $name = $user->name ?? '';
            $uid = $user->uid ?? 0;
            $path = \App\Support\Avatar::of($user) ?? null;
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            $image = handleShowImageWithTypes($this->id, $url, 40, 40);
            $editUrl = $this->user ? url("admin/users/{$this->user->id}") : '';
            $name = e($name);
            $uid = e($uid);
            return \Modules\PaymentGateways\Admin\Support\GridCells::person(html_entity_decode((string) $name, ENT_QUOTES), 'UID: ' . html_entity_decode((string) $uid, ENT_QUOTES), $editUrl, $url);
        });

        // what the payment paid, from the row itself: the column used to be `coin.usd`, a relation registered at boot, which the grid library cannot
        // see (method_exists) and answered with a bogus column named "display" and a 500 on the whole tab
        $grid->column('paid_usd', __('paymentgateways::admin.dollar'))->display(function ($usd) {
            $icon = asset('images/dollar.jpg');
            return \Modules\PaymentGateways\Admin\Support\GridCells::amount($usd, $icon);
        });

        $grid->column('obtained_coins', __('Amount'))->display(function ($coin) {
            $icon = \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon();
            return \Modules\PaymentGateways\Admin\Support\GridCells::amount(number_format($coin), $icon);
        });

        $grid->column('trx', __('trx'));
        //     $paymentCoin = PaymentCoin::find($value);
        //     return $paymentCoin ? __($paymentCoin->title) : '';
        // });
        $grid->column('method', __('type'));

        $grid->column('status', __('Status'))->display(function () {
            return match ($this->status) {
                1 => \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Success'), 'success'),
                0 => \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Failed'), 'danger'),
                default => ''
            };
        });

        $grid->column('created_at', __('shipping date'));
        $this->extendGrid($grid);
        $grid->tools(function (Grid\Tools $tools) {
            $userUid = request('uid') ?? (request('user')['uid'] ?? null);
            $query = http_build_query([
                'from_date' => request('from_date') ? convertArabicToEnglishNumbers(request('from_date')) : '',
                'to_date' => request('to_date') ? convertArabicToEnglishNumbers(request('to_date')) : '',
                'trx' => request('trx'),
                'status' => request('status'),
                'method' => request('method'),
                'uid' => $userUid,
            ]);

            $tools->append(\Modules\PaymentGateways\Admin\Support\GridCells::button(url('/admin/exchange-coin-history') . '?' . $query, __('paymentgateways::admin.exportExcel'), 'fa fa-download', 'secondary', 'sm', '_blank'));
        });

        return $grid;
    }

    protected function in_app_purchas()
    {

        $grid = new Grid(new CoinLog());
        $countryID = Common::filteredAreaIds();

        $grid->disableRowSelector();

        $grid->model()->when(request('from_date') && request('to_date'), function ($query,) {

            $start = Carbon::parse(convertArabicToEnglishNumbers(request('from_date')))->startOfDay();
            $end = Carbon::parse(convertArabicToEnglishNumbers(request('to_date')))->endOfDay();
            $query->whereBetween('created_at', [$start, $end]);
        })->when(!request('from_date'), function ($query,) {

            $start = now()->startOfMonth();
            $end = $end = now()->endOfMonth();
            $query->whereBetween('created_at', [$start, $end]);
        })->when($countryID, fn($q) => $q->whereHas('user', fn($q) => $q->whereIn('country_id', $countryID)))
            ->orderByDesc('created_at')->where('method', 'google_pay');

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('user.uid', __('charger'));
            });
            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    if ($this->input !== '' && $this->input !== null) {
                        $query->where('method', $this->input);
                    }
                }, __('Select type'), 'name_for_url_shortcut')->select([
                    '' => __('All'),
                    'google_pay' => __('Google Pay'),
                ]);
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $from = request('from_date')
                        ? Carbon::parse(convertArabicToEnglishNumbers(request('from_date')))
                        : now()->startOfMonth();
                    $query->where(
                        'created_at',
                        '>=',
                        $from->startOfMonth()
                    );
                }, __('From Date'), 'from_date')
                    ->date()
                    ->default(now()->startOfMonth()->toDateString());
            });
            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    if ($to = request('to_date')) {
                        $end = Carbon::parse(convertArabicToEnglishNumbers($to))->endOfDay();
                        $query->whereDate('created_at', '<=', $end);
                    }
                }, __('To Date'), 'to_date')->date();
            });
        });


        $grid->quickSearch();
        $grid->column('id', __('id'));
        $grid->column('user_id', __('charger'))->display(function ($recever) {
            if (!$this->user) {
                return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Unknown'));
            }
            $name = e($this->user->name ?? '');
            $uid = e(@$this->user->uid ?? 0);
            $path = \App\Support\Avatar::of($this->user);
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            // Check if the image exists
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            $image = handleShowImageWithTypes($this->id, $url, 40, 40);
            $editUrl = $this->user ? url("admin/users/{$this->user->id}") : '';
            return \Modules\PaymentGateways\Admin\Support\GridCells::person(html_entity_decode((string) $name, ENT_QUOTES), 'UID: ' . html_entity_decode((string) $uid, ENT_QUOTES), $editUrl, $url);
        });

        $grid->column('obtained_coins', __('amount'))->display(function ($coin) {
            $icon = \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon(); // تأكد من وجود الصورة في هذا المسار
            return \Modules\PaymentGateways\Admin\Support\GridCells::amount(number_format($coin), $icon);
        });
        $grid->column('trx', __('trx'));
        $grid->column('status', __('Status'))->display(function () {
            if ($this->status == 1) {
                return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Success'), 'success');
            } elseif ($this->status == 0) {
                return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Failed'), 'danger');
            }
        }); // Allows rendering raw HTML

        $grid->column('method', __('type'))->display(function ($value) {
            $options = [
                'google_pay' => __('google pay'),
            ];

            return $options[$value] ?? $value;
        });
        $grid->column('created_at', __('shipping date'));
        // The "Return" button (ReturnDiAction) is retired (meow-live-backend#345,
        // owner decision: no chargeback feature at all). It reversed the coin_logs row and
        // deleted it, so there was never a persisted "returned" state to show read-only.
        $this->extendGrid($grid);
        return $grid;
    }

    protected function exchange()
    {
        abort_unless(\App\Support\FeatureModels::has('exchange_log'), 404);
        $grid = new Grid(app(\App\Support\FeatureModels::of('exchange_log')));
        $countryID = Common::filteredAreaIds();

        $grid->disableRowSelector();

        $grid->model()->with([
            'user',
            ...(\App\Support\KnownRelations::of(\App\Models\User::class, ['profile']) !== [] ? ['user.profile'] : []),
        ])
            ->when(request('from_date') && request('to_date'), function ($query,) {

                $start = Carbon::parse(convertArabicToEnglishNumbers(request('from_date')))->startOfDay();
                $end = Carbon::parse(convertArabicToEnglishNumbers(request('to_date')))->endOfDay();
                $query->whereBetween('created_at', [$start, $end]);
            })->when(!request('from_date'), function ($query,) {

                $start = now()->startOfMonth();
                $end = $end = now()->endOfMonth();
                $query->whereBetween('created_at', [$start, $end]);
            })->when($countryID, fn($q) => $q->whereHas('user', fn($q) => $q->whereIn('country_id', $countryID)))
            ->orderByDesc('created_at')->where('status', 1);
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('user.uid', __('charger'));
            });

            $filter->column(1 / 6, function ($filter) {
                $filter->where(function ($query) {
                    $from = request('from_date')
                        ? Carbon::parse(convertArabicToEnglishNumbers(request('from_date')))
                        : now()->startOfMonth();
                    $query->where(
                        'created_at',
                        '>=',
                        $from->startOfMonth()
                    );
                }, __('From Date'), 'from_date')
                    ->date()
                    ->default(now()->startOfMonth()->toDateString());

                $filter->where(function ($query) {
                    if ($to = request('to_date')) {
                        $end = Carbon::parse(convertArabicToEnglishNumbers($to))->endOfDay();
                        $query->whereDate('created_at', '<=', $end);
                    }
                }, __('To Date'), 'to_date')->date();
            });
        });



        $grid->quickSearch();
        $grid->column('id', __('id'));
        $grid->column('user_id', __('charger'))->display(function ($recever) {
            if (!$this->user) {
                return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Unknown'));
            }
            $name = e($this->user->name ?? '');
            $uid = e(@$this->user->uid ?? 0);
            $path = \App\Support\Avatar::of($this->user);
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            // Check if the image exists
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            $image = handleShowImageWithTypes($this->id, $url, 40, 40);
            $showUrl = $this->user->id ? url("admin/users/{$this->user->id}") :  '';
            return \Modules\PaymentGateways\Admin\Support\GridCells::person(html_entity_decode((string) $name, ENT_QUOTES), 'UID: ' . html_entity_decode((string) $uid, ENT_QUOTES), $showUrl, $url);
        });
        $grid->column('diamonds', __('diamonds'))->display(function ($usd) {

            $image = asset('images/diamond.jpg'); // تأكد من أن الصورة موجودة

            return \Modules\PaymentGateways\Admin\Support\GridCells::amount($usd, $image);
        });

        $grid->column('value', __('amount'))->display(function ($coin) {
            $icon = \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon(); // تأكد من وجود الصورة في هذا المسار
            return \Modules\PaymentGateways\Admin\Support\GridCells::amount(number_format($coin), $icon);
        });

        $grid->column('status', __('Status'))->display(function () {
            if ($this->status == 1) {
                return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Success'), 'success');
            } elseif ($this->status == 0) {
                return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Failed'), 'danger');
            }
        });
        $grid->column('created_at', __('shipping date'));
        $grid->tools(function (Grid\Tools $tools) {
            $userUid = request('uid') ?? (request('user')['uid'] ?? null);
            $query = http_build_query([
                'from_date' => request('from_date') ? convertArabicToEnglishNumbers(request('from_date')) : '',
                'to_date' => request('from_date') ? convertArabicToEnglishNumbers(request('to_date')) : '',
                'uid' => $userUid,
            ]);

            $tools->append(\Modules\PaymentGateways\Admin\Support\GridCells::button(url('/admin/exchange-diamond-history') . '?' . $query, __('paymentgateways::admin.exportExcel'), 'fa fa-download', 'secondary', 'sm', '_blank'));
        });

        $this->extendGrid($grid);
        return $grid;
    }

    private function tabsComponent(Grid $grid)
    {
        return view('payment_gateways::report.charge', ['tiles' => $this->tiles($grid)])->render();
    }

    /**
     * The tiles above the grid: each one is the total of EXACTLY the rows the grid shows - its filters, its default month, its country scope -
     * because it is summed from the grid's own query (no page, no order). It used to be a sum over the whole table, so a range with an empty grid
     * still showed the all-time figure.
     *
     * Money is counted the way each tab means it: charges by `amount`/`usd`; payments by the SUCCESSFUL rows (status 1) of what the grid lists, in
     * obtained coins and paid dollars (the grid's own method / status filters narrow it).
     *
     * @return list<array{key: string, label: string, icon: string, tone: string, value: string}>
     */
    private function tiles(Grid $grid): array
    {
        $rows = fn () => $grid->model()->getQueryBuilder()->reorder();
        $tile = fn (string $key, string $label, string $icon, string $tone, $sum) => [
            'key' => $key, 'label' => $label, 'icon' => $icon, 'tone' => $tone, 'value' => number_format((float) $sum, 2),
        ];

        switch (request('name')) {
            case 'shipping-agency-activity':
                return [
                    $tile('receiver', __('Total recharge to recharge agencies'), 'fa-arrow-down', 'accent', $rows()->where('user_type', 'agency')->sum('amount')),
                    $tile('sender', __('Total recharge from recharge agencies'), 'fa-arrow-up', 'danger', $rows()->where('charger_type', 'agency')->sum('amount')),
                ];
            case 'stripe':
            case 'in-app-purchas':
                // a store test purchase (is_test, a license tester) is listed but is not a sale of the totals
                $paid = fn () => $rows()->where('status', 1)->when(\App\Support\SchemaProbe::hasColumn('coin_logs', 'is_test'), fn ($q) => $q->where('is_test', 0));

                return [
                    $tile('dollar', __('total transfer dollars'), 'fa-dollar-sign', 'success', $paid()->sum('paid_usd')),
                    $tile('coins', __('total transfer coins'), 'fa-coins', 'warning', $paid()->sum('obtained_coins')),
                ];
            case 'exchange':
                return [
                    $tile('diamonds', __('total diamonds'), 'fa-gem', 'info', $rows()->sum('diamonds')),
                    $tile('coins', __('total coins'), 'fa-coins', 'warning', $rows()->sum('value')),
                ];
            default: // dash and host: the grid already holds only that tab's charges
                return [
                    $tile('dollar', __('total transfer dollars'), 'fa-dollar-sign', 'success', $rows()->sum('usd')),
                    $tile('coins', __('total transfer coins'), 'fa-coins', 'warning', $rows()->sum('amount')),
                ];
        }
    }

    public function showChargeReports(Content $content, $agency_id)
    {
        if (!request()->has('scope')) {
            return redirect()->to(url()->current() . '?scope=dash');
        }

        return $content
            ->title(__('Charge Reports'))
            ->row(function ($row) use ($agency_id) {
                $row->column(12, $this->gridTabs($agency_id)); // <-- Tab buttons
            })
            ->row(function ($row) use ($agency_id) {
                $row->column(12, $this->customGrid($agency_id)); // <-- Main grid
            });
    }

    protected function gridTabs($agency_id)
    {
        $scope = request('scope', 'dash');

        $html = \Illuminate\Support\Facades\Blade::render(<<<'BLADE'
<x-panel.tabs :label="__('Charge Reports')">
    <x-panel.tab href="?scope=dash" :active="$scope === 'dash'">{{ __('Charged by dash') }}</x-panel.tab>
    <x-panel.tab href="?scope=not_dash" :active="$scope === 'not_dash'">{{ __('Charged by app') }}</x-panel.tab>
</x-panel.tabs>
BLADE, ['scope' => $scope]);

        return $html;
    }

    protected function customGrid($agency_id)
    {
        $grid = new Grid(new Charge());
        $grid->disableRowSelector();
        $grid->model()->where('user_id', $agency_id)->where('user_type', 'agency');

        // Apply scope based on query parameter
        $scope = request('scope');
        if ($scope === 'dash') {
            $grid->model()->where('charger_type', 'dash');
        } else {
            $grid->model()->where('charger_type', '!=', 'dash');
        }

        // Add filters
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->where(function ($query) {
                $date = UserCommon::arabicToEnglishNumbers($this->input);
                $query->whereDate('created_at', '>=', $date);
            }, __('from_date'), 'from_date')->date();

            $filter->where(function ($query) {
                $date = UserCommon::arabicToEnglishNumbers($this->input);
                $query->whereDate('created_at', '<=', $date);
            }, __('to_date'), 'to_date')->date();
        });

        // Define columns
        $grid->column('id', __('ID'));
        if ($scope === 'dash') {
            $grid->column('admin.name', __('created by'))->display(function () {
                $name = e($this->admin->name ?? '');
                $path = $this->admin->avatar ?? null;
                $id = $this->admin->id ?? 0;
                $defaultImage = asset("images/businessman-icon.jpg");
                $url = getImagePath($path) ?? $defaultImage;

                if (!isImageExists($url)) {
                    $url = $defaultImage;
                }

                $image = handleShowImageWithTypes($this->id, $url, 40, 40);

                $showUrl = '#';
                if ($this->admin && $this->admin->id) {
                    $showUrl = url("admin/auth/users/{$this->admin->id}");
                }

                return \Modules\PaymentGateways\Admin\Support\GridCells::person(html_entity_decode((string) $name, ENT_QUOTES), 'ID: ' . $id, $showUrl, $url);
            });
        }

        if ($scope !== 'dash') {

            $grid->column('charger_id', __("charger"))->display(function () {

                $sender = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($this);
                if (empty($sender['name']) && empty($sender['uid'])) {
                    return \Modules\PaymentGateways\Admin\Support\GridCells::note(__('Unknown'));
                }

                $name = e($sender['name']);
                $userUid = e($sender['uid']);
                $path = $sender['image'];
                $showUrl = e($sender['url']);
                $defaultImage = asset("images/businessman-icon.jpg");
                $url = getImagePath($path) ?? $defaultImage;

                // Check if the image exists
                if (!isImageExists($url)) {
                    $url = $defaultImage;
                }

                return \Modules\PaymentGateways\Admin\Support\GridCells::person(html_entity_decode((string) $name, ENT_QUOTES), 'UID: ' . html_entity_decode((string) $userUid, ENT_QUOTES), $showUrl, $url);
            });
        }

        $grid->column('amount_and_usd', __('coins & USD'))->display(function () {
            $coin = number_format($this->amount); // Assuming 'amount' is the coin value
            $usd = $this->usd;

            $coinIcon = \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon();
            $usdIcon = asset('images/dollar.jpg');

            return \Modules\PaymentGateways\Admin\Support\GridCells::stack(\Modules\PaymentGateways\Admin\Support\GridCells::amount($coin, $coinIcon), \Modules\PaymentGateways\Admin\Support\GridCells::amount($usd, $usdIcon));
        });
        if ($scope == 'dash') {
            $grid->column('balance_before', __("amount before"))->display(function ($coin) {
                $balance_after = $this->balance_before;
                $icon = \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon(); // أيقونة نزول إذا كان الرصيد بعد أقل من قبل

                return \Modules\PaymentGateways\Admin\Support\GridCells::amount(number_format($balance_after), $icon);
            });

            $grid->column('balance_after', __("amount after"))->display(function () {

                $balance_after = $this->amount + $this->balance_before;
                $icon = asset('images/arrows.png'); // أيقونة صعود أو نزول حسب المبلغ

                return \Modules\PaymentGateways\Admin\Support\GridCells::amount(number_format($balance_after), $icon);
            });

            $grid->column('custom_button2', __('paymentgateways::admin.admin_note'))->modal(__('paymentgateways::admin.admin_note'), function ($model) {
                $reason = \Modules\Wallet\Entities\ChargeInvoice::where('charge_id', $this->id)->first();

                if (!$reason) {
                    return new \Encore\Admin\Widgets\Table(
                        [__('Field Name'), __('Value')],
                        [[__('No reasons available'), '-']]
                    );
                }

                $invoicePath = $reason->invoice ?? '';
                $imgUrl = $invoicePath ? getDriverUrl() . '/' . $invoicePath : '';
                $imgTag = $imgUrl
                    ? \App\Admin\Support\GridImage::product($imgUrl, $reason->id, \App\Admin\Support\GridImage::KIND_IMAGE)
                    : '-';

                $reasonText = $reason->admin_note;

                $reasonDiv = \Illuminate\Support\Facades\Blade::render('<x-panel.code :text="$text" block wrap />', ['text' => (string) $reasonText]);

                $results = [
                    __('paymentgateways::admin.admin_note') => $reasonDiv,
                    __('Invoice') => $imgTag,
                ];

                return new \Encore\Admin\Widgets\Table(
                    [__('Field Name'), __('Value')],
                    collect($results)->map(fn($v, $k) => [$k, $v])->values()->all()
                );
            });
        }
        if ($scope === 'not_dash') {
            // dd(123);
            $grid->column('amount_type', __('status'))->display(function () use ($agency_id) {
                return $this->user_id == $agency_id ? __('increment') : __('decrement');
            });
        } else {
            $grid->column('amount_type', __('status'))->display(function () {
                return $this->amount < 0 ? __('decrement') : __('increment');
            });
        }
        $grid->column('created_at', __('charge date'));
        $grid->tools(function (Grid\Tools $tools) {
            $url = '/admin/charges';
            $button = \Modules\PaymentGateways\Admin\Support\GridCells::button($url, __('back'), 'fa fa-arrow-left');
            $tools->append($button);
        });
        // Disable unnecessary buttons
        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableActions();

        return $grid;
    }
}
