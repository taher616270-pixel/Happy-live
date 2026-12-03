# المستويات

## بتعمل إيه
- كل مستخدم له مستوى «ثراء» (من اللي بيدفعه: هدايا ومشتريات)، ومستوى «جاذبية» (من اللي بيستلمه)، ومستوى «شحن». كل سلم جدول شرائح `level_tiers` (النوع: 1 استقبال، 2 إرسال، 5 شحن؛ أي نوع تاني بتسجّله الميزة اللي بتضيفه).
- أول مستوى في سلم الثراء وسلم الجاذبية هو **0 بصفر خبرة** (مفيش صف مستوى 0 في الجدول: صفر خبرة معناه مستوى 0)؛ المستخدم الجديد يطلع 0 في الاتنين، والمستوى 1 خطوة فوق الصفر (500 في الاتنين لحد ما الأدمن يغيّرها). ميجريشن `start_both_ladders_at_level_zero` بتنقل سلم لسه مستوى 1 فيه عند صفر خبرة إلى 500 (أو واحد تحت المستوى اللي بعده) وبتنزّل اللي مستواه 1 وخبرته أقل منها إلى 0؛ ملف نسخة بالقيم القديمة بيتحفظ قبلها و`down` بيرجّعها. نشرها على عميل بينزّل مستوى ناس عنده، فبتتنشر بقرار.
- الإكسب بيتحسب من أفعال المستخدم (إرسال وإستقبال هدايا، شراء من المتجر، شراء VIP، ريل) والترقية بتفحص السلم.
- مكافآت الترقية (`level_intervals` وتوابعها) بتتصرف مرة واحدة لكل مستوى.
- **بتتركّب فاضية (قرار المالك 11-05):** الميزة مابتنزلش بأي مستوى ولا صورة شارة: لا سلم مستقبل ولا مرسل ولا شحن. الأدمن بيضيف مستوياته وصورها من شاشة المستويات (أو مولّد السلم أو `levels:seed-ladders`، والمستوى المتولّد بيتعمل بصورة فاضية)، وتتحسب مستويات المستخدمين أول ما يضيف أول مستوى من غير ما حد يفقد خبرته (الخبرة بتتجمع في `users` حتى من غير سلم). مستخدم من غير سلم مستواه 0 وشارته فاضية في كل إجابة. اللي بيفضل: إعدادات الخبرة `exp_*_percentage` (سيدر `ExpConfigsSeeder`)، وتنضيف الصورة `1.png` (`LevelTierAssetFixSeeder`)؛ وتست `LevelsStartEmptyTest` بيقع لو أي سيدر أو ميجريشن في الميزة كتب مستوى.
- شاشات اللوحة (من `feature.json` بتاعها): قائمة المستويات `vips` (تابات الثراء والجاذبية، وتاب الشحن لو الإضافة متركّبة) وتاريخ التعديل اليدوي `change-level-histories` وجوايز الترقية `level-intervals` و`reward_level_interval/*` و`winner-level-intervals`. كل صف مستوى (ثراء وجاذبية) فيه زرار «Rewards» (`POST level-rewards/{tier}`) بيفتح محرر مكافآت المستوى ده (بيعمل الفترة min=max=المستوى أول مرة). إعدادات الـXP تاب في صفحة الإعدادات بس (مفيش صف منيو). بتتقفل بمفتاح `levels`.

## إضافاتها
- **`levels_charge` (مستوى الشحن):** سلم النوع 5 وحسابه من مجموع الشحن، وتاب «Charge» في شاشة المستويات، وقسم `charge_level` في `GET users/level` و`GET api/charge-level`. بتتركّب بأمر واحد (`feature:install levels_charge`) وبتتشال من غير ما المستويات تتأثر. التفاصيل في `Modules/LevelsCharge/FEATURE.md`. (سلم الشحن من غير مكافآت ترقية: قرار المالك.)
- في التطبيق المستويات بتعلن مكان للتابات `levelTabSlot` (`features/levels/api.dart`): الإضافة بتسجّل تاب «Charge» فيه.

## بتعتمد على إيه
مستخدمين البيس (أعمدة `users.*_level` و`total_diamond_*` بتفضل في البيس وهو بيقراها). مفيش اعتماد على أي ميزة تانية: مكافآت الكوينز بتتدفع عبر نداء `wallet.credit_coins` ومكافآت الأوسمة عبر `medals.grant`، وبتتخطى بصمت لو الميزة دي مش متركّبة.

