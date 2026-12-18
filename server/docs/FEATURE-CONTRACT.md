# عقد الميزة: إيه اللي الميزة بتدّيه للأساس

الأساس مجاني ومسؤوليتنا. كل ميزة بتتباع لوحدها عند وكيلها. الورقة دي هي القايمة الكاملة لكل حاجة ممكن ميزة تضيفها للأساس، وإيه اللي إجباري وإيه اللي اختياري.

**القاعدة:** البند الإجباري الناقص = `php artisan feature:validate` يقع، والتركيب (`feature:install`) يترفض، ورسالة الرفض بتقول الناقص بالملف والسطر. البند الاختياري بيظهر كتقرير بس.

**ازاي تشغّله:**

```
php artisan feature:contract <slug>            # جدول ميزة واحدة
php artisan feature:contract --all             # كل الميزات
php artisan feature:contract --all --json      # للتوزيع على الأصحاب (by_item + rows)
php artisan feature:contract --all --json --owners=owners.json   # كل صف فيه اسم المسؤول عن الميزة
```

الأمر بيقرا الملفات بس (زي `feature:validate`): مفيش boot للموديول ومفيش قاعدة بيانات. كل بند حالته واحدة من:
- `ok`: موجود وكامل.
- `missing`: ناقص، ومعاه الملف والسطر.
- `na`: مش منطبق، لأن الميزة مابتطلبوش (مثلًا مفيش كود بيبعت إشعار).

**واجهة التطبيق (`ui_kit_app`) بتتفحص عند التوقيع مش عند التركيب:** `php artisan feature:catalogue <name> --sign --app-repo=<مسار ريبو التطبيق>` (أو `APP_REPO_PATH`) بيشغّل حارس التطبيق (`tools/ui_kit_guard.py --backend-slug`) على الـcheckout نفسه. من غير مسار ريبو، أو slug مالوش خريطة، أو checkout فيه تعديلات غير متكوّمتة، أو أي مخالفة = مفيش توقيع. التوقيع بيطبع الـcommit اللي اتفحص. المشتري مابيشغّلش python: بيستلم ميزة موقّعة نضيفة. وممكن تشوف الصف من غير توقيع بـ`feature:contract <slug> --app-repo=<مسار>`.

الأمر بيطلّع exit code 1 لو أي بند إجباري ناقص. ده نفس شرط البوابة.

**قبل ما تسلّم أي ميزة، شغّل `php artisan feature:contract <slug>` ولازم يرجّع `OK`.**

## البنود الإجبارية (الناقص = الميزة ماتتركّبش)

