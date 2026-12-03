# البنرات والسبلاش

## بتعمل إيه
- **بنر الفتح (Splash):** شاشة كاملة بعد الدخول. الأدمن بيرفع صورة أو فيديو من اللوحة (قسم Splash)، والتطبيق بيعرضها مرة ويكمّل للرئيسية (`GET api/banners`).
- **البنرات الداخلية (Home Carousels):** بنرات الأدمن بتظهر في صفحات القوائم اللي ميزات تانية بتعلن عنها (`App\Support\StripPlaces::announce(id, owner, labelKey, country:)` (الـowner = slug الميزة؛ نفس المالك لو أعلن تاني يبدّل إعلانه، ومالك تاني على نفس المكان أو مكان دولة تاني = `LogicException`) من الـprovider بتاعها: المكان بيتعرض في اللوحة وفي الـAPI طول ما الميزة متركبة، والبنرات ماتعرفش أسماءها). كل بنر له رابط وترتيب ومدة ظهور وأماكن عرض ودول، وبيتظبطوا من اللوحة (`GET api/home_carousels`، الرد بيتخزّن 120 ثانية ويتبطل مع كل حفظ من اللوحة). المكان اللي معلَّم `country: true` هو اللي بيظهر فيه بنر مدير الدولة.
- **بنرات مدير الدولة:** مدير الدولة بيحط بنر لدولته **مجانًا** (من غير كوين ولا أسعار). بإعداد «Carousel Settings» (`banner_country_approval`) البنر بيظهر فورًا في دولته، أو بيستنى طلب في «Banner Requests» لحد ما الأدمن يوافق أو يرفض. الطلبات المدفوعة بالكوين اللي كانت اتعملت قبل كده لسه بتتقبل وبتترفض: الرفض مابيرجّعش كوين لحد (قرار المالك 11-12). والطلب لمكان مش معلَن بيترفض. حجز مدير الدولة بيكتب بس على الصف اللي هو أنشأه لدولته (`home_carousel_displays.booked_country_id` = الدولة اللي حجزت)؛ صف الأدمن أو صف دولة تانية أو صف من غير نهاية مبيتلمسش، والبنر بيتضاف للدولة بس، وتعديل الأدمن للصف بيفرّغ العمود.

## إضافاتها
مفيش إضافة منفصلة. بنرات الدولة جزء من الميزة نفسها، والدولة (ميزة تانية) بتستخدم الميزة من البورت تحت (`showInCountry` وفلتر الدولة).

### ليه جدولين (`home_carousels` و`banners`): مفهومين مش مفهوم واحد
القرار (شيرين، 11-03) بعد قراية الكود والجداول: **ما نتدمجوش**.
- `banners` = بنر الفتح: شاشة كاملة واحدة لكل مستخدم، عالمية (من غير دولة ولا مكان)، حقولها `title` و`button_text` و`image_url` و`redirect_url` و`publish_at` و`expire` (أيام من النشر) و`is_active`، ومعاها `user_banner_shows` اللي بتفتكر مين شاف إيه عشان ما يتكررش لحد ما الكل يتشاف.
- `home_carousels` = بنر مكان: صورة ونوع (`link`/`event`) وترتيب `sort`، وليه جداول تابعة بتحجز المكان والمدة والدولة (`home_carousel_displays` و`banner_country` و`superadmin_banner_requests`). البنرات مجانية، والطلبات القديمة المدفوعة بس هي اللي فيها كوين.
- بيشتركوا في أعمدة عامة (الصورة والرابط وزرار التفعيل و`event_type`) زي أي بنر. حقول الاتنين بعد كده مختلفة (العنوان والزرار والنشر والانتهاء في `banners` بس، والنوع والترتيب والمدة في `home_carousels` بس)، وعمر كل واحد بيتحسب بطريقة (أيام من `publish_at` مقابل `end_at` لكل مكان)، وبيتقدّموا من راوتين مختلفين بشكلين مختلفين للتطبيق. دمجهم كان هيعمل جدول فيه نص أعمدته NULL دايمًا، وميجريشن على بيانات حية من غير أي مكسب، ويكسر شكل الرد للتطبيق القديم.

