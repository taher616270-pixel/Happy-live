# الجائزة اليومية (تسجيل الحضور)

## بتعمل إيه
- المستخدم بيفتح الجائزة مرة كل 24 ساعة فيستلم هدية اليوم من دورة أسابيع (كل أسبوع 7 هدايا، والأسابيع بتتعرّف من اللوحة).
- الهدية واحدة من: كوينز، VIP، غرض من المتجر (ware)، شارة (badge).
- السلسلة: الاستلام كل يوم بيمشّي العدّاد 1، 2، 3؛ يوم واحد فايت بيتسامح (لحد 48 ساعة من آخر استلام)، وأكتر من كده السلسلة بترجع لليوم 1 (`DailyPrizeService::STREAK_GRACE_HOURS`).
- عدّاد الأيام بيتحفظ لكل مستخدم في `daily_gift_counts` (صف واحد، فيه UNIQUE على `user_id`)، وسجل الاستلام في `daily_user_gifts`.
- اللوحة: صفحة «Weekly Check-in» تحت Users (أنواع الأسابيع `daily-gift-types`، وهدايا كل أسبوع `daily-gifts/{type}`).

## إضافاتها
- **المهام اليومية** (`daily_tasks`، `Modules/Tasks`): بتدفع مكافأة اليوم المكتمل بنفس كود الجائزة عن طريق `GrantsPrize`.

## بتعتمد على إيه
المحفظة (`CoinCredit` بسطر دفتر `DAILY_GIFT`) وميزة المكافآت (`rewards@^1.2`) ومستخدمين البيس، **ومفيش اسم كلاس أو جدول لميزة تانية** (قرار المالك 2026-10-21). كل اللي بيشاور على ميزة تانية بيعدّي من سجل المكافآت:
- **أنواع الجايزة وأسماؤها وشاشات اختيارها:** `Modules\DailyPrize\Support\PrizeTypes` (السطح `daily_prize`) فوق `Modules\Rewards\Support\Rewards`: الفورم بيعرض بس الأنواع اللي ميزتها متركّبة وسجّلت نوعها، والشبكة والتطبيق بيسمّوا الهدية بـ`Rewards::label`. نوع هدية ميزته مش متركّبة مابيظهرش في الفورم، ومالوش اسم في التطبيق، ومابيتدفعش.
- **دفع الهدية:** كل الأنواع بمحرّك المكافآت `Rewards::give('daily_prize', ...)` (الكوينز سطر دفتر `DAILY_GIFT`، والباقي origin `daily-gift`|`daily-gifts`)؛ ومفيش ميدالية كجائزة (قرار المالك 11-11). نوع هدية ميزته مقفولة **مش موجود**: اليوم بيتستلم كيوم من غير هدية ومابيتسجّلش مستلَم (من 1.4.0).
- **تقرير الكوين:** `Modules\Wallet\Support\UserCoinReportSources` (سجل في البيس، بيتسجّل من الـprovider).

## الربط بالبيس
- **راوتات API:** `GET current-day` و`POST receive-daily-prize` (`auth:sanctum` + `update.last.seen`) في `Modules/DailyPrize/Routes/api.php`، بنفس الأسماء والـmiddleware القديمة.
- **واجهة للمهام:** `Modules\DailyPrize\Contracts\GrantsPrize::grant(type, user, target, expireDays)` مربوطة بـ`PrizeGranter` من الـprovider. `DailyGiftController::assignGiftToUser` بقت سطر واحد ينادي الواجهة (الاختبارات القديمة بتناديها).
- **اللوحة (feature.json):** `panel_screens` (`daily-gift-types`، `daily-gifts`)، `panel_menu` (صف Weekly Check-in تحت Users)، `panel_permissions` (10 صلاحيات legacy: `daily-prize` و`daily-gift` × browse/create/delete/edit/show). ميجريشن `2026_10_18_200000` بتسجّل الصفوف الموجودة أصلًا على السيرفرات القديمة كصفوف الميزة (تسجيل بس)، و`2026_10_18_200100` بتحط صف `app_features` للميزة **مفتوح** على سيرفر كان عنده الجداول قبل كده.
- **تقرير الكوين:** `Modules\Wallet\Support\UserCoinReportSources::register('daily_prize', ...)` (البيس بيملك التقرير والسجل، ومابتسمّيش كلاس الجائزة ولا الأحداث). `CoinReportController::eventCoins` بيحط صفوف السجل قبل صفوف الأحداث.
- **لسه في البيس (مش ملفاتي):** `UserCoinLogType::DAILY_GIFT` (نوع سطر الدفتر)، وأسماء الميزة في `app/Features/{first-party,legacy-panel-keys}.json`، وميجريشنات بيس قديمة بتلمس جداولها (تحت).
- **ميجريشن بيس بتلمس جداولها:** `2026_09_07_120000_stop_reward_tables_paying_the_same_claim_twice` و`2026_09_14_181000_drop_exact_duplicate_indexes` (ميجريشنات متعددة الجداول، `hasTable` حارس) فاضلين في البيس. `2026_09_30_130000_add_unique_index_to_daily_gift_counts` اتنقلت للموديول بنفس الاسم والبايتات.

