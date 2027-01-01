<?php

namespace Modules\Vip\Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\VipPrivilege;
use Modules\Vip\Http\Resources\VipPrivilegeResource;
use Tests\TestCase;

/** #710 (lead decision 6): the API names a privilege from the same source as the panel, whatever the stored row says */
class VipPrivilegeApiNameTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_api_privilege_name_comes_from_the_enum_not_the_stored_column(): void
    {
        // a stored row: the name is read through its translation key, which needs the row's id
        $id = DB::table('vip_privileges')->insertGetId(['name' => 'stored name', 'title' => 't', 'type' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $privilege = VipPrivilege::query()->findOrFail($id);

        // without the store nobody names a ware type: the stored name is what the API gives
        if (! \App\Support\FeatureModels::has('ware')) {
            $this->assertSame('stored name', (new VipPrivilegeResource($privilege))->toArray(request())['name']);

            return;
        }

        foreach (['ar' => 'أيقونة VIP', 'en' => 'VIP Icon'] as $locale => $expected) {
            app()->setLocale($locale);
            $this->assertSame($expected, (new VipPrivilegeResource($privilege))->toArray(request())['name'], $locale);
        }

        $privilege->type = 999;
        $this->assertSame('stored name', (new VipPrivilegeResource($privilege))->toArray(request())['name'], 'an unknown type keeps its stored name');
    }
}
