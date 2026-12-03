# اللحظات (moments)

الاسم الظاهر في التطبيق «لحظة». اسم الكتالوج والمفتاح `moments`؛ الموديول `Modules/Moment`؛ مفتاح التطبيق في `tools/features.yaml` هو `moments` برضه.

## بتعمل إيه
- المستخدم بينشر بوست (نص و/أو صور)، والباقي بيعمل إعجاب وتعليق وبلاغ، وصاحب البوست بيمسح بوستاته وتعليقات بوستاته.
- الفيد في التطبيق تاب «لحظة» بأنواع: الكل (عشوائي)، الأحدث، المتابَعين (متابَعين فقط)، ولحظات مستخدم معيّن.
- الهدايا على اللحظة: جزء من الميزة (مش إضافة، قرار سليم 10/11). المرسل بيدفع كوين أو من الشنطة، والمستلم صاحب البوست؛ صف `moment_user_gifts` سجل عرض، والفلوس كلها في `gift_logs`.
- المشاهدات: `POST moment/{id}/view` بيزوّد `views_count` بشكل ذرّي.
- اللوحة: قايمة لحظات (`moments`) بتفتح كل لحظة بصورها وتعليقاتها (بحذف) وإعجاباتها وهداياها (لو الهدايا موجودة)، بلاغات (`report-moments`)، وتاب «Moments» في بروفايل المستخدم. (عارض اللحظات وصفحة الإعدادات اتشالوا 11-05.)

## إضافاتها
مفيش. (قرار سليم 10/11: الهدايا جزء من الميزة. لو اتقرر بعدين إضافة بتتفصل بـ`of: moments`.)

## بتعتمد على إيه
- `base:users@1` بس في الـ`requires`.
- **الهدايا (اختيارية: `optional: gifts`):** اللحظات مابتسمّيش أي كلاس هدايا. الإرسال عبر `FeatureCalls feed_gifts.find` ثم `feed_gifts.send` (الدفع والـledger عند الهدايا، وصف `moment_user_gifts` والإشعار بيجوا كـclosures من اللحظات)، وعرض الهدية (الاسم والصورة والسعر) عبر `GiftCatalogue::findMany`، وعلاقة `GiftLog::moment` بتتسجّل على موديل السجل اللي بيرجّعه `FeatureCalls gift_ledger.logs` (ومن غير الهدايا مفيش سجل ولا علاقة). من غير الهدايا (Null): إرسال هدية على لحظة = 404 ومفيش كتابة، والقوائم بتطلع من غير صور. جدول `moment_user_gifts` مالوش FK على `gifts`.
- من البيس بالاسم: `Common` (ردود وإشعارات)، `Follow` (فيد المتابعة)، `ProfileTabs` و`HandleActionRegistry` (اللوحة)، `DiamondStatisticsSources` (تاب 3 في إحصاء الماس).
- مفيش اعتماد على موديول تاني (`Modules\Public` اتشال: حفظ رقم رفع اللحظة بقى في `MomentSettingsController::saveConfig`).

## الربط بالبيس
- **راوتات التطبيق** (`Routes/api.php`، كلها تحت `appFeatureEnable:moments` + `moment.allowed` + `banned:*`):
  `GET|POST moment`, `DELETE moment/{id}`, `POST moment/{id}/view`, `GET|POST|DELETE moment/{id}/comment`, `GET|POST moment/{id}/like`, `POST moment/{id}/gift` (`idempotent:moment.gift`)، `POST moment/{id}/report`, `GET moments/users/{id}/gifts`.