| البند | الكود | المطلوب | ليه إجباري |
|---|---|---|---|
| مفتاح التشغيل | `switch` | أي ميزة ليها `slots.routes.api` لازم يبقى فيها `app_switch` | من غير المفتاح التطبيق واللوحة مايقدروش يقفلوها |
| الإشعارات | `notifications` | كل `Notifier::send('x')` بمفتاح ثابت لازم يبقى له قالب (`slots.notification_types` بمفتاح `<slug>.<حدث>` أو حدث في كتالوج الأساس). وكل `Notify::feature(slug, type)` النوع لازم يتسجّل (provider أو `notification_types`) | من غير قالب الإرسال بيتخطّى بصمت، والمستخدم مابيعرفش يقفل النوع |
| الترجمات | `translations` | كل مفتاح `ns::group.key` الكود بيطلبه لازم له نص إنجليزي في `Resources/lang/en` للموديول اللي بيملك الـnamespace | من غيره المستخدم بيشوف المفتاح الخام |
| الصلاحيات | `permissions` | كل عنصر منيو ليه `permission` معلنة (في `slots.panel_permissions` أو في الأساس) | عنصر منيو من غير صلاحية بيظهر لأي أدمن. شاشة مالهاش صلاحية خاصة بتتسجّل في تقرير `menu` للمراجعة بس (`admin.rbac` مش بوابة صلاحية لكل راوت: بيحمي أسطح السوبر وحسابات المالك والأدمن وبيمنع الدور «عرض بس» من الكتابة، وبس؛ فاللي مالوش `browse-` أو فحص صلاحية في الكنترولر مفتوح لأي أدمن داخل) |
| الجداول | `tables` | كل `Schema::create('x')` في ميجريشنات الميزة لازم يتسجل في `slots.data.tables` (أو `grandfathered`) | الحذف النضيف بيعتمد على القايمة، وإلا الجدول بيفضل |
| الملفات | `files` | كنترولر كل `panel_screens` له ملف، وكل أمر مجدول `slots.schedules` له كلاس بنفس الـ`$signature` | من غيره الراوت أو الجدولة بتقع وقت التشغيل |
| واجهة اللوحة من الكيت | `ui_kit` | كل واجهة لوحة في الميزة من كيت اللوحة، من غير تكرار ولا HTML/CSS خام (`App\Admin\Support\KitViolations`) | شكل واحد للمنتج كله |
| اسم الميزة ووصفها | `feature_text` | `name` و`description` معلنين في `feature.json` وليهم نص إنجليزي وعربي في `Resources/lang/en/feature.php` و`Resources/lang/ar/feature.php` | بيظهروا في شاشة الميزات والماركت، وميزة من غير اسم مترجم مش بتتباع |
| مصطلحات النصوص | `terminology` | نصوص `Resources/lang` (عربي وإنجليزي) ما فيها كلمة ألغاها القاموس (`docs/GLOSSARY.md`، `App\Support\I18n\Glossary::RETIRED`): إجباري، من غير تحذير ولا ratchet |
| التستات | `tests` | تستات فعلية للميزة نفسها: ملف `*Test.php` واحد في الأقل جوّه `Tests/` الخاص بالموديول وفيه دالة تست حقيقية (ملف فاضي ما بيتحسبش) | ميزة من غير تست مش بتتسلّم |
| حزم composer | `packages` | كل حزمة في `Modules/<الموديول>/composer.json` (`require`) لازم تبقى في `composer.lock` الرئيسي (بتتقارن بالاسم؛ `php` و`ext-*` مش حزم). التقرير بيطلّع الملف والسطر والأمر: `composer update <حزمة> --no-scripts` | الـmerge plugin بيضم الملف، لكن اللي بيتركّب في الصورة هو الـlock. من غير الحزمة الميزة بتقع عند المشتري بـ`Class not found`. `feature:install` بيرفض بنفس الرسالة، وبيرفض كمان لو الحزمة في الـlock ومش متركّبة في `vendor` (`composer install --no-scripts`)، وبناء الصورة بيقف (`tools/feature-packages.php` في الـDockerfile) |

## البنود الاختيارية (تقرير بس)

