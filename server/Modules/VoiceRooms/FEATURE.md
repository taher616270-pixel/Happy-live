# الغرف الصوتية (VoiceRooms)

## بتعمل إيه
- الغرفة الصوتية: صاحب الغرفة بيفتحها، والناس بتدخل وتقعد على مقاعد (مايك)، والغرفة ليها مستوى وتصنيف وإعدادات وحظر.
- الأدوار والإشراف: صاحب الغرفة ومشرفين بصلاحيات دقيقة (`RoomHelper::can()`: طرد، حظر، كتم، شيل من المايك، قفل مقاعد، موسيقى، طلبات المايك، الشات، دعوة للمايك)، وقائمة حظر للغرفة.
- حظر الغرف (`bans_rooms`)، تصنيفات الغرف (`room_categories`)، إعدادات الغرفة (صور المايك، كتالوج الأوضاع، رسوم الغرفة المدفوعة)، مستويات الغرفة (`RoomLevelTier`، سلم النوع 4 في `level_tiers`).
- تخزين حضور الغرفة (`entered_rooms`, `room_visitors`, `room_top_users`) ومزامنة الإشغال مع المحرّك (UTD Stream، فريق Stream بيملك الواجهة والغرفة بتستهلكها).

## إضافاتها (كلها `of: voice_rooms`)
| الإضافة | slug | الحالة |
|---|---|---|
| الموسيقى | `music` | مقفولة (سيرفر وتطبيق) |
| الإيموجي | `emoji` | مقفولة (سيرفر وتطبيق `room_emoji`) |
| انفجار الغرفة (Room Boom) | `room_boom` | مقفولة (سيرفر وتطبيق `room_boom`) |
| الكاريزما | `charizma` | مقفولة (سيرفر وتطبيق `charizma`) |
| تارجت الغرفة | `room_target` | مقفولة (سيرفر وتطبيق `room_target`) |
| وضع السينما | `room_cinema` | مقفولة (سيرفر، وتطبيق `room_cinema`: التخطيط وتحكمات يوتيوب والمزامنة) |
| PK الغرفة | `pk_room` | مقفولة (سيرفر، وتطبيق `room_pk`) |
| الرسالة المميزة (مدفوعة، ومعاها الرسالة الطايرة) | `special_message` | مقفولة (سيرفر، وتطبيق `special_message`) |
| أوضاع المقاعد (كل وضع إضافة) | `room_mode_party` و`room_mode_12` و`room_mode_date` و`room_mode_22` و`room_mode_8` و`room_mode_cp` و`room_mode_star20` و`room_mode_star30` و`room_mode_star40` | سيرفر وتطبيق مقفولين (تسجيل الوضع في كتالوج الأوضاع، وتخطيطه في `roomSeatModeSlot`) |
| خلفيات الغرفة (رفع وشراء وإدارة) | `room_backgrounds` | إضافة موجودة (`of: voice_rooms`) ومعاها `room_data` و`animated_media` و`mall` و`wallet`؛ عند لينا |

الألعاب السريعة جوّه الغرفة (نرد وحجر ورقة مقص ورقم الحظ) **جزء من الغرفة مش إضافة**: سطر السوق `quick-games` اتشال في 1.5.120 واسم الزرار مفتاح ترجمة `voice_rooms.interactions.title`.

## بتعتمد على إيه
المستخدمين (`base:users@1`)، المحفظة (`wallet@^1`: رسوم الغرفة المدفوعة والتارجت بتمر بواجهة المحفظة)، والبروفايل (`profile@^2`)، ومحرّك الصوت UTD Stream (`UtdStreamController`: الغرفة بتستهلكه).

