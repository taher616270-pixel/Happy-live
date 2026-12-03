<?php

declare(strict_types=1);

namespace Modules\Banners\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * PORT (banners): what a feature that sells or books banner placements asks of the banners feature - today the country portal.
 *
 * Banners owns the banners, their placements, the price list and the life of a request for a placement
 * (pending -> approved | rejected -> pending again by a resend). The caller owns who asks, who pays and from which wallet: it
 * takes the money inside its own transaction around file(). No coin is given back when a request is rejected (owner rule 2026-11-12).
 *
 * The default (NullBannerMarketplace) is "not available": a closed banners feature has no banners to book. A caller must check
 * available() first and answer 404 as if the screen did not exist.
 */
interface BannerMarketplace
{
    public function available(): bool;

    /** a fresh banner model: what a grid, a show page or a form is built on */
    public function bannerModel(): Model;

    /** a fresh banner-request model, for the history grid */
    public function requestModel(): Model;

    /** narrows a banner query (an Eloquent builder, or a grid's model) to the banners shown in one country */
    public function scopeToCountry(object $query, int $countryId): void;

    /**
     * Of these banner ids, how many are shown in the country, and whether any of them is shown in another country too
     * (a shared banner is not the country's to change).
     *
     * @param  list<int>  $bannerIds
     * @return array{found: int, shared: bool}
     */
    public function countryScope(int $countryId, array $bannerIds): array;

    /** after a country's banner is saved: shows it in the country for $input hours/days/months ($form 1/2/3) from now */
    public function showInCountry(Model $banner, int $countryId, int $input, int $form): void;

    /**
     * Why a delete of these banners ("5" or "5,9", as a panel form receives it) must be refused - null when it may go ahead. A screen
     * asks it before it removes anything (a form deletes the image files before the rows), and deletes nothing when it is not null.
     */
    public function deletionRefusal(string $ids): ?string;

    /** the validation rule of the duration count a banner form takes (its ceiling depends on the unit chosen beside it) */
    public function durationRule(): \Closure;

    /**
     * files a pending request; returns its id. Called inside the caller's transaction, after it took the payment from the wallet
     * (payerType 'country'|'region' and payerId, its id): the banners feature remembers whose wallet paid, for the record (a rejection gives no coin back).
     */
    public function file(int $bannerId, int $requesterId, string $requesterName, string $placement, int $hours, int $coinsPaid, string $payerType, int $payerId): int;
}
