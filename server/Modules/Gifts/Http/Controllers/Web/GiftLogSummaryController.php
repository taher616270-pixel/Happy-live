<?php

namespace Modules\Gifts\Http\Controllers\Web;

use Carbon\Carbon;
use Encore\Admin\Grid;
use Modules\Gifts\Entities\GiftLogSummary;
use Modules\Gifts\Support\GiftSummaryCache;
use Modules\Gifts\Support\GiftSummaryTabs;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Admin\Controllers\MainController;

class GiftLogSummaryController extends MainController
{
    public $permission_name = 'gift-logs';

    /**
     * The tab shown when the url names none: the first one the page has (the places tab while the places feature is installed).
     */
    protected static function defaultFilter(): string
    {
        return array_key_first(self::tabs()) ?? 'users_no_agency';
    }

    /**
     * The tabs of the page: the ones other features register (places, agencies) and the two the page draws itself.
     *
     * @return array<string, string> key => label
     */
    protected static function tabs(): array
    {
        $tabs = [];
        foreach (GiftSummaryTabs::all() as $key => $tab) {
            $tabs[$key] = ($tab['label'])();
        }
        $tabs['users_no_agency'] = __('User without agency');
        $tabs['monthly_ranking'] = __('Monthly Ranking');

        return $tabs;
    }

    /** The sub-title of the page: the tabs it lists (the three of the full set keep the sentence the page always had). */
    protected static function describeTabs(): string
    {
        return implode(' - ', array_values(array_diff_key(self::tabs(), ['monthly_ranking' => 1])));
    }

    public function index(Content $content)
    {
        $filter = request()->input('filter', self::defaultFilter());

        return parent::index($content
            ->title(__('Gift Summary'))
            ->description($filter === 'monthly_ranking' ? __('Monthly Ranking') : self::describeTabs())
            ->row(function ($row) use ($filter) {
                $row->column(12, $this->refreshNotice());
                $row->column(12, $this->buildTabs($filter));
                if ($filter === 'monthly_ranking') {
                    $row->column(12, $this->buildRankingSubTabs());
                }
                $row->column(12, $this->grid());
            }));
    }

    protected function grid()
    {
        $grid = new Grid(new GiftLogSummary());
        $filter = request()->input('filter', self::defaultFilter());

        $this->applyModelFilter($grid, $filter);
        $this->addColumns($grid, $filter);

        // Standard filter for all tabs
        $grid->filter(function (Grid\Filter $gridFilter) {
                $gridFilter->expand();

                // Disable default ID filter to reorder it
                $gridFilter->disableIdFilter();

                // From Date (column 1) - start date
                $gridFilter->column(1 / 3, function ($gridFilter) {
                    $gridFilter->where(function ($query) {
                        if ($this->input) {
                            $start = Carbon::parse(convertArabicToEnglishNumbers($this->input));
                            $query->where('created_at', '>=', $start);
                        }
                    }, __('From Date'), 'from_date')->datetime();
                });

                // To Date (column 2) - end date
                $gridFilter->column(1 / 3, function ($gridFilter) {
                    $gridFilter->where(function ($query) {
                        if ($this->input) {
                            $end = Carbon::parse(convertArabicToEnglishNumbers($this->input));
                            $query->where('created_at', '<=', $end);
                        }
                    }, __('To Date'), 'to_date')->datetime();
                });

                // The filters of the tab (the places tab adds its place filter) - column 3
                $tabFilters = GiftSummaryTabs::get((string) request('filter', self::defaultFilter()))['filters'] ?? null;
                if ($tabFilters !== null) {
                    $gridFilter->column(1 / 3, $tabFilters);
                }

                // ID filter at the end (last column)
                $gridFilter->column(1 / 3, function ($gridFilter) {
                    $gridFilter->equal('id', __('ID'))->placeholder(__('ID'));
                });
            });

        // No custom CSS overrides - use dashboard theme colors (var(--primary-color))

        $grid->disableCreateButton();
        $grid->disableActions();
        $grid->disableExport();
        $grid->disableRowSelector();

        return $grid;
    }