## الربط بالبيس
- **أوضاع الغرفة**: كتالوج الأوضاع (`RoomModeService::modes()`) فيه الوضع الافتراضي (3) بس؛ كل وضع تاني بيتسجّل من إضافته (`RoomModeService::register`) فيظهر في الكتالوج وصفحة الإعدادات ويتقبل في كاتبي `rooms.mode`.
- **كروت الداشبورد** (`dashboard.card` من `RoomDashboardCards`): `rooms-activity` و`distribution-rooms` و`room-stats` و`top-room-gifts` في داشبورد الأدمن والبلد والمنطقة. من غير الغرف الـURLs دي بترجع 404 والبيس مابيقراش `rooms` لها.
- **راوتات (`Routes/api.php`)**: `check-room`، `rooms/*` (القايمة، الإنشاء، التعديل، الدخول `enter_room`، الخروج `quit_room`، المقاعد `up-microphone`/`leave-microphone`/`kick_microphone`/`mute_microphone`/`lock_microphone_place`…، الإدارة، الحظر، التعليق، الـchat_tabs)، `change_room_mode`، `rooms/change-mic-mode`، `room-countries`، `room_category/*`، `room_settings`، `rooms/level-badges`. كلها تحت `appFeatureEnable:voice_rooms`. نفس الـuri والـmiddleware والترتيب اللي كانت في `routes/api.php`.
- **الواجهات اللي البيس بيسأل عنها (والبيس بيربط Null من غيرها)**: `Modules\VoiceRooms\Support\Rooms\RoomPresence` (مين فين لطرد المحظور)، `Modules\VoiceRooms\Support\Rooms\RoomDirectory` (الغرف المفتوحة والبحث وصورة المشاركة)، `Modules\VoiceRooms\Repositories\RoomRepoInterface` (`NullRoomRepo`)، و`FeatureCalls`: `rooms.room_users_2` و`rooms.audio_room_id`، و`UserPayload`: `owner_room_pk` و`room_card`، و`UserInfoSections`: `followed-rooms`، و`VersionPayload`: `room_modes`.
- **اللوحة (`feature.json`)**: شاشات `rooms` و`categories` و`bans-rooms` و`room-settings` (أدمن وpreview)، وعناصر القايمة تحت قسم «Rooms & Live»، وصلاحيات legacy (`browse/show/edit/delete/actions-switch/pin-switch/close-switch-rooms`، `*-categories`، `browse/edit-room-settings`، `create-ban-rooms`، `browse/create/delete-close-room`). الأقسام والشاشات التانية اللي في نفس القسم (البث `live-rooms` والخلفيات ومستويات الغرفة) مش بتاعتها.
- **ميجريشن**: 111 ميجريشن (ومعاها 17 ملف replay في `Database/Replays`) بتنشئ وتعدّل جداول الغرفة؛ أغلبها اتنقل هنا من البيس بنفس الاسم ونفس البايتات. `2026_10_20_100000` بتسجّل صفوف اللوحة الموجودة، و`2026_10_20_110000` بتفتح صف المفتاح `voice_rooms` على سيرفر شغّال (وبتسيبه لـ`feature:install` على قاعدة جديدة).
- **جوّه بوابتي الدولة والمنطقة (فصل 10-21):** شاشة الغرف اللي بتتعرض جوّه البوابتين (`CountryPortalRoomController` و`RegionPortalRoomController` والأصل `PortalRoomsController`) بقت ملك الميزة دي ومعلنة في `feature.json`. عدد غرف الدولة وأنشط الغرف بيتسجّلوا في `AreaFigures` و`AreaBoards` (`RoomsAreaSources`) فصفحة الدولة بتعرضهم من غير ما المناصب تقرا جدول الغرف.

## الملفات
- `Modules/VoiceRooms/**`: Provider، `Routes/api.php`، مستوى الغرفة (`RoomLevelTier`, `RoomLevels`, `RoomLevelBadgesController`)، أوامر `Console/*`، `EloquentRoomPresence` و`EloquentRoomDirectory`.
- **كل كلاسات الغرفة وإضافاتها اتنقلت من `app/` للموديولات** (136 كلاس: الكنترولرات والخدمات والنماذج والجوبات والأوامر وكنترولرات اللوحة) مع `class_alias` بالاسم القديم (`Modules\VoiceRooms\Support\MovedClasses`: autoloader كسول بيرجّع الكلاس الجديد لو حد طلب الاسم القديم، فجوبات الكيو اللي مخزّنة بالاسم القديم بتفضل شغّالة). ملاحظة نشر: الأحسن يتنشر والكيو فاضي، والـalias بيغطي لو مش فاضي. الـmap بتاعة الأسماء القديمة والجديدة في `MovedClasses::map()`. (`Modules\RoomTarget\Entities\RoomTarget` مش بتاعنا: جدول تحويل كوينز/دولار بتستخدمه الألعاب.)
- التطبيق: `lib/src/features/room/**` (الغرفة نفسها)، وإضافاتها كل واحدة في فولدر: `room_mode_*` و`room_cinema` و`room_pk` و`charizma` و`room_emoji` و`room_boom` و`room_target` و`music`، وبتسجّل نفسها في أماكن الغرفة (`lib/src/features/room/api.dart`: `roomSeatModeSlot` و`roomSeatOverlaySlot` و`roomSeatBadgeSlot` و`roomBarButtonSlot` و`roomModeCardSlot` و`roomActivitySlot` و`roomGiftScorerSlot` و`roomBackdropSlot` و`roomSeatTopSlot` و`roomForegroundSlot` و`roomEmptySeatFaceSlot` و`roomEnteredSlot` و`roomParticipantJoinedSlot`).