## الربط بالبيس
- **قراءة المستوى:** `Modules\Levels\Contracts\UserLevelReader` و`Modules\Levels\Contracts\LevelTierCatalog` (ملك الميزة: ميزتك اللي بتعلن `levels` في `requires` بتستعملهم؛ من غير `requires` اسأل بـ`FeatureCalls` وحط الافتراضي).
- **كتابة الإكسب:** نداء واحد `FeatureCalls::call('levels.award_exp', 0, $userId, 'wealth'|'charm', $sourceKey, $amount, $key)`؛ كل ميزة تسجّل مصادرها في `ExpSourceCatalog::register` والأدمن يتحكم فيها من صفحة «Level Settings» في منيو المستويات. لو المستويات مش متركّبة النداء بيرجّع افتراضي الطالب ومفيش حاجة بتتكتب ولا بتقع.
- **كارت المستوى:** `FeatureCalls` `levels.card` (الأنواع `center` و`cached` و`v2` و`search` و`byId` و`per` و`ladders` و`levelForExp` و`mini` و`miniV2`)، بيسألها كل ميزة مباشرة بـ`FeatureCalls::call('levels.card', <الافتراضي>, <النوع>, $user)` والافتراضي عند السائل. من غير الميزة: الكارت المقفول (أصفار وصور فاضية وشريط ممتلئ `1.0`، وكائن فاضي لمعرّف مالوش مستخدم).
- **رسالة الترقية:** لما أي إكسب (من أي ميزة، بنداء `levels.award_exp`) يرفع مستوى مستخدم، الميزة نفسها بتقول الحدث النصي `users.level_up` (`[userId, 'sender'|'received']`) بعد الـcommit، مرة لكل نداء رفع المستوى (المفتاح المكرر ما بيرفعش ولا بيبعت)، وبتسمعه وتبعت الجوب `SendLevelUpMessage` على كيو `notification` (بوش ورسالة رسمية «وصلت لمستوى الثراء/الجاذبية N»). إعادة حساب السلم (لما الأدمن يعدّل المنحنى) بتغيّر المستويات من غير ما تبعت رسائل.
- **القراية من الهدايا:** قارئ المستوى بياخد مجموع المرسل والمستقبل من `Modules\Gifts\Support\GiftLedger\GiftLedger` (`sentTotal` و`receivedTotal`)، فمن غير ميزة الهدايا الإجمالي صفر والمستوى أول درجة بلا خطأ.
- **علاقات `User`:** `senderLevel` و`receiverLevel` و`chargeLevel` من الـprovider.
- **جوب:** `RewardWinnerLevel` و`RewardWinnerLevelInterval` (الاسم القديم `Modules\Public\Jobs\*` بـclass_alias عشان اللي في الكيو).
- **راوتات:** `GET api/levels/badges` و`GET api/user-levels` و`GET api/users/level` في `Routes/api.php` (التلاتة تحت `appFeatureEnable:levels`: لما الميزة تتقفل بيردوا 403). (`GET levels` و`GET levels-ranges` اتشالوا: ما حدش بيناديهم.)
- **أوامر:** `levels:recalculate-stuck` و`app:recalculate-stuck-levels`.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** المستويات بتقدّم للغير **3 حاجات في السيرفر** (قارئ المستوى `UserLevelReader`، ونداء الإكسب `levels.award_exp`، وكتالوج السلالم)، و**حاجتين في التطبيق** (`LevelRefresher` وصف في قايمة البروفايل). **الأحداث اللي الميزة بتطلّعها:** `UserLevelChanged` (أي مستوى مخزّن اتغيّر) و`users.level_up` (إكسب رفع المستوى)، والباقي بتسمعه بس. اللي مش موجود مكتوب إنه مش موجود.

### التثبيت والإزالة
- **تثبيت:** `php artisan feature:install levels --apply` (من غير `--apply` بيعمل dry-run يعرض بس). بيجهّز الميجريشن بتاعتها (إضافية بس) وصف مفتاح التشغيل `app_features.levels`، وبعدها افتح المفتاح من اللوحة أو بـ`php artisan feature:open levels`. وعلى التطبيق: سطر `levels` في `tools/features.yaml` يكون `enabled: true`.
- **إزالة:** `php artisan feature:remove levels --apply` (بيرفض لو فيه ميزة معتمدة عليها أو شغل معلّق). الجداول والمستويات المخزّنة في `users.*_level` بتفضل زي ما هي. على التطبيق: `python tools/apply_features.py --analyze-without levels` بيثبت إن باقي التطبيق بيبني من غيرها.
- **اعتماداتها:** `base:users@1` بس. مفيش ميزة تانية مطلوبة، والـVIP والمتجر والهدايا والريلز بيكمّلوا من غيرها.

