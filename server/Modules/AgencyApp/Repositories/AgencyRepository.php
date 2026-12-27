<?php

namespace Modules\AgencyApp\Repositories;

use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Carbon\Carbon;
use App\Domain\Repositories\AbstractRepository;

class AgencyRepository extends AbstractRepository
{

    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new Agency());
    }

    public function findByOwner($ownerId, $status = null)
    {
        $data =  $this->model->where('app_owner_id', $ownerId);
        // !== null, not a truth test: status 0 means "pending", and a bare
        // if ($status) reads 0 as "no filter given". A caller asking for
        // pending agencies was therefore handed every agency the user owns,
        // accepted ones included - which told an owner with a live agency
        // "you already applied and nobody has acted on it" and sent them
        // looking for a request that does not exist.
        if ($status !== null) $data->where('status', $status);
        return  $data->first();
    }

    public function findAgencyByOwnerId($ownerId, $status = null)
    {
        $data = $this->model->where('app_owner_id', $ownerId);
        // !== null, not a truth test: status 0 means "pending", and a bare
        // if ($status) reads 0 as "no filter given". A caller asking for
        // pending agencies was therefore handed every agency the user owns,
        // accepted ones included - which told an owner with a live agency
        // "you already applied and nobody has acted on it" and sent them
        // looking for a request that does not exist.
        if ($status !== null) $data->where('status', $status);
        return  $data->first();
    }

    public function find($id)
    {
        // return $this->model->find($id);
        $shipping = ShippingAgency::find($id);
        if ($shipping) {
            return $shipping;
        }
        return Agency::find($id);
    }

    public function filterAgency($id)
    {
        // the id is matched from its start; a % or _ it carries is a character, not a wildcard (Mariam 11-21)
        return $this->model->whereRaw("CAST(id AS CHAR) LIKE ? ESCAPE '!'", [self::likeLiteral((string) $id) . '%'])->with('owner', 'AgencypaymentGateways')->get();
    }

    /** $value as a LIKE literal with ! as the escape character: !, % and _ match themselves */
    private static function likeLiteral(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    public function findById($id)
    {
        return $this->model
            ->with([
                'additionalInfo', 'members', 'userSalaries',
                'owner.profile', 'country',
                'admins.user.profile', ...\App\Support\UserPayload::value(null, 'bag_eager', 'admins.user', [], ['shape' => 'packs']),
            ])
            ->withCount('members')
            ->where('id', $id)->first();
    }

    public function gitOldAgencies($id)
    {
        return UsersJoinedAgency::where('user_id', $id)
            ->whereHas('agency')
            ->with(['agency:id,img'])
            ->select('join_date', 'leave_date', 'agency_id')
            ->get();
    }

    public function findByStatus($id)
    {
        return $this->model->with('additionalInfo')->where('id', $id)->where('status', 1)->first();
    }

    public function findFomAll($id)
    {
        $shipping = ShippingAgency::find($id);
        if ($shipping) {
            return $shipping;
        }
        return Agency::find($id);
    }

    public function members($agency, $perPage = 20, $page = 1)
    {
        // A host who is also an agency operator (requestManger) must still appear
        // in the members list (owner decision) — they show in BOTH members and the
        // operators tab. The old whereDoesntHave('agencyAdmins') wrongly hid every
        // such host. The orderBy('users.id') tiebreaker keeps pagination
        // deterministic (no cross-page duplicates/gaps when monthly sums tie/are NULL).
        return $agency->members()->where('id', '!=', $agency->app_owner_id)->withSum(['monthlyDiamondReceive as monthly_diamond_received_sum' => function ($q) use ($agency) {
        $q->where('agency_id', $agency->id)
          ->where('month', now()->month)
          ->where('year', now()->year);
    }], 'monthly_diamond_received')->orderByDesc('monthly_diamond_received_sum')->orderBy('users.id')->paginate($perPage, ['*'], 'page', $page);
    }

    public function userMembers($agency, $type = null, $userIds = null)
    {
        $members = $agency?->members?->pluck("id")->toArray();
        return  $members;
    }

    public function getWithSelectMonthAndYear($agencyId)
    {
        return $this->model->selectRaw('MONTH(created_at) as month, YEAR(created_at) as year, created_at')->where('id', $agencyId)->first();
    }

    public function updateAgency($agency)
    {
        $agency->save();
        return true;
    }

    public function updateStatus($agency, $status)
    {
        $agency->status = $status;
        $this->updateAgency($agency);
        return true;
    }

    public function getByAdditionalInfo()
    {
        return $this->model->where('status', 0)->whereHas('additionalInfo', function ($query) {
            $query->where('status', 0);
        })->with('additionalInfo')->get();
    }

    public function agencyById($id)
    {
        return  $this->model->where(function ($query) {
            $query->WhereDoesntHave('additionalInfo')->orWhereHas(
                'additionalInfo',
                function ($query) {
                    $query->where('status', 1);
                }
            );
        })->findOrFail($id);
    }

    public function getAgencyByFilter($keyword)
    {
        [$year, $month] = \Modules\AgencyApp\Support\TargetMonth::ofRequestOrNow();

        return  $this->model
            // The same predicate as the panel's Host Agencies grid
            // (Agency::scopeAvailable): an application still waiting in
            // Request Agencies (additional_infos.status = 0) is not a
            // live agency yet. Without it the app listed pending
            // agencies the panel's Host Agencies did not show.
            ->available()
            ->with(['giftLogs' => function ($q) use ($year, $month){
                $q->whereYear('created_at', $year)
                    ->whereMonth('created_at', $month)
                    ->with('receiver');
            }, 'owner.profile', 'country', 'members.profile', 'admins.user.profile', ...\App\Support\UserPayload::value(null, 'bag_eager', 'admins.user', [], ['shape' => 'packs']),
                'joinRequests', ...\App\Support\UserPayload::value(null, 'bag_eager', 'giftLogs.receiver', [], ['shape' => 'packs']), 'giftLogs.receiver.profile'])
            // keyword فاضي = اعرض كل الوكالات (كان whereRaw('1=0') فتطلع صفحة
            // الوكالات فاضية للمستخدم العادي)؛ رقمي = بحث بالـid؛ نصّي = بحث بالاسم.
            ->when(filled($keyword), function ($q) use ($keyword) {
                if (is_numeric($keyword)) {
                    $q->where('id', 'like', $keyword . '%');
                } else {
                    // a % or _ typed in the name is a character, not a wildcard (Mariam 11-21)
                    $q->whereRaw("name LIKE ? ESCAPE '!'", ['%' . self::likeLiteral((string) $keyword) . '%']);
                }
            })
            // وكالات دولة المستخدم الأول، ثم باقي الدول، ثم بالـid.
            ->when(auth()->user()?->country_id, function ($q, $countryId) {
                $q->orderByRaw('CASE WHEN country_id = ? THEN 0 ELSE 1 END', [$countryId]);
            })
            ->orderBy('id')
            // paginate، مش cursorPaginate: التطبيق بيبعت ?page=N وبيقرا
            // paginates.meta.last_page. الكيرسر بيتجاهل page تمامًا (بيمشي
            // بـ?cursor=)، فصفحة 1 و2 و3 كانوا بيرجّعوا نفس الصفوف بالظبط،
            // وشكل الـCursorPaginator مالوش last_page ولا current_page أصلًا
            // فالتطبيق كان بيقراهم 0. الحد الأقصى بيمنع per_page مفتوح من العميل.
            // الحد الأدنى 1 مش زينة: (int) 'abc' و(int) '0' الاتنين بيدّوا 0،
            // وpaginate(0) بيقسم على صفر وهو بيحسب lastPage.
            ->paginate(max(1, min((int) request('per_page', 10), 50)));
    }

    public function countAgencyUserAdmin($userId)
    {
        return  $this->model->where('agency_manger_id', $userId)->count();
    }

    public function getByAgencyManagerId($agencyManagerId)
    {
        return  $this->model->where('agency_manger_id', $agencyManagerId)->with('owner')->get();
    }

    public function getAdminByUserId($userId)
    {
        return AgencyUserJob::where('user_id', $userId)->where('type', 'requestManger')->first();
    }

    public function getAgencyById($agencyId)
    {
        return Agency::where('id', $agencyId)->first();
    }

    public function getAgencyByOwnerId($ownerId)
    {
        return Agency::where('app_owner_id', $ownerId)->first();
    }

    public function getJoinRequests($agencyId)
    {
        return AgencyJoinRequest::where('agency_id', $agencyId);
    }
}