| البند | الكود | المطلوب | ليه اختياري |
|---|---|---|---|
| العربي للمفاتيح | `translations_ar` | كل مفتاح مستخدم له نص عربي | الإنجليزي بيغطي، لكن التطبيق عربي أساسًا |
| العربي للإشعارات | `notifications_ar` | `texts.ar` لكل حدث | الإنجليزي هو آخر fallback |
| المنيو | `menu` | كل شاشة ليها عنصر منيو (إلا لو صفحة فرعية بتتفتح من صفحة تانية) | شاشة فرعية مالهاش منيو طبيعي |
| الإعدادات | `settings` | `slots.panel_settings` للإعدادات اللي اللوحة بتعدّلها (عدد بس) | مش كل ميزة ليها إعدادات |
| الأحداث | `events` | لو الموديول فيه `Events/` يبقى `slots.events` معلن | الأحداث الداخلية ممكن تفضل جوّه الميزة |
| الصور والملفات | `uploads` | الكود اللي بيخزّن ملف يبقى معاه `slots.data.upload_scopes` | بعض الميزات بتستخدم نطاق موجود |
| الأسرار | `secrets` | كل مفتاح إعدادات الكود بيعلّمه سر (`SettingsGuard::secrets(...)` أو حقل لوحة `'secret' => true`) لازم يتكتب في `slots.data.secrets.settings` (حروف صغيرة). القايمة دي هي اللي بتشفّر القيمة في القاعدة (`SecretVault`) وبتخفيها من اللوج والـflash والـTelescope. أعمدة مش في `settings`: `slots.data.secrets.columns` = `[{"table":..,"column":..}]` | اختياري دلوقتي (مرحلة 1 من تشفير الأسرار)، وهيبقى إجباري بعد ما كل ميزة تعلن مفاتيحها |
| المهام المجدولة | `schedules` | كل `->command('x')` في الـprovider معلن في `slots.schedules` | معلومة للتشغيل |
| السجلات | `logs` | كل `Log::channel('x')` قناته في `config/logging.php` | Laravel بيرجع لقناة الطوارئ |
| التوثيق | `docs` | `FEATURE.md` و`CHANGELOG.md` | بيتطلب في الإصدار مش في التشغيل |
| الـslots | `slots` | قايمة الـslots اللي الميزة ملّتها (معلومة) | للعلم |
| الخدمات الخارجية | `services` | كود الميزة اللي بيستعمل قناة الريل تايم (`RealtimeGate`، `RealtimeWatchlist`، `Ticker`، `UserStatus`، `ShouldBroadcast`، `PrivateChannel`، `Broadcast::channel`) لازم يبقى معاه `"requires_services": ["pusher"]` في `feature.json` | تقرير بس: الميزة بتشتغل من غير الإعلان، بس المشتري واللوحة مش هيعرفوا إنها محتاجة Pusher |

## الميزة بتجيب إشعاراتها وقوالبها وصلاحياتها بنفسها

كل رسالة الميزة بتبعتها لمستخدم أو موظف = حدث في `slots.notification_types` (`key` و`type` و`channels` و`texts.ar/en`) والإرسال `Notifier::send`. ده اللي بيظهّرها في صفحة القوالب (الأدمن يعدّل النص) وفي إعدادات الإشعارات (المستخدم يقفل النوع). ممنوع `Common::sendOfficialMessage` و`Common::send_firebase_notification` و`CustomNotification::send*` وجوبات Firebase خام. اسم النوع ووصفه `notification_types.<type>` و`.description` في `Resources/lang/en.json` و`ar.json` (نوع من provider بـ`NotificationTypes::register` نفس الحكم). كل صلاحية `name` فيها مفتاح ترجمة يطلع en وar، وكل كنترولر لوحة ليه `browse-<permission_name>` معلنة أو بيفحص صلاحية معلنة (`Permission::check` أو `->can` بمفتاح ثابت أو متجمّع بـ`.`، والحارس بيفهم التجميع). `admin.rbac` مش بديل: ده مش بوابة صلاحية لكل راوت (بيحمي أسطح السوبر وحسابات المالك والدور «عرض بس» بس).

الحارس: `tests/Feature/Features/FeatureOwnsItsNotificationsAndPermissionsTest.php` (ratchet في `tests/baselines/feature-notifications-permissions.json`، **مفتاح لكل ميزة**: اللي المسح لقاه لازم يساوي اللي في بلوك الميزة بالظبط (نداء جديد أو نداء تاني جوّه دالة موجودة يوقع التست، والمصلَّح لازم ينزل من البلوك)، و`max` كل قايمة لازم يساوي اللي فيها؛ وميزة مش في الملف تبدأ من صفر).

## الخدمات الخارجية: `requires_services`

الميزة اللي مش بتشتغل كاملة من غير خدمة خارجية الأساس بيظبطها (Pusher دلوقتي) بتكتبها في `feature.json`:

```json
"requires_services": ["pusher"]
```