    protected function applyModelFilter(Grid $grid, string $filter): void
    {
        $grid->model()
            ->when(GiftSummaryTabs::get($filter) !== null, function ($query) use ($filter) {
                (GiftSummaryTabs::get($filter)['model'])($query);
            })
            ->when($filter === 'users_no_agency', function ($query) {
                $query->select('receiver_id', DB::raw('SUM(giftPrice) as total'))
                    ->whereNull('agency_id')
                    ->whereHas('receiver', function ($q) {})
                    ->groupBy('receiver_id')
                    ->orderBy('receiver_id');
            })
            ->when($filter === 'monthly_ranking', function ($query) {
                $rankingType = request()->input('ranking_type', 'receiver');

                $column = $rankingType === 'sender' ? 'sender_id' : 'receiver_id';
                $relation = $rankingType === 'sender' ? 'sender' : 'receiver';

                // Default to current month if no date filter is applied
                $hasDateFilter = collect(request()->all())->filter(function ($value, $key) {
                    return !empty($value) && (in_array($key, ['to_date', 'from_date']) || preg_match('/^[a-f0-9]{32}$/', $key));
                })->isNotEmpty();

                if (!$hasDateFilter) {
                    $startOfMonth = Carbon::now()->startOfMonth()->toDateTimeString();
                    $endOfMonth = Carbon::now()->endOfMonth()->toDateTimeString();
                    $query->whereBetween('created_at', [$startOfMonth, $endOfMonth]);
                }

                $sortDir = request()->input('sort_dir', 'desc');
                $query->select($column, DB::raw('SUM(giftPrice) as total'))
                    ->whereHas($relation, function ($q) {})
                    ->groupBy($column)
                    ->orderBy('total', $sortDir === 'asc' ? 'asc' : 'desc')
                    ->orderBy($column);
            });
    }

    protected function addColumns(Grid $grid, string $filter): void
    {
        $grid->column('name', __('Name'))->display(function () use ($filter) {
            return self::renderEntityCard($this, $filter);
        });


        $grid->column('total', __('diamonds'))
            ->display(function () {
                $image = asset('images/diamond.jpg');
                return "<div style='display: flex; align-items: center; gap: 5px;'>
                    <span>" . number_format($this->total) . "</span>
                    <img src='{$image}' alt='💎' width='20' height='20'>
                </div>";
            });

        // the columns other features add to a tab (the place boom adds the visitors to the places tab)
        foreach (GiftSummaryTabs::columnsOf($filter) as $key => $column) {
            $cell = $column['cell'];
            $grid->column($key, ($column['label'])())->display(function () use ($cell) {
                return $cell($this);
            });
        }
    }

    /** The owner's decision: the page is cached, and says so, with the time of the last refresh. */
    protected function refreshNotice(): string
    {
        $text = __('Numbers refresh every :minutes minutes · Last update: :time', [
            'minutes' => (int) (GiftSummaryCache::TTL_SECONDS / 60),
            'time' => GiftSummaryCache::refreshedAt()->format('H:i'),
        ]);

        return view('gifts::admin.cells.refresh_notice', ['text' => $text])->render();
    }

    protected function buildTabs(string $active): string
    {
        $strip = [];
        foreach (self::tabs() as $key => $label) {
            $strip[] = [
                'name' => $label,
                'url' => request()->fullUrlWithQuery(['filter' => $key]),
                'active' => (string) $key === $active,
            ];
        }

        return view('panel.partials.pill-tab-strip', ['tabs' => $strip])->render();
    }

    protected function buildRankingSubTabs(): string
    {
        $subTab = request()->input('ranking_type', 'receiver');
        $sortDir = request()->input('sort_dir', 'desc');

        return view('gifts::admin.ranking_subtabs', [
            'subTab' => $subTab,
            'sortDir' => $sortDir,
            'receiverUrl' => request()->fullUrlWithQuery(['filter' => 'monthly_ranking', 'ranking_type' => 'receiver', 'sort_dir' => $sortDir]),
            'senderUrl' => request()->fullUrlWithQuery(['filter' => 'monthly_ranking', 'ranking_type' => 'sender', 'sort_dir' => $sortDir]),
            'descUrl' => request()->fullUrlWithQuery(['filter' => 'monthly_ranking', 'ranking_type' => $subTab, 'sort_dir' => 'desc']),
            'ascUrl' => request()->fullUrlWithQuery(['filter' => 'monthly_ranking', 'ranking_type' => $subTab, 'sort_dir' => 'asc']),
        ])->render();
    }

    protected static function renderEntityCard($row, string $filter): string
    {
        if ($tab = GiftSummaryTabs::get($filter)) {
            return ($tab['card'])($row);
        }

        if ($filter === 'users_no_agency' && $user = $row->receiver) {
            return self::entityDisplay($user->id, $user->name, \App\Support\Avatar::of($user), 'businessman-icon.jpg', url("admin/users/{$user->id}"));
        }

        if ($filter === 'monthly_ranking') {
            $rankingType = request()->input('ranking_type', 'receiver');
            $user = $rankingType === 'sender' ? $row->sender : $row->receiver;
            if ($user) {
                return self::entityDisplay($user->id, $user->name, \App\Support\Avatar::of($user), 'businessman-icon.jpg', url("admin/users/{$user->id}"));
            }
        }

        return '';
    }

    public static function entityDisplay($id, $name, $path, $default, $url): string
    {
        return \Modules\Gifts\Support\GiftSummaryTabs::entityDisplay($id, $name, $path, $default, $url);
    }

}