- **راوتات اللوحة** (`Routes/web.php`): `moments`, `report-moments`, `moment-gallery/{id}`, `moments/{moment_id}/comments/{comment_id}/delete` (POST), `delete-moment/{moment_id}/{id}` (POST). وراوتات preview للتلاتة الأولى من `panel_screens` في `feature.json`.
- **`feature.json`:** `routes.api`, `data` (6 جداول grandfathered + ميجريشناتها القديمة، وأربع ميجريشنات فيها FK على users مسجّلة في `legacy_fk_migrations`)، `panel_screens` (1)، `panel_menu` (قسم Moments بعد Reels)، `panel_permissions` (9 legacy).
- **ميجريشن `2026_10_19_100000`** بتسجّل صفوف المنيو والصلاحيات الموجودة على السيرفرات القديمة كصفوف الميزة (تسجيل بس)، و**`2026_10_19_110000`** بتظبط صف التحكم `app_features.moments`: لو السيرفر فيه الصف القديم `moment` بتنسخ حالته، ولو مفيش بتفتح الصف لو فيه لحظات وتقفله لو مفيش (التركيب الجديد بيبدأ مقفول). الصف القديم `moment` بيتساب ومحدش بيقراه.
- **إعدادات:** `settings.moment_status` (علم التطبيق + `CheckAllowedMoment`)؛ (صف `configs.upload_moment` القديم على السيرفرات بيفضل، ومحدش بيقراه).
- **تاب «Moments» في بروفايل المستخدم:** بتسجّله الميزة في `ProfileTabs` من `Admin/UserMomentsTab`. من غير الميزة مفيش تاب.
- **علاقات على موديلات البيس:** `User::moments / moment_likes / moment_comments / momentUserGift`, `Follow::moments`, `GiftLog::moment` (لو الهدايا متركّبة، بتستخدمها تاب سجل الهدايا) كلها بتتسجّل من الـprovider (`resolveRelationUsing`)؛ البيس ماعندوش علاقة بالاسم ده من غير الميزة.
- **إشعارات:** `Services/MomentNotifier` (تعليق، إعجاب، هدية) وكانت `CustomNotification::momentComment/likeMoment/sendMomentGift`. كل إشعار حدث في `slots.notification_types` (`moments.comment`, `moments.like`, `moments.gift`) ويتبعت بـ`Notifier::sendSafely`، وأنواع الرسايل زي ما هي (`moment-comment`, `like-moment`, `send-moment-gift`).
- **طابور:** `Jobs/UploadMomentImageJob` (كان في `app/Jobs`).

## الملفات
- `Modules/Moment/**`: Entities (`Moment`, `MomentCommint`, `MomentLikes`, `MomentGallery`, `MomentUserGift`, `ReportMoment`)، Http (Controllers للتطبيق + `web/` للوحة، Services، Middleware)، Services (`MomentNotifier`, `MomentUserStats`, `MomentDiamondStatistics`)، Admin (`UserMomentsTab`)، Jobs، Transformers، `Resources/views` (`gallery`, `admin/show`).
- جداول: `moment`, `moment_galleries`, `moment_user_likes`, `moment_user_comments`, `moment_user_gifts`, `report_moments`.
- تطبيق: `lib/src/features/moment/**`.
- تستات: `tests/Feature/Moment/*`, `Middleware/CheckAllowedMomentTest`, `Bans/MomentsRestrictionTest`, `Admin/MomentGalleryViewerTest`, `Admin/MomentReportTypeIsEscapedTest`, `Rbac/MomentsHandleActionRegistrationTest`, `Regression/MomentGiftAttachedOnlyWhenPaidTest`, `Regression/OrphanedMomentGalleriesGuardTest`, `Unit/Http/Controllers/MomentUserGiftsQueryShapeTest`.

## إزاي تتشال
1. `php artisan feature:remove moments --apply`: الراوتات والمنيو والتاب والعلاقات بتختفي والسويتش بيتقفل.
2. الجداول والصفوف والصلاحيات بتفضل زي ما هي. تحذير: FK `gift_logs.moent_id` فيها `ON DELETE CASCADE`، فمسح صف لحظة عليها هدايا بـSQL مباشر بيمسح صفوف `gift_logs` بتاعتها؛ الميزة نفسها بتمسح بالـ API بس بعد فحص المالك.
3. جوبات رفع الصور اللي في الكيو وقت الإزالة بتفشل (اللحظة بتتحفظ من غير صورة)؛ شيل الميزة بعد ما الكيو يفضى.