## إزاي تتشال
1. `php artisan feature:remove voice_rooms --apply` (بيرفض لو إضافة متركّبة، `--cascade` بيقفل الإضافات الأول).
2. الراوتات والقوايم والشاشات بتختفي، والجداول والصفوف بتفضل زي ما هي.
3. البيس بيكمّل بـ`NullRoomPresence`/`NullRoomDirectory`/`NullRoomRepo`: مفيش حد في أي غرفة، ومفيش غرفة مفتوحة.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** الغرف بتقدّم لميزتك **ports للقراية بس** (مين في الغرفة، الغرف المفتوحة)، و**أماكن في شاشة الغرفة** في التطبيق (overlay، أداة، هيدر، سطر شات، مستمع جلسة)، و**3 أحداث**. مفيش كتابة في جداول الغرفة من برّه.

### التثبيت والإزالة
- **تثبيت:** `php artisan feature:install voice_rooms --apply` (من غير `--apply` dry-run). بيعمل صف المفتاح `app_features.voice_rooms` مقفول؛ افتحه بـ`php artisan feature:open voice_rooms`. على السيرفر اللي فيه غرف أصلًا الصف بيتفتح لوحده بالميجريشن.
- **إزالة:** `php artisan feature:remove voice_rooms --apply`. الداتا بتفضل.
- **اعتماداتها:** `base:users@1` و`wallet@^1` و`profile@^2`. قناة بيانات الغرفة (`Modules\VoiceRooms\Support\RoomData`) جوّاها من 1.5.200 (كانت ميزة `room_data` لوحدها).

### الـports (سيرفر)
| الواجهة | الدالة | بترجّع إيه | من غير الميزة |
|---|---|---|---|
| `Modules\VoiceRooms\Support\Rooms\RoomPresence` | `roomIdsOf`, `seatRoomIds`, `visitingRoomIds`, `currentRoomId`, `userIdsIn` | ids الغرف أو الناس | `[]` / `0` |
| `Modules\VoiceRooms\Support\Rooms\RoomDirectory` | `openRoomOwnerIds`, `shareCard`, `activePkStatus`, `searchRooms` | الغرف المفتوحة وكرت المشاركة والبحث | فاضي |
| `Modules\VoiceRooms\Repositories\Room\RoomRepoInterface` | قراية الغرفة | الغرفة | `NullRoomRepo` |
| `Modules\VoiceRooms\Contracts\RoomPks` | `runningStatus`, `enterPayload`, `syncMics`, `dispatchScore`, `endRunning` | الـPK الشغّال في الغرفة (إضافة `pk_room` بتربط الحقيقي، والغرف من غيرها بتاخد `NullRoomPks`: 0 وكتلة `pk` فاضية وماتلمسش جدول `pks`) | `NullRoomPks` |
- جيبهم من الـcontainer: `app(RoomPresence::class)`؛ دايمًا متربطين. **ماتربطش تنفيذ تاني**، وماتقراش جداول الغرفة مباشرة.
- **أيدي بس بتعدّي الخط**: ماتاخدش نموذج `Room` من الـport.

### الأحداث
- **اللي الميزة بتطلّعه:** حدث نصي `rooms.level_up` (`int $entityId` رقم الغرفة، `int $ownerId` صاحبها، `int $level`) لما غرفة تعدّي مستوى (المستويات بتسمعه وبتدفع جايزة صاحب الغرفة)، وحدث نصي `level_tiers.changed` بعد أي كتابة على سلم مستويات الغرفة، وحدث البث `RoomEvent` على قناة `room-{id}`. وأحداث نصية للمايكات، متزامنة وبمدخلات مرتّبة: `voice_rooms.mic.seated` (`User $user`, `int $roomId`, `int $position`, `Closure $neighbourSeatUsers` بترجّع `[مقعد => userId|null]` ومش لازم تتنادى) لما حد يقعد على مايك، و`voice_rooms.mic.seat_left` (`int $userId`) لما يسيب المقعد، و`voice_rooms.mic.left` (`User`, `int $roomId`) لما ينزل من المايك، و`voice_rooms.room.left` (`User`, `bool $queued`) لما يخرج من الغرفة. من غير مستمع الأحداث دي مابتعمل حاجة.
- **اللي بتسمعه:** مفيش.