- الحقل اختياري، قايمة مفاتيح بدون تكرار، والمفتاح لازم يكون من سجل الأساس `App\Support\ExternalServices` (`ExternalServices::keys()`). مفتاح مش معروف أو شكل غلط = `feature:validate` يقع بكود `bad_requires_services`.
- **الخدمة مش تبعية.** الميزة بتتركّب حتى لو الخدمة مش متظبطة. `feature:install` (الخطة والتنفيذ) بيطبع تحذير بالاسم المترجم ورابط صفحة الإعداد، وبيكمّل. `feature:contract` بيقرا الحقل ومعاه بند `services` الاختياري (فوق).
- **اللوحة:** كارت الميزة في صفحة الميزات بيطلع عليه بادج «تتطلب Pusher»، ولو الخدمة ناقصة بيطلع تنبيه معاه رابط الإعداد (الإعدادات الخارجية > Pusher).
- **كود الميزة بيسأل بنفس الـport:** `\App\Support\ExternalServices::available('pusher')` (bool، مفتاح مش معروف = false). ماتفحصش قبل ما تنشر حدث (الأساس بيتجاهل بهدوء من غير مفاتيح)؛ استعمله لقرار واجهة أو رسالة للمستخدم.
- **التطبيق:** `GET /api/config/settings` فيه `services: {"pusher": true|false}` (من غير أي مفتاح سري). `realtime_enabled` زي ما هو.
- خدمة جديدة (مثلًا مزوّد تاني) تتضاف بسطر واحد في `ExternalServices::known()`: اسمها المترجم، ورابط إعدادها في اللوحة، وفحص `configured()`.

## الوحدة الداخلية المخفية: `bundles` (12-02)

الماركت بيبيع حزمة (ZIP: `server/` و`app/`) والمشتري بينسخها، ومفيش حل اعتماديات هناك. ميزة بتعتمد على ميزة تانية مش معروضة على الماركت (وحدة داخلية) بتشحنها جوّه حزمتها:

```json
"requires": ["base:users@1", "base:features@1", "wallet@^1", "games@^1"],
"bundles": ["games"]
```

- **`base:features@1` إجباري** مع `bundles` (`bundles_need_base_level`): أساس من قبل المفتاح ده بيرفض الـfeature.json بـ`unknown_key`، والمتطلب بيخلّيه يقول بجملة واضحة «حدّث الأساس الأول». الـlisting بتاع الميزة لازم يقول إنها محتاجة الأساس بإصدار 12-02 أو أحدث.
- `bundles`: قايمة slugs من غير تكرار ومن غير الميزة نفسها، وكل واحد لازم يكون في `requires` برضه (`bundle_not_required`، وشكل غلط = `bad_bundles`). الـ`requires` هو اللي بيخلّي الـinstaller يركّب الوحدة قبل الميزة؛ `bundles` بيقول للبناء إنها تتشحن جوّه الحزمة. باقي الاعتماديات (محفظة، بروفايل...) تفضل `requires` عادي والمشتري بيجيبها من الماركت.
- الحزمة: `server/` و`app/` للميزة، و`bundled/<slug>/server` و`bundled/<slug>/app` للوحدة (نسخة طبق الأصل من ريبوها، بتوقيعها)، و`repo.json` فيه `bundles` (slug وإصدار). المشتري بينسخ `bundled/<slug>/server` في `Modules/<Module>` زي أي ميزة. الوحدة مابتتحسبش ميزة تانية للشراء ومالهاش ليستينج.
- **مشتري عنده الوحدة بإصدار أحدث من اللي في الحزمة:** `repo.json` بيكتب إصدار كل وحدة مضمّنة، والمشتري يقارنه بـ`Modules/<Module>/feature.json` عنده **قبل** ما ينسخ: لو إصداره أحدث أو مساوي ماينسخش `bundled/<slug>` (النسخ بيكتب الملفات فعلًا، والـinstaller بعدها بيرفض الرجوع لإصدار أقدم `downgradeProblem`). الـREADME جوّه الحزمة بيقول كده.
- **حارس الإصدار:** الوحدة المضمّنة جزء من حزمة الميزة، فأي تغيير في الوحدة لازم يطلّع إصدار جديد للميزة. أول سطر في `CHANGELOG.md` للميزة لازم يكتب `Bundles <slug> <version>` بإصدار الوحدة الحالي، والتست `BundledFeatureVersionIsInTheChangelogTest` بيقع غير كده. وبناء الحزمة (`build.py` مع `--since-server`) بيفشل لو الوحدة المضمّنة اتغيّرت من آخر رفع وإصدار الميزة `version` لسه هو هو.

