# بناء ميزة

الميزة مجلد تحت `Modules/<Name>/` (`nwidart/laravel-modules`) يُثبَّت في الأساس ويُزال منه. ولا يذكرها الأساس باسمها، ولا يستوردها، ولا يسأل هل هي مثبّتة؛
بل تصل الميزة إلى الأساس عبر الأماكن التي يتركها الأساس مفتوحة (انظر `ARCHITECTURE.md`، قسم "Places the base leaves empty"). وهذه الصفحة قائمة التحقق
لبناء ميزة. والنسخة الإنجليزية هي [MODULES.md](MODULES.md).

## 1. المجلد

```
Modules/<Name>/
  module.json                 name, alias, the service provider(s)
  feature.json                the manifest (section 2)
  FEATURE.md                  what it does, what it needs, how it joins the base, how it is removed
  CHANGELOG.md                a dated block for every released version
  composer.json
  Providers/<Name>ServiceProvider.php   registers everything the feature adds, from boot()
  Providers/RouteServiceProvider.php    mapApiRoutes() and mapWebRoutes()
  Entities/ Services/ Http/ Admin/      the feature's code
  Routes/api.php  Routes/web.php
  Database/Migrations/                  its tables and guarded additions to shared tables
  Database/users-columns.json           columns it adds to `users` (and user-settings-columns.json)
  Resources/lang/{en,ar}/ and {en,ar}.json   its words, asked for as `<alias>::group.key`
  Resources/lang-moves.json             keys it took over from another owner (section 6)
  Resources/public/                     public files it owns (section 7)
  Resources/views/
  deploy/supervisor/{jobs,workers}/*.conf   queue workers it needs
  Tests/{Feature,Unit,Fixtures,Support}
```

مساحة الأسماء هي `Modules\<Name>`، ويحمّلها `composer.json` تلقائيًا (والوحدة الجديدة تحتاج فقط إلى `composer dump-autoload`).

### حزم Composer

تذكر الميزة الحزم التي تستخدمها وحدها في ملف `Modules/<Name>/composer.json` الخاص بها (`require`). ويحمل ملف `composer.json` الرئيسي
`wikimedia/composer-merge-plugin` (`extra.merge-plugin.include: Modules/*/composer.json`)، فتُثبَّت حزم الوحدات الموجودة مع حزم الأساس، والأساس الذي
لا توجد فيه تلك الوحدة لا يطلبها أبدًا. والحزمة التي تشترك فيها ميزتان تُعلن في الاثنتين. والحزم التي تأتي مع الاكتشاف التلقائي في Laravel (الـ providers
والـ aliases) لا تُذكر في `config/app.php`، وتعديلات إعداداتها تكون داخل الميزة (`Modules/<Name>/Config/`، ويدمجها الـ provider الخاص بها).

يبقى استثناء واحد في الملف الرئيسي: `extra.google/apiclient-services` (قائمة خدمات Google API التي تُحفظ في vendor). فـ Composer لا يدمج `extra` من
الميزات، و`google/apiclient` حزمة من الأساس (توكن الوصول إلى FCM)، فلو كانت القائمة فارغة لتخطّت خطوة التنظيف، ولثُبّتت كل خدمات Google (مئات
الميجابايت) في كل تثبيت. والقائمة تذكر `FirebaseCloudMessaging`، وهي خدمة Google API الوحيدة التي يتعامل معها الأساس نفسه (إشعارات الدفع)، فلا يذكر
الأساس خدمة أي ميزة.
ملف `composer.lock` هو ملف القفل للشجرة التي أُنشئ عليها. وبعد إضافة وحدة أو إزالتها (أو تغيير `require` الخاص بها) حدّثه بالأمر
`composer update wikimedia/composer-merge-plugin --no-scripts` (شغّله مرتين في المرة الأولى، لأن الإضافة تعمل بدءًا من التشغيل الثاني). والتوزيعة التي
لا تحتوي على `Modules/` تعيد إنشاء ملف القفل بالطريقة نفسها، فتحذف منه حزم الميزات.