## جرد الـAPIs

| الراوت | بيعمل إيه | تست بطلب حقيقي |
|---|---|---|
| `GET current-day` | اليوم الحالي في السلسلة وهدايا الأسبوع واستلام اليوم | `Regression/DailyPrizeClaimWindowTest`، `Localization/DailyGiftPayloadSpeaksTheReadersLanguageTest` |
| `POST receive-daily-prize` | استلام جائزة اليوم مرة كل 24 ساعة (بتتدفع بسجل المكافآت، وبترجع 400 ونفس اليوم قابل للاستلام لو ميزة الجائزة مش متركّبة) | `Regression/DailyPrizeClaimWindowTest`، `Regression/DailyPrizeCycleAndRaceTest`، `DailyPrizeAndTasksStandAloneTest` |

التطبيق (`lib/src/features/daily_prize`) بيقرا `data.total_days` و`data.current_day` و`data.is_received` و`data.gift[].gift.{name,image}`، والتحميل بيقف دايمًا بنتيجة أو فاضي أو خطأ مترجم (`AppAsyncView`). النافذة بتفتح مكان لإضافاتها: `dailyPrizeActionSlot` في `lib/src/features/daily_prize/api.dart` (زرار تحت زرار الاستلام)؛ المهام اليومية بتحط زرارها فيه، ومن غيرها النافذة زي ما هي.

## الملفات
- باك: `Modules/DailyPrize/**`: `Http/Controllers/Api/DailyGiftController`، `Http/Controllers/web/{DailyPrizeController,DailyPrizeTypeController}`، `Http/Services/DailyPrizeService`، `Services/{PrizeGranter,PrizeKindClosed}`، `Contracts/GrantsPrize`، `Entities/{DailyGift,DailyGiftCount,DailyGiftType,DailyUserGift}`، `Transformers/DailyGiftResource`، `Routes/{api,web}.php`، 10 ميجريشن، و6 ملفات لغة. (اتشالت: `Config/`، `Resources/{views,assets}`، `package.json`، `vite.config.js`، `composer.json`، وكل `.gitkeep`: مفيش حاجة بتقراهم.)
- جداول: `daily_gifts`، `daily_gift_types`، `daily_gift_counts`، `daily_user_gifts`.
- إعدادات: مفيش مفتاح Redis ولا إعدادات لوحة ولا `Config`؛ الدورة أسبوع ثابت 7 أيام (7 أيام زيادة لكل أسبوع يضيفه الأدمن) وبتتحسب من جدول `daily_gifts`.
- تطبيق: `lib/src/features/daily_prize/**` (بما فيها `daily_prize_strings.dart` بكلمات الميزة وصورتها `daily_prize_assets.dart`).
- تستات: `tests/Feature/DailyPrize/*` (تركيب/شيل، تبنّي الصفوف، و`DailyPrizeAndTasksStandAloneTest`: مفيش اسم ميزة تانية، ونوع الهدية بدون ميزته)، `tests/Feature/Regression/DailyPrize*`, `Issue380DailyGiftClaimLeakTest`، `tests/Feature/Wallet/{DiAtomicWrites,RemainingCreditSitesUseCoinCredit}Test`، `tests/Concurrency/DailyPrizeLock`.

## إزاي تتشال
1. `php artisan feature:remove daily_prize --apply` (بيرفض لو المهام مركّبة؛ شيل `daily_tasks` الأول). الراوتات بتختفي، وصف Weekly Check-in وصلاحياته بيتشالوا (الـbase بيشيل صفوف المنيو والصلاحيات بتاعة الميزة المشالة)، والجداول والداتا بتفضل ومفتاح التشغيل بيتقفل.
2. التطبيق بيشوف `daily_prize` مقفول من `app-check` فالمدخل بيختفي.
3. الأعداد غير المستلمة ما بتتغيّرش؛ لما الميزة ترجع السلسلة بتكمّل من آخر يوم.