### إضافة الميزة نفسها (ابن) في `bundles` من غير `requires` (R49، 12-03)
ميزة تشحن إضافتها هي (`kind: addon` و`parent` = الميزة، زي Live → `live_beauty` والمحفظة → `levels_charge`) بتحطها في `bundles` **من غير** ما تكتبها في `requires` (الابن أصلًا بيطلب أمه، فمينفعش الأم تطلبه).
- **الـvalidator:** الابن لازم يبقى في فولدر جنب فولدر الميزة على القرص (`Modules/<الابن>/feature.json`) وـ`kind: addon`. لو `parent` بتاعه ميزة تانية: `bundle_parent_mismatch`. لو مش على القرص أو مش addon: `bundle_not_required`.
- **الـinstaller (`plan`):** الأم الأول وبعدها أبناءها المضمّنين: خطة `live` = `[live, live_beauty]`. ابن في الفولدر ومش في `bundles` مايتركّبش مع الأم. تركيب الابن لوحده بيركّب أمه الأول زي الأول.
- **الحزمة (`build.py`):** الوحدة المضمّنة اللي هي إضافة الميزة نفسها مش لازم تتكتب في `requires`، واعتمادها على أمها (الميزة اللي بتضمّنها) مقبول.
- **الترقية مابتركّبش الابن:** `feature:upgrade` لعميل قديم مالوش الابن مابيركّبوش (ده تركيب مش ترقية)؛ و`--install-bundled-children` لسكربت ترقية العميل لسه ماتعملتش.
- **الحذف:** `feature:remove <الأم>` بيرفض طول الابن مركّب (الابن مابيشتغلش من غير أمه)، والـ`--cascade` بيشيل الابن الأول.

## الصفحة الرئيسية: `HomeScreens` (12-03)
الأدمن بيختار من لوحة الإعدادات (Default App Screen) الشاشة اللي التطبيق بيفتح عليها، من الميزات اللي سجّلت «عندي صفحة هوم». الأساس بيملك الإعداد (`home_screen`) ومفتاح app-check `home_screen` = `{id, source, available}`.
```php
if (class_exists(\App\Support\HomeScreens::class)) {   // أساس قديم من غيرها: التسجيل يتخطّى والمفتاح القديم يشتغل
    \App\Support\HomeScreens::register('live', 'live', ['label' => 'Live Broadcast', 'order' => 20, 'enabled' => fn (): bool => ...]);
}
```
- 4 ids بس، وكل id لميزة واحدة: `room` (voice_rooms) و`live` (live) و`moment` (moments) و`reels` (reel). id برّه الأربعة أو ميزة مش صاحبته = سطر في اللوج والتسجيل بيتخطّى (مفيش exception، والإقلاع بيكمّل). الترتيب: 10 و20 و30 و40.
- **ماتكتبش `base:home@1` في `requires`**: ده كان هيمنع ترقية الميزة على أي أساس أقدم. الحارس هو `class_exists`.
- `enabled` بيتنادى في app-check: اقرا السويتش من الكاش (`FeatureSwitch`/`AppFeatureService`)، من غير استعلام جديد.
- `source`: `stored` (اختيار الأدمن) أو `legacy` (القيمة القديمة `default_screen` بتطابق واحد من الأربعة) أو `first` (أول ميزة مفتوحة بالترتيب، والتطبيق يقرا مفتاحه القديم الأول) أو `none` (مفيش ولا ميزة).
- المفتاح القديم `audio_room_enabled.metadata.default_screen` يفضل لتطبيقات مثبّتة، وقيمته من `HomeScreens::legacyValue()`.
- **الغرف مقفولة ومفيش اختيار محفوظ:** الهوم = أول ميزة مفتوحة بالترتيب (`source=first`)، والمفتاح القديم `audio_room_enabled.metadata.default_screen` بيرجع قيمة الميزة المفتوحة دي (مثلًا `live`) مش `audio_room`. `audio_room` بيرجع بس لما مفيش ولا ميزة مسجّلة.
- تسجيل غلط (id برّه الأربعة أو ميزة مش صاحبته) بيتسجّل في اللوج ومايتسجّلش، من غير ما يوقّف الإقلاع. `enabled` اللي بيرمي = شاشة مقفولة.
- سيرفر كان مختار `game` أو `chat` في الصفحة القديمة (مفيش حد عنده ده حسب قراية 12-03): الميجريشن ماتنقلوش، والتطبيق يفتح على أول ميزة بالترتيب (`source=first`).