إضافة ميزة إلى شجرة لا يذكر ملف القفل فيها حزمها (توزيعة حذفتها): ضع الوحدة في `Modules/`، ثم شغّل `composer update <package> --no-scripts` لكل حزمة
يذكرها التثبيت (يضيف تلك الحزمة وما تحتاجه، وتبقى كل الإصدارات المقفلة الأخرى كما هي)، واحفظ `composer.lock` في commit، ثم `feature:install`. وثلاثة
أماكن ترفض النقص بدلًا من أن تترك الميزة تفشل وقت التشغيل بالخطأ "Class not found": بند العقد `packages` (`feature:contract` و`feature:validate`
والتوقيع)، و`feature:install` (ملف القفل، و`vendor` عندما يُحدَّث ملف القفل دون تشغيل `composer install`)، وبناء الصورة (`tools/feature-packages.php`
بعد `COPY . /app` في ملفي Dockerfile). ولا يحتوي ملف القفل إلا على حزم الوحدات الموجودة على القرص، فلا يُثبَّت شيء لميزة غير موجودة.

يغلّف الـ provider ملف المسارات بـ `Route::middleware(...)->namespace('Modules\<Name>\Http\Controllers')`. فلا تضع `namespace` داخل ملف المسارات، لأن
Laravel يدمج الاثنين فيتعذّر العثور على صنف وحدة التحكم. واكتب `Controller::class`.

## 2. ملف feature.json

المخطط هو `app/Features/FeatureValidator.php`، ويشغّله `php artisan feature:validate <slug>` دون تشغيل أي شيء. وكتلة الهوية هي `contract` و`slug` و`kind`
(ميزة، أو `addon` له `parent`) و`version` (`major.minor.patch`) و`name` و`description` (مفاتيح ترجمة من مساحة أسماء الميزة نفسها، وليست نصًّا حرًّا أبدًا)
و`namespace`، واختياريًا `app_switch` (معرّف الميزة نفسها أو `slug.something`) و`icon` و`capabilities` و`min_app_version`.

التبعيات صريحة:

- `requires`: الأساس (`base:<component>@<level>`، أدناه) والميزات الأخرى (`other@^1`). والميزة التي تستخدم الواجهة العامة لميزة أخرى يجب أن تطلبها.
- `optional`: ميزة يمكن أن تستخدمها إذا وُجدت. ويمر الاستخدام الاختياري عبر مكان يملكه المستخدِم، لا عبر أصناف الميزة الأخرى أبدًا.
- `conflicts`: ميزات لا يمكن أن تعيش بجوارها.
- `requires_services`: الخدمات الخارجية التي يضبطها الأساس ولا تعمل الميزة كاملة دونها، مثل `["pusher"]`. وهي ليست تبعية على ميزة: فالميزة تُثبَّت على
  أي حال، ويطبع `feature:install` تحذيرًا إذا لم تكن الخدمة مضبوطة، وتعرض صفحة الميزات في لوحة التحكم شارة "Requires" ورابطًا إلى صفحة الإعدادات. ويرفض
  `feature:validate` المفتاح الذي لا يعرفه الأساس (`App\Support\ExternalServices`). انظر `docs/FEATURE-CONTRACT.ar.md`.

**ما يقدّمه الأساس (`base:<component>@<level>`).** يحتفظ الأساس بجدول لمكوّناته ومستوى كل منها (`App\Features\BaseCapabilities::LEVELS`):

| المكوّن | المستوى | ما يحتويه المستوى |
|---|---|---|
| `users` | 1 | جدول `users` ونموذج `User` مع الأماكن التي توسّعه الميزة من خلالها |
| `auth` | 1 | طرق تسجيل الدخول (`LoginMethod` و`BindsIdentity` و`AuthMethodRegistry`) |
| `settings` | 1 | مخزن الإعدادات (`Setting` و`SettingsService`) وصفحات الإعدادات في لوحة التحكم |
| `notifier` | 2 | ‏1 = `Notifier::send` وصندوق الوارد؛ 2 = `opts.replace` (الإشعار المتكرر يحدّث الصف السابق بدلًا من إضافة صف جديد) |
| `version_payload` | 3 | ‏1 = `VersionPayload::register/value/all/nested`؛ 2 = `VersionPayload::takeOver` (ينتقل المفتاح إلى الميزة التي تولّته أيًّا كان الـ provider الذي يعمل أولًا، ويُتجاهل `register` الخاص بالمالك الأقدم مع تحذير)؛ 3 = لا يُرسل المفتاح إلا إذا أُعلن (`register(..., public: true)` أو `LEGACY_PUBLIC_KEYS`)، ولا يخرج أي مفتاح باسم سري في الرد العام على أي عمق (`withoutSecrets`) |
| `boundaries` | 1 | ‏`App\Support\Boundaries` (`today()` و`startOfDate()` و`range()` و`window()`): اليوم من 00:00 بتوقيت GMT، والأسبوع من الأحد، والشهر، دون إعداد؛ وماكرو الجدولة `->atUtcDay()`؛ و`week_cutover` للخادم الذي لم يكن أسبوعه القديم يبدأ يوم الأحد |
| `stream_engine` | 1 | ما تشترك فيه الغرف الصوتية والبث المباشر: `App\Contracts\StreamEngine` (منفذ المحرّك؛ دون محرّك = `NullStreamEngine`)، و`App\Support\StreamData` و`PushStreamDataJob` (قناة البيانات)، و`UtdStreamWebhookReceived`، و`App\Contracts\GiftRooms` (+ `GiftRoom`) و`StreamPkBattles` |