### الـports (سيرفر)
الـports ملك الميزة (`Modules\Levels\Contracts`) وهي اللي بتربط التنفيذ الحقيقي من `LevelsServiceProvider::register()`؛ من غير الميزة الكلاسات دي مش موجودة، فميزة مش بتعلن `levels` في `requires` تسأل بـ`FeatureCalls` وتكتب الافتراضي:

| الـport | بيعمل إيه | من غير المستويات |
|---|---|---|
| `Modules\Levels\Contracts\UserLevelReader` (ملك الميزة) | `levelOf($user, $type)` يرجّع مستوى المستخدم (النوع: 1 جاذبية، 2 ثراء)، و`badgeOf($user, $type)` يرجّع صورة الشارة | الكلاس مش موجود: اسأل بـ`levels.user_badge_image` (الشارة) والافتراضي عندك |
| نداء `levels.award_exp` | يدّي خبرة لمستخدم على سلم (`wealth` للمرسل، `charm` للمستقبل) من مصدر مسجّل، بمفتاح ما بيتحسبش مرتين | بيرجّع افتراضي الطالب: مفيش إكسب بيتسجّل ومفيش خطأ بيحصل |
| `Modules\Levels\Contracts\LevelTierCatalog` (ملك الميزة، مش الأساس) | سلالم المستويات (الشرايح) — الميزات المستهلكة بتعلنه في `requires` (Gifts و LevelsCharge و LuckyGifts) | `Modules\Levels\Services\NullLevelTierCatalog`: سلم فاضي (للتستات) |
| `FeatureCalls` `levels.tier_image` | `(type, level)` يرجّع صورة شريحة المستوى، `''` لو مفيش | الميزات اللي من غير `requires` بتسأل بالاسم والافتراضي `''` |

- **مفيش `LevelRefresher` في السيرفر.** `LevelRefresher` اسم port **التطبيق** بس. في السيرفر اللي بيحدّث المستوى بعد أي إكسب هو `ExpAwarder` (بيكتب الإكسب ويظبط المستوى)، والقراية بـ`UserLevelReader` مابتخزّنش نسخة: كل نداء بيقرا الحالة الحالية. المستوى دايمًا محسوب من الإكسب والسلم الحالي، زيادة أو نقص، ولما الأدمن يعدّل السلم الـjob `RecalculateLadderLevels` بيعيد حساب كل المستخدمين على دفعات.
- **ماتربطش تنفيذ تاني** على نفس الـports: الميزة هي صاحبتها. وماتنادّيش أي كلاس جوه `Modules/Levels` ولا جدول `level_tiers` مباشرة.
- جيب الـport من الـcontainer: `app(UserLevelReader::class)` في ميزة بتعلن `levels` في `requires` (الكلاس موجود طول ما المستويات متركّبة).

### الأحداث
- **اللي الميزة بتطلّعه:** حدث نصي `users.level_up` `(int $userId, string $side)` (`side` = `sender` ثراء أو `received` جاذبية) من `levels.award_exp` لما إكسب يرفع المستوى، بعد الـcommit؛ الميزة بتسمعه وتبعت رسالة الترقية (`SendLevelUpMessage`)، وأي ميزة تقدر تسمعه. والحدث `Modules\Levels\Events\UserLevelChanged`. الـpayload: `userId` (int) و`kind` (`sender` ثراء، `received` جاذبية، `charge` شحن) و`oldLevel` و`newLevel` (int، دايمًا مختلفين، وممكن المستوى ينزل بعد تعديل سلم أو أدمن). بيتبعت **بعد الـcommit**، مرة لكل كتابة بترتيب الكتابة، وفشل مستمعك مابيفشّلش الهدية ولا الشحن (بيتسجّل ويتبلع). استعمل `(userId, kind, newLevel)` مفتاح idempotency لأي جايزة (المستوى ممكن ينزل ويرجع). أي حفظ للموديل بيطلّعه لوحده، وكاتب الـraw update بينادي `FeatureCalls` `levels.level_changed` `(userId, kind, oldLevel, newLevel)`. المستخدم اللي اتعمل بمستوى جاهز من اللوحة بيطلّع `UserRegistered` بس.
- **اللي المستويات بتسمعه (أحداث نصية متزامنة، المرسل ميعرفش مين بيسمع):**
  - `level_tiers.changed`: أي ميزة بتكتب على سلم مستويات تطلّعه، والمستويات بتمسح كاش السلالم.