## حظر الميزة

الأساس فيه حظر الحساب وحظر الجهاز بس. أي حظر تاني بتملكه الميزة اللي بيمنع فعلها (غرف، ريلز، كتابة في الشات، هدايا...): الميزة بتسجّله من الـprovider عن طريق المحرّك العام (`App\Support\BanRestrictions::register('<slug>', '<key>', [...])`، ومعاه `label` و`help` ومعالجات `sweep`/`lifted`، وحواجز المسارات `banned:<key>`). من غير ميزة مثبّتة مفيش أي خيار تقييد في اللوحة ولا التطبيق. قوالب الإشعار `restriction_*` عامة بنص من غير اسم ميزة، والميزة بتمرّر اسم الحظر في `{what}`. وميزة بتتدخل في حظر ميزة تانية (الغرف في حظر كتابة الشات) بتسجّل ده بنفسها عن طريق `BanRestrictions::enforce` ومفتاح الـ`role`، مش بالاسم.

## الريل تايم

الأساس نفسه بيشتغل من غير Pusher (الجرس والحظر على Firebase). رسالة لشخص معين أو إشعار = Firebase عن طريق `Notifier::send`، وحدث متكرر جوه شاشة مفتوحة = Pusher، والأساس هو اللي ماسك اتصاله. الميزة بتنشر عن طريق `Ticker` (إعلان عام) و`UserStatus` (فلاغ لمستخدم) وقناتها الخاصة بتصريحها في `Routes/channels.php`، ومن غير مفاتيح Pusher كل ده بيتجاهل بهدوء (ماتفحصش ولا ترمي استثناء). التفاصيل في `docs/REALTIME.md`.

## ألوان الميزة: صفر لون ثابت

**الميزة عشان تبقى كاملة لازم تتبع نظام ألوان التطبيق ونظام ألوان اللوحة، ومفيش ولا لون ثابت في ملفاتها.** الألوان كلها بتيجي من لوحة التحكم (إعدادات > ألوان التطبيق) وللوضعين: فاتح وغامق. الألوان مالهاش علاقة بالثيمات: الثيم شكل الشاشة بس.

**التطبيق (Flutter):**
- اللون بيتقرا بالدور من `AppRole` / `ColorManager` (الأدوار وأسماؤها بيرجعها `GET /api/colors` في `data.palette.light` و`data.palette.dark`): `background`, `card`, `border`, `text`, `text_secondary`, `icon`, `primary`, `secondary`, `on_primary`, `danger`, `success`, `warning`, `info`, `header`, `nav_*`... وغيرها.
- ممنوع `Color(0x…)` و`Colors.xxx` وأي ثابت لون في ملفات الميزة. المطلوب لون تاني يتشتق من دور: `AppRole.accent.withValues(alpha: 0.2)` أو `ColorManager.inkOn(...)`.
- مثال: `Container(color: AppRole.surface, child: Text(t, style: TextStyle(color: AppRole.textPrimary)))` بدل `Container(color: Colors.white, ... Colors.black)`.
- ميزة محتاجة سطح مالوش دور في الأساس (زي خلفية composer): تطلب دور جديد من صاحب الأساس، وماتحطش قيمة في الكود.

**اللوحة (ويب):** من كيت اللوحة بس: مكوّنات `components/panel` وtones (`badge` و`stat-card tone`) والـtokens. ممنوع hex في أي view (بند `ui_kit` بيمسكه: `hex_colour`).

