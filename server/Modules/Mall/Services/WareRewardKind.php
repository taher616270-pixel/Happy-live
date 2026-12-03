<?php

declare(strict_types=1);

namespace Modules\Mall\Services;

use App\Admin\Support\RewardKind;
use Encore\Admin\Form;

/** STORE side of the super-package reward types: a ware (store item) as a package reward, on target1. */
final class WareRewardKind implements RewardKind
{
    public function type(): string
    {
        return 'ware';
    }

    public function label(): string
    {
        return __('ware');
    }

    public function order(): int
    {
        return 10;
    }

    public function field(): string
    {
        return 'target1';
    }

    public function labels(array $ids): array
    {
        $out = [];
        foreach (app(\Modules\Mall\Contracts\WareCatalog::class)->findMany($ids) as $ware) {
            $out[$ware->id] = ['name' => $ware->name, ...\Modules\Mall\Services\WareKind::pictures($ware)];
        }

        return $out;
    }

    public function addField(Form $form): void
    {
        $form->belongsTo('target1', app(\Modules\Mall\Contracts\WareCatalog::class)->picker(\Modules\Mall\Contracts\WareCatalog::PICK_BY_TYPE), __('ware'));
    }
}