## محتاج تطوير
- هدية متضبّطة على نوع ميزته اتشالت (VIP أو متجر أو شارة أو ميدالية): اليوم ده بيتستلم كيوم من غير هدية (200، السلسلة بتكمّل، ومفيش دفع ولا سطر «استُلمت») ومابيظهرش في `current-day`؛ نوع زي ده مابيظهرش في فورم اللوحة أصلًا.
- اسم هدية المتجر في التطبيق بقى اسم الغرض نفسه من الميزة صاحبته (كان نوع الإطار: «Avatar Frame» وأخواتها)؛ هدية الـVIP نفس الاسم اللي كانت بتتعرض بيه (العمود `name` الوحيد).
- `receive_type` للـvip='daily-gift' ولباقي الأنواع='daily-gifts' (مخلوط في الصفوف القديمة، مفيش قارئ للقيمة).

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** الجائزة اليومية بتقدّم لميزتك **port واحد: `GrantsPrize`** (تدفع بيه جائزة بنفس كود الدخول اليومي) + مدخل في قايمة البروفايل وhook عند ظهور الرئيسية في التطبيق. **مابتبعتش أي حدث، ومابتسمعش أي حدث.** اللي بيسمع `UserActivity` هو إضافتها «المهام اليومية» (شوف `Modules/Tasks/FEATURE.md`). اللي مش موجود مكتوب إنه مش موجود.

### التثبيت والإزالة
```bash
php artisan feature:install daily_prize      # 4 جداول، الميجريشنز، صف «Weekly Check-in» تحت Users، 10 صلاحيات، مفتاح تشغيل، 16 راوت (بعد ما الموديول يتفعّل)
php artisan feature:remove daily_prize --apply   # الراوتات بتختفي، صف المنيو والصلاحيات بيتشالوا، مفتاح التشغيل بيتقفل؛ الجداول والداتا بتفضل
```
- بيرفض الإزالة لو «المهام اليومية» مركّبة (بتعتمد عليها): شيل `daily_tasks` الأول.
- التركيب تاني بعد الإزالة: مفيش ميجريشن ولا صف جديد ولا حاجة بتتمسح، والصف بيرجع. الأعداد غير المستلمة بتكمّل من آخر يوم.
- التطبيق بيشوف `daily_prize` مقفول من `app-check` فالمدخل بيختفي.

### الـports (سيرفر)
- **اللي الميزة بتقدّمه: `GrantsPrize`** (`Modules\DailyPrize\Contracts\GrantsPrize`)، تدفع جائزة واحدة لمستخدم. الكوينز بتدخل المحفظة بسطر دفتر `DAILY_GIFT`، والباقي (VIP، غرض متجر، ميدالية، شارة) بنفس كود هدية الدخول اليومي.

```php
interface GrantsPrize {
    // $type: coins|vip|ware|special_id|badge (أي نوع تاني ما بيدفعش حاجة)
    // $target: coins = الكمية، والباقي = رقم الشيء | $expire: عدد أيام الصلاحية (مش تاريخ)
    public function grant(mixed $type, $user, mixed $target, mixed $expire): void;
}
```
- التنفيذ `PrizeGranter` بيتربط من `DailyPrizeServiceProvider::register()` لما الميزة تتركّب. **ماتستوردش `PrizeGranter` ولا `DailyGiftController`**، اطلب الواجهة بس.
- بتطلبها بـ`app(GrantsPrize::class)`. نوع جائزة ميزته مش متركّبة (VIP، متجر، ميداليات، شارات) بيرمي استثناء (`PrizeKindClosed` لأي نوع، والميدالية منهم) فالنداء جوّه ترانزاكشن يتلغي كله وماحدش بياخدها؛ باقي الأنواع بتشتغل.
- **استلام اليوم نفسه (من 1.4.0):** جايزة اليوم من ميزة مقفولة (مثلًا وسام والأوسمة مقفولة) مش موجودة: `current-day` بيعرض اليوم من غيرها، والاستلام بينجح كيوم من غير جايزة (اليوم بيتعدّ والسلسلة بتكمّل، ومفيش دفع ومفيش سطر «استُلمت»). الكوينز دايمًا بتتدفع. كان بيرجع 400 ويوقّف السلسلة عند اليوم ده.
- **ماتدفعش جايزتك بنداء مباشر على `CoinCredit`** لو عايزها تتسجّل كجائزة يومية في الدفتر: ده نوع `DAILY_GIFT` بتاع الجائزة.