## اتشال في الفصل (جولة 3، 10-21)
كل استخدام مباشر لكلاسات الهدايا والمخزن (`Gift`, `FeedGiftSendService`, `GiftContext`, `UpdateUserWhenSendGift`, `UserPackHelper`)، علاقة `Gift::moments`، الـFK من `moment_user_gifts` على `gifts`، عمودا `moment.comment_num` و`moment.like_num` (ميتين، العد من الصفوف)، راوتات ما فيهاش كود أو التطبيق مابيناديهاش: `GET|PUT|PATCH|DELETE moment/{id}/gift` و`PUT|PATCH moment/{id}/comment/{c}` و`PUT|PATCH|DELETE moment/{id}/like/{l}` (كنترولرات فاضية)، و`GET moment/{id}` و`GET moments/{id}/gifts` (التطبيق ماعندوش نداء ليهم)، مع الـservice والـrepository بتوعهم، `Moment::scopeWithUser`، علاقات `MomentLikes::comments/likes/gifts`، تحميل `chatRoomsAsUser` وحقلا `chat_id`/`unread_messages_count` (التطبيق مابيقراهمش)، `MomentViewerTestSeeder` و`MomentDatabaseSeeder` (فاضي) وميجريشن `request_agency_manger_salarey` (فاضية).

## اتشال في الفصل الأول
`MomentsRepository` (ميت، ولا حد بيناديه)، `MomentSeeder` و`MomentFactory` (كل سطر فيهم متعلّق)، 11 ملف `.md` توثيق قديم في الموديول، `run-seeder.sh`، استيراد `Modules\Moment\Entities\Real` (كلاس مش موجود)، `UpgradeLevelController::momentConfig` من `Modules/Public`. اتنقل لجوّه الموديول: `UploadMomentImageJob`, `MomentGiftResource`, `DeleteOrphanedMomentGalleriesSeeder`, وصفحات `moment_settings` و`momentGallery` و`admin.grid.common.moments`.

## يتراجع وقت التركيب
- `Modules/Levels/Services/UpgradeLevelServices::uploadMoment` و`UpgradeReceiverLevelServices::uploadMoment` (ملك الليفلز): محدش بيناديهم، ورقم `upload_moment` اللي بتحفظه صفحة الإعدادات بيغذّيهم. إما يتوصّلوا (EXP لرفع بوست) أو يتشالوا مع الصفحة.
- في البيس: `FeatureRouteGuard` (سطر `api/moment`) و`AppFeatureController::LINKED_FEATURES` (`moment_status` ↔ `moments`) و`VersionController` (علم `moment_status` للتطبيق) و`FeatureFlagsDefaultsSeeder` و`BanRestriction::MOMENTS` و`ResourceWriteGateSeeder` (سطر `report-moment`).
- الهدايا (ملك الهدايا): `GiftSurface::MOMENT`, `UserDiamondLogType::MOMENT`, `GiftContext::moment`, وكتابة `gift_logs.moent_id` في `SendGiftService`، وربط `FeedGifts` و`GiftCatalogue` بتوعهم (باتش نبيل).
- التارجت: عمود `targets.moment` وحصة `moments` في `TargetPercentageController` وحقول `moment` في `AgencyService`: بقايا من قبل 2026-09-07 (خرجت من معادلة الأرباح)، ملك الوكالات.
- (اتشالت مفاتيح `api.*` بتاعة الإشعارات: النصوص دلوقتي قوالب اللوحة.)

## قيم مخزّنة محتاجة قراية
- صف `app_features` اسمه `moment` (القديم) على كل عميل: الميجريشن بتنسخ حالته لـ`moments`. لو المالك قفل `moment` قبل كده فـ`moments` بتتقفل زيه، ولو فتحه تتفتح.
- جوبات `UploadMomentImageJob` اللي في الكيو وقت النشر باسم `App\Jobs\UploadMomentImageJob` هتفشل (الكلاس اتنقل): انشر والكيو فاضي.