### الداتا اللي تقدر تقراها
- جداول `rooms` و`entered_rooms` و`room_visitors` للقراية بس (اقرا بالـport لو تقدر). الكتابة في `rooms.mode` و`rooms.mic*` من خدمات الغرفة بس.

### Slots (التطبيق)
- أماكن الغرفة في `lib/src/core/base/room_scene.dart`: `roomOverlays` و`roomTools` و`roomHeaderItems` و`roomChatLines` و`roomSessionListeners` و`roomWireHandlers` (مقفولة بـ`feature:` على مفتاح الإضافة).
- `lib/src/features/room/api.dart`: `roomOverlaySlot` و`roomToolSlot` و`roomRtmHandlerSlot` و`roomSessionSlot` و`roomHeaderSlot`.

### مثال: إضافة بتحط زرار في قايمة أدوات الغرفة
```dart
// في module الإضافة (of: room في tools/features.yaml)
roomTools.register(RoomTool(
  id: 'my_tool', order: 40, feature: 'my_addon', placement: RoomToolPlacement.sheet,
  builder: (context, room) => room.isHost ? MyToolTile(roomId: room.roomId) : const SizedBox.shrink(),
));
```

### مثال سيرفر: ميزة بتسأل مين في الغرفة
```php
use Modules\VoiceRooms\Support\Rooms\RoomPresence;

$ids = app(RoomPresence::class)->userIdsIn($roomId); // [] لو الغرف مش متركّبة
```

### اعمل إضافة جوّه الغرف (`kind: addon`)
- **`feature.json`** (الأمثلة الحقيقية: `Modules/Music` و`Modules/RoomBoom` و`Modules/RoomModeCp`): `"kind": "addon"` و`"parent": "voice_rooms"` و`"requires": ["base:users@1", "voice_rooms@^1"]` (زوّد `base:wallet@1` لو بتدفع أو بتصرف كوينز)، و`"app_switch": "<slug>"` لو ليها مفتاح تطبيق، و`namespace` و`slots` (`routes` و`data` و`panel_screens` و`panel_menu` و`panel_permissions`).
- **الملفات:** `Modules/<X>/module.json` و`Providers/<X>ServiceProvider.php` و`feature.json` و`FEATURE.md` و`CHANGELOG.md`، وبعدها `Routes/api.php` والميجريشن والكنترولرات لو عندك راوتات أو جداول. راوتاتك تحت `appFeatureEnable:voice_rooms` **و**`appFeatureEnable:<slug>` (زي `Modules/RoomPk/Routes/api.php`).
- **بتسجّل نفسها فين (سيرفر)، من `boot()` بتاع الـProvider:**
  - **وضع مقاعد جديد:** `RoomModeService::register('<id>')`. الوضع نفسه (الرقم والاسم وعدد المقاعد) متعرّف في `RoomModeService::MODES`، ومالكه في `RoomModeService::ADDON` (`'9' => 'room_mode_cp'`)؛ يعني وضع جديد = سطر في الجدولين دول في الغرف، وProvider فيه سطر `register` (راجع `Modules/RoomModeCp/Providers/RoomModeCpServiceProvider.php`). من غير الإضافة الوضع خارج كتالوج `room_modes` ومرفوض في كل كاتبي `rooms.mode` (`RoomModeService::isBlocked`).
  - **شاشات لوحة بتتنفّذ عليها أفعال/حذف:** `\App\Admin\Support\HandleActionRegistry::register('rooms', ['deletePermissions' => [Entity::class => 'permission-suffix'], 'actions' => [...]])` (زي `MusicServiceProvider` و`EmojiServiceProvider` و`RoomTargetServiceProvider`).
  - **صور/فيديو بتتراجع:** `\App\Support\Media\MediaAuditTargets::register(...)` (زي `EmojiServiceProvider`).
  - **جزء في ردّ الكولد-ستارت:** `\App\Support\VersionPayload::register('<key>', '<slug>', fn () => [...])` (زي `room_modes` في `VoiceRoomsServiceProvider`).