### الأحداث
- **اللي الميزة بتطلّعه: مفيش.** **اللي بتسمعه: مفيش.** تقرير الكوين بيتسجّل بـ`Modules\Wallet\Support\UserCoinReportSources::register('daily_prize', ...)` (سجل في البيس، مش حدث).
- لو عايز نشاط في ميزتك يتحسب كتقدّم في **مهمة يومية** استخدم الحدث `base.user_activity` (`App\Events\Users\UserActivity`: `userId` و`kind` و`scope` و`subject` و`amount` و`session`)، وده بتاع إضافة المهام: التفاصيل والمثال في `Modules/Tasks/FEATURE.md`.

### الداتا اللي تقدر تقراها
- `Modules\DailyPrize\Entities\DailyGiftCount` (`daily_gift_counts`): صف لكل مستخدم، `day_count` (اليوم الحالي في الدورة)، `last_active` (آخر استلام، وده كل حد «مرة كل 24 ساعة»).
- `Modules\DailyPrize\Entities\DailyUserGift` (`daily_user_gifts`): سجل الاستلام (`gift_type` و`target`). `DailyGift` و`DailyGiftType` هدايا الدورة (`type` = الأسبوع 1..4، `order` = 1..7).
- **اقرا بس. ماتكتبش** في الجداول دي: الكتابة بس من `DailyGiftController::receive_daily_prize` (قفل صف + إعادة فحص الأهلية) و`DailyPrizeService::reset` (تحت قفل برضه).
- قاعدة السلسلة: الاستلام كل يوم 1، 2، 3؛ يوم فايت بيتسامح (لحد 48 ساعة من آخر استلام)، وأكتر من كده بترجع ليوم 1 (`DailyPrizeService::STREAK_GRACE_HOURS`).

### Slots (التطبيق)
- **اللي الميزة بتقدّمه: مفيش slot جديد.**
- **اللي بتسجّله في slots البيس:** `ProfileMenuEntry` (`id: daily_prize`، `feature: 'daily_prize'`، يفتح الحوار) و`HomeShownHook` (`id: daily_prize`، بيحمّل الجوايز لما الرئيسية تظهر).
- اللي تقدر تستخدمه من ميزتك: `openDailyPrize()` و`dailyPrizeMenuEntryId` من `lib/src/features/daily_prize/daily_prize_module.dart`.

### مثال سيرفر: ميزة تدفع جائزة بنفس طريقة الدخول اليومي
```php
use Illuminate\Contracts\Container\BindingResolutionException;
use Modules\DailyPrize\Contracts\GrantsPrize;

// من ميزتك، بعد ما المستخدم يعمل الحاجة اللي تستاهل مكافأة (جوّه DB::transaction بتاعتك لو عايزها تتلغي معاها)
function giveWelcomeBonus(\App\Models\User $user): void
{
    try {
        app(GrantsPrize::class)->grant('coins', $user, 250, 0);
    } catch (BindingResolutionException) {
        return; // الجائزة اليومية مش متركّبة ومفيش بديل مربوط: مفيش مكافأة، والميزة تكمّل
    }
}
```
- المثال ماتشغّلش كما هو؛ مبني على توقيع `GrantsPrize::grant` وعلى `TaskRewardsArePaidByThePrizePortTest` (اللي بيدفع 250 كوين عن طريق نفس الـport ويتأكد من سطر دفتر `daily_gift`).
- لو «المهام اليومية» مركّبة والجائزة لأ، الجائزة اليومية هي الأب والـport دايمًا مربوط؛ خلّي النداء جوّه ترانزاكشن عشان لو الدفع رمى استثناء يتلغي كله.
- **لازم تعلن** في `feature.json` بتاعك `"optional": ["daily_prize"]` عشان مايبقاش اعتماد مخفي.

### مثال تطبيق (Dart): مدخل لميزتك يفتح الجائزة اليومية
```dart
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/features/daily_prize/daily_prize_module.dart'
    show openDailyPrize;

Widget checkInShortcut() {
  // المفتاح مقفول أو الميزة مش متركّبة ⇒ ماترسمش الزرار
  if (!AppFeatures.isEnabled('daily_prize')) return const SizedBox.shrink();
  return TextButton(onPressed: openDailyPrize, child: const Text('الجائزة اليومية'));
}
```
الـimport المباشر لملف `daily_prize_module.dart` تماسّ لحد ما الميزة تتفصل كباكدج؛ المفتاح `'daily_prize'` هو اللي بيتفحص. مفيش API تطبيق تاني، والتطبيق مابيستقبلش أحداث للميزة دي.