**الفحص:** فحص ألوان الميزة (هارد كود) **مش مفروض في `feature:contract` لسه**. الدخول بيبقى تدريجي: كل ميزة يتفحص لونها وقت شهادتها (قبل التوقيع)، وبعدين تتضاف لقايمة الميزات الممنوعة من الألوان الثابتة (ratchet بيتقلّص بس)، وبعد ما كل الميزات تعدّي يتحوّل لبند إجباري `colors`.
## slots الميزة: `manifest_slots`

الميزة اللي بتملك مفهوم (زي محفظة Wallet و`wallet_credit_types`) بتعلن الـslot في `feature.json` بتاعها: `"manifest_slots": {"wallet_credit_types": {"shape": "list"}}` (`shape` إما `list` أو `object`). القواعد اللي بتفحص قيمته بتفضل متسجّلة وقت التشغيل بـ`ManifestSlots::register` من الـprovider.

- **ليه:** في التركيب النضيف الـplan بيتحقق قبل ما provider صاحب الـslot يشتغل، فكان بيرفض `unknown_slot`.
- **مين بيشوفه:** الـplan بيقرا `manifest_slots` من كل ميزة في `requires` بالتتابع (transitive: ميزة تطلب ميزة تطلب صاحب الـslot). ميزة مش بتطلب صاحب الـslot (مباشرة أو بالتتابع) ماتشوفش إعلانه.
- **الباقي مقفول:** slot ماحدش في سلسلة الـrequires أعلنه (ولا اتسجّل وقت التشغيل) يفضل `unknown_slot`. والشكل المعلن بيتفحص (`slot_shape`).
- **`bad_manifest_slots`:** الإعلان نفسه غلط: مش object، أو اسم مش lowercase/أرقام/`_`، أو اسم slot رسمي من الأساس (زي `routes`)، أو `shape` غير `list`/`object`، أو مفتاح زيادة.

## حزم composer ناقصة من الـlock: `--update`

لما ميزة تتنسخ في `Modules/` بعد ما الـlock اتعمل (الـexport بيشيل حزم الميزات منه)، `composer install` بيرفض حزمة مدموجة مش في الـlock. قبله شغّل `php tools/feature-packages.php --update`: بينفّذ `composer update <الحزم الناقصة> --no-scripts --no-interaction` مرة واحدة وماينزّلش حاجة تانية. من غير `--update` الأداة بتقرر بس (الملف والسطر والأمر)، و`feature:install` بيرفض بنفس الرسالة.

## مهام الترقية: `slots.data.upgrade_tasks`

شغل بيتعمل مرة واحدة بعد الميجريشنز ومايصحش يبقى ميجريشن (محتاج حاجة اتسجّلت وقت التشغيل: registry الإضافات، باقات البوابات...، والميجريشن ممنوع تستعمل كود التطبيق). الميزة تعلن قايمة كلاسات في `feature.json` تحت `slots.data.upgrade_tasks`، كل كلاس `Modules\<Module>\Database\UpgradeTasks\<Name>` بيطبّق `App\Contracts\FeatureUpgradeTask` (`run(): int`).