## للمطورين
**الخلاصة بصراحة:** اللحظات بتقدّم للغير **نداءات `FeatureCalls`** (إحصاءات المستخدم والمشاهدات)، وبتسجّل **علاقات على موديلات البيس**، وتاب في بروفايل اللوحة، وفتحة تطبيق واحدة (`momentPageTabs`). مفيش port ولا أحداث، ومايتنادّاش أي كلاس جوه `Modules/Moment` مباشرة من ميزة تانية. ومفيش لها إضافات دلوقتي (ولا `listing.<slug>.json`).

### 1) استخدم الميزة من ميزتك
- **تثبيت:** `php artisan feature:install moments --apply` (من غير `--apply` dry-run). بيزرع المنيو والصلاحيات وصف التحكم **مقفول**؛ تفتحه بـ`php artisan feature:open moments`. **إزالة:** `php artisan feature:remove moments --apply` (الجداول والصفوف بتفضل). **اعتماداتها:** `base:users@1` بس.
- بتتنادى بـ`App\Support\FeatureCalls::call(name, default, ...args)`؛ من غير الميزة (مش متركّبة) النداء بيرجّع الـdefault بتاعك (ده الـNull). بتتسجّل من `MomentServiceProvider`:

| الاسم | المدخلات | بترجّع إيه |
|---|---|---|
| `moments.user_statistic` | `int $userId, int $type, DateTimeInterface $start, DateTimeInterface $end` | `['upload' => عدد اللحظات اللي نشرها, 'likes' => إعجاباته على لحظات, 'comments' => تعليقاته على لحظات]`. `$type` 0 = النهارده، 1 = بين `$start` و`$end`، غير كده = كل الوقت |
| `moments.user_views` | `int $userId` | مجموع `views_count` للحظاته (int) |
| `moment.owner_views` | `int $userId` | نفس مجموع المشاهدات (اسم قديم بتقراه `MyDataResource` و`UserResource`؛ استعمل `moments.user_views` في أي كود جديد) |

- **الداتا:** اقرا بالنداءات مش بالجداول. `moment` و`moment_user_likes` و`moment_user_comments` و`moment_user_gifts` و`report_moments` و`moment_galleries` ملك الميزة.
- **علاقات البيس:** لو شاشتك بتعمل `withCount('moments')` على `User` استعمل `App\Support\KnownRelations::of(User::class, ['moments'])` عشان تتجاهل العلاقة لو الميزة مش متركّبة.
- **راوتات التطبيق:** فوق في «الربط بالبيس». الهدايا على اللحظة: التطبيق بيكلّم الهدايا من `core/base/gift_contract.dart` و`gift_surface.dart` بس.

مثال سيرفر (تقرير مستخدم):
```php
use App\Support\FeatureCalls;

$moments = FeatureCalls::call(
    'moments.user_statistic',
    ['upload' => 0, 'likes' => 0, 'comments' => 0],   // الميزة مش متركّبة
    $user->id, 1, $monthStart, $monthEnd
);
```

### 2) الأحداث والأماكن (events / slots)
- **أحداث:** الميزة مابتطلّعش أحداث بث ولا بتسمع لأي حدث. الإشعارات (`moment-comment`, `like-moment`, `send-moment-gift`) بتتبعت FCM + رسالة رسمية للمستلم من `Services/MomentNotifier`.
- **فتحات التطبيق اللي الميزة بتسجّل فيها:** `navTabs` (تاب «لحظة»: `momentNavTab`، ترتيب 5، `feature: moments`، ظاهر لما `ConstantsManager.isShowMoment`)، و`userProfileSections` (تاب «لحظات» في أي بروفايل: `momentProfileSection`، ترتيب 10).
- **فتحة اللحظات اللي أي ميزة تسجّل فيها:** `momentPageTabs` (`lib/src/core/base/moment_page_tab.dart`، اسمها `moment.page_tab`): تسجّل `MomentPageTab(id, order, labelKey, pageBuilder, onEntered?, feature?)` فيظهر كتاب جوه صفحة اللحظات. مثال حقيقي: الألعاب بتسجّل «متصل» (`momentPageTabs.register(meetMomentTab)` في `games_module.dart`).
- **فتحات اللوحة اللي الميزة بتسجّل فيها:** `ProfileTabs::register(...)` (تاب Moments في بروفايل المستخدم من `Admin/UserMomentsTab`)، و`HandleActionRegistry::register('moments', ['deletePermissions' => ...])`، و`DiamondStatisticsSources::register` (تاب اللحظات في إحصاء الماس من `MomentDiamondStatistics`).
- **Deep link:** `{"path": "moment", "data": {...}}` بيفتح اللحظة (`MomentDeepLinkHandler`).