### اعمل إضافة جوّه الجائزة اليومية
الإضافة الحقيقية الوحيدة اليوم هي «المهام اليومية» (`Modules/Tasks`، slug `daily_tasks`)، وهي المثال الكامل. `feature.json` بتاعها (الحقول المهمة بس):
```json
{
    "contract": "2.1",
    "slug": "daily_tasks",
    "kind": "addon",
    "parent": "daily_prize",
    "app_switch": "daily_tasks",
    "requires": ["base:users@1"],
    "slots": { "events": { "listens": ["base.user_activity"] } }
}
```
- **الربط بالأب بيتكتب `parent`** (مش `of`): الكود بيقرا `kind: addon` و`parent: <slug الأب>` (`app/Features/FeatureRegistry.php`، `FeatureInstaller.php`). تركيب الإضافة بيركّب الأب الأول، وإزالة الأب بتترفض طول ما إضافة مركّبة (شيل الإضافة الأول).
- **الملفات اللي لازم تتعمل:** موديول كامل في `Modules/<X>/` (`module.json` بـprovider، `feature.json`، `Providers/<X>ServiceProvider`، `Routes/`، `Database/Migrations/`)، مع ميجريشنين على نمط `record_the_<slug>_panel_rows_that_already_exist` و`open_the_<slug>_switch_row` (شوف `Modules/Tasks/Database/Migrations/2026_10_18_2002*` و`2026_10_18_2003*`) عشان صف المنيو والمفتاح يتسجّلوا.
- **فين الإضافة بتسجّل نفسها:** في `boot()`/`register()` بتاع الـprovider بتاعها: سامع `Event::listen(UserActivity::class, ...)`، و`HandleActionRegistry::register('<slug>', [...])`، وجدول سجل،. الأب نفسه مابيعرفش إن في إضافة (مفيش كود فيه بيسمّيها غير سطر «إضافاتها» في الوثيقة).
- **لو إضافتك بتدفع جوايز:** اطلب `app(GrantsPrize::class)` (مش `PrizeGranter` ولا `DailyGiftController`).
- **لو إضافتك بتقدّم شاشات في التطبيق:** `kind: addon` في التطبيق بيتركّب بـ`python tools/apply_features.py` (`app/tools/apply_features.py`)؛ «المهام اليومية» ماعندهاش جزء تطبيق فمفيش مثال Dart هنا.
```bash
php artisan feature:install <slug>          # بيركّب الأب الأول لو ناقص
php artisan feature:remove  <slug> --apply  # الجداول والصفوف والصلاحيات بتفضل
```

### الإعدادات والصلاحيات والمنيو
- **الإعدادات:** مفيش إعدادات في اللوحة. فيه مفتاح واحد: مفتاح التشغيل `daily_prize` في `app_features` (بيتفتح تلقائي بميجريشن `open_the_daily_prize_switch_row`، وقفله من اللوحة بيرجّع 403 على الراوتات). الدورة أسبوع ثابت 7 أيام (7 زيادة لكل أسبوع يضيفه الأدمن) من جدول `daily_gifts`، ومفيش مفتاح Redis.
- **الصلاحيات (10، كلها `legacy`، فئة System Settings، الافتراضي أدمن):** `browse|create|delete|edit|show-daily-prize` و`browse|create|delete|edit|show-daily-gift`.
- **المنيو:** صف واحد «Weekly Check-in» (`uri: daily-gift-types`، صلاحية `browse-daily-prize`) تحت «Users»، والشاشة `admin-daily-prize` (`daily-gift-types` وتوابعها `daily-gifts/{type}`) على بوابة الأدمن.

### لو الميزة مش متركّبة (أو مقفولة)
- **السيرفر:** الـ16 راوت بتختفي (404)؛ صف «Weekly Check-in» بيختفي؛ `GrantsPrize` مش مربوط؛ مفتاح `daily_prize` المقفول من اللوحة بيرجّع 403 على الراوتات وبيوصل للتطبيق. الجداول والداتا بتفضل.
- **التطبيق:** `AppFeatures.isEnabled('daily_prize') == false` ⇒ المدخل في البروفايل والـhook بيختفوا.
- ميزتك لازم تشتغل كاملة من غيرها: ماتفترضش إن `GrantsPrize` موجود، واتعامل مع غيابه (زي المثال).