### FeatureCalls المسجّلة
أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call('<الاسم>', <الافتراضي>, ...)` والافتراضي عند السائل لو المستويات مش متركّبة:
- `levels.card` (كارت المستوى بأنواعه، فوق) و`levels.legacy_level` `(user, type, isImage)` و`levels.tier_image` `(type, level)` و`levels.list_badges` `(people)` و`levels.user_badge_image` `(user, side)` (صورة شارة `receiver` أو `sender`) و`levels.level_changed` `(userId, kind, oldLevel, newLevel)` (فوق).

### الداتا اللي تقدر تقراها
- **اقرا بالـport مش بالجدول.** الأعمدة `users.sender_level` و`received_level` و`charge_level` (ومعاها `total_diamond_send` و`total_diamond_received` و`total_charge_coins`) في البيس وتقدر تقراها، **بس الكتابة فيها من `levels.award_exp` وإعادة الحساب بس** (فيه UPDATE ذري). ماتعملش `$user->sender_level += ...` ولا `save()` على الأعمدة دي.
- علاقات `User` (`senderLevel` و`receiverLevel` و`chargeLevel`) بتتسجّل من الـprovider، يعني **موجودة بس والميزة شغّالة**.
- `GET api/levels/badges`: سلالم الشارات للتطبيق (من المستويات).
- **هوية المستخدم في توكن UTD Stream:** الميزة بتسجّل attribute اسمه `lv` = `"ثراء,جاذبية,شحن"` (أرقام المستويات المخزّنة، `"0"` لسلم مالوش مستوى؛ رقم الشحن من الإضافة بـ`levels_charge.charge_levels`). وبتنادي `IdentityAttributes::changed` لما **رقم** مستوى يتغيّر (من حدث `UserLevelChanged`) مش مع كل exp. صور الأرقام دي في `GET api/levels/catalog` (`{id: {img, aspect}}`، الـid حرف السلم والمستوى: `s5` ثراء و`r3` جاذبية و`c2` شحن، والمستوى 0 صورته فاضية، ومعاه `ETag`/304)؛ والكتالوج و`GET api/levels/identity` بيقروا الصور من كلاس واحد (`Support/LevelPictures`).

### Slots (التطبيق)
- **اللي الميزة بتقدّمه للغير: `LevelRefresher`** (`lib/src/core/base/level_refresher.dart`، في البيس، والمستويات بتعمل `provide`):
  - `LevelRefresher.refreshMine()`: يحدّث مستوى وإكسب المستخدم الحالي. نادّيه بعد أي حاجة بتغيّر الإكسب.
  - `LevelRefresher.refreshLevelPage()`: يحدّث بيانات شاشة المستويات (بعد ما المستخدم يستلم هدية).
  - `LevelRefresher.bar(context, LevelBarStyle(...))`: يرسم شريط تقدّم مستوى المرسل بالألوان اللي إنت تحدّدها.
  - من غير المستويات: الأولين مابيعملوش حاجة، و`bar` بيرجّع `SizedBox.shrink()`.
- **اللي بتسجّله في slots البيس:** `profileMenuEntries` (صف `id: levels`، ترتيب 5 فوق باقي الصفوف، اسمه «Level» في الكلاسيك و«Grade» في الباقي) وراوت `Routes.levelScreen`.
- ميزتك تفتح شاشة المستويات بـ`Navigator.pushNamed(context, Routes.levelScreen)` (لو المستويات مش متركّبة الراوت مابيتحلّش).

### مثال سيرفر: ميزة تكافئ المستخدم على الترقية وتعرض مستواه
```php
use Modules\Levels\Contracts\UserLevelReader;
use Modules\Levels\Events\UserLevelChanged;
use Illuminate\Support\Facades\Event;

