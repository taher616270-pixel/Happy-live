<?php

namespace Modules\AgencyApp\Admin\Presenters;

use App\Models\AdminUser;

class CreatorPresenter
{
    /**
     *
     * @param  mixed  $creatorModelOrIdOrArray
     * @param  bool   $showUid
     * @param  string|null $showUrl
     * @return string
     */

    public function show($creatorModelOrIdOrArray, bool $showUid = true, string $showUrl = null): string
    {
        // If $creatorModelOrIdOrArray is already a model, use it directly
        if ($creatorModelOrIdOrArray instanceof \App\Models\AdminUser) {
            $creator = $creatorModelOrIdOrArray;
        } elseif (is_array($creatorModelOrIdOrArray) && isset($creatorModelOrIdOrArray['id'])) {
            // If an array is passed, assume creator model is loaded elsewhere
            $creator = $creatorModelOrIdOrArray['model'] ?? AdminUser::find($creatorModelOrIdOrArray['id']);
        } elseif (is_numeric($creatorModelOrIdOrArray)) {
            // If just ID is passed, we need to fetch it
            $creator = AdminUser::find($creatorModelOrIdOrArray);
        } else {
            return __('No creator');
        }

        if (!$creator) return __('No creator');

        $uid = $creator->id;
        $name = htmlspecialchars(\App\Support\Identity\AccountName::of($creator, 'Unknown'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $url = $creator?->avatar ? getImagePath($creator?->avatar) : asset('images/businessman-icon.jpg');;
        $image = "<img style='--w:50px;--h:50px' src='{$url}' alt='{$name}' class='pnl-img pnl-img--round'>";

        $showUrl = $showUrl ?: $this->creatorUrl($creator->id, $creator?->type);

        $uidHtml = $showUid ? "UID: <span id='uid-{$creator->id}'>{$uid}</span>
        <button onclick=\"event.preventDefault();event.stopPropagation();copyToClipboard('uid-{$creator->id}')\" class='pnl-copy' title='Copy UID'>📝</button>"
            : '';

        return <<<HTML
    <a href="{$showUrl}" class="pnl-ulink pnl-ulink--tight">
        {$image}
        <div>
            <strong class="pnl-ulink__name">{$name}</strong><br>
            <span class="pnl-ulink__id">{$uidHtml}</span>
        </div>
    </a>
    HTML;
    }





    public function showV2($creatorInput, bool $showUid = true, ?string $showUrl = null): string
    {
        if (!$creatorInput) {
            return __('No creator');
        }

        if ($creatorInput instanceof AdminUser) {
            $creator = $creatorInput;
        } elseif (is_numeric($creatorInput)) {
            $creator = $this->creator ?? null;
        } elseif (is_array($creatorInput)) {
            $creator = (object) $creatorInput;
        } else {
            return __('No creator');
        }

        if (empty($creator->id)) {
            return __('No creator');
        }

        $uid = $creator->id;
        $name = e(\App\Support\Identity\AccountName::of($creator, 'Unknown'));

        $avatarUrl = $creator->avatar ?: asset('images/businessman-icon.jpg');

        $imageHtml = <<<HTML
        <img style="--w:50px;--h:50px" src="{$avatarUrl}" alt="{$name}" class="pnl-img pnl-img--round">
        HTML;

        $showUrl = $showUrl ?: $this->creatorUrl($uid, $creator?->type);

        $uidHtml = $showUid
            ? <<<HTML
            UID: <span id="uid-{$uid}">{$uid}</span>
            <button onclick="event.preventDefault();event.stopPropagation();copyToClipboard('uid-{$uid}')" class="pnl-copy"
                title="Copy UID">📝</button>
        HTML
            : '';

        return <<<HTML
        <a href="{$showUrl}" class="pnl-ulink pnl-ulink--tight">
            {$imageHtml}
            <div>
                <strong class="pnl-ulink__name">{$name}</strong><br>
                <span class="pnl-ulink__id">{$uidHtml}</span>
            </div>
        </a>
        HTML;
    }

    protected function creatorUrl(int $id, $type): string
    {
        $prefix = dashboardName();
        if ($type === 'admin') {
            return url($prefix . "/auth/users/{$id}");
        } elseif ($type === 'country') {
            return url($prefix . "/country-users/{$id}");
        } elseif ($type === 'region') {
            return url($prefix . "/region-users/{$id}");
        } elseif ($type === 'sub_region') {
            return url($prefix . "/auth-users/{$id}");
        }
        return url($prefix . "/auth/users/{$id}");
    }
}
