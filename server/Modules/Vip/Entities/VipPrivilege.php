<?php

namespace Modules\Vip\Entities;

use Illuminate\Database\Eloquent\Model;

class VipPrivilege extends Model
{
    use \App\Models\Concerns\TranslatableContent;

    protected $table = 'vip_privileges';

    /** the name and the title are one box each in the panel's default language; the other languages come from the translation page (Translated::of) */
    protected function translatableFields(): array
    {
        return ['name' => ['max_length' => 191], 'title' => ['max_length' => 255]];
    }

    public function getItem($vip)
    {
        $i = app(\Modules\Vip\Contracts\VipWares::class)->vipItem((int) $vip, $this->type);

        return $i;
    }

    public function vip()
    {
        return $this->belongsToMany(self::class, 'vip_prev', 'o_vip_privilege_id', 'o_vip_id', 'id', 'id');
    }
}
