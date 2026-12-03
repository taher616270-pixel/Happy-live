<?php

namespace Modules\Banners\Services;

use App\Support\StripPlaces;
use Modules\Banners\Contracts\BannerMarketplace;
use App\Enums\AdminNotificationType;
use App\Helpers\AdminNotificationHelper;
use App\Services\SettingsService;
use Modules\Banners\Admin\Support\BannerDuration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Entities\BannerRequest;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Support\CountryBannerMode;

/**
 * The banners feature's answer to a caller that sells or books placements (the country portal today): the banner model, the
 * price list, the checks that a request may be filed, and the request rows themselves. No coin moves here - the caller takes the
 * payment inside its own transaction around file().
 */
class BannerMarketplaceService implements BannerMarketplace
{
    /** the most coins a request may record as paid (9x10^15, the bound of every coin value) */
    public const MAX_COINS = 9000000000000000;

    public function available(): bool
    {
        return true;
    }

    public function bannerModel(): Model
    {
        return new HomeCarousel();
    }

    public function requestModel(): Model
    {
        return new BannerRequest();
    }

    public function scopeToCountry(object $query, int $countryId): void
    {
        $query->shownInCountry($countryId);
    }

    public function countryScope(int $countryId, array $bannerIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $bannerIds)));

        $found = HomeCarousel::whereIn('id', $ids)
            ->shownInCountry($countryId)
            ->count();

        $shared = HomeCarousel::whereIn('id', $ids)
            ->shownBeyondCountry($countryId)
            ->exists();

        return ['found' => $found, 'shared' => $shared];
    }

    public function deletionRefusal(string $ids): ?string
    {
        return HomeCarousel::refusalToDeleteAny($ids);
    }

    public function showInCountry(Model $banner, int $countryId, int $input, int $form): void
    {
        $unit = match ($form) {
            1 => 'hours',
            2 => 'days',
            3 => 'months',
            default => 'hours',
        };

        $start = now();
        $endAt = match ($unit) {
            'hours' => $start->copy()->addHours($input),
            'days' => $start->copy()->addDays($input),
            'months' => $start->copy()->addMonths($input),
            default => $start->copy()->addHours($input),
        };

        $place = StripPlaces::countryPlace();
        if ($place === null) {
            // no installed feature announced a place for a country's banners: the banner is the country's, there is nowhere to show it yet
            $banner->addCountry($countryId);

            return;
        }
        $display = $banner->displays()->firstOrNew(['display_type' => $place]);
        // the admin asked to approve what a country manager shows: the banner is his and he sees it, but it goes on show only when the request is approved
        if (CountryBannerMode::needsApproval()) {
            $banner->addCountry($countryId);
            if (! $display->exists) {
                $this->askForCountryApproval($banner, max(1, (int) $start->diffInHours($endAt)), $place);
            }

            return;
        }
        // a country placement a country paid for and that is still running keeps its time: showing the banner here never cuts it
        if ($display->exists && $display->isPaidAndRunning()) {
            $banner->addCountry($countryId);

            return;
        }
        // the place may already hold a row that is not this country's booking: the admin's own banner, a row the admin edited since, a row another country booked
        // or one with no end. Such a row is never written and never marked: the banner is only added to the country. A booking rewrites only the row it
        // created for this very country (booked_country_id)
        if ($display->exists && ($display->end_at === null || (int) $display->booked_country_id !== $countryId)) {
            $banner->addCountry($countryId);

            return;
        }
        $display->fill([
            'duration' => $input,
            'duration_unit' => $unit,
            'created_at' => $start,
            'end_at' => $endAt,
        ]);
        if (! $display->exists) {
            $display->booked_country_id = $countryId;
        }
        $display->save();

        $banner->addCountry($countryId);
    }

    /** one waiting request per banner, filed under the manager who saved it, for no coins (the banners are free) */
    private function askForCountryApproval(Model $banner, int $hours, string $place): void
    {
        $manager = \Encore\Admin\Facades\Admin::user();
        if (! $manager || BannerRequest::where('home_carousel_id', $banner->id)->where('notes', 'display_' . $place)->where('status', 'pending')->exists()) {
            return;
        }

        // nobody paid: no payer is recorded, so a rejection owes nothing
        $id = $this->file($banner->id, (int) $manager->id, (string) $manager->name, 'display_' . $place, $hours, 0, 'country', 0);
        BannerRequest::whereKey($id)->update(['payer_type' => null, 'payer_id' => null]);
    }

    public function durationRule(): \Closure
    {
        return BannerDuration::rule();
    }

    public function file(int $bannerId, int $requesterId, string $requesterName, string $placement, int $hours, int $coinsPaid, string $payerType, int $payerId): int
    {
        if ($coinsPaid < 0 || $coinsPaid > self::MAX_COINS) {
            throw new \InvalidArgumentException('coinsPaid must be between 0 and ' . self::MAX_COINS);
        }
        $banner = HomeCarousel::findOrFail($bannerId);

        $request = BannerRequest::create([
            'user_id' => $requesterId,
            'home_carousel_id' => $banner->id,
            'coins_deducted' => $coinsPaid,
            'status' => 'pending',
            'notes' => $placement,
            'hours' => $hours,
            'paid_round' => 1,
            'payer_type' => $payerType,
            'payer_id' => $payerId,
        ]);

        AdminNotificationHelper::notify(
            type: 'new_order',
            title: 'banner_request_title',
            message: __('banner_request_message', ['name' => $requesterName, 'id' => $requesterId, 'coins' => $coinsPaid]),
            model: $banner,
            data: [
                'requested_by' => $requesterName,
                'requested_by_id' => $requesterId,
                'item_id' => $request->id,
                'coins_deducted' => $coinsPaid,
                'hours' => $hours,
                'notes' => $placement,
                'preview_url' => 'banner_show',
            ]
        );

        return (int) $request->id;
    }

    private function describe(BannerRequest $row): array
    {
        return [
            'id' => (int) $row->id,
            'bannerId' => (int) $row->home_carousel_id,
            'placement' => (string) $row->notes,
            'hours' => (int) ($row->hours ?? 1),
            'status' => (string) $row->status,
            'paidRound' => (int) $row->paid_round,
            'coinsPaid' => (int) $row->coins_deducted,
            'decided' => $row->decided_at !== null,
        ];
    }
}