- بتشتغل في `feature:install --apply` (بعد الـbackfills وقبل ما الموديول يتفعّل) وفي `feature:upgrade --apply` (بعد الميجريشنز وصفوف اللوحة). الـdry-run بيقول «would run» ومايشغّلش حاجة.
- لما `run()` يرجع، الأساس بيسجّل صف في `feature_upgrade_tasks` (الميزة + الكلاس) وماتتعادش أبدًا لنفس الميزة.
- لو `run()` رمى استثناء: ماتتسجّلش، والـinstall أو الـupgrade يقف برسالة فيها الكلاس والسبب (في الـupgrade الميزة دي بس هي اللي تقف: نسختها ماتتسجّلش، وباقي الميزات تكمّل، والأمر يرجّع FAILURE في الآخر باسمها)، والتشغيلة الجاية تجرّبها تاني. فالمهمة لازم تتحمّل إنها تتشغّل تاني بعد وقفة في النص.
- التشغيل تحت قفل DB باسم القاعدة والميزة (`GET_LOCK('feature_upgrade:<database>:<slug>')`، وmd5 لو الاسم عدّى 64 حرف؛ اسم GET_LOCK عام على سيرفر MySQL كله، فقاعدتين على نفس السيرفر مابيستنوش بعض؛ شغال على MySQL 8 وMariaDB، ومهلته `app.feature_upgrade_lock_wait` = 60 ثانية): لو سيرفرين وصلوا للميزة مع بعض، التاني يستنى، وبعد القفل بيقرا اللي لسه ما اتسجّلش تاني (وقبل كل مهمة)، فاللي سجّله التاني مايتشغّلش تاني. لو القفل مش اتاخد في المهلة، الـupgrade يقف للميزة دي برسالة ومفيش حاجة اتشغّلت. صف ledger مكرر وقت التسجيل معناه «اتعمل» مش فشل.
- الـdry-run بتاع `feature:install` بيطبع المهام اللي هتشتغل (`would run upgrade task <Class>`) زي الـupgrade.
- الـledger (`feature_upgrade_tasks`) **مابيتمسحش مع `feature:remove`** (الـremove بيفصل الميزة وبياناتها فاضلة)، فلو الميزة اتركّبت تاني، المهام اللي اتسجّلت **ماتتعادش**. مهمة محتاجة تتعاد بعد إعادة التركيب تتسمّى باسم كلاس جديد.
- المهمة لازم تكون **idempotent**: بتتعاد بعد وقفة في النص (فشلت أو القفل اتقطع قبل تسجيلها)، فتشتغل صح لو اللي عملته جزئيًا لسه موجود.
- `feature:validate` بيرفض: كلاس مش تحت `Database\UpgradeTasks` بتاع الميزة نفسها (`upgrade_task_not_own`)، وملف مش موجود (`upgrade_task_file_missing`)، وكلاس مش بيطبّق الـcontract (`upgrade_task_not_a_task`)، وشكل مش قايمة (`upgrade_tasks_shape`).

## بتغيّر قيمة هوية؟ نادي `changed`

أي ميزة قيمتها بتظهر جنب اسم المستخدم (مستوى، شارة، إطار، VIP...) بتسجّل `IdentityAttributes::source(<slug>, <مصدر>)` من `boot()` الـprovider، والمصدر بيطبّق `App\Contracts\IdentityAttributeSource` (قراية واحدة مجمّعة، و`"0"` = مفيش قيمة). ومن **نقطة الكتابة الوحيدة** للقيمة (مش الكنترولر) بتنادي `IdentityAttributes::changed($userId)`: بيتأجّل لبعد الـcommit، وبيتجمّع لمرة كل 5 ثواني، وفشله مايكسرش الكتابة. المفتاح `^[a-z][a-z0-9_]{0,7}$`، والقيمة نص ≤128 byte؛ المخالف بيتشال ويتسجّل. المستلم (`IdentityAttributeSink`) بتسجّله ميزة الغرف أو البث، والإرسال كله مقفول لحد سويتش `identity_attributes_send`.

## بنود موجودة في `feature:validate` من قبل (مش بتتكرر هنا)

الهوية والإصدار والتبعيات، المفاتيح `*_key` في namespace الميزة، أسماء الجداول `f_<slug>__`، بادئة الصلاحيات والأوامر، `upload_scopes`، الـseeders والـbackfills ومهام الترقية، الـnamespace، الـforeign key على users، وكتابة الميجريشن برّه الميزة. العقد بيتحسب فوقها.

## الأساس لوحده

الأساس لوحده مالوش `feature.json` في `Modules/`، فالبوابة ماتلمسوش. البوابة بتشتغل على كل ميزة موجودة على القرص وقت `feature:validate` و`feature:install` و`ReleaseSigner`. الإزالة (`feature:remove`) مابتتحجزش بالعقد، عشان ميزة ناقصة تتشال.