تكتب الميزة أدنى مستوى يحتوي على كل ما تستخدمه، مثل `"requires": ["base:users@1", "base:notifier@2"]`. والمستوى يرتفع فقط، ويحتوي كل مستوى على كل ما في
المستويات التي تحته. والـ commit الذي يعطي مكوّنًا قدرة جديدة يرفع مستواه في `LEVELS` وفي الجدول أعلاه، ثم تذكر الميزة التي تستخدم القدرة المستوى الجديد. ولا
يقبل الأساس الأقدم الميزة:

- يوقف `feature:install` الخطة بجملة بلغة الطرفية ("The feature … needs notifier at level 2 from the base, and this base has level 1. Update the base
  first.") قبل تشغيل أي ملف ترحيل، للميزة ولكل ما تطلبه؛
- يرفض `feature:upgrade` الميزة المثبّتة بالطريقة نفسها، ولا يزرع لها شيئًا؛
- يُخرج السجل الميزة المثبّتة من `all()` ويحتفظ بالجملة في `failed()`، التي يطبعها `feature:cache`، ويطبعها `feature:validate` ويفشل بسببها.

إدخال `base:` غير مكتوب بالشكل `base:<component>@<level>` (اسم بحروف صغيرة ومستوى عدد صحيح يبدأ من 1)، أو موجود في `optional` أو `conflicts`، خطأ في
الـ manifest، يلتقطه `feature:validate` والسجل. وكتابة مستوى جديد في `requires` الخاص بالميزة تغيير في الميزة: ارفع إصدارها، وأضف القسم المؤرخ إلى
`CHANGELOG.md` الخاص بها، ووقّعها (القسم 9).

يتيح `provides` للميزة أن تجلب لوحة أو منصبًا خاصًّا بها: `{"portals": ["x"], "positions": ["x"]}`. ولا يستطيع تقديم اسم إلا ميزة رسمية موقّعة، وعندها
يمكن لأي manifest أن يذكر تلك اللوحة أو ذلك المنصب في الـ slots الخاصة باللوحة.

**اللوحات ذات النطاق (العلامة `tenant`).** اللوحة المسجّلة بـ `tenant => true` (`AuthenticateWeb::registerPortal`) لوحة أدوار تشكّل حساباتها شجرة:
أول نوع حساب فيها هو الجذر، وأنواعها الأخرى حسابات فرعية للجذر، والسجلات التي تراها مقيّدة بالمناطق (النطاقات) التي يملكها الحساب (`PortalScope`، وعقد
`AdminRecordScope`). ويعرّف الأساس هذا الشكل فقط، ولا يذكر أي منطقة أو إقليم أو دولة. والميزة التي لديها مثل هذا النطاق تربط `AdminRecordScope`، أما الأساس
الذي ليس فيه نطاق فلا لوحة مقيّدة فيه ولا منطقة يُقتطع منها، فيصل حساب المنصة إلى كل شيء. وتحتفظ العلامة باسمها لأن المعرّفات المبنية عليها
(`tenantTypes()` و`tenantSegments()` و`PortalScope::tenantTeam()`) تستخدمها ميزات مثبّتة.

`slots` هي ما تضيفه الميزة. والأسماء الرسمية هي `FeatureValidator::SLOTS`: ‏`routes` و`data` (الجداول، والأعمدة التي تعدّلها، وملفات الترحيل القديمة)
و`panel_menu` و`panel_screens` و`panel_permissions` و`panel_settings` و`panel_profile_tabs` و`panel_assets` و`handle_actions` و`schedules` و`queues`
و`events` و`translations` و`translatable` و`realtime_events` و`components` و`hooks`، والأسماء الخاصة بالتطبيق (`bottom_nav` و`home_sections`
و`profile_tabs` و`settings_entries`...). وملف الترحيل الذي يكتب في جدول مشترك يعلنه في `slots.data.alters` مع السبب، والذي يعدّل عمودًا أو مفتاحًا في جدول من
جداول الأساس يُرفض عند التثبيت.

يمكن أن يحمل عنصر في `slots.panel_menu` القيمة `"platform_only": true` (صفحة لا يفتحها إلا مسؤول المنصة: صلاحية `*`، مثل سعر العملات أو تجميد محفظة).
ويرسمها الشريط الجانبي لدور المسؤول وللدور الذي يملك `*`، ولا أحد غيرهما: فربط الدور أو صلاحية بالاسم نفسه لا يُظهرها (`MenuVisibility`، والـ uri يحدد الصف،
فتحتفظ القائمة المعاد بناؤها به). ولا يعلن العنصر عندها أي صلاحية (يقبل ذلك `feature:contract`)، وتظل الصفحة نفسها تفحص `*` في وحدة التحكم الخاصة بها: فالشريط
الجانبي ليس هو الحارس.

ملفات لوحة التحكم الخاصة بالميزة (`slots.panel_assets`): `{"css": ["css/x.css"], "js": ["js/x.js"]}`. وكل قيمة مسار داخل `public/` لملف تشحنه الميزة في
`Resources/public/` (ينشره `FeatureAssets::publish`). ويرفض الـ validator ‏`..` والرابط و`//` والمسار المطلق وأي امتداد غير امتداد القائمة نفسها
(`.css` / `.js`). ويحمّلها التخطيط مرة واحدة، بعد حزم الأساس، للميزات المفعّلة فقط (`App\Admin\Support\FeaturePanelAssets`)، مع وقت تعديل الملف كإصدار له.
ولا تستدعي الميزة `Admin::css/js` بنفسها أبدًا.

خطاف ما بعد التثبيت (`slots.hooks.after_any_install`): `{"after_any_install": ["<slug>:<command>"]}`. يشغّل `feature:install` كل أمر مذكور مرة واحدة، في
عملية PHP مستقلة (`php artisan <command> --no-interaction`، 120 ثانية)، بعد تثبيت آخر ميزة في الخطة، فيرى الأمر كل ميزة أصبحت مفعّلة. ولا تُحتسب إلا الميزات
المفعّلة. ويرفض الـ validator أمرًا لا يبدأ بمعرّف الميزة نفسها ونقطتين، وأمرًا لا تسجّله الوحدة، ونسخة ثانية من الأمر نفسه، وأي اسم خطاف غير
`after_any_install`. والنتيجة في `after_install` ضمن ما يعيده التثبيت (`{command: {ran, ok}}`)؛ والأمر الذي يفشل أو تنتهي مهلته تحذير في السجل لا خطأ،
لذلك يجب أن يكون الأمر idempotent. ولا يُشغَّل شيء تحت phpunit إلا إذا مرّر اختبار للمثبّت أداة تشغيل (`FeatureInstaller::runHooksWith`).

لا يعرف الأساس مفردات أي ميزة. والميزة التي تحتاج إلى مفتاح `slots.<name>` خاص بها تسجّله من الـ provider الخاص بها بـ
`ManifestSlots::register(<slug>, <name>, 'list'|'object', <rules>)`، وتجلب القواعد التي تفحص شكل القيمة؛ والـ manifest الذي يحمل slot لم يسجّله أحد مخالفة
`unknown_slot`. وبالطريقة نفسها، الميزة التي تحتفظ بحالة لا يجوز أن تتركها الإزالة معلّقة تسجّل فحصًا
`RemovalChecks::register(<slug>, fn ($slug, $manifest) => ['blockers' => [...], 'notes' => [...]])` يشغّله `feature:remove`: كل عائق يرفض الإزالة، وكل
ملاحظة تُطبع في الخطة.

تتبع صفوف لوحة التحكم قاعدة «أدرج إن لم يوجد» (`app/Features/PanelSlotsApplier.php`): مفتاح الصلاحية يبدأ بـ `<slug>.`، والإعداد يُخزَّن باسم
`feature.<slug>.<key>`، والمفتاح المحمي (`"guarded": true`، أو الذي تذكره ميزة عبر `registerSensitiveWords`) يُرفض. ولا تحذف إزالة الميزة أيًّا منها، وتُخفى
صفوف القائمة ما دامت الوحدة متوقفة.

## 3. الانضمام إلى الأساس من الـ provider

يسجّل `boot()` في الـ provider داخل أماكن الأساس. والميزة غير المثبّتة لا تسجّل شيئًا، فيجيب الأساس بقيمته الافتراضية. اختر المكان بحسب ما تضيفه:

| ما تضيفه | سجّله بـ |
|---|---|
| جزء من مورد المستخدم في الـ API | `UserPayload::register('key', '<slug>', fn ...)` (التصميم والقواعد: [design/user-payload.md](design/user-payload.md)) |
| علاقة أو خاصية أو دالة أو نطاق على `User` | `User::resolveRelationUsing`، و`UserExtensions::attribute/method/scope/mutator/append` |
| ما تحمّله شاشة عن مستخدم | `UserInfoSections::relations/afterLoad/list` |
| حقول في «تعديل ملفي الشخصي» | `ProfileUpdateParts::register` |
| طريقة لتسمية شخص أو العثور عليه | `IdentityMethods::register` |
| جزء من شاشة في لوحة التحكم | `PanelSlots::register('<place>', 'key', '<slug>', [...])` |
| تبويب في ملف المستخدم داخل لوحة التحكم | `ProfileTabs::register(...)` |
| ما يجوز لمنفّذي الجداول المشتركة تشغيله | `HandleActionRegistry::register('<slug>', [...])` |
| مفتاح تشغيل ميزة، وبادئات عناوينها، وبطاقتها في التطبيق | `FeatureRegistrations::guard/settingSwitch/appSetting` |
| عمود في `users` / `user_settings` | `UserColumns` (ملف json) / `UserSettingColumns::enable('<slug>')` |
| نوع جائزة، أو نوع مكافأة | `PrizeKinds`، `RewardPickers` |
| صنف النموذج الذي يطلبه الآخرون بمفتاح | `FeatureModels::register` |

لكل السجلات القواعد نفسها: مالك واحد لكل مفتاح (تسجيل مالك ثانٍ يعطي `LogicException` عند الإقلاع، وتسجيل نفس المالك مرة أخرى يستبدل بهدوء)، والقيمة الافتراضية
ملك للسائل وليست أبدًا بديلًا عند الفشل، والاستثناءات تصل إلى المستدعي، ولا تحتفظ الـ closures بأي حالة لأن العامل يعيش آلاف الطلبات.

### الأدوات المشتركة التي يحتفظ بها الأساس

الأصناف التي تستخدمها ميزة واحدة تعيش في تلك الميزة. أما هذه فتبقى في الأساس لأن عدة ميزات تستخدمها ولا يذكر أي منها ميزة بعينها؛ والميزة التي تحتاج إلى
شيء خاص تسجّله بدلًا من تعديلها:

| الأداة | وظيفتها |
|---|---|
| `App\Helpers\WebPHelper` | رفع صورة بصيغة WebP؛ و`registerQuality('<type>', n)` يعطي نوع صورة جودته الخاصة (الافتراضي 80) |
| `App\Services\ActionAbuseGuard` | حارس معدّل للإجراءات المتكررة لكل مستخدم (إنذارات ثم حظر) |
| `App\Services\Media\InterventionImage`، `VideoUpload` | تقسيم الصور، ورفع الفيديو بالفحص ثم الـ hash |
| `App\Http\Resources\Api\V1\ShortUserResource`، `ShowUserResource` | بطاقات المستخدم في الأساس؛ وتضيف الميزات مفاتيح بـ `UserPayload::extend('short_user' / 'show_user', ...)` |
| `App\Support\RewardExpireDays`، `App\Services\Rewards\RewardSource` | انتهاء الصلاحية بعدد الأيام، ومصدر منح المكافأة (محرّك المكافآت من الأساس، وكل نوع مكافأة يسجّله مالكه) |
| `App\Support\EffectSwitches` | مفاتيح التشغيل لكل مستخدم (أعمدة `user_settings`) التي تسجّلها ميزة |
| `App\Events\UserStatus` | يدفع علامات حالة المستخدم إلى تطبيقه هو (والعلامات للميزات) |
| `App\Admin\Support\AccountPickers`، `LocalizedImageUploads`، `ReportRequestGuard` | أدوات نماذج لوحة التحكم والتقارير |
| `App\Admin\Controllers\LegacyPanelRedirectController` | يُبقي عنوان URI في اللوحة أُعيدت تسميته يجيب (تستخدمه ست ميزات) |
| `translateCategory()` | ‏`[value => translated value]` لقائمة خيارات |
| `App\Support\Seeding\JsonCatalog` | تعبئة كتالوج من ملف JSON بشكل idempotent (تستخدمه أدوات تعبئة الكتالوج في 4 ميزات) |
| `App\Admin\Widgets\InfoBox` | مربع الإحصاء في لوحة المعلومات (تستخدمه الشاشات الرئيسية في 4 ميزات) |
| `App\Admin\Support\MediaTypeForm` | يكتشف نوع الصورة لملف مرفوع في نموذج (تستخدمه 6 ميزات) |
| `App\Admin\Controllers\Concerns\DeletesStoredMedia` | يحذف ملف وسائط مخزّنًا عند حذف صفه (تستخدمه 3 ميزات) |
| `App\Admin\Support\PanelActor` | المستخدم المسجّل في لوحة التحكم وفحص مسؤول المنصة، بأمان تحت Octane (تستخدمه ميزتان) |
| `App\Admin\Support\RewardKind`، `RewardKinds` | سجل أنواع المكافآت التي تعرضها شاشة الباقة العليا؛ ويسجّل كل نوعٍ مالكُه (7 ميزات) |
| `App\Features\RewardTypes` | السجل العام لأنواع المكافآت؛ يسجّل كل مالك نوعه، ولا يوجد اسم أي نوع في الأساس |

### الألوان: لا لون ثابت

لا تكتمل الميزة إلا إذا اتبعت نظام ألوان التطبيق ونظام ألوان لوحة التحكم، دون أي لون ثابت في أي من ملفاتها. فكل لون في التطبيق يأتي من لوحة التحكم
(الإعدادات > ألوان التطبيق) بحسب **الدور**، للمظهر الفاتح وللمظهر الداكن؛ ولا علاقة للألوان بالثيمات (فالثيم هو شكل الشاشة فقط).

- **التطبيق (Flutter):** اقرأ الدور، لا القيمة أبدًا: `AppRole.surface` و`AppRole.textPrimary` و`AppRole.accent` و`AppRole.onAccent` و`AppRole.danger`
  و`ColorManager.palette.border`... والأدوار وأسماؤها في `App\Support\PanelPalette::ROLES` (ويقدّمها `GET /api/colors` في `data.palette.light`
  و`data.palette.dark`، محسوبة من الألوان الستة في الإعدادات > ألوان التطبيق). ولا يُسمح بـ `Color(0x...)` ولا `Colors.xxx` في ملفات الميزة، والدرجة
  تُشتق من دور (`AppRole.accent.withValues(alpha: 0.2)`، `ColorManager.inkOn(surface)`).
  ```dart
  Container(color: AppRole.surface, child: Text(title, style: TextStyle(color: AppRole.textPrimary)))   // not Colors.white / Colors.black
  ```
- **لوحة التحكم (الويب):** الحزمة فقط: `components/panel` ودرجاتها (`badge` و`stat-card tone`) والـ tokens. ويرفض البند `ui_kit` في `feature:contract`
  أي لون hex في أي عرض (`hex_colour`).
- **سطح ليس له دور بعد:** اطلب من الأساس دورًا جديدًا (سطر في `panel-colors.json` وقيمتاه)، ولا تضع القيمة في الميزة أبدًا.

فحص الألوان ليس جزءًا من `feature:contract` حتى الآن: يدخل ميزةً بعد ميزة، عند اعتماد كل ميزة.

## 4. التواصل مع ميزة أخرى

- سؤال أو خطوة صغيرة: `FeatureCalls::register('area.what', '<slug>', fn ...)` عند المالك، و`FeatureCalls::call('area.what', $default, ...$args)` عند
  السائل. والاسم هو الواجهة العامة للمالك، ويُكتب في `FEATURE.md` الخاص بالمالك مع وسائطه وجوابه وما يجب أن يجيب به السائل عند غياب المالك. و`FeatureCalls`
  للميزات. ولا يستخدمه الأساس إلا لشيء واحد: أن **يسأل** سؤالًا تملك ميزة جوابه لأن الأساس لا يستطيع معرفته (`user.gender_locked`
  و`login.bind_asks_missing_method`). ويُكتب اسم هذا السؤال بجوار المكان الذي يسأل، مع وسيطه وجوابه، ويحتفظ الأساس بقيمته الافتراضية لحالة «لا أحد يجيب».
- واجهة أكبر: عقد (interface) في مجلد المالك ومعه تنفيذ فارغ ينتقل معه. ويعلن المستخدِم `requires` عندما يكون الاستخدام إلزاميًا؛ وعندما يكون اختياريًا،
  يملك المستخدِم مكانًا ويسجّل المالك فيه. ولا يُستدعى التنفيذ الفارغ أبدًا من ميزة غير مثبّتة.
- إضافة تضع علاقة على نموذج أمها: `ModelExtensions::relation('area', 'name', fn ...)`.

## 5. ملفات الترحيل

توجد في `Database/Migrations`. وملف الترحيل الذي يلمس جدولًا مشتركًا يجب أن يكون محميًا (`Schema::hasTable` / `hasColumn`) حتى لا يفعل شيئًا حيث لا يوجد
الجدول، ويجب ألا يستدعي كود `App\Support`، وألا يعدّل عمودًا أو مفتاحًا يملكه الأساس. ونقل ملف ترحيل موجود يحتفظ باسمه وبايتاته، فيبقى صف "Ran" في كل قاعدة
بيانات صالحًا (`feature:move-migrations`، و`tools/migrations/inventory.json` يحفظ الـ hashes).

ليس للأساس سجل ترحيل خاص به: `database/schema/mysql-schema.sql` هو خط بدايته، و`database/migrations/` لا يحتوي إلا على ما أُضيف بعده. وتُبنى قاعدة البيانات
الجديدة من المخطط (`migrate` ثم `db:seed`)، ويحتوي جدول `migrations` فيها على صف خط البداية وحده. والميزة التي تعيد تشغيل ملف ترحيل من الأساس
(`BaseMigrationReplay`) تحتفظ بنسخته المطابقة بايتًا ببايت في `Modules/<X>/Database/Replays/`، ولا يشغّلها المرحّل.

## 6. اللغة

اكتب كلمات الميزة في `Resources/lang` الخاص بها. والمفتاح الذي كان عند مالك آخر يحتفظ بهويته المخزّنة (فتبقى الترجمة المعدّلة) عبر
`Resources/lang-moves.json`: ‏`{"<group>": ["<key>", ...]}`، ويطبّقه `php artisan i18n:sync` (`app/Support/I18n/KeyRelocations.php`). ومفاتيح json عامة،
فنقل أحدها لا يغيّر إلا الملف الذي يحتويه. والمفتاح الذي تستخدمه ميزتان يُكرَّر في الاثنتين: التكرار أرخص من مالك مشترك.

## 7. الملفات العامة

الملفات التي تقدّمها الميزة توضع في `Resources/public/<path under public/>` (`App\Features\FeatureAssets`). وينسخها التثبيت إلى `public/<path>`، ولا تحذف
الإزالة إلا ما زال مطابقًا للملف المشحون ولا تنشره ميزة مفعّلة أخرى، ويعيد `php artisan feature:assets` النشر. ويجوز لميزتين أن تشحنا المسار نفسه. وتقرأ أدوات
التعبئة من مجلد الوحدة، لا من `public/`.

## 8. الاختبارات

ضعها في `Modules/<Name>/Tests`، ودوالها المساعدة في `Tests/Support` (مساحة الأسماء `Modules\<Name>\Tests\Support`). ويعمل الاختبار مع الأساس والميزة وما
تطلبه في `requires`. ومسارات الـ API الخاصة بالميزة مثبّتة في `Tests/Fixtures/route-manifest.json` (ويقارن `RouteManifestContractTest` كل جزء مثبّت بملف
مالكه). والتفاصيل في [FEATURE-TESTS.ar.md](FEATURE-TESTS.ar.md).

## 9. الإصدارات والتوقيع

يسير `version` في `feature.json` مع قسم مؤرخ مطابق في `CHANGELOG.md`. وأي تغيير يُشحن (أي شيء غير الاختبارات وملفات markdown) يرفع الإصدار، ويكتب القسم
الجديد، ويعيد التوقيع:

```
php artisan feature:catalogue <slug> --sign
```

التوقيع هو ملف `signature.json` الخاص بالوحدة (الـ hash والإصدار وسجل الإصدارات، وتوقيع Ed25519 بالمفتاح الذي يحدده `FEATURE_SIGNING_KEY`؛ ولا يتحقق
الأساس إلا بـ `app/Features/signing.pub`، دون اتصال)؛ ولا يُوقَّع الإصدار المنشور مرة أخرى بمحتوى آخر أبدًا. والوحدة التي تختلف ملفاتها عن إصدارها الموقّع
تكون `STALE`: يُسقطها `FeatureRegistry`، ولا يشغّلها محمّل الوحدات أيضًا (`App\Features\FeatureActivator` يستبعد كل ما يذكره السجل في `failed()`: ملف
`feature.json` معطوب، أو متطلب غير مثبّت، أو حلقة، أو توقيع لم يعد مطابقًا)، فتختفي مساراتها ولا يعمل الـ provider الخاص بها حتى تُوقَّع من جديد. ووقّع قبل
تشغيل اختبارات وحدة في نسخة عمل عدّلتها فيها. وتبدأ الميزة الجديدة من `1.0.0` مع `CHANGELOG.md` و`signature.json` الخاصين بها، في التغيير نفسه. و
`feature:catalogue --json` هو المصدر الوحيد الذي يقرأ منه الماركت.

القسم المنشور في `CHANGELOG.md` يبقى كما وُقّع: الـ hash الخاص به في السجل، ويرفض الموقِّع الإصدار التالي إذا تغيّر قسم قديم أو حُذف. والتغيير الذي لا بد منه
يُعلن في `Modules/<X>/CHANGELOG.amendments.json` (الإصدار، والـ hash قبل، والـ hash بعد أو `null`، والسبب)، في الـ PR نفسه:

```
php tools/changelog/amendments.php --module=<X>                          # what changed and is not declared
php tools/changelog/amendments.php --module=<X> --write --reason="..."   # declares it; the reason ships with the module
```

القسم الذي لا يحتفظ السجل بـ hash له (أقدم من السجل) يمر، ويأخذ الـ hash الخاص به عند ذلك التوقيع. والوحدة التي لا اختلاف فيها لا تحتاج إلى أي ملف.

## 10. التثبيت والإزالة والفحص

```
php artisan feature:validate <slug>             # or --all
php artisan feature:contract <slug>             # run it before you hand a feature over: it must say OK (docs/FEATURE-CONTRACT.md)
php artisan feature:install <slug>              # prints the plan and changes nothing
php artisan feature:install <slug> --apply --backup-done --force --no-interaction </dev/null
php artisan feature:open <slug>                 # the install leaves it closed
php artisan feature:remove <slug> --apply       # detaches; nothing is deleted
```

مع `APP_ENV=production` يرفض التثبيت العمل دون `--backup-done`. ولا يأخذ هذا الخيار نسخة احتياطية: بل هو إقرار منك بأن لديك واحدة. فخذها وتأكد منها أولًا،
وأوامر الخادم في [INSTALL.md](INSTALL.md)، الخطوة 5.

تُغلق الإزالة صف الميزة وتوقف الوحدة. وتبقى الجداول والصفوف والصلاحيات، ويستمر الأساس في العمل بقيمه الافتراضية. اكتب هذا السلوك في `FEATURE.md` الخاص
بالميزة، في قسم "How to remove it"، وأثبته باختبار يشغّل الأساس دون الميزة.

### معرّفات صلاحيات بأسماء تاريخية

`delete-user-account-switch` و`restore-user-account-switch` (شاشة الحسابات المحذوفة)، والفحوص الديناميكية `…-switch-<screen>` في الأساس، ملك للأساس. وكلمة
"switch" في المعرّف تاريخية: تسمّي إجراء التشغيل والإيقاف في الشاشة، ولا علاقة لها بميزة تبديل الحسابات. والمعرّفات مخزّنة في منح الأدوار، لذلك لا يُعاد
تسميتها.