## بتعتمد على إيه
مستخدمين البيس (`base:users@1`) والـsanctum للـAPIين. مفيش `requires` على البروفايل: قايمة الدول (فورم البنر وفلتر الدولة والاسم والعلم في الرد) بتيجي من النداءين `countries.enabled` و`countries.names` من `FeatureCalls`؛ لو مفيش حد بيرد، مكان «Country» مش بيظهر في الفورم ولا الجريد، وجدول `banner_country` بيخزّن الـid بس. الدفع والكوين مش عندها: اللي بيدفع (بوابة الدولة) هو اللي بيخصم ويرجّع.

### لو ميزة تانية مش متركّبة (من غير ما البنرات تقع)
البنرات مابتسمّيش ولا كلاس من ميزة تانية. اللي بتحتاجه بتطلبه من البيس، ولو مفيش حد رد الاختيار مابيظهرش والبنر ماتتقدّمش:
- **بنر حدث:** الواجهة العامة لميزة الأحداث `event_spotlight.previous_winner_card` عبر `FeatureCalls` (الفايز السابق اللي بيظهر على كارت الحدث؛ الإجابة الافتراضية `[null, null, '', '']`). من غير ميزة الأحداث: خيار «Events» مش بيظهر في فورم البنر ولا في السبلاش، وبنرات الأحداث مش بتتقدّم.
- الاتنين بيتفحصوا من `Modules\Banners\Services\BannerLinks`.