// في provider ميزتك (بتعلن `levels` في `requires`): المستمع على حدث المستويات
Event::listen(UserLevelChanged::class, function (UserLevelChanged $e) {
    if ($e->kind !== UserLevelChanged::KIND_SENDER || $e->newLevel <= $e->oldLevel) {
        return;
    }
    // (userId, kind, newLevel) = مفتاح التكرار: المستوى ممكن ينزل ويرجع
    myFeatureGrant($e->userId, "level_reward:{$e->kind}:{$e->newLevel}");
});

// عرض المستوى
$wealth = app(UserLevelReader::class)->levelOf($user, 2);
$badge  = app(UserLevelReader::class)->badgeOf($user, 2);   // '' لو مفيش

// تسجيل إكسب على شراء في ميزتك (بيرجّع 0 ومابيعملش حاجة لو المستويات مش متركّبة)
\App\Support\FeatureCalls::call('levels.award_exp', 0, $user->id, 'wealth', 'mall.purchase', $price, "mall:{$orderId}");
```
- فلوس الجايزة من **ميزتك** (محفظتك وميزانيتك)، مش من المستويات. `myFeatureGrant` دالة ميزتك (مثال).
- مصادر الإكسب المقترحة لكل ميزة: `_ops/certificate/levels-xp-sources.md`.

### مثال تطبيق: الهدايا بتحدّث مستوى المرسل وبترسم شريطه
ده شغّال فعلًا في ميزة الهدايا (`lib/src/features/gift`) من غير ما تستورد حاجة من `features/levels`:
```dart
import 'package:general/src/core/base/level_refresher.dart';

// بعد ما الإرسال اتأكّد (gift_send_bloc): حدّث مستوى وإكسب المرسل
LevelRefresher.refreshMine();

// لما المستخدم يستلم هدية: حدّث شاشة المستويات
LevelRefresher.refreshLevelPage();

