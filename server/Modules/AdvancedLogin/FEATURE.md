# تسجيل الدخول المتقدم (advanced_login)

## بتعمل إيه
البيت اللي بتتركّب عليه طرق الدخول غير الإيميل والباسورد. هو نفسه مفيهوش راوتات ولا جداول؛ الدخول بجوجل جزء من الميزة نفسها (راوتاته راوتات البيس، وتاب إعداده في اللوحة منها). باقي الطرق إضافة لوحدها (`kind: addon`, `parent: advanced_login`): `login_phone`، `login_apple`، `login_huawei`، وفيسبوك وتيك توك وتويتر وسناب شات. كل إضافة بتسجّل `LoginMethod` بتاعتها في `App\Support\Auth\AuthMethodRegistry` وبتملك راوتاتها وأعمدتها وإعداداتها، وبتتركّب وتتشال لوحدها، ومبتتركّبش من غير الأب.

## بتعتمد على إيه
البيس: `LoginMethod` و`AuthMethodRegistry` و`AccountSession`، والدخول بالإيميل (بيس، مش بيتقفل).

## الربط بالبيس
- سويتش `app_features.advanced_login`. ميجريشن `2026_10_19_100000` بتحطه **مفتوح** على سيرفر فيه مستخدمين دخلوا بالهاتف أو بحساب اجتماعي (insert-if-missing)، وfeature:install بيعمله **مقفول** على سيرفر مفيهوش.
- المرحلة الأولى (الهيكل) مفيهاش نقل كود؛ الإضافات بتنزل واحدة واحدة.

## للمطورين

### 1) استخدم الميزة من ميزتك
الأب نفسه مبيقدّمش كود بيتنادى. اللي بتستخدمه هو عقد البيس اللي الإضافات بتتسجّل فيه: `App\Contracts\Auth\LoginMethod` و`App\Support\Auth\AuthMethodRegistry` (`register`، `find`، `available`، `legacyUntyped`، `findForRequest`).
```php
$registry = app(\App\Support\Auth\AuthMethodRegistry::class);
$method = $registry->find('google');   // null لو الإضافة مش متركّبة أو مقفولة
$offered = $registry->available();     // اللي يتعرض دلوقتي
```
لو `advanced_login` مش متركّب: مفيش إضافات، والـregistry مفيهوش غير الإيميل، و`type` غريب بيرجع 422. في التطبيق: `visibleLoginMethods()` من `lib/src/core/base/slots.dart` بترجّع القايمة المفتوحة، ومن غير الأب القايمة فاضية.
مساعد للرفض الموحّد: `Modules\AdvancedLogin\Services\LoginRefusal::message($e, $operation, $context)` (بيرجّع نص الرفض المتعمّد زي ما هو، وأي استثناء تاني بيتسجّل وبيتردّ برد عام).

### 2) الأحداث والأماكن (events / slots)
- **أحداث:** مفيش (لا الأب ولا الإضافات بتطلّع events).
- **slots السيرفر:** `AuthMethodRegistry` و`AuthConfigCheck::register(...)`.
- **نداءات (`FeatureCalls`):** الميزة بترد على `login.bind_asks_missing_method` والأساس هو اللي بيسأل وهو بيربط هوية (`UserService::bind`، `POST account/bind`). الوسيط `Illuminate\Http\Request` بس، والرد `bool`. `true` = الطلب بيسمّي منصة (`social_type`) ماحدش من الطرق **المفتوحة** بياخدها: اسم مجهول، أو نفس الاسم بحرف كبير، أو إضافة مش متركبة أو مقفولة، أو قيمة مش نص؛ فالأساس يرفض 422 `auth.invalid_login_method`. `false` = الطلب مابيسمّيش منصة، أو في طريقة مفتوحة بتاخده. الأساس بيسأل بعد ما كل الطرق جرّبت `bindIdentity` وماحدش ربط وبعد فحص «مربوط بالفعل». **افتراضي المستهلك لما الميزة مش متركبة: `false`** (سيرفر من غير إضافات دخول مفيش عميل بيبعتله `social_type`، والطلب الفاضي يفضل 200). الكود: `Services/BindPlatform.php`.
- **slots التطبيق:** `loginMethods` (`auth.login_method`).
- **panel slots:** مفيش خاصة بالأب (إعدادات الطرق في تاب Third Party).

### 3) اعمل إضافة جوّه الميزة دي
أي طريقة دخول جديدة = إضافة بـ`kind: addon` و`parent: advanced_login` (والتطبيق `of: advanced_login` في `tools/features.yaml`) و`requires: ["base:auth@1", "base:users@1"]`، وبتسجّل `LoginMethod` في الـregistry. الخطوات الكاملة والمثال (`Modules/LoginGoogle` الأصغر، و`Modules/LoginPhone` اللي فيها راوتات) في قسم «للمطورين» بتاع كل إضافة: `login_phone` و`login_apple` و`login_huawei`. التركيب والشيل: `php artisan feature:install <slug>` و`feature:remove <slug>` (الأب مبيتشالش وفيه إضافة مركّبة)، وفي التطبيق `python3 tools/apply_features.py`.

### 4) الإعدادات والصلاحيات والمنيو
- **السويتش:** `app_features.advanced_login`.
- **إعدادات:** مفيش للأب؛ كل إضافة بتملك مفاتيحها (`phone_otp_provider`، `google_client_id`، `apple_client_id`، `huawei_client_id`).
- **الصلاحيات وصفوف المنيو:** مفيش، الأب والإضافات مبيضيفوش permission keys ولا صفوف في منيو اللوحة.

### للمطورين: login_phone
`type=phone_pass`، 5 راوتات بتحميها `appFeatureEnable:login_phone`، والمزوّد من `phone_otp_provider`. التفاصيل في `Modules/LoginPhone/FEATURE.md`.

### للمطورين: الدخول بجوجل (جوه الميزة)
`type=google`، من غير راوتات، `google_client_id`، سويتش `advanced_login`. الكود: `Services/Google*.php`، وتابه في اللوحة `Resources/views/settings/google_login.blade.php`. **دليل الإعداد في اللوحة لأي طريقة:** نفّذ `Modules\AdvancedLogin\Contracts\HasSetupGuide` على الـ`LoginMethod` بتاعك (`setupGuide()` خطوات وقيم للنسخ، و`testConnection()`)، وفي تابك `@include('advanced_login::settings.method_guide', ['guide' => $method->setupGuide(), 'type' => $method->type()])`؛ زر اختبار الاتصال بيبعت لـ`POST admin/login-methods/{type}/test`.

### للمطورين: login_apple
`type=apple`، من غير راوتات، `apple_client_id`، iOS بس. التفاصيل في `Modules/LoginApple/FEATURE.md`.

### للمطورين: login_huawei
`type=huawei`، من غير راوتات، `huawei_client_id` اختياري، هواوي بس. التفاصيل في `Modules/LoginHuawei/FEATURE.md`.

## الملفات
- `Modules/AdvancedLogin/**`: `feature.json`, `module.json`, `Providers/AdvancedLoginServiceProvider`, `Database/Migrations/2026_10_19_100000_open_the_advanced_login_switch_row.php`.
- تستات: `tests/Feature/AdvancedLogin/*`.

## إزاي تتشال
`php artisan feature:remove advanced_login` (مرفوضة طول ما إضافة منه مركّبة). الأعمدة والبيانات ما بتتمسحش.