### 3) اعمل إضافة جوّه الميزة دي
مفيش إضافة حقيقية على اللحظات دلوقتي. الشكل اللي تمشي عليه مأخوذ من إضافة حقيقية جنب ميزتها (`Modules/Bd`، إضافة على `agencies`).
- **`Modules/<X>/feature.json`:** `"kind": "addon"`, `"parent": "moments"`, `"app_switch": "<slug>"`, و`"requires": ["base:users@1", "moments@^1"]` (زي `Modules/Bd`: `"agencies@^1"`).
- **التطبيق:** سطر في `tools/features.yaml` بـ`of: moments`، مثلًا `<slug>: {enabled: true, paths: [features/<slug>], components: [], of: moments}` (الإضافة تستورد الأب براحتها، والأب مايستوردهاش).
- **مكان التسجيل في السيرفر:** `Modules/<X>/Providers/<X>ServiceProvider.php` (زي `BdServiceProvider`). المتاح للإضافة على اللحظات: `FeatureCalls::register(...)`، و`ProfileTabs::register(...)`، و`HandleActionRegistry::register('<slug>', [...])`، وراوتات بـ`loadRoutesFrom` تحت `appFeatureEnable:<slug>`. وفي التطبيق: `momentPageTabs.register(...)` و`navTabs` و`userProfileSections` من `FeatureModule.registerDependencies`.
- **مثال صغير (تاب في صفحة اللحظات):**
```dart
momentPageTabs.register(MomentPageTab(
  id: 'my_addon', order: 20, labelKey: 'my_addon_tab',
  pageBuilder: (_) => const MyAddonPage(), feature: '<slug>',
));
```
- **تركيب وشيل:** `php artisan feature:install <slug> --apply` و`php artisan feature:remove <slug> --apply`؛ وفي التطبيق عدّل `tools/features.yaml` وبعدين `python3 tools/apply_features.py` (و`--check` يقول لو فيه حاجة قديمة). شيل اللحظات بيشيل الإضافة معاها.

### 4) الإعدادات والصلاحيات والمنيو
- **إعدادات:** `settings.moment_status` (علم التطبيق: `VersionController` بيبعته، و`CheckAllowedMoment` بيقفل الراوتات بيه، ومربوط بصف `app_features.moments` في `AppFeatureController::LINKED_FEATURES`).
- **صلاحيات اللوحة (9، كلها `legacy`، `default_positions` = `admin`):** `browse-moment`, `create-moment`, `edit-moment`, `delete-moment`, `show-moment`, `browse-report-moment`, `create-report-moment`, `edit-report-moment`, `delete-report-moment`. صلاحيات الحذف في `HandleActionRegistry`: `moment` و`report-moment`.
- **منيو اللوحة:** قسم «Moments» (أيقونة `fa-picture-o`) فيه «Moments List» (`moments`) بصلاحية `browse-moment`، و«Moment Reports» (`report-moments`) بصلاحية `browse-report-moment` (بلاغات اللحظة من التطبيق `POST moment/{id}/report` في جدول `report_moments`، بلا اعتماد على أي ميزة تانية).

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `moment.owner_views` (MyDataResource / UserResource::getTotalViews (the moments views of a user; 0 without the feature))

## سجل التغييرات
راجع `CHANGELOG.md`.
