# المتجر (mall)

## بتعمل إيه
- **البيع بس:** إيه المعروض، والسعر، والشراء لنفسك، والشراء كهدية لمستخدم تاني، وقايمة الأكتر مبيعًا، وترتيب أنواع المتجر وفتح كل نوع وقفله من اللوحة.
- المنتج (`wares`) له نوع (إطار، فقاعة، دخلة، وابل، إطار بروفايل)، وأي ميزة تانية ممكن تضيف نوعها عن طريق slot، وسعر بالكوينز، ومدة بالأيام. المستخدم بيشتري، والكوينز بتتخصم، وسطر واحد بيتكتب في دفتر الكوينز (`UserCoinLogType::PACK`).
- **الحقيبة جزء من الميزة (قرار المالك 11-03):** المتجر بيبيع، وبيسلّم اللي اتباع للحقيبة بنفس الميزة عن طريق `Services/BagDelivery` (مش port ولا ميزة تانية). `BagDelivery` هي اللي بتقرر المستخدم عنده الحاجة ولا لأ، وتزوّد أيام أو تأخّر نهاية حاجة شغّالة، والمدة بتبدأ من **أول استخدام** مش من الشراء (قرار المالك 10-16): `packs.expire` فاضي لحد أول لبس. قبل أول استخدام الحاجة تتبعت هدية (`POST send_pack`)، والمستلم لازم يكون عنده مستوى المنتج (`WareLevelGate`) ومايكونش عنده المنتج. **المستلم بيتحدد بالآيدي الصغير (`users.id`) في `to_user_id` (قرار المالك 11-05):** الرقم الظاهر على الاسم (UID أو آيدي مميز لابسه) للبحث واختيار الشخص بس، والتنفيذ كله بالـid، وقيمة مش رقم صحيح = 422. نفس الكلام لهدية اللوحة (حقل ID بيدخل id).
- الشراء بيرفض قبل ما أي كوين يتحرك: منتج من غير مدة، كمية مش رقم صحيح، منتج مقفول بمستوى VIP (للمشتري أو للمستلم في الهدية)، رصيد ناقص، نوع المالك قفله، أو حاجة المستخدم عنده بشكل دايم ("عندك الحاجة دي ومش محتاج تشتريها" 405).
- **حذف منتج من اللوحة بيمسح صوره:** بعد ما الصف يتحذف فعلًا (وبعد ما الترانزاكشن اللي هو فيها تتكمّل)، المتجر بيمسح من قرص اللوحة ملفات الصف نفسه حسب نوعه (الصورة `show_img` والأنيميشن `img2`؛ نوع سلوك زي إخفاء الغرفة مالوش صور)، وماعدا أي ملف منتج تاني لسه بيعرضه (نسخة من منتج بتشارك صورته: آخر واحد يمشي ياخد الملف)، ومابيمسحش غير مسار بسيط تحت مجلدي رفع اللوحة (`images/` و`files/` من `admin.upload.directory`): أي قيمة تانية مش ملف المنتج ومابتتلمسش، زي اسم من غير مجلد (`1.png` اللي نموذج المنتج بيحطه مكان الصورة)، أو مجلد ميزة تانية (`chat/`)، أو مسار فيه `..` أو `.` أو `\` أو حرف تحكم أو شرطة مايلة في الأول (قرص اللوحة فيه ميديا الشات والأفاتار كمان). منتج لسه بيدّيه ميزة جايزة مابيتحذفش وصوره بتفضل. ده شغل `Support/WarePictures` على حدث `deleted` بتاع الموديل، فبيشمل كل باب حذف (اللوحة، أيقونة الصف، `$ware->delete()`).

## أنواعها
أنواع المتجر الخمسة جزء من الميزة نفسها بكود واحد (من 2026-11-03 مفيش إضافات `mall_frames` ولا `mall_bubble` ولا `mall_entrance` ولا `mall_wabble`)، ومالك المتجر بيقفل أي نوع من شاشة «Store Types» (النوع المقفول مش بيتعرض ومش بيتباع، حتى هدية، وبيطلع في `mall_types` بـ`enabled: false`). **اللي المستخدم اشتراه قبل كده يفضل في حقيبته.**

| النوع | الرقم | بيزوّد إيه |
|---|---|---|
| إطارات الصور | 4 و28 | إطار الصورة وإطار البروفايل، وبيتحط في `cache_update.mall_frames` |
| الفقاعة | 5 | النوع |
| الدخلة | 6 | النوع |
| الوابل | 12 | `GET mall/wabbleAll` |

أي ميزة تانية بتبيع نوع منتج بتسجّله في المتجر بالمكان العام (تحت). المتجر مابيعرفش اسمها: النوع بتاعها بيظهر ويتباع بس والميزة متركّبة ومفتاحها مفتوح، ولو اتشالت النوع بيختفي.

## بتعتمد على إيه
- البيس: المستخدمين، والمحفظة (`UserRepository::decrementUserCoins` بخصم شرطي)، ودفتر الكوينز، وعدّادات `Public`، ومنفذ `LevelExp` (نقاط المستوى بعد الشراء)، وبوابة مستوى الـVIP (`MiscHelperService::userVipLevel`).
- **الحقيبة جوه الميزة:** `Modules/Inventory` اتشالت، والحقيبة والتلبيس والـ`packs` والكتالوج (`wares`) كلهم في `Modules/Mall`.
- **كتالوج المنتجات (`wares`):** بتاع الميزة نفسها. المتجر بيقراه عن طريق الـport `Modules\Mall\Contracts\WareCatalog` (`onSale` و`forSale` و`ofType`) ومن غيره `NullWareCatalog`: مفيش حاجة للبيع. اللي بيتباع: `enable=1` و`get_type` 4 أو 6 ونوع من أنواع المتجر المفتوحة (`StoreTypes::isSold`): نوع مش مسجّل مايتباعش. الـVIP والمكافآت والأحداث بتدّي منتجات من نفس الجدول من غير متجر.

## الربط بالبيس
- **راوتات (`Routes/api.php`):** `GET mall/wares`، `POST mall/buy` (idempotent `mall.buy_ware`)، `POST mall/send` (idempotent `mall.send_ware`)، وفوقهم `appFeatureEnable:mall` (المفتاح `mall` نفسه في التطبيق وفي `app_features`). نفس الـuri والـmiddleware والترتيب اللي كانوا عليه في `routes/api.php`.
- **الكلاسات والـports:** `Services/BagDelivery` (`transaction` و`accepts` و`holdsForGood` و`deliver`) و`Modules\Mall\Contracts\{WareCatalog,SeatCards,BagItems,VipBag}` (الأخيرين للـCP والـVIP).
- **أنواع المتجر:** `StoreTypes` (ترتيب الأنواع وفتحها، سطر واحد في الإعدادات `mall_types`، وبيتبعت للتطبيق في `app-check` تحت `mall_types`). النوع اللي إضافته مش متركّبة `installed: false` و`enabled: false`، واللي المالك اختاره قبل كده (ترتيب وفتح) بيتحفظ ويرجع لما الإضافة ترجع.
- **`StoreKindHooks`:** الإضافة بتسجّل من الـprovider بتاعها اللي ينفرد بيه نوعها (قايمة النوع، أقصى كمية، ردّ "القيمة ليها صاحب"، أعمدة وحقول شاشة المنتجات)، والمتجر بيسأل بالنوع ومايسمّيش كلاس إضافة. مفيش تسجيل = النوع عادي.
- **اللوحة (feature.json):**
  - `panel_screens`: المنتجات `wares` (أدمن وpreview)، وهدية المتجر `wares_dedicate` (أدمن وpreview)، وأنواع المتجر `store-types`، و`ware-management` (تحويلات قديمة لشاشة المنتجات).
  - `panel_menu`: قسم Store بعد Withdrawals: Products وStore Types وWare Dedicate (الإضافات بتزوّد أسطرها لنفس القسم).
  - `panel_permissions`: `store` و`wares` (5 لكل واحدة) و`gift-from-the-store` (browse/create/gift-switch)، كلها legacy.
  - ميجريشن `2026_10_20_100000` بتسجّل الصفوف الموجودة على السيرفرات القديمة كصفوف الميزة (تسجيل بس)، و`2026_10_20_110000` بتظبط صف `app_features` (مقفول على تركيب جديد، ومفتوح لو السيرفر عنده الصف).
- **الـFeatureCalls اللي المتجر لسه بيسجّلها:** `store.ware_field` و`store.reserved_uid` و`store.vip_ware` و`store.ware_type_options`.
- **المكافآت:** المنتج نوع مكافأة (`ware`) بطريقتين لحد ما كل اللي بيسأل ينقل. **(1) لميزة Rewards:** `Services/WareKind`، والـprovider بيسجّله على سجلّ Rewards بـ`callAfterResolving` أول ما Rewards تطلبه، فسيرفر من غير Rewards مايحمّلوش أبدًا. كل منتج في الكتالوج حتى الموقوف (`enable = 0` مخفي عن المشترين مش عن الجوايز)، والمحذوف مش بيتدفع، والمتجر المقفول مش بيتعرض ومابيدّيش، والرقم لازم يبقى عدد صحيح موجب («12.5» و«1e3» و«7 » مش منتجات)، والمنتج اللي المستخدم ماسكه للأبد بيرجّع «ماسكه» عشان الدفعة ماتحسبهوش خسارة. **(2) الأبواب القديمة** (`WareRewardGrant` بتاع `RewardGrant`، وpicker المكافآت، و`RewardTypes`) لسه بتخدّم Levels وDailyPrize وTasks وCP وشاشات AdminPositions. الحزمة بتتكتب في الحالتين عن طريق `PackGrant` بتاع الحقيبة، فاللي اتدّى مرتين بيزوّد أيام نفس الحزمة.
- **العدّادات:** `mall` (إيه الجديد في المتجر من آخر زيارة).

## الملفات
- باك: `Modules/Mall/**`: `Http/Controllers/Api/MallController`، `Services/{MallService,StoreTypes,StoreKindHooks,WareLevelGate,WareRewardGrant,WareRewardKind,WareKind}`، `Admin/Controllers/{WareController,DedicateWareController,StoreTypesController,WareTabController}`، `Admin/Actions/WareDedicateAction`، `Resources/views/{store_types,product_tabs}`، `Routes/api.php`، `Providers/MallServiceProvider`.
- جداول: **مفيش** جدول للمتجر نفسه (`wares` للحقيبة كما فوق). إعداد `mall_types` في `configs`.
- تطبيق: `lib/src/features/mall`.
- تستات: `tests/Feature/Mall/*` و`tests/Feature/Admin/{StoreTypesTest,ProductsScreenIsOneTest,...}` و`tests/Feature/Regression/{PurchaseRaceTest,SendWareGuardsTest,...}`.

## إزاي تتشال
1. `feature:remove mall --cascade --apply` (أو `Mall` false في `modules_statuses.json`): راوتات `mall/*` تختفي، والمنيو والشاشات تختفي، والإضافات بتتشال معاه.
2. الجداول والمنتجات والحقائب بتفضل زي ما هي. اللي اشتراه المستخدمين بيفضل في الحقيبة ويتلبس وينتهي بمدته.

## اتشال في الفصل (كود ميت)
- `GET mall/special-id-categories` و`buy-special-id` و`use-special-id` اتنقلوا كما هم لميزة «الآيدي المميز» (`Modules/SpecialId`). دي ميزة لوحدها مش إضافة جوه المتجر، وبتبيع عن طريق المتجر لو المتجر متركّب (بتسجّل نوعها في slot المتجر)، والمتجر ماسمّاهاش في كوده.
- `PackAlreadyOwnedException` (المتجر بقى مابيقراش صف حقيبة)، وطرق `WareRepository` بتاعة قايمة المتجر (`all` و`allWithType` و`getById` و`getFromType` و`getAllFromType`).
- `giftOVip` اتنقل لـ`OVipController` بتاع الـVIP (هو بيقرا صفوف الـVIP مش المتجر)، وبطّل يرجّع نص الاستثناء للعميل.

## يتراجع وقت التركيب
- ترجمات مفاتيح المتجر لسه في ملفات lang البيس.
- النوع الوحيد اللي المتجر بيبيعه بنفسه هو 7 (`StoreTypes::OWN_KINDS`)؛ كل نوع تاني إضافة بتسجّل نفسها بـ`StoreTypes::offer(النوع, slug, الموضع)`، والمتجر مابيسمّيش أي إضافة.
- الأعمدة `wares.category_id` و`id_color` و`id_animation` (بتستخدمها ميزة «الآيدي المميز» لما تتركّب) في جدول `wares` عشان `WareResource` بيقراها.

## قيم مخزّنة محتاجة قراية
- الإعداد `mall_types` على العملاء الحاليين: لازم يفضل زي ما هو؛ الإضافات اللي بتتركّب على سيرفر قديم بتتفتح مفتوحة (`2026_10_20_090000`) فالسوق ما بتتغيّرش.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** المتجر بيقدّم لميزتك **ثلاث حاجات**: (1) تسجّلي «نوع» جديد في المتجر (إضافة)، (2) تسأليه «النوع ده بيتباع دلوقتي؟»، (3) تبيعي حاجتك بنفس مسار الشراء. هو **مش** port بيتنادى عليه لكتابة حاجة في الحقيبة، ولا فيه حدث بيطلّعه.

### التثبيت والإزالة
- **تثبيت:** `php artisan feature:install mall --apply` (من غير `--apply` dry-run). بيزرع المنيو والصلاحيات وصف التحكم **مقفول**، وتفتحه بـ`php artisan feature:open mall`. الحقيبة بتتركّب معاه.
- **إزالة:** `php artisan feature:remove mall --cascade --apply` (الإضافات بتتشال قبله). الجداول والبيانات بتفضل.
- **اعتماداتها:** `base:users@1` و`animated_media@^1`. الإضافات: `parent: mall`.

### الـports (سيرفر)
- **اللي المتجر بيقدّمه للغير:** `Modules\Mall\Services\StoreTypes` (ثابتة، من غير instance):
  - `StoreTypes::offer(int $type, string $slug, int $position)` من الـprovider بتاع الإضافة: النوع يتعرض (الـslug هو مفتاحها في `app_features`، والموضع ترتيب تابها الافتراضي).
  - `StoreTypes::isOffered(int $type): bool` والنوع بيتعرض دلوقتي (إضافته متركّبة ومفتاحها مفتوح)، `isStopped($type)` والمالك قفله (للقوايم)، `isSold($type)` النوع بيتباع فعلًا: مفتوح ومعروف، فنوع مش مسجّل مايتباعش (الشراء والإهداء بيسألوا عنها)، `enabledTypes()` الأنواع المفتوحة بترتيب المالك.
  - `StoreKindHooks::register(int $type, string $name, mixed $hook)` من نفس الـprovider: `listing` و`decorate` (قايمة النوع)، `maxQuantity` (`[أقصى عدد، نص الرفض]`)، `taken` (ردّ لما الحقيبة تقول القيمة ليها صاحب)، `gridColumns` و`formFields` و`normalize` (شاشة المنتجات)، `deletePermission` (صلاحية حذف منتجات النوع، بتتدمج في صف `Ware` في `HandleActionRegistry`)، `dedicatePermission` و`ownDedicateScreen` (إهداء النوع من شاشته)، `listTitle` (عنوان المنتج في الأكثر مبيعًا).
- **التسليم للحقيبة (`Services/BagDelivery`):** المتجر بينادي عليها جوه ترانزاكشن الشراء، بعد خصم الدافع:

| الدالة | بتعمل إيه |
|---|---|
| `transaction($ware, Closure $work)` | ترانزاكشن الشراء (إعادة المحاولة 3 مرات لو deadlock) |
| `accepts(int $ownerId, $ware, int $quantity): bool` | قراية عادية قبل أي كوين: الحقيبة هتقبل؟ (لأ لو عنده الحاجة دايمًا أو هيتعدى السقف) |
| `deliver(int $ownerId, $ware, int $quantity, $totalPrice, string $receiveType, ?int $senderId): int` | جوه الترانزاكشن: تحط الوحدات في حقيبة المالك (جديد، أو أيام أكتر، أو نهاية أبعد، أو بدل منتهي) |

### الأحداث
- **اللي المتجر بيطلّعه:** مفيش.
- **اللي تقدر تسمعه من الأساس:** `UserCoinLogType::PACK` في دفتر الكوينز (سطر لكل شراء أو هدية) و`CustomNotification` للهدية.

### الداتا اللي تقدر تقراها
- جدول `wares` (`type`, `price`, `expire`, `enable`, `get_type`, `level`): **اقرا بس**. الكتابة من شاشة المنتجات.
- `GET api/mall/wares?type=N` (`WareResource`: `id, name, title, price, color, expire, image, img, svg, video, image_type, type, key_json, vip_level` (مستوى الـVIP المطلوب للشراء، 0 = مفتوح للكل)، وللنوع 25 كمان `special_ware_id, category_id, owned, available_at, id_style, duration_starts`، وللنوع 5 `padding`).
- `mall_types` في `POST config/app-check`: `[{type, order, enabled}]`.

### Slots (التطبيق)
- التطبيق بيبني تابات المتجر من `mall_types` اللي في `app-check` (كل نوع `enabled`)، فنوع إضافته مش متركّبة على السيرفر بيختفي من المتجر من غير أي تغيير في التطبيق.

### مثال سيرفر: إضافة نوع جديد للمتجر
```php
// Modules/MyKind/Providers/MyKindServiceProvider.php
public function boot(): void
{
    // النوع ده بيتباع بس والإضافة دي متركّبة ومفتاحها مفتوح، وتابه بيتحط في الموضع ده.
    \Modules\Mall\Services\StoreTypes::offer(MY_TYPE, 'my_kind', 80);

    // قاعدة خاصة بالنوع (اختياري): واحد في الطلب
    \Modules\Mall\Services\StoreKindHooks::register(MY_TYPE, 'maxQuantity', [1, 'one at a time']);
}
```

### مثال سيرفر: ميزتك بتسأل «النوع ده بيتباع؟»
```php
use Modules\Mall\Services\StoreTypes;

// ميزة شاشتها بتعرض زرار «اشترِ» لو النوع مفتوح. من غير المتجر الكلاس مش موجود: اسأل عن طريق class_exists مرة في provider ميزتك مش في كل طلب.
if (class_exists(StoreTypes::class) && StoreTypes::isOffered(4)) {
    // اعرض الزرار
}
```

### Slots (التطبيق) لإضافة نوع بقواعد خاصة
- في التطبيق: `StoreKinds.register(kind)` (`lib/src/features/mall/store_kinds.dart`). `StoreKind` كلاس مجرّد: `wareType` (إجباري)، وباقي الدوال اختيارية: `loadExtra` و`visibleItems` و`effectivePick` و`buildTab` و`cell` و`confirmPreview` و`previewTap` و`heldLabel` و`hasOwnPurchase`/`buy` و`isReservedFailure`/`reservedMessage`. من غير تسجيل النوع بيتعرض كتاب عادي.
- التسجيل بيتعمل من `registerDependencies` بتاع `FeatureModule` بتاع الإضافة (مثال حقيقي: ميزة «الآيدي المميز» بتسجّل `SpecialIdStoreKind` في `lib/src/features/special_id/presentation/special_id_store_kind.dart`).

### سجّل نوع منتج لميزتك في المتجر (المكان العام)
**المتجر مابيعرفش اسم أي ميزة:** كل ميزة بتسجّل نوعها بـ`StoreTypes::offer(النوع, slug, الموضع)` من الـprovider بتاعها، وأي نوع جديد إضافة لوحدها كفاية. النوع اللي إضافته مش متركّبة مش بيظهر ولا بيتباع، وصفه في `mall_types` يفضل محفوظ.

1. **`Modules/<X>/feature.json`:** زي `Modules/SpecialId/feature.json`:
```json
{
    "contract": "2.1",
    "slug": "<slug>",
    "kind": "addon",
    "parent": "mall",
    "version": "1.0.0",
    "app_switch": "<slug>",
    "requires": ["base:users@1", "mall@^1"],
    "slots": {
        "data": {"tables": [], "alters": [{"table": "app_features", "kind": "dml", "reason": "..."}]},
        "routes": {"api": {"file": "Routes/api.php"}}
    },
    "namespace": "Modules\<X>"
}
```
   (الـ`name` والـ`description` مفاتيح ترجمة `<slug>::feature.name`.) الأم بـ`parent: mall` و`requires: mall@^1`.
2. **الـprovider** (`Modules/<X>/Providers/<X>ServiceProvider.php`): في `boot()` بنادي `StoreTypes::offer(<type>, '<slug>', <position>)` (ده معناه «أنا متركّبة»)، وبيحمّل ميجريشن المفتاح، وراوتات الإضافة (`Routes/api.php` تحت `appFeatureEnable:mall`). اللي عنده قواعد خاصة بيسجّل `StoreKindHooks::register(<type>, 'listing'|'decorate'|'maxQuantity'|'taken'|'grantRefusal'|'gridColumns'|'formFields'|'normalize'|'deletePermission'|'dedicatePermission'|'ownDedicateScreen'|'listTitle', ...)` (مثال: `Modules/SpecialId/Providers/SpecialIdServiceProvider.php`).
3. **ميجريشن مفتاح التطبيق** (`Database/Migrations/2026_10_20_090000_settle_the_<slug>_switch_row.php`): بيحط صف `app_features` بالـslug (مفتوح لو السيرفر بيبيع أصلًا، مقفول لو فاضي، ومابيلمسش صف موجود).
4. **التطبيق (لو للنوع شاشة بقواعد):** موديول Dart `FeatureModule` بيسجّل `StoreKind`، وسطر في `tools/features.yaml` تحت `features:` (`<slug>: {enabled: true, paths: [features/<slug>], components: [], of: mall}`) وسطر في `modules:`.
5. **التركيب والشيل:** سيرفر: `php artisan feature:install <slug> --apply` (بيتركّب **مقفول**) ثم `php artisan feature:open <slug>`، والشيل `php artisan feature:remove <slug> --apply`. تطبيق: `python3 tools/apply_features.py --set <slug> on|off` (أو `tools/feature.sh`)، و`--check` يتأكد إن المولّد مضبوط.
6. **لما تتشال:** النوع يختفي من المتجر ويبقى `enabled: false` في `mall_types`، واللي المستخدمين اشتروه يفضل في الحقيبة.

### سجّل «المنتج ده مستخدم عندي» (ميزة بتدّي منتج من المتجر جايزة)
المنتج اللي ميزة لسه بتدّيه جايزة مينفعش يتحذف: المتجر بيسأل كل ميزة سجّلت، ولو مستخدم بيرفض برسالة مترجمة فيها اسم الميزة والجايزة، والمنتج يفضل. ده بيغطي حذف منتج واحد، والحذف الجماعي (كله أو ولا حاجة، قبل ما أي ملف يتمسح)، وأيقونة حذف الصف، و`$ware->delete()` من أي كود. المتجر مابيسمّيش ميزة، وانتي اللي بتسجّلي من الـprovider بتاعك:

```php
if (class_exists(\Modules\Mall\Support\WareUsage::class)) {
    \Modules\Mall\Support\WareUsage::register('my_feature', fn (): string => __('my_feature::x.name'), function (array $wareIds): array {
        // plain ids in; rows out: [ware_id, reward (the prize as the admin knows it), url (optional)]
        return MyReward::whereIn('ware_id', $wareIds)->get()->map(fn ($r) => ['ware_id' => (int) $r->ware_id, 'reward' => $r->title, 'url' => admin_url('my-rewards/' . $r->id)])->all();
    });
}
```
- نفس `owner` لو اتسجّل تاني بيستبدل (provider بيبوت مرتين). الإيقاف (`enable = 0`) مش بيتسأل عنه ومفيش تغيير فيه.
- اللي بيسجّل هنا فعلًا ميزة Rewards (من الـprovider بتاعها، وهي اللي بتسأل الميزات اللي بتدفع جوايز عن طريق `rewards.used_by`)، فميزة بتدفع جايزتها عن طريق Rewards مش محتاجة تسجّل بنفسها. ونوع المنتج نفسه (`WareKind`) المتجر هو اللي بيسجّله على سجلّ Rewards (فوق في «المكافآت»).
- لو `class_exists` رجّعت false، المتجر مش متركّب: اخفي خيار «منتج» من شاشة الجايزة عندك (`\App\Features\RewardTypes` بيعمل كده للشاشات اللي بتستخدمه).
- `FeatureCalls::call('mall.ware_used_by', [], $wareIds)` بترجّع نفس الصفوف من غير حذف (`$wareIds` قايمة الأرقام نفسها، مش قايمة جواها قايمة).

### لو الميزة مش متركّبة (أو مقفولة)
- **السيرفر:** راوتات `mall/*` مش موجودة (404)، شاشات المتجر مش موجودة، `mall_types` مش في `app-check`. الحقايب والتلبيس بتاعين الميزة نفسها، فبيتشالوا معاها؛ المنتجات اللي المكافآت بتدّيها بتتدفع عن طريق `PackGrant` اللي في نفس الميزة.
- **التطبيق:** شاشة المتجر وتاب الحقيبة ما بيظهروش.
- **ميزتك لازم تشتغل من غيرها:** ماتفترضش إن `StoreTypes` موجودة.

### الإعدادات والصلاحيات والمنيو
- **الإعداد:** `mall_types` (صف واحد في جدول `configs`، مفتاحه `StoreTypes::KEY`): JSON قايمة `{type, order, enabled}`. بتتكتب من شاشة «Store Types» في اللوحة، وبتتبعت للتطبيق في `POST config/app-check` تحت `mall_types`. تأثيره: ترتيب تابات المتجر وفتح/قفل كل نوع (النوع المقفول مابيتعرضش ولا بيتباع). نوع إضافته مش متركّبة بيطلع `installed: false`.
- **مفتاح التطبيق:** `mall` (ومفتاح كل ميزة بتبيع نوعها) في جدول `app_features`: بيقفل راوتات `mall/*` (`appFeatureEnable:mall`) وبيتفتح بـ`feature:open`.
- **الصلاحيات (`panel_permissions` في `Modules/Mall/feature.json`، كلها `legacy`، الافتراضي لـ`admin`):** `browse/create/edit/delete/show-store`، و`browse/create/edit/delete/show-wares`، و`browse/create/gift-switch-gift-from-the-store`.
- **المنيو:** قسم **Store** (`fa-shopping-cart`) بعد **Withdrawals**: Products (`wares`، `browse-wares`)، Store Types (`store-types`، `browse-store`)، Ware Dedicate (`wares_dedicate`، `browse-gift-from-the-store`). الإضافات بتزوّد أسطرها لنفس القسم (مثال: الآيدي المميز بيزوّد Special ID Categories وSpecial ID Dedicate وSpecial ID Wares وSpecial ID History).
- **شاشات اللوحة:** `wares` و`wares_dedicate` و`store-types` و`ware-management` (`panel_screens`).

### UserPayload keys

مفاتيح `App\Support\UserPayload` اللي الميزة دي بتسجّلها أو بتجاوب عليها (الأساس ما بيعرفش أسماء الميزات؛ الشرح هنا). الافتراضي بيكتبه اللي بيسأل في مكانه.

- **مفاتيح بتضيفها للرد (`UserPayload::extend`):** `user_v1` و`user_v2`: profile_frame وprofile_frame_id وis_gold_id (false ثابتة). `user_search_v1` و`search_user`: is_gold_id (العمود `users.is_gold_id` بتاع الميزة، bool).
- `worn_pack` (ShortUserResource): frame/frame_id/has_color_name/colored_name (افتراضي: نصوص فاضية)
- `worn_look` (UserResource V1)، `my_look` (MyData: frame, intro, bubble, wabble, coloured name)
- `worn_vip` (V1 + بلوك `vip` في MyData: vip_img, colored_name)
- `profile_frame_id` (MyData)

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `mall.ware_used_by` (أي ميزة: صفوف الأماكن اللي لسه بتستخدم المنتجات دي؛ افتراضي السائل [])

## الهوية الظاهرة جنب الاسم (S7)
- الحقيبة بتسجّل 3 مفاتيح في `IdentityAttributes` (البيس): `fr` ملف الإطار اللابسه، و`frt` نوعه، و`ncolor` لون الاسم؛ والقيمة `"0"` لو مفيش. القيمة هي نفس اللي بترجّعها `UserPackHelper::getFrameImage` و`getFrameType` و`getColorName` (قراية مجمّعة لأي عدد مستخدمين بعدد استعلامات ثابت). ملف أطول من 128 byte بيتشال مفتاحه بس (البيس بيسجّل)، والقارئ يرجع يسأل عن اليوزر.
- كل كاتب للّبس بيبلّغ الدفع (`IdentityLook::changed`، بعد الـcommit، مرة كل 5 ثواني للمستخدم): `WearService` (لبس، قلع، refresh، وزرار لون الاسم)، و`PackObserver` للكتابة عن طريق الموديل، والكتابات اللي بتعدّي من حوالين الموديل بتبلّغ بنفسها (جدولة `packs:delete-expired` لانتهاء الإطار، حذف منتج، الـVIP لما يسحب حاجته أو يسلّمها). أي ملف جديد بيكتب في `packs` لازم يتحط في قوايم `EveryWriterOfPacksIsClassifiedTest` وإلا التست بيقع.
- لون الاسم بيتغيّر من ناحية الـVIP (مستوى ومفتاح المستخدم)، فالـVIP بينادي `changed` من كتّابه (S4)؛ الحقيبة بتنادي بس عند زرار اللون اللي بيعدّي عليها.