- **مثال صغير (إضافة بوضع مقاعد):**
```php
namespace Modules\RoomModeCp\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\VoiceRooms\Services\RoomModeService;

class RoomModeCpServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RoomModeService::register('9');
    }
}
```
- **التطبيق:** فولدر `lib/src/features/<slug>` وسطر في `tools/features.yaml` بالشكل: `room_boom: {enabled: true, paths: [features/room_boom], components: [animation_player, realtime, room_core], of: room}`. الإضافة ممكن تستورد الغرف (`features/room/api.dart` و`core/base/room_scene.dart`) والغرف مش بتستورد الإضافة؛ بتسجّل نفسها في الـslots اللي فوق (مثال في «مثال: إضافة بتحط زرار…»)، وكل تسجيل بـ`feature: '<slug>'`.
- **تركيب وشيل:** `php artisan feature:validate <slug>` الأول، بعدها `php artisan feature:install <slug> --apply` ثم `php artisan feature:open <slug>`، والشيل `php artisan feature:remove <slug> --apply`. الغرف نفسها بتفضل شغّالة من غيرها. التطبيق: `python3 tools/apply_features.py --base-only` يتأكد إن البيس بيبني من غير ميزة، والـ`enabled: false` في `tools/features.yaml` بيشيل الإضافة من البيلد (وبالتالي شاشة الغرفة بتتشال معاها).

### الإعدادات والصلاحيات والمنيو
- **إعدادات الغرف** (جدول `configs`، شاشة «Room Settings»، المفاتيح بس هي اللي في `RoomSettingsController::OWNED_KEYS`، أي مفتاح غيرها بيتـرفض 422):
  - `paid_room` و`paid_room_amount`: الغرفة المدفوعة وسعرها.
  - (سعر رفع الخلفية ومدتها بقوا في إضافة الخلفيات، شاشتها وراوتها؛ الغرف ما بتحفظهمش.)
  - `room_rule` و`room_rule_en`: نص قواعد الغرفة. `pk_background`: خلفية الـPK.
  - `private_comment_price` (1 فأكتر): سعر التعليق الخاص. `total_gift_price` (الافتراضي 2000): حد سعر الهدية اللي من عنده بتظهر بانر «هدية غالية» في الغرفة (`GiftLogService`). `special_message_coin`: سعر الرسالة المميزة (إضافة `special_message`، `SpecialMessageService`، 0 = مجاني).
  - `max_room_admin` (1 إلى 100): أقصى عدد مشرفين. `show_room`: عرض الغرف كشبكة (`is_show_grid_view` في `VersionController`).
  - الملفين `open_mic_image` و`close_mic_image` (صور المايك العامة) بيتخزنوا في نفس الجدول.
- **فتحة `room_settings.section`** (`PanelSlots`): أي إضافة تحط قسم (تاب بفورم وراوت بتوعها) في شاشة إعدادات الغرف من غير ما الشاشة تعرف اسمها. الإدخال: `label` (مفتاح ترجمة)، `view`، `view_data?`، `order?`، `visible?`؛ بيتساب بره التاب اللي بيحمل id تاب من تابات الشاشة أو id مش `a-z0-9_`. **`default_room_background`** (UserPayload، تسجله إضافة الخلفيات): الغرفة اللي مالهاش خلفية بتاخد الافتراضية منه وقت الطلب، ولو null الغرفة تتفتح من غير خلفية (مفيش بديل بيترسم).
- **مقعد الغرفة** (port `Contracts\RoomSeatSource`): `current(roomId): ?{open, close}` و`currentMany(roomIds): array` (مفهرس بالآيدي، الغرفة اللي مالهاش مقعد مش في الإجابة)؛ الـNull الافتراضي (`NullRoomSeatSource`) بيرجّع null وفاضي، والميزة اللي بتبيع المقاعد بتربط الحقيقي بـ`bind` (يكسب أياً كان ترتيب الـboot). الغرفة بتعرض المفتاح **`mic_images`** (`{open, close}` أو null) في `EnterRoomCollection` و`RoomResource` من مكان واحد (`Support\RoomMicImages`)؛ قايمة غرف (`RoomResource::collection`) بتقرا مقاعد الصفحة كلها بقراية واحدة (`currentMany`) مش واحدة لكل كارت، والإجابة بتتحفظ على الـrequest مش في static. null = التطبيق بيرسم الصورتين العامتين (app-check وإعدادات الغرف) زي ما كان.
- **إعدادات الأوضاع** (جدول `settings`): لكل وضع `room_mode_<id>` (تشغيل/إيقاف) و`room_mode_name_<id>` و`room_mode_image_<id>` و`room_mode_mic_open_<id>` و`room_mode_mic_close_<id>` (من `RoomModeService::settingKey/nameKey/imageKey/micKey`).
- **مفتاح التطبيق:** `app_features.voice_rooms` (`app_switch` في `feature.json`): بيقفل كل راوتات الغرف (`appFeatureEnable:voice_rooms`). كل إضافة ليها مفتاحها لو عندها `app_switch` (وأوضاع المقاعد التسعة اللي بإضافات مالهاش مفتاح، تشغيلها من «Room Settings»).
- **صلاحيات اللوحة** (`panel_permissions`، `legacy: true`): `browse/show/edit/delete-rooms` و`actions-switch-rooms` و`pin-switch-rooms` و`close-switch-rooms` و`browse/create/edit/delete/show-categories` و`browse-room-settings` و`edit-room-settings` و`browse-close-room` و`create-close-room` و`delete-close-room`.
- **صلاحيات الإشراف جوّه الغرفة** (مش صلاحيات لوحة): `RoomHelper::can($roomId, $userId, '<power>')` بـ9 صلاحيات: `kick_from_room` و`ban_users` و`mute_users` و`remove_from_mic` و`lock_seats` و`music` و`manage_requests` و`manage_chat` و`invite_to_mic`. أي بوابة إشراف جديدة تعدّي منها.
- **المنيو** (تحت «Rooms & Live»): `Rooms` (`rooms`) و`Room Categories` (`categories`) و`Room Settings` (`room-settings`) و`Banned Rooms` (`bans-rooms`). الإضافة بتضيف صفوفها بـ`panel_menu` في `feature.json`، ومعاها `after` (مثلًا `Room Boom` بعد `Emojis`، و`Room Target` بعد `Room Boom`)، والصلاحيات في `panel_permissions` (راجع إضافة كل واحدة في `FEATURE.md` بتاعتها).

