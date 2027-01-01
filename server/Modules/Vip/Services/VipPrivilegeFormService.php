<?php

namespace Modules\Vip\Services;

use Encore\Admin\Form;
use Modules\Vip\Support\Privileges\PrivilegeKinds;

class VipPrivilegeFormService
{
    public function handleSaving(Form $form): void
    {
        $privilegs = request('privilegs', []);
        $level = request('level');

        app(\Modules\Vip\Contracts\VipWares::class)->deactivateItems($level);

        $usedTypes = [];

        foreach ($privilegs as $privilegId) {
            $privilege = PrivilegeKinds::query()->find($privilegId);

            if (!$privilege) {
                continue;
            }

            $type = $privilege->type;

            if (in_array($type, $usedTypes)) {
                admin_error(__('vip_privilege_duplicate_type_title'), __('vip_privilege_duplicate_type', ['type' => $type]));
                return;
            }

            $usedTypes[] = $type;
        }

        // the kinds every level has (the VIP icon) come with the level without being picked
        foreach (PrivilegeKinds::all() as $kind => $data) {
            if (($data['default'] ?? false) && ! in_array($kind, $usedTypes, true)) {
                $usedTypes[] = $kind;
            }
        }

        // the products of a level are the store's: with no store installed the level is saved with its icon (the level's own picture) and nothing else
        foreach (\App\Support\FeatureModels::has('ware') ? $usedTypes : [] as $type) {
            // get_type 1 = an exclusive ware created below; 4/6 = a store
            // item this level already points to (owner decision,
            // voice-room/meow-live-backend#329, via "link an existing item"
            // on the level's own screen). Found here too, or every save of
            // this form would reset it inactive just above and then create a
            // NEW exclusive duplicate for the same type below, instead of
            // just reactivating the link.
            $ware = app(\Modules\Vip\Contracts\VipWares::class)->vipItem((int) $level, $type, [1, 4, 6]);

            if (!$ware) {
                $name = PrivilegeKinds::has((int) $type) ? PrivilegeKinds::nameOf((int) $type) : 'Unknown Type';

                app(\Modules\Vip\Contracts\VipWares::class)->create([
                    'get_type'          => 1,
                    'type'              => $type,
                    'name'              => $name,
                    'title'             => $name,
                    'level'             => $level,
                    'price'             => 0,
                    'enable'            => 1,
                    'expire'            => 0,
                    'show_img'          => '1.png',
                    'image_type'        => 'png',
                    'is_active_for_vip' => 1,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);
            } else {
                $ware->update([
                    'is_active_for_vip' => 1,
                    'enable' => 1,
                ]);
            }
        }
    }
}