// في شاشة الهدايا: شريط المستوى، ويختفي من غير المستويات
LevelRefresher.bar(
  context,
  const LevelBarStyle(
    levelTextColor: Colors.amber,
    progressBarColor: Colors.amber,
    progressBackgroundColor: Colors.white54,
    descriptionTextColor: Colors.white54,
    progressBarHeight: 2,
    showDivider: true,
    dividerColor: Colors.white12,
  ),
);
```
تستات بتقفل ده: `test/gift_level_bar_test.dart` و`test/gift_sent_event_test.dart` و`test/levels_module_test.dart`.

### اعمل إضافة جوّه المستويات
**بصراحة عن اللي متاح:** المستويات مابتفتحش slot سيرفر للإضافات. الإضافة بتربط نفسها بالبيس (ports وأحداث) وبـ`levelTabSlot` في التطبيق. الإضافة الوحيدة الحالية `levels_charge` (مستوى الشحن)، وهي المثال الحقيقي: `Modules/LevelsCharge/FEATURE.md`.

- **`feature.json` للإضافة** (الشكل الفعلي في `Modules/LevelsCharge/feature.json`): `"kind": "addon"` و`"parent": "levels"` (ده اللي بيتكتب في الـjson؛ في `tools/features.yaml` بتاع التطبيق بيتكتب `of: levels`) و`"requires": ["base:users@1", "levels@^1"]` و`"app_switch": "<slug>"` و`"namespace"`. والـslots اللي بتعلنها: `data` (الجداول والـalters) و`routes.api` و`panel_permissions` و`panel_screens` حسب اللازم.
- **الملفات اللازمة:** `module.json` (الـprovider) و`feature.json` و`FEATURE.md` و`Providers/<X>ServiceProvider.php` و`market/listing.json` (صفحة الماركت). والباقي حسب شغلها (راوتات وخدمات وميجريشن).
- **السيرفر: الإضافة بتسجّل نفسها في الـprovider** بالطرق دي بس (كلها موجودة في الكود):
  - تربط تنفيذ port من البيس: `$this->app->bind(ChargeLevel::class, EloquentChargeLevel::class)` (البيس بيربط Null قبلها).
  - تضيف علاقة على `User`: `User::resolveRelationUsing('chargeLevel', ...)`.
  - تسجّل جزء في ردود البيس: `FeatureCalls::register('levels_charge.users_level', 'levels_charge', fn (User $u) => ...)`.
  - تسمع `Modules\Levels\Events\UserLevelChanged` (لو عايزة تعمل حاجة لما المستوى يتغيّر).
  - لو الإضافة محتاجة port جديد من البيس لازم يتضاف في البيس بميزة معتمدة (مش من جوه الإضافة).
- **التطبيق:** موديول بيسجّل في `levelTabSlot` (`features/levels/api.dart`) تاب جديد في شاشة المستويات. المثال الحقيقي `features/levels_charge/levels_charge_module.dart`:
```dart
final InternalSlot<LevelTab> chargeLevelTab = InternalSlot<LevelTab>(
  id: 'charge', order: 30, feature: 'levels_charge', requires: const ['levels'],
  builder: LevelTab(titleKey: StringManager.charge, build: (context, badges) => ChargeView(data: badges.charge)),
);
// في registerDependencies:
levelTabSlot.register(chargeLevelTab);
```
  وسطر في `tools/features.yaml`: `levels_charge: {enabled: true, paths: [features/levels_charge], components: [], of: levels}` وسطر الموديول في قايمة الموديولات.
- **تركيب وشيل:** `php artisan feature:install <slug> --apply` و`php artisan feature:remove <slug> --apply` (من غير `--apply` dry-run)، وفي التطبيق `python tools/apply_features.py --analyze-without <slug>` (تحليل مش تست).
- **ماتعملش:** ماتكتبش في `users.*_level` مباشرة (الكتابة من `levels.award_exp` والـjob بتاع إعادة الحساب)، وماتفترضش إن أمك متركّبة غير بـ`requires`.

### الإعدادات والصلاحيات والمنيو
- **مفاتيح الإعدادات (جدول `configs`، بتتعدّل من صفحة «Level Settings» (راوت `level-settings`، آخر بند في قسم المستويات، مش تاب في الإعدادات العامة) والحفظ في `LevelSettingsController::saveExpRates` على `level-exp-rates`، بصلاحية `edit-ovip-settings`):** `exp_charge_percentage` بس (نسبة إكسب الشحن، وبتظهر في التاب لو إضافة الشحن متركبة). أي ميزة تانية بتحتاج سلم أو مصدر خبرة بتضيفهم هي لما تتركب، وصفوف `configs` و`level_tiers` اللي على أي سيرفر بتفضل زي ما هي. بتتقرا بـ`ConfigServiceProvider::getReceivedAndSanderPercentage()` وبتتخزّن في كاش `exp_percentages` ساعة. مفتاحا الـVIP (`buy_aristocracy`, `enable_vip_auto`) بتحفظهم شاشة الـVIP على `ovip-config` ومش بتوع المستويات. المفاتيح الخمسة بتفضل في `configs` (بتتقرا من البيس والجوايز واللوكي)، وكلماتها في `Modules/Levels/Resources/lang`. سويتش التشغيل: `app_features.levels` (`php artisan feature:open levels`).
- **الصلاحيات (permission keys، من `feature.json` تحت `panel_permissions`، وبتتزرع وقت التركيب):** `level` (السلالم) و`level-user-history` (تاريخ التعديل اليدوي، browse بس) و`level-interval` و`reward-level-interval` و`level-rewards-history` (browse بس، سجل الفايزين بجوايز المستوى). خمس أفعال لكل واحد (browse وcreate وedit وdelete وshow) ما عدا اللي بـbrowse بس. وصفحة `vips` بتتحمي بـ`browse-level`، و`edit-level` (فعل edit على `level`) بتحمي تعديل مستوى مستخدم من شاشته.
- **المنيو (من `panel_menu`):** قسم «Levels» فيه: `vips` (Level List) و`change-level-histories` (Level Change History) و`level-settings` (Level Settings، آخر بند في القسم، بصلاحية `edit-ovip-settings`؛ سيرفر قديم بياخد الصف بـ`feature:upgrade`). سيرفر قديم فيه الصفوف دي بيتسجّلوا ملك الميزة بميجريشن `record_the_levels_panel_rows_that_already_exist` (تسجيل بس، ما بيغيّرش حاجة)، وميجريشن `remove_the_room_and_cp_leftovers_from_the_levels_panel` بتشيل صف منيو قديم بيشاور على راوت اتشال وبتسمّي صلاحية الفايزين باسمها الجديد، فتقفيل الميزة بيخفيهم.
- **لسه في البيس بصراحة:** حساب `exp_percentages` في `ConfigServiceProvider` (بتقراه كل الميزات)؛ وزرار تعديل المستوى في بروفايل المستخدم `edit-level` (UserController).

### لو المستويات مش متركّبة (أو مقفولة)
- **السيرفر:** القارئ بيرجّع `0` والشارة `''`، ونداء `levels.award_exp` مابيعملش حاجة، والكتالوج فاضي، وصفحة «Level Settings» وراوتات `level-exp-rates` و`level-exp-sources` و`level-curve-preview` و`level-curve-apply` بتختفي، وراوت `levels/badges` بيختفي (404)، ومفيش جوايز ترقية. الأعمدة `users.*_level` بتفضل بقيمها. حدث `UserLevelChanged` بيفضل يتبعت لو حد غير المستويات حرّك المستوى (الأدمن مثلًا)، فمستمعك يشتغل عادي.
- **التطبيق:** صف «المستوى» بيختفي من البروفايل (وشريحة الثراء في الثيم 3 كمان)، والراوتين مابيتحلّوش، و`LevelRefresher.bar` بيرجّع `SizedBox.shrink()`، و`refreshMine` و`refreshLevelPage` مابيعملوش حاجة.
- **ميزتك لازم تشتغل كاملة من غيرها:** ماتفترضش إن المستوى > 0 ولا إن حدث الترقية هيجي، وماتعتمدش على `class_exists` لكلاسات `Modules\Levels` (الـautoload ممكن يفضل شغّال).

## الملفات
- باك: `Modules/Levels/**`: Entities (`LevelTier` و`LevelInterval` و`RewardLevelInterval` و`WinnerLevelInterval` و`ChangeLevelHistory`)، Services (`UpgradeLevelServices` و`UpgradeReceiverLevelServices` و`LevelCurveService` و`LevelRewardGrant` و`LevelRewardOnce` وقارئ وكاتب المستوى وكتالوج السلالم)، Jobs، Repositories، Observers، Console، Admin/Controllers (`VipController` و`ChangeLevelHistoryController` و`LevelIntervalController` و`RewardLevelIntervalController` و`RewardLevelHistoryController`)، Http (`LevelBadgesController`)، Routes.
- جداول: `level_tiers` و`change_level_histories` و`level_intervals` و`reward_level_intervals` و`winner_level_intervals`. ميجريشن الأصل الـ18 كلهم جوه الموديول (الجدول اتسمّى `vips` قبل ما يتغير اسمه). `user_level_logs` و`earned_diamonds` اتشالوا (ميجريشن `drop_the_unread_*` في البيس، ونسخة صفوفهم في `*_backup_20261021`): الأول كان بيتكتب مع كل قراية مستوى والتاني مع كل أكشن إكسب، ومحدش بيقراهم. الإكسب نفسه هو `users.total_diamond_send` وماتغيّرش.
- تستات: `tests/Feature/Levels/*` و`tests/Feature/Vip/VipWorksWhileLevelsAreClosedTest.php` (الـVIP بيشتري ويعرض ويلبس والمستويات مقفولة والجداول مش موجودة).

## إزاي تتشال
1. `Levels` false في `modules_statuses.json`: البيس بيربط Null للقارئ والكاتب والكتالوج، والراوتين بيختفوا، والـVIP والمتجر والهدايا بيكملوا من غير إكسب.
2. الجداول والمستويات المخزنة في `users` بتفضل زي ما هي.

## محتاج تطوير
- لسه في البيس بالاسم: ميزات تانية بتسمّي `LevelTier` مباشرة (ميزات تانية) محتاجة port.
- نقل تاب «Work» (نسب الإكسب ومولّد المنحنى) وراوتاته من `Modules/Public` ومن صفحة الإعدادات للميزة (محتاج slot في صفحة الإعدادات من جون).

### UserPayload keys

مفاتيح `App\Support\UserPayload` اللي الميزة دي بتسجّلها أو بتجاوب عليها (الأساس ما بيعرفش أسماء الميزات؛ الشرح هنا). الافتراضي بيكتبه اللي بيسأل في مكانه.

- **مفاتيح بتضيفها للرد (`UserPayload::extend`):** `my_data`: level (بلوك المستويات + sender_per). `user_v1`: diamonds (عمود `users.total_diamond_received` بتاع الميزة) وlevel. `user_v2`: diamonds وlevel. `user_search_v1` وsearch_user: level. `show_user`: total_sender_level وtotal_received_level وLevel وworth. المفتاح `level_sender_per` اتشال.