## الربط بالبيس
- **راوتات:** اتنين بس في `Modules/Banners/Routes/api.php` بنفس الـmiddleware القديم.
- **اللوحة (feature.json):** `panel_screens` (4 شاشات: السبلاش `admin-banner` والبنرات الداخلية `admin-home-carousel` وطلبات بنر الدولة `admin-banner-requests` وشاشة بنر الدولة في بوابة الدولة `country-home-carousel`) و`panel_menu` (قسم Banners & Splash) و`panel_permissions` (18 صلاحية legacy). ميجريشن `2026_10_18_100000` بتسجّل الصفوف الموجودة أصلًا، و`2026_10_18_110000` بتفتح مفتاح `banners_splash` لو مفيش صف.
- **شكل الشريط (2.2.5):** الميزة بتعلن نقطة الشكل `banners_splash.carousel` في `slots.theme_looks` بشكلين: `classic` (الافتراضي) و`compact` مدمج (أقل ارتفاعًا، زوايا أصغر، تقليب أسرع، نقاط على الحافة). الأدمن بيختار من شاشة الثيمات؛ التطبيق بيسجّل الشكلين في `BannersModule` (`LookRegistration<CarouselStyle>`) وبيقرا الشكل وقت البناء بـ`LookBuilder`. الأسماء مفاتيح ترجمة في `Resources/lang/*/feature.php` (`look_carousel*`). مفيش مسح بيانات ولا ميجريشن.
- **شاشة بنر الدولة (2.2.0):** البنرات هي اللي بتعلن شاشة بنر الدولة في بوابة الدولة (`slots.panel_screens` → `country-home-carousel`، `portals.country`، resource `home-carousel`) بكنترولر خاص بيها `Admin/Controllers/CountryHomeCarouselController` و`Concerns/CountryBannerScreenTrait` (اتنقلوا من AdminPositions). صلاحياتها `browse-banner`/`create-banner`/`action-switch-banner` (الدولة افتراضيًا). حارس النطاق: كل id في الدفعة لازم يكون بنر دولة الحساب، والبنر المشترك مع دولة تانية مرفوض (#456). مفيش `requires` على بوابة الدولة: الشاشة بتظهر وين البوابة متركّبة. الفورم بيعرض أنواع الفعاليات المعلَن عنها بس.
- **صف بوابة الدولة (2.2.3):** البنرات بتسجّل صف «Banners & Splash» بنفسها في `portal.menu` (portal `country`، order 5، من غير anchor: صف الجوايز في البوابة هو اللي بيتعلّق على عنوانه، الرابط `/home-carousel` بصلاحية `banner`) بمفتاح `country/banners_splash`، والصف بيتقفل مع الميزة. ميزة المناصب اللي بترسم الشريط ماتسمّيش البنرات.
- **جرس الدولة (2.2.2):** عند الموافقة/الرفض بعد الـcommit البنرات بتنادي `FeatureCalls::call('country.notify', null, [...])` بمصفوفة واحدة: `account` (الحساب اللي قدّم الطلب)، `type` (`banner_request_approved`|`banner_request_rejected`)، `title`/`message` (مفاتيح ترجمة JSON في البنرات؛ الرسالة بـ`:name :id :coins`)، `link` (`/home-carousel?itemNotification=<id البنر>` في بوابة الحساب)، `data` (requested_by، requested_by_id، item_id، coins_deducted، hours). صاحب الجرس (AdminPositions) هو اللي بيسجّل الاسم. لو مفيش صاحب مفيش حاجة بترن والقرار زي ما هو. الاستدعاء اللي بيرمي استثناء ما بيلغيش القرار (بيتسجّل في اللوج).
- **أسماء قديمة:** الموديلات كانت في `App\Models` و`CountryBannerRequest`؛ الـprovider عامل `class_alias` للأسماء القديمة عشان الكاش والكيو وصفوف `model_type`.
- **التطبيق:** الميزة بتحط `BannersModule` (مفتاح `banners_splash`)، والقاعدة بتستخدمها من بورتين في التطبيق: `OpeningScreen` (السبلاش) ومكان `banners.strip` (شريط البنرات أعلى صفحة قايمة) ومعاه `banners.load`.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** البنرات بتقدّم لميزتك **بورت واحد على السيرفر (`Modules\Banners\Contracts\BannerMarketplace`) وحدثين وجدولين للقراية**، وللتطبيق **بورتين**. اللي مش موجود مكتوب إنه مش موجود.

### الـport (سيرفر): تحجز مكان بنر
- `Modules\Banners\Contracts\BannerMarketplace`، والتنفيذ `Modules\Banners\Services\BannerMarketplaceService` بيتربط من `BannersServiceProvider::register()`. من غير الميزة البيس بيربط `NullBannerMarketplace`: `available()` ترجع `false` وميزتك لازم ترد 404 كأن شاشتها مش موجودة.
- الميزة تملك البنرات ودورة الطلب (`pending` ثم `approved` أو `rejected` ثم `pending` تاني بإعادة الإرسال). **الميزة اللي تبيع أماكن تملك مين بيطلب ومين بيدفع ومن أنهي محفظة.** البنرات ماتحرّكش كوين أبدًا.
- الدوال: `available`, `bannerModel`, `requestModel`, `scopeToCountry`, `countryScope`, `showInCountry`, `deletionRefusal`, `durationRule`, `file`. التوقيعات كاملة في الملف. (`refusal` و`latestRequest` و`lockRejected` و`reopen` اتشالوا: مفيش ميزة بتبيع أماكن بيهم.)
- **الدفع:** لو ميزتك بتبيع أماكن، اخصم جوّه ترانزاكشنك حوالين `file()`، ودي المسؤولية بتاعتك. دلوقتي مفيش ميزة بتستخدم `file()` للدفع: بنرات الدولة بقت مجانية (AdminPositions 1.3.0) وبتستخدم `showInCountry` بس. الطلبات المدفوعة اللي كانت اتعملت قبل كده لسه بتتقبل وبتترفض (من غير استرجاع).

### الأحداث اللي الميزة بتطلّعها
| الاسم | الإصدار | الكلاس | الـpayload |
|---|---|---|---|
| `banners_splash.request_approved` | 1 | `Modules\Banners\Events\BannerRequestApproved` | request_id, banner_id, requester_id, coins_paid, hours, placement, decided_by_id, decided_by_name, decided_at |
| `banners_splash.request_rejected` | 1 | `Modules\Banners\Events\BannerRequestRejected` | نفس الحقول |

- بيتبعتوا **بعد الـcommit** للقرار. استعملهم للإشعارات والسجل، **مش** كمصدر لقرار فلوس (مفيش استرجاع).
- **قرار المالك 11-12: مفيش استرجاع كوين عند أي حد.** رفض طلب البنر مابيرجّعش كوين ولا بيكتب صف في أي دفتر؛ ممنوع أي listener يحرّك محفظة بسبب `BannerRequestRejected`. الحدث الجوّاني `BannerRequestRejecting` اتشال (محدش كان بيسمعه غير الرد القديم). (جدول `country_banner_refunds` القديم بيفضل زي ما هو، مفيش كتابة فيه.)

### الداتا اللي تقدر تقراها
- `Modules\Banners\Entities\HomeCarousel` (`home_carousels`) و`HomeCarouselDisplay` (`home_carousel_displays`: مكان العرض والمدة والحالة)، `Banner` (`banners`)، `BannerRequest` (`superadmin_banner_requests`). **اقرا بس**؛ الكتابة من اللوحة ومن `BannerMarketplaceService` بس (فيها أقفال).

### الـAPI للتطبيق
- `GET api/banners` (بنر الفتح) و`GET api/home_carousels` (باراميتر واحد: `display_at` وهو اسم المكان المعلَن، والهيدر `x-notification-id` بيحدّث `users.notification_id`). بنر ليه دول بيتقدّم لمستخدمي الدول دي بس في أي مكان (الدولة بتتاخد من حساب المستخدم نفسه). مكان محدش أعلن عنه بيرجّع فاضي.

### Slots (التطبيق)
- **`openingScreens`** (`lib/src/core/base/slots.dart`، الكلاس `OpeningScreen`): شاشة كاملة بعد الدخول. تسجّل `id`, `order`, `route`, `prepare()` (بتجيب الداتا، السبلاش بيستنى 600ms بس) و`hasContent()`. أول واحدة ليها محتوى بتتفتح بدل الرئيسية. البنرات بتسجّل `banner` بـorder 10.
- **`banners.strip`** (مكان في التطبيق، الميزة بتملاه): الصفحة اللي عندها مكان بنرات بترسم `PlaceView('banners.strip', args: {'place': '<اسم المكان>'})`، والميزة بتطلب `display_at=<اسم المكان>` وبترسم الشريط. من غير الميزة المكان فاضي ومفيش استثناء.

### مثال سيرفر: ميزتك تحجز بنر
```php
use Modules\Banners\Contracts\BannerMarketplace;

$market = app(BannerMarketplace::class);
abort_unless($market->available(), 404);          // الميزة مش متركّبة
DB::transaction(function () use ($market, $bannerId, $user, $hours, $price) {
    // اخصم من محفظتك هنا، بنفس الترانزاكشن
    $market->file($bannerId, $user->id, $user->name, 'display_' . $place, $hours, $price, 'country', $countryId);
});
```
المثال مبني على توقيع الواجهة؛ ماتشغّلش من غير ما تراجع أسماء الأماكن (`display_` + اسم المكان اللي أعلنته ميزة بـ`StripPlaces::announce`) في `BannerRequest`.

### مثال تطبيق: صفحتك تعرض بنر
```dart
import 'package:general/src/core/base/slots.dart';

Widget topBanner() {
  // الصفحة بتعلن مكانها بالاسم اللي ميزتها أعلنت عنه في السيرفر (StripPlaces::announce)
  return PlaceView('banners.strip', args: {'place': 'اسم_المكان'});
}
```

### لو الميزة مش متركّبة (أو مقفولة)
- **السيرفر:** `api/banners` و`api/home_carousels` بيختفوا (404)؛ `BannerMarketplace` = Null (`available() == false`)؛ جداول البنرات بتفضل بداتاها. مفتاح `banners_splash` المقفول من اللوحة بيرجّع 404 على الراوتين (متثبّت بتست `BannersApiAsTheAppAsksTest`).
- **التطبيق:** `openingScreens` فاضي فالسبلاش يروح للرئيسية، ومكان `banners.strip` بيرسم `SizedBox.shrink()`.
- ميزتك لازم تشتغل كاملة من غيرها: افحص `available()` والـ`isLoaded` وماتفترضش إن فيه بنر.

### اعمل إضافة جوّه البنرات
**الخلاصة بصراحة:** مفيش إضافة منفصلة حاليًا للبنرات (بنرات الدولة جزء من الميزة)، فمفيش مثال حقيقي. اللي تحت شكل مبني على إضافات موجودة (`Modules/Emoji/feature.json`، `Modules/EventPk/feature.json`).
- `Modules/<الاسم>/feature.json`: `"contract": "2.1"` و`"kind": "addon"` و**`"parent": "banners_splash"`** (المفتاح في الكود الحالي اسمه `parent` مش `of`) و`"requires": ["base:users@1", "banners_splash@^1"]` و`"app_switch": "<slug>"` و`"namespace"`.
- بتسجّل نفسها في نفس الأماكن اللي الميزة بتستخدمها: `slots.routes.api` (`Routes/api.php`)، `slots.events` (`emits`)، `slots.data` (جداولها هي، ميجريشنها additive)، `panel_screens` و`panel_menu` و`panel_permissions` للّوحة.
- إضافة بتعرض أو تغيّر بنرات بتقرا الجداول اللي فوق (قراية بس) أو بتسمع للأحداث `banners_splash.request_approved` و`banners_splash.request_rejected`، وبتحجز بنر من `Modules\Banners\Contracts\BannerMarketplace`. **ماتكتبش في `home_carousels` ولا `banners` مباشرة.**
- التركيب والشيل: `php artisan feature:install <slug>` (من غير `--apply` بيطبع خطة بس، و`--apply` بينفّذ، ومعاه `--backup-done` على الإنتاج) و`php artisan feature:remove <slug>`. في التطبيق: `python3 tools/apply_features.py` (و`--base-only` يتأكد إن البيس شغال من غير الميزات؛ التفاصيل في `tools/README.md`).

### ملفات الواجهة (اللوحة)
- سكربتات الشاشات في `Resources/public/js` ومسجّلة في `slots.panel_assets`: `banners-request-actions.js` (موافقة/رفض الطلب) و`banners-display-switch.js` (سويتشات الأماكن) و`banners-carousel-form.js` (حقل الدولة في الفورم). الكنترولر مابيحقنش سكربت ولا ستايل.

### الإعدادات والصلاحيات والمنيو
- **الإعدادات** (جدول settings عبر `SettingsService`): `banner_country_approval` = `auto` (الافتراضي) أو `approve`: بنر مدير الدولة بيظهر في دولته فورًا، أو بيستنى طلب (من غير كوين) في «Banner Requests» لحد ما أدمن يوافق. بتتعدّل من «Carousel Settings» (آخر بند في القسم، ومش بتظهر من غير الدول). البنرات مجانية: مفيش أسعار.
- **كاش:** `home_carousels_ver` بيتغيّر مع كل حفظ من اللوحة فيبطّل رد `api/home_carousels`.
- **مفتاح التشغيل:** `app_features.banners_splash`؛ لو مقفول الراوتين بيرجّعوا 404.
- **الصلاحيات** (18، كلها legacy في `feature.json` تحت `panel_permissions`): `browse/show/create/edit/delete-splash` و`browse/create/edit/delete-banner` و`browse-banner-setting` و`show-banner` و`action-switch-banner` و`browse/create/edit/delete-country-banners` و`add-switch-country-banners` و`history-switch-country-banners`.
- **المنيو** (`panel_menu`): قسم «Banners & Splash» فيه «Home Carousels» (`home_carousels`) و«Carousel Settings» (`home-carousel-settings`) بصلاحية `browse-banner`، و«Splash» (`banners`) بصلاحية `browse-splash`، و«Banner Requests» (`country-banner-requests`) بصلاحية `browse-country-banners`. الشاشات الأربع (`admin-banner` وغيرها) معرّفة في `panel_screens`.

## أنواع الفعاليات اللي البنر بيفتحها (2.1.0)
البنرات ماتعرفش اسم أي فعالية. صاحب كل صفحة فعالية بيعلن نوعه من الـprovider بتاعه: `App\Support\BannerEventTargets::announce(key, owner, labelKey, surfaces:, url:, pair:)`.
- `key`: النوع زي ما بيتخزّن في `event_type` على البنر (حروف صغيرة وأرقام و`_`).
- `owner`: slug الميزة. النوع بيظهر ويشتغل طول ما الميزة دي شغالة. نفس المالك لو أعلن تاني يبدّل إعلانه، ومالك تاني على نفس النوع = `LogicException`.
- `labelKey`: مفتاح الترجمة لاسم النوع في اللوحة (من ترجمة صاحب الميزة مش من ترجمة البنرات).
- `surfaces`: `[BannerEventTargets::CAROUSEL]` أو `[BannerEventTargets::SPLASH]` أو الاتنين: فورم بنرات الشرائط أو فورم بنر الفتح.
- `url`: `BannerEventTargets::OWN_URL` (الرابط اللي اتكتب في البنر نفسه)، أو closure بياخد البنر ويرجّع رابطه (`fn (object $banner): ?string`)، أو `null` (من غير رابط، والتطبيق بيفتح الصفحة بنفسه). الـAPI بيمرّر الرابط على `BannerLinks::safeUrl` (http وhttps بس).
- `pair`: `true` لو بنر النوع ده بيحمل فايزين (اسمين وصورتين: `cp_winner_name_one` و`cp_winner_name_two` و`cp_avatar_two`).
مفيش نوع معلَن: مفيش اختيار فعالية في الفورمين (نوع «Events» ولا `is_event`)، ومفيش اسم نوع في أي صفحة. بنر محفوظ بنوع صاحبه مش شغال: بيفضل ويتقدّم، ورابطه فاضي.

## ترتيب النشر والرجوع (2.0.0)
- **النشر:** نسخة 2.0.0 بتتنشر مع الميزات اللي بتعلن الأماكن (`StripPlaces::announce` من صاحب كل صفحة قايمة) ومع نسخة التطبيق اللي بتطلب `banners.strip`. من غيرهم اللوحة مش بتعرض أي مكان والـAPI مش بيرجّع بنرات. الميجريشن `2026_11_09_100000` بتنقل صفوف الأماكن القديمة لأماكن القوائم (وبتاخد نسخة احتياطية الأول).
- **طلب لمكان مش مُعلَن:** `approve` بيرفضه (مفيش استرجاع)، مش بيوافق عليه.
- **الرجوع:** `php Modules/Banners/Database/Scripts/restore_places_20261109.php` (تشغيل تجريبي) ثم `--apply` بيرجّع الصفوف وملاحظات الطلبات من `home_carousel_displays_backup_20261109` و`superadmin_banner_requests_backup_20261109`. اللي اتعمل بعد الميجريشن مابيتلمسش، والنسخ الاحتياطية بتفضل، و`down()` مابيمسحش حاجة.
