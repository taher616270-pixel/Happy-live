<?php

namespace App\Admin\Presenters;



use App\Helpers\LogHelper;
use App\Models\Admin;
use Encore\Admin\Facades\Admin as Super;

class UserPresenter
{
    /**
     * The marker beside a user's name on the cards (a flag, an emblem): asked of the panel place 'user.card_marker', so a base
     * without an entry prints none. The first entry that answers wins; it answers the picture path and the title, or null.
     *
     * @return array{src:string,title:string}|null
     */
    private function cardFlag($user): ?array
    {
        foreach (\App\Admin\Support\PanelSlots::all('user.card_marker') as $entry) {
            $flag = ($entry['marker'])($user);
            if (is_array($flag) && ($flag['src'] ?? '') !== '') {
                return ['src' => e($flag['src']), 'title' => e((string) ($flag['title'] ?? ''))];
            }
        }

        return null;
    }

    /**
     * The badges beside a user's name on the cards: asked of the panel place 'user.card_badge', so a base
     * without an entry prints none. Each entry answers [{src, title}] (title is a translation key); a badge with no picture is left out.
     *
     * @return list<array{src:string,title:string}>
     */
    private function cardBadges($user): array
    {
        $out = [];
        foreach (\App\Admin\Support\PanelSlots::all('user.card_badge') as $entry) {
            foreach (($entry['badges'])($user) as $badge) {
                $src = e(getImagePath($badge['src']) ?? '');
                if ($src !== '') {
                    $out[] = ['src' => $src, 'title' => (string) $badge['title']];
                }
            }
        }

        return $out;
    }

    /**
     * Enhanced user card with modern UI - reusable across all admin grids
     * Includes: avatar, name, area flag, ID (copy), level badges
     * CSS class prefix: 'auc-' (admin-user-card)
     *
     * $subtitle: a report grid can spend the space under the name on a one-line
     * subtitle. $withoutNumber leaves the number line out (a list that draws the plain id in a column of its own, on a server with no public number).
     * Defaults preserve the exact card every other caller renders.
     */
    public function adminUserCard(
        $user,
        bool $withoutLevels = false,
        ?string $showUrl = null,
        ?string $subtitle = null,
        bool $withoutNumber = false
    ): string {
        if (!$user) return '<span class="pnl-text-muted">' . e(__('No user')) . '</span>';

        $url = getImagePath(\App\Support\Avatar::of($user));
        $rawName = preg_replace('/[\x00-\x1F\x7F]/u', '', \App\Support\Identity\UserName::of($user));
        // a person with no picture shows the first letter of the name, never an empty picture. getImagePath() returns a raw,
        // unescaped URL (it also feeds JSON API responses), so the escaping belongs here.
        $avatarHtml = ($url !== null && isImageExists($url))
            ? '<img src="' . e($url) . '" class="auc-avatar-img" alt="' . e($rawName) . '">'
            : adminAvatarTag(null, $rawName, null, 'auc-avatar-img');
        $name = e($rawName);
        $userId = $user->id;
        $showUrl = $showUrl ?: $this->adminUserUrl($userId);

        // Area flag
        $flagHtml = '';
        $flagAlt = e(__('flag'));
        if ($flag = $this->cardFlag($user)) {
            $flagHtml = "<img src='{$flag['src']}' class='auc-flag' alt='{$flagAlt}'title='{$flag['title']}' onerror='this.remove()'>";
        }

        // Level badges
        $levelHtml = '';
        if (!$withoutLevels) {
            $badges = $this->cardBadges($user);
            if ($badges !== []) {
                $levelHtml = '<div class="auc-levels">';
                foreach ($badges as $badge) {
                    $levelHtml .= "<img src='{$badge['src']}' title='" . e(__($badge['title'])) . "'>";
                }
                $levelHtml .= '</div>';
            }
        }

        $subtitleHtml = $subtitle !== null && $subtitle !== ''
            ? '<div class="auc-subtitle">' . e($subtitle) . '</div>'
            : '';
        $copyLabel = e(__('Copy'));
        $idLines = $withoutNumber ? [] : [[__('ID'), (string) $userId]];
        $numberHtml = '';
        foreach (array_merge($idLines, \App\Admin\Support\ProfileFacts::identity($user, 'card')) as $n => [$label, $value]) {
            $domId = "auc-id-{$userId}-{$n}";
            $numberHtml .= '<span class="auc-uid"><bdi dir="auto"><bdi dir="auto" class="pnl-ident__k">' . e($label) . ':</bdi> <bdi dir="ltr" id="' . $domId . '">' . e($value) . '</bdi></bdi>'
                . '<button class="auc-copy" onclick="event.preventDefault();event.stopPropagation();copyToClipboard(\'' . $domId . '\')" title="' . $copyLabel . '"><i class="fa fa-clipboard" aria-hidden="true"></i></button></span>';
        }
        $numberHtml = $numberHtml === '' ? '' : '<div class="auc-meta">' . $numberHtml . '</div>';

        return <<<HTML
        <a href="{$showUrl}" class="auc-card">
            <div class="auc-avatar">
                {$avatarHtml}
            </div>
            <div class="auc-info">
                <div class="auc-name-row">
                    <span class="auc-name">{$name}</span>
                    {$flagHtml}
                </div>
                {$subtitleHtml}
                {$numberHtml}
                {$levelHtml}
            </div>
        </a>
        HTML;
    }

    /**
     * Retired: the card's styles (.auc-*) are the kit's now (public/css/panel-kit.css, section 9), so no page injects them. It stays
     * only so the features that still call it keep working; it prints nothing.
     */
    public static function adminUserCardStyles(): string
    {
        return '';
    }

    protected function adminUserUrl($id): string
    {
        return \App\Http\Middleware\AuthenticateWeb::userProfileUrl(Super::user()->type, $id) ?? url("admin/users/{$id}");
    }
}