### UserPayload keys

مفاتيح `App\Support\UserPayload` اللي الميزة دي بتسجّلها أو بتجاوب عليها (الأساس ما بيعرفش أسماء الميزات؛ الشرح هنا). الافتراضي بيكتبه اللي بيسأل في مكانه.

- **مفاتيح بتضيفها للرد (`UserPayload::extend`، من غير الغرف مش موجودة في الرد):** `my_data`: has_room وroom (+pass_status). `user_v1`: room (غرفته إلا لو مخبّيها، وإلا `{}`) وnow_room وcurrent_room_id. `user_v2`: room (UserRoomResource بتغلّف الريسورس نفسه) وnow_room. `user_search_v1`: now_room. المفتاحين `owner_room_card` و`room_card` اتشالوا (الأساس ما بقاش بيسألهم).
- `owner_room_pk` (MyData room.is_pk)، `owner_room_locked` (كارت مستخدم الريلز: غرفته عليها باسورد؟)
- مفاتيح الاعتماد الاختياري اللي ميزات تانية بتسأل بيها من غير `requires`: `owners_rooms` (ctx request؛ Family)، `room_pk_status`، `room_share_card`، `chat_room_header`، `open_room_owner_ids`، `user_room_eager`
- نقاط الـPK: `pk_battle_for_gift`، `pk_should_recover`، `pk_active_battle`، `pk_battle_by_id`، `pk_dispatch_score` (الهدايا بتسجّل نقاط في PK الغرفة)

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `rooms.earnings_open` (ChargeAgency: عند مالك الغرفة أرباح غير مدفوعة؟ افتراضي false)، `rooms.earnings_cut` (ChargeAgency: خصم مبلغ من أرباح الغرفة)
- `rooms.demo_room` (سيدر اقتصاد الديمو في AgencyApp: غرفة المضيف أو غرفة ديمو تتعمل له؛ افتراضي null = مفيش غرفة فمفيش هدية غرفة)
- `rooms.send_share_push` (ChatWorld: إشعار مشاركة غرفة بصورتها؛ افتراضي false)
- `rooms.set_room_status` و`rooms.audio_room_id` و`rooms.banner_room_cards` و`rooms.member_room` (راجع القائمة فوق)
- `rooms.audio_room_id` (UserService::roomRanking, the banners' owner picker (does this owner have a room?))
- `rooms.banner_room_cards` (Banners (HomeCarouselController: owner ids => the card of each one's audio room; the banners feature serves no room banner without it))
- `rooms.member_room` (the VIP wabble pop-up (WapelService): the room an owner runs and whether the asking user is in it; null without the feature)

## سجل التغييرات
راجع `CHANGELOG.md` (الإصدار الحالي في `feature.json`).
