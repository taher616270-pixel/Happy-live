<?php

namespace Modules\AgencyApp\Services;

use App\Helpers\Common;
use Illuminate\Support\Facades\Hash;
use App\Domain\Repositories\UserRepository;
use Modules\AgencyApp\Repositories\AgencyRepository;
use Modules\AgencyApp\Repositories\AdminUsersRepository;

class AdminUsersService
{
    public function __construct(
        private readonly AdminUsersRepository $adminUsersRepository,
        private readonly AgencyRepository $agencyRepository,
        private readonly UserRepository $userRepository,
    ) {}

    public function index($id, $perPage, $page)
    {
        $adminUsers = $this->adminUsersRepository->all($id, $perPage, $page);
        $adminUsers->each(function ($admin) {
            // an alias app_id names nobody: it must not count the agencies of the real holder of that number
            $holder = \App\Support\LinkedAppUser::of($admin->app_id);
            $admin->agencyCount = $holder ? $this->agencyRepository->countAgencyUserAdmin($holder->id) : 0;
        });
        return $adminUsers;
    }

    public function create($request)
    {
        $userModel = new (config('admin.database.users_model'));
        $userModel->email = mb_strtolower(trim((string) $request->email));
        $userModel->name = $request->name;
        $userModel->password = Hash::make($request->password);
        $userModel->app_id = $request->app_id;
        $userModel->Agency_manger = true;
        $image = null;
        if ($request->hasFile('image')) {
            $image = Common::upload('images', $request->file('image'));
        }
        $userModel->avatar = $image;
        $userModel->save();
        // the manager flag goes to the holder the id names - canonical ids only (LinkedAppUser)
        if ($holder = \App\Support\LinkedAppUser::of($request->app_id)) {
            app(\Modules\AgencyApp\Services\AgencyUsers::class)->updateManager($holder->id);
        }
        $userModel->roles()->attach(['role_id' => 13, 'user_id' => $userModel->id]);
        \App\Models\Admin::forgetCachedPermissionsFor($userModel->id);
        return true;
    }

    public function show($adminUserId)
    {
        $adminUser = $this->adminUsersRepository->findById($adminUserId);
        // an alias app_id names nobody: no agencies, never the real holder's
        $holder = \App\Support\LinkedAppUser::of($adminUser->app_id);
        $agencies = $holder ? $this->agencyRepository->getByAgencyManagerId($holder->id) : collect();
        $agencies->each(function ($agency) {
            $agency->userCount = app(\Modules\AgencyApp\Services\AgencyUsers::class)->countByAgencyId($agency->id);
        });
        return $agencies;
    }

}
