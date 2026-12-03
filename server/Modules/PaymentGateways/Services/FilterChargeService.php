<?php

namespace Modules\PaymentGateways\Services;

use App\Models\Admin;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class FilterChargeService
{
    public int $perPage;
    public int $currentPage;

    public function __construct($perPage, $currentPage)
    {
        $this->perPage = $perPage;
        $this->currentPage = $currentPage;
    }

    public function result($type, $key): LengthAwarePaginator|bool
    {
        $actions = [
            'user' => fn() => $this->users($key),
            'host_agency' => fn() => $this->agencies($key),
            'agency' => fn() => $this->shippingAgencies($key),
            'bd' => fn() => $this->bd($key),
            'dash' => fn() => $this->admins($key),
        ];

        if (is_string($type) && isset($actions[$type])) {
            return $actions[$type]();
        }

        return 0;
    }

    public function users($key): LengthAwarePaginator
    {
        return User::query()->where(function ($query) use ($key) {
            $query->where('name', 'like', \App\Support\IdSearch::containsText($key))
                ->orWhere('uid', 'like', \App\Support\IdSearch::contains($key))
                ->orWhere('id', 'like', \App\Support\IdSearch::contains($key))
                ->orWhereIn('id', app(\App\Contracts\DisplayId::class)->userIdsMatching((string) $key));
        })
            ->select(['id', DB::raw('concat(name , " - ", uid) as name')])
            ->orderBy('id')
            ->paginate($this->perPage, ['*'], 'page', $this->currentPage);
    }

    public function agencies($key): LengthAwarePaginator
    {
        return \Modules\PaymentGateways\Support\HostAgencies::search($key, $this->currentPage, $this->perPage);
    }

    public function shippingAgencies($key): LengthAwarePaginator
    {
        // a server with no charging agents has none to pick: an empty page, not a query on the missing table
        if (! \Modules\PaymentGateways\Support\ChargingAgents::available()) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $this->perPage, $this->currentPage);
        }

         return ShippingAgency::selectRaw('concat(name, " - ", id) as name, id')
             ->where('type', 2)
             ->where(function ($query) use ($key) {
                $query->where('name', 'like', \App\Support\IdSearch::containsText($key))
                    ->orWhere('id', 'like', \App\Support\IdSearch::contains($key));
            })
            ->orderBy('id')
            ->paginate($this->perPage, ['*'], 'page', $this->currentPage);
    }

    public function bd($key): LengthAwarePaginator
    {
        // the BDs are the bd add-on's: the charge filter asks the port (a server without the add-on has none)
        return app(\Modules\PaymentGateways\Support\ChargeBdAnswers::class)->search($key, $this->currentPage, $this->perPage);
    }

    public function admins($key): LengthAwarePaginator
    {
        return Admin::query()->where(function ($query) use ($key) {
            $query->where(function ($query) use ($key){
                    $query->where('name', 'like', \App\Support\IdSearch::containsText($key))
                        ->orWhere('id', 'like', \App\Support\IdSearch::contains($key))
                        ->orWhere('email', 'like', \App\Support\IdSearch::containsText($key));
                });
        })
            ->select(['id', DB::raw('concat(name , " - ", id) as name')])
            ->orderBy('id')
            ->paginate($this->perPage, ['*'], 'page', $this->currentPage);
    }
}
