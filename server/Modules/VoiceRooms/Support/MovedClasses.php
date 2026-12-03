<?php

namespace Modules\VoiceRooms\Support;

/**
 * The classes of the voice rooms and their add-ons that moved out of app/ (1.0.0), by their old name. A queued job, a stored class name
 * or a caller that still says the old name gets the moved class: the alias is made when the old name is first asked for, never earlier.
 * (Deploy note: let the queues drain before the first deploy of this version when you can; the alias makes a job queued under the old name
 * run anyway.)
 */
final class MovedClasses
{
    private const MAP = [
    'Modules\\Gifts\\Events\\GiftBannerEvent' => 'Modules\\VoiceRooms\\Gifts\\Events\\GiftBannerEvent',
    'Modules\\Gifts\\Events\\RoomCharismaCredited' => 'Modules\\VoiceRooms\\Gifts\\Events\\RoomCharismaCredited',
    'Modules\\Gifts\\Events\\RoomGiftCounted' => 'Modules\\VoiceRooms\\Gifts\\Events\\RoomGiftCounted',
    'Modules\\Gifts\\Events\\RoomGiftCredited' => 'Modules\\VoiceRooms\\Gifts\\Events\\RoomGiftCredited',
    'Modules\\Gifts\\Events\\RoomGiftSent' => 'Modules\\VoiceRooms\\Gifts\\Events\\RoomGiftSent',
    'Modules\\Gifts\\Services\\GiftLogService' => 'Modules\\VoiceRooms\\Gifts\\Services\\GiftLogService',
    'App\\Console\\Commands\\HandlingRoomStreamRequests' => 'Modules\\VoiceRooms\\Console\\Commands\\HandlingRoomStreamRequests',
    'App\\Domain\\DTO\\RoomJobClass' => 'Modules\\VoiceRooms\\Domain\\DTO\\RoomJobClass',
    'App\\Admin\\Actions\\BanRoomAction' => 'Modules\\VoiceRooms\\Admin\\Actions\\BanRoomAction',
    'App\\Admin\\Actions\\DeleteBansRoom' => 'Modules\\VoiceRooms\\Admin\\Actions\\DeleteBansRoom',
    'App\\Admin\\Actions\\RoomDeleteAction' => 'Modules\\VoiceRooms\\Admin\\Actions\\RoomDeleteAction',
    'App\\Admin\\Controllers\\BanRoomsController' => 'Modules\\VoiceRooms\\Admin\\Controllers\\BanRoomsController',
    'App\\Admin\\Controllers\\Concerns\\PinRoomModalScript' => 'Modules\\VoiceRooms\\Admin\\Controllers\\Concerns\\PinRoomModalScript',
    'App\\Admin\\Controllers\\Concerns\\RoomProfileTrait' => 'Modules\\VoiceRooms\\Admin\\Controllers\\Concerns\\RoomProfileTrait',
    'App\\Admin\\Controllers\\Concerns\\RoomsPortalTrait' => 'Modules\\VoiceRooms\\Admin\\Controllers\\Concerns\\RoomsPortalTrait',
    'App\\Admin\\Controllers\\Concerns\\RoomsQueryPipelineTrait' => 'Modules\\VoiceRooms\\Admin\\Controllers\\Concerns\\RoomsQueryPipelineTrait',
    'App\\Admin\\Controllers\\RoomCategoryController' => 'Modules\\VoiceRooms\\Admin\\Controllers\\RoomCategoryController',
    'App\\Admin\\Controllers\\RoomController' => 'Modules\\VoiceRooms\\Admin\\Controllers\\RoomController',
    'App\\Admin\\Controllers\\RoomSettingsController' => 'Modules\\VoiceRooms\\Admin\\Controllers\\RoomSettingsController',
    'App\\Console\\Commands\\BackfillRoomAdministrators' => 'Modules\\VoiceRooms\\Console\\Commands\\BackfillRoomAdministrators',
    'App\\Console\\Commands\\BackfillRoomBlacklist' => 'Modules\\VoiceRooms\\Console\\Commands\\BackfillRoomBlacklist',
    'App\\Console\\Commands\\CleanupExpiredRoomBans' => 'Modules\\VoiceRooms\\Console\\Commands\\CleanupExpiredRoomBans',
    'App\\Console\\Commands\\ProbeSeatMirror' => 'Modules\\VoiceRooms\\Console\\Commands\\ProbeSeatMirror',
    'App\\Console\\Commands\\ResetTodayTopRoomRank' => 'Modules\\VoiceRooms\\Console\\Commands\\ResetTodayTopRoomRank',
    'App\\Console\\Commands\\SyncRoomOccupancy' => 'Modules\\VoiceRooms\\Console\\Commands\\SyncRoomOccupancy',
    'App\\Console\\Commands\\UpdateRoomBanCommand' => 'Modules\\VoiceRooms\\Console\\Commands\\UpdateRoomBanCommand',
    'App\\Console\\Commands\\UpdateRoomUserNowCron' => 'Modules\\VoiceRooms\\Console\\Commands\\UpdateRoomUserNowCron',
    'App\\Domain\\Repositories\\EnteranceRoomRepository' => 'Modules\\VoiceRooms\\Domain\\Repositories\\EnteranceRoomRepository',
    'App\\Domain\\Repositories\\RoomCategoryRepository' => 'Modules\\VoiceRooms\\Domain\\Repositories\\RoomCategoryRepository',
    'App\\Domain\\Repositories\\RoomEarningsRepository' => 'Modules\\VoiceRooms\\Domain\\Repositories\\RoomEarningsRepository',
    'App\\Domain\\Repositories\\RoomRepository' => 'Modules\\VoiceRooms\\Domain\\Repositories\\RoomRepository',
    'App\\Domain\\Services\\EnterRoomService' => 'Modules\\VoiceRooms\\Domain\\Services\\EnterRoomService',
    'App\\Domain\\Services\\EnteranceRoomServices' => 'Modules\\VoiceRooms\\Domain\\Services\\EnteranceRoomServices',
    'App\\Domain\\Services\\MicService' => 'Modules\\VoiceRooms\\Domain\\Services\\MicService',
    'App\\Domain\\Services\\RoomCategoryService' => 'Modules\\VoiceRooms\\Domain\\Services\\RoomCategoryService',
    'App\\Domain\\Services\\RoomOccupancyReconciler' => 'Modules\\VoiceRooms\\Domain\\Services\\RoomOccupancyReconciler',
    'App\\Domain\\Services\\RoomStateService' => 'Modules\\VoiceRooms\\Domain\\Services\\RoomStateService',
    'App\\Domain\\Services\\SeatMirrorProbe' => 'Modules\\VoiceRooms\\Domain\\Services\\SeatMirrorProbe',
    'App\\Facades\\RoomHelper' => 'Modules\\VoiceRooms\\Facades\\RoomHelper',
    'App\\Helpers\\RoomHelper' => 'Modules\\VoiceRooms\\Helpers\\RoomHelper',
    'App\\Http\\Controllers\\Api\\V1\\RoomCategoryController' => 'Modules\\VoiceRooms\\Http\\Controllers\\Api\\V1\\RoomCategoryController',
    'App\\Http\\Controllers\\Api\\V1\\Room\\EnteranceController' => 'Modules\\VoiceRooms\\Http\\Controllers\\Api\\V1\\Room\\EnteranceController',
    'App\\Http\\Controllers\\Api\\V1\\Room\\MicrophoneController' => 'Modules\\VoiceRooms\\Http\\Controllers\\Api\\V1\\Room\\MicrophoneController',
    'App\\Http\\Controllers\\Api\\V1\\UtdStreamController' => 'Modules\\VoiceRooms\\Http\\Controllers\\Api\\V1\\UtdStreamController',
    'App\\Http\\Controllers\\Api\\V1\\UtdStreamWebhookController' => 'Modules\\VoiceRooms\\Http\\Controllers\\Api\\V1\\UtdStreamWebhookController',
    'App\\Http\\Controllers\\RoomSettingController' => 'Modules\\VoiceRooms\\Http\\Controllers\\RoomSettingController',
    'App\\Http\\Requests\\EditRoomRequest' => 'Modules\\VoiceRooms\\Http\\Requests\\EditRoomRequest',
    'App\\Http\\Resources\\Api\\V1\\EnterRoomCollection' => 'Modules\\VoiceRooms\\Http\\Resources\\Api\\V1\\EnterRoomCollection',
    'App\\Http\\Resources\\Api\\V1\\NowRoomResource' => 'Modules\\VoiceRooms\\Http\\Resources\\Api\\V1\\NowRoomResource',
    'App\\Http\\Resources\\Api\\V1\\NowRoomUserResource' => 'Modules\\VoiceRooms\\Http\\Resources\\Api\\V1\\NowRoomUserResource',
    'App\\Http\\Resources\\Api\\V1\\RoomAdminsResource' => 'Modules\\VoiceRooms\\Http\\Resources\\Api\\V1\\RoomAdminsResource',
    'App\\Http\\Resources\\Api\\V1\\RoomCategoryResource' => 'Modules\\VoiceRooms\\Http\\Resources\\Api\\V1\\RoomCategoryResource',
    'App\\Http\\Resources\\Api\\V1\\RoomResource' => 'Modules\\VoiceRooms\\Http\\Resources\\Api\\V1\\RoomResource',
    'App\\Http\\Resources\\Api\\V1\\RoomSearchResource' => 'Modules\\VoiceRooms\\Http\\Resources\\Api\\V1\\RoomSearchResource',
    'App\\Http\\Resources\\Api\\V1\\RoomUserResource' => 'Modules\\VoiceRooms\\Http\\Resources\\Api\\V1\\RoomUserResource',
    'App\\Http\\Resources\\Api\\V1\\RoomVisitorsResource' => 'Modules\\VoiceRooms\\Http\\Resources\\Api\\V1\\RoomVisitorsResource',
    'App\\Http\\Resources\\Api\\V1\\UserRoomResource' => 'Modules\\VoiceRooms\\Http\\Resources\\Api\\V1\\UserRoomResource',
    'App\\Http\\Resources\\RoomCountriesResource' => 'Modules\\VoiceRooms\\Http\\Resources\\RoomCountriesResource',
    'App\\Http\\Resources\\RoomDetailsResource' => 'Modules\\VoiceRooms\\Http\\Resources\\RoomDetailsResource',
    'App\\Http\\Resources\\TopUserResource' => 'Modules\\VoiceRooms\\Http\\Resources\\TopUserResource',
    'App\\Http\\Resources\\UserVisitRoomResource' => 'Modules\\VoiceRooms\\Http\\Resources\\UserVisitRoomResource',
    'App\\Jobs\\AllOpeningRoomsZegoRequest' => 'Modules\\VoiceRooms\\Jobs\\AllOpeningRoomsZegoRequest',
    'App\\Jobs\\ExpireRoomBans' => 'Modules\\VoiceRooms\\Jobs\\ExpireRoomBans',
    'App\\Jobs\\SendRoomDataJob' => 'Modules\\VoiceRooms\\Jobs\\SendRoomDataJob',
    'App\\Jobs\\UpdateRoomCoinsJob' => 'Modules\\VoiceRooms\\Jobs\\UpdateRoomCoinsJob',
    'App\\Jobs\\UpdateRoomLevelJob' => 'Modules\\VoiceRooms\\Jobs\\UpdateRoomLevelJob',
    'App\\Models\\BanRoom' => 'Modules\\VoiceRooms\\Entities\\BanRoom',
    'App\\Models\\EnteredRoom' => 'Modules\\VoiceRooms\\Entities\\EnteredRoom',
    'App\\Models\\Mic' => 'Modules\\VoiceRooms\\Entities\\Mic',
    'App\\Models\\Room' => 'Modules\\VoiceRooms\\Entities\\Room',
    'App\\Models\\RoomAdministrator' => 'Modules\\VoiceRooms\\Entities\\RoomAdministrator',
    'App\\Models\\RoomBlacklist' => 'Modules\\VoiceRooms\\Entities\\RoomBlacklist',
    'App\\Models\\RoomCategory' => 'Modules\\VoiceRooms\\Entities\\RoomCategory',
    'App\\Models\\RoomMicrophone' => 'Modules\\VoiceRooms\\Entities\\RoomMicrophone',
    'App\\Models\\RoomPrivateMessages' => 'Modules\\VoiceRooms\\Entities\\RoomPrivateMessages',
    'App\\Models\\RoomTopUser' => 'Modules\\VoiceRooms\\Entities\\RoomTopUser',
    'App\\Models\\RoomVisitor' => 'Modules\\VoiceRooms\\Entities\\RoomVisitor',
    'App\\Models\\StreamingAnalytics' => 'Modules\\VoiceRooms\\Entities\\StreamingAnalytics',
    'App\\Models\\StreamingParticipantSession' => 'Modules\\VoiceRooms\\Entities\\StreamingParticipantSession',
    'App\\Models\\StreamingRoomSession' => 'Modules\\VoiceRooms\\Entities\\StreamingRoomSession',
    'App\\Models\\StreamingTrack' => 'Modules\\VoiceRooms\\Entities\\StreamingTrack',
    'App\\Observers\\RoomObserver' => 'Modules\\VoiceRooms\\Observers\\RoomObserver',
    'App\\Repositories\\RoomAdministratorRepository' => 'Modules\\VoiceRooms\\Repositories\\RoomAdministratorRepository',
    'App\\Repositories\\RoomBlacklistRepository' => 'Modules\\VoiceRooms\\Repositories\\RoomBlacklistRepository',
    'App\\Repositories\\RoomVisitorRepository' => 'Modules\\VoiceRooms\\Repositories\\RoomVisitorRepository',
    'App\\Repositories\\Room\\RoomRepo' => 'Modules\\VoiceRooms\\Repositories\\Room\\RoomRepo',
    'App\\Repositories\\Room\\RoomTopUsersRepository' => 'Modules\\VoiceRooms\\Repositories\\Room\\RoomTopUsersRepository',
    'App\\Services\\RoomLifecycleService' => 'Modules\\VoiceRooms\\Services\\RoomLifecycleService',
    'App\\Services\\RoomModeService' => 'Modules\\VoiceRooms\\Services\\RoomModeService',
    'App\\Services\\RoomService' => 'Modules\\VoiceRooms\\Services\\RoomService',
    'App\\Traits\\Rooms\\ChangeRoomMode' => 'Modules\\VoiceRooms\\Traits\\Rooms\\ChangeRoomMode',
    ];

    private static bool $registered = false;

    /** @var array<string, string>|null */
    private static ?array $lower = null;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        spl_autoload_register(static function (string $class): void {
            // PHP looks classes up without regard to case, so `App\Models\PK` finds `App\Models\Pk`; the map does the same.
            self::$lower ??= array_change_key_case(self::MAP);
            $new = self::MAP[$class] ?? self::$lower[strtolower($class)] ?? null;
            if ($new !== null && (class_exists($new) || trait_exists($new) || interface_exists($new))) {
                class_alias($new, $class);
            }
        });
    }

    /** @return array<string, string> old name => new name */
    public static function map(): array
    {
        return self::MAP;
    }
}
