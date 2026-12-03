# تبديل الحسابات

## بتعمل إيه
- المستخدم بيضيف حساب تاني بتوكن الحساب ده (`POST /api/add-account`)، فبيتربطوا، وبعدها بيشوف حساباته (`GET /api/my-accounts`) ويبدّل بينهم (`POST /api/switch-account`) بمفتاح الربط وتوكن الحساب التاني (أحدث من 14 يوم).
- **الربط بيحصل بإضافة الحساب بس.** تسجيل الدخول مابيربطش حاجة، ولا القايمة بتقرا `device_token` (#149: القيمة دي بيبعتها العميل بنفسه فمش دليل).
- شاشة في اللوحة (Users ← Accounts per device) لإعداد `register_account`: كام حساب يتعمل على نفس الجهاز (افتراضي 3). المفتاح والقيمة هما هما في `settings`.

## إضافاتها
مفيش.

## بتعتمد على إيه
مستخدمين البيس (الموديل، التوكنات)، `ChatInbox` (عدّاد الرسائل في القايمة)، `UserPayload` (الإطار اللابس من الشنطة لو موجودة)، `BanGuard` (حظر الحساب المتبدَّل ليه)، `UserExtensions` (شارات المستوى بتظهر فاضية لو ميزة المستويات مش متركّبة)، `FeatureCalls` (بطاقة الـVIP). كلهم بيس، ومفيش سطر في الموديول بيسمّي موديول تاني (تست `AccountSwitchStandsAloneTest`).

## الربط بالبيس
- **واجهة في البيس:** `App\Support\Accounts\AccountLinks`، والتنفيذ `Services/EloquentAccountLinks` بيتربط من `SwitchAccountServiceProvider::register()`؛ من غير الميزة بيتربط `NullAccountLinks`. البيس بينادي: `refuseCurrentAccount` (دخول بـ`is_multi` على الحساب الحالي نفسه في `AuthService::rule`)، `forget` (حذف روابط الحساب لما اللوحة تنضّف حسابات الجهاز)، `linksOnDevices` (مودال «حسابات تانية على نفس الجهاز» في قوايم المستخدمين، للعرض بس).
- **راوتات:** `add-account` و`switch-account` و`my-accounts` في `Routes/api.php` (نفس الأسماء والبريفكس).
- **اللوحة (feature.json):** `panel_screens` (`account-switch/settings`)، `panel_menu` (تحت Users)، `panel_permissions` (`account_switch.browse-account-limit` و`account_switch.edit-account-limit`)، `panel_settings` (`register_account`، الافتراضي 3 بيتزرع لو مش موجود بس).
- **الحارس بيفضل في البيس:** `AuthService::guardNewAccountDevice` + `DeviceIds::accountsPerDeviceLimit()` بيقروا `register_account` بالمفتاح. لو الميزة اتشالت الحد بيفضل شغال بقيمته المخزنة (3 لو مش موجودة) من غير شاشة.
- **سجل الأجهزة بيس مش جزء من الميزة (قرار المالك):** جدول `user_devices_histories` (ميجريشناته في `database/migrations`)، والموديل `App\Models\UserDevicesHistory`، و`DeviceHistoryService::saveDeviceUser` (كل دخول بيكتب فيه)، وشاشة `user-devices-histories` في اللوحة (`config/portal_screens.php`). الميزة مابتلمسهم، فالدخول بيرجع 200 والجهاز بيتسجّل حتى لو الموديول اتشال (تست `SwitchAccountInstallRemoveTest`).

## الملفات
- باك: `Modules/SwitchAccount/**`: `Http/Controllers/SwitchAccountController`، `Transformers/AccountResource`، `Entities/UserAccount`، `Support/AccountHelper`، `Support/AccountProof`، `Services/EloquentAccountLinks`، `Admin/Controllers/AccountLimitController` (+ view `switchaccount::accountLimit`)، `Console/PurgeLoginLinkedAccounts`، `Routes/api.php`.
- جداول: `user_accounts` (migration `2024_03_24_165757_create_special_user_accounts_table`). العمود الميت `is_change` اتشال (`2026_10_21_100000`) وقيمه محفوظة في `user_accounts_is_change_backup_20261021`.
- العمود `expire` بيفضل (التطبيقات القديمة بتقراه في الرد)، التطبيق الجديد مابيقراهوش.
- إعدادات: `register_account` (settings).
- تطبيق: `lib/src/features/...switch_accounts` (لسه ما اتنقلش).
- تستات: `tests/Feature/SwitchAccount/*`، `tests/Feature/Regression/{MyAccountsNeverListsAStranger,Ysf149Attack,PurgeLoginLinkedAccounts,SwitchAccountTokenIssuance}Test.php`.

## إزاي تتشال
1. تشيل `Modules/SwitchAccount` من `modules_statuses.json` (أو `feature:remove account_switch`): الراوتات التلاتة بتختفي، والبيس بيرجع لـNull (مفيش ربط ولا عرض).
2. جدول `user_accounts` بيفضل زي ما هو (مفيش حذف). الإعداد `register_account` بيفضل بقيمته والحارس شغال.

## سكربت مرة واحدة: `switch-account:purge-login-links` (#149)
قبل #149 كل دخول كان بيكتب صفوف `user_accounts` لأي حساب بنفس `device_token`. الجدول مابيسجّلش مين كتب الصف، فالأمر بيلاقي الصفوف اللي `add-account` مستحيل يكتبها (بيمسح صفوف الحساب المضاف قبل ما يكتب): ربط في الاتجاهين (A→B وB→A)، أو حساب هو الابن في أكتر من صف. `--dry-run` (الافتراضي) بيعدّ بس، و`--apply` بيمسح دول، و`--apply --include-unprovable` بيمسح كمان الصفوف الفردية اللي مش مفرّقة عن ربط حقيقي. **سليم هو اللي يشغّله وقت الرفع بإذن المالك، مش ميجريشن ولا scheduler.** الصفوف الفردية الباقية بتفضل تظهر للطرفين لحد ما يتشغّل بـ`--include-unprovable` أو المستخدم يضيف الحساب تاني.

## يتراجع وقت التركيب
- بعد التبديل لحساب تاني: القايمة بتعرض الحساب اللي اتضاف بس (مش الشبكة كلها). لو الشكل ده مش مناسب نحتاج قرار منتج (ربط متعدّي) وتغطيه تستات.
- `linksOnDevices` بيقرا `user_accounts.device_token` للعرض في اللوحة بس (مفيش قرار بيتاخد منه)؛ يتراجع لو عايزين نمسح القراية خالص.
- شكل الأسماء (`add_account`/`switch_account` snake_case) والترجمة (`ar.json` بس) والواجهة.
- `add-account` بيقبل أي توكن للحساب التاني (نتيجة مريم A/B: توكنات الخدمة والمستبدَلة)؛ التصميم المحدود (توكن «تبديل») لسه ما اتعملش.

## محتاج تطوير
- التطبيق: زرار «إضافة حساب» لازم يبقى واضح ومتاح، لأنه بقى الطريقة الوحيدة للربط (الربط التلقائي اتشال).
- نقل الميزة في التطبيق لـ`features/account_switch` و`features.yaml`.

## مراجع
- backend#149 (الربط التلقائي بيكشف حسابات غريب)، قرار المالك بإزالة الربط التلقائي بالكامل، وقرار المجلس بنقل شاشة `register_account` للميزة.


## للمطورين
**الخلاصة بصراحة:** تبديل الحسابات بياخد من البيس وبيقدّم للبيس port واحد (`AccountLinks`)؛ **مابتقدّمش حاجة للميزات التانية في السيرفر**، وماعندهاش إضافات لسه. متقراش ولا تكتبش جدول `user_accounts` ولا تنادّي أي كلاس جوه `Modules/SwitchAccount`.

### 1) استخدم الميزة من ميزتك
**الـport:** `App\Support\Accounts\AccountLinks` (في البيس، `app/Support/Accounts/AccountLinks.php`). التنفيذ الحقيقي `Modules\SwitchAccount\Services\EloquentAccountLinks` بيتربط من `SwitchAccountServiceProvider::register()`؛ ولما الميزة مش متركّبة البيس بيربط `NullAccountLinks` (`bindIf` في `AppServiceProvider`). الـmethods التلاتة:

| method | بيعمل إيه | بيرجّع | لما الميزة مش متركّبة (Null) |
|---|---|---|---|
| `refuseCurrentAccount(int $userId, array $fields): void` | دخول فيه `is_multi` على الحساب اللي داخل بيه فعلًا بيترفض | بيرمي `\Exception` ('Not Allow to add same account') أو مفيش | مابيعملش حاجة، مفيش رفض |
| `forget(int $userId): int` | بيمسح روابط الحساب (parent/child) لما اللوحة تمسح الحساب | عدد الصفوف اللي اتمسحت | `0` |
| `linksOnDevices(array $deviceTokens): array` | عرض بس في اللوحة (مودال «حسابات تانية على نفس الجهاز»)، مش لقرار | `['links' => [token => صفوف], 'users' => [id => مستخدم]]` | `['links' => [], 'users' => []]` |

```php
// من أي كود في البيس: من غير ما تعرف الميزة متركّبة ولا لأ
$removed = app(\App\Support\Accounts\AccountLinks::class)->forget((int) $user->id); // 0 لو مفيش ميزة
$onDevices = app(\App\Support\Accounts\AccountLinks::class)->linksOnDevices($deviceTokens);
```

**من التطبيق (Dart):** ميزتك تقدر تدخل في «إضافة حساب» بحقل `signInForAddAccount` في `LoginMethodEntry` (slot `loginMethods` في `lib/src/core/base/slots.dart`): `Future<AddedAccountCredentials?> Function(BuildContext)`؛ بيعمل نفس دخول طريقتك **من غير ما يفتح جلسة ولا يبدّل التوكن الحالي ولا يروح لشاشة**، ويرجّع `AddedAccountCredentials(id, authToken, isFirst)` أو `null` لو المستخدم لغى. لازم يبعت `is_multi: true` للسيرفر. الطريقة اللي مالهاش الحقل مابتظهرش في «إضافة حساب» (الإيميل طريقة البيس ومدعومة من الميزة نفسها).
```dart
loginMethods.register(LoginMethodEntry(
  id: 'phone_pass', order: 10, iconAsset: AssetsManager.icPhone, titleKey: StringManager.phone,
  feature: 'login_phone', oneTap: false, onTap: (c) => openPhoneLogin(c),
  signInForAddAccount: (c) async {
    final r = await phoneSignInWithoutSession(c, isMulti: true); // لا تحفظ توكن ولا تنتقل
    return r == null ? null : AddedAccountCredentials(id: r.id, authToken: r.token, isFirst: r.isFirst);
  },
));
```

**الـAPI (للتطبيق، كلها `auth:sanctum` + `checkLatestToken` + `generalBan`):**
- `POST api/add-account` (`token_new_account`) بيربط حسابي بالحساب التاني ويرجّع `current` و`other`.
- `GET api/my-accounts`: حسابي الحالي + الحسابات اللي ضفتها (مش اللي على نفس الجهاز).
- `POST api/switch-account` (`key` + `token`) بيرجّع `{id, is_first, auth_token}` للحساب الجديد.
- **إيه اللي بيثبت إنك صاحب الحساب:** `Support/AccountProof`: توكن جلسة الجهاز **الحي** بتاع الحساب التاني بس. مش توكن خدمة (ability `service`)، ومش توكن اتبدّل بدخول أحدث (قاعدة `CheckLatestToken` لما «جلسة واحدة» شغّالة)، ومش أقدم من 14 يوم. الربط **بإضافة الحساب بس** (#149)؛ الدخول مابيربطش ولا في قراءة بـ`device_token`.

### 2) الأحداث والأماكن (events / slots)
- **أحداث (events):** مفيش. الميزة مابتطلعش أي event ولا listener (متأكد بـgrep في `Modules/SwitchAccount`). التعامل معاها كله عن طريق الـport فوق.
- **Slots في التطبيق اللي الميزة بتسجّل فيها** (`lib/src/features/account_switch/account_switch_module.dart`): `profileHeaderActions` (`ProfileHeaderAction`، السهم جنب الاسم في هيدر البروفايل) و`settingsEntries` (صف «Switch Account»). أي ميزة تانية تقدر تسجّل في `profileHeaderActions` بنفس الطريقة؛ من غير الميزة مفيش سهم ولا صف، والراوت `Routes.switchAccountsPage` مابيتحلّش.
- **Slots اللي الميزة بتستهلكها:** `loginMethods` (`signInForAddAccount`، فوق).
- **Panel slots:** الميزة بتسجّل شاشة ومنيو وصلاحيات بـ`feature.json` (قسم 4). مفيش panel slot بتفتحه لغيرها.

### 3) اعمل إضافة جوّه الميزة دي
مفيش إضافات لتبديل الحسابات حاليًا (مفيش `listing.<slug>.json`). لو هتعمل واحدة، الشكل هو شكل أي إضافة حقيقية (مثال: `Modules/Bd/feature.json`). **انتبه:** المفتاح الحقيقي في الكود هو `parent` (مش `of`): `FeatureRegistry` و`FeatureInstaller` بيقروا `$m['parent']`.
```json
{
  "contract": "2.1",
  "slug": "account_switch_example",
  "kind": "addon",
  "parent": "account_switch",
  "version": "1.0.0",
  "name": {"key": "account_switch_example::feature.name"},
  "description": {"key": "account_switch_example::feature.description"},
  "app_switch": "account_switch_example",
  "requires": ["base:users@1", "account_switch@^1"],
  "namespace": "Modules\\AccountSwitchExample"
}
```
- **الملفات:** `Modules/<X>/feature.json` + `module.json` + `Providers/<X>ServiceProvider.php` (زي أي موديول)، وموديول بالاسم اللي في `namespace`.
- **بتسجّل نفسها فين:** مفيش slot إضافات جوّه الميزة دي في السيرفر. الإضافة المفيدة هنا غالبًا طريقة دخول (في التطبيق بتسجّل `LoginMethodEntry` بـ`signInForAddAccount`)، أو صف في `profileHeaderActions`.
- **التركيب والشيل:** `php artisan feature:install <slug> --apply` و`php artisan feature:remove <slug> --apply` (من غير `--apply` dry-run). الإضافة بتتشال لوحدها لو الأب اتشال. في التطبيق: `python tools/apply_features.py` (و`--analyze-without <slug>` للتحليل).

### 4) الإعدادات والصلاحيات والمنيو
- **تركيب وإزالة الميزة نفسها:** `php artisan feature:install account_switch --apply` بيجهّز جدول `user_accounts` وصف `app_features` **مقفول** وصف المنيو والصلاحيات. على سيرفر كان فيه التبديل قبل ما يبقى ميزة بيبدأ بصف **مفتوح** من الميجريشن `2026_10_19_100000`، ولازم تشغّل الأمر مرة عشان صف المنيو يتزرع. `feature:remove account_switch --apply`: الراوتات التلاتة بتختفي، والجدول والصفوف بتفضل، والبيس بيرجع لـ`NullAccountLinks`، والدخول والحد شغّالين. الاعتماد: `base:users@1`.
- **الإعداد:** `register_account` (جدول `settings`، `panel_settings` في `feature.json`، الافتراضي 3 بيتزرع لو مش موجود بس): كام حساب يتعمل على نفس الجهاز. بيتقرا في البيس بـ`DeviceIds::accountsPerDeviceLimit()` (المفتاح `DeviceIds::LIMIT_SETTING`) وبيطبّقه `AuthService::guardNewAccountDevice`؛ الميزة بس بتعرض الحقل. لو الميزة اتشالت الحد بيفضل شغال بقيمته المخزنة.
- **الصلاحيات:** `account_switch.browse-account-limit` (فتح الشاشة) و`account_switch.edit-account-limit` (الحفظ)، تصنيف `users`، الافتراضي للمنصب `admin`.
- **المنيو:** صف «Accounts per device» تحت «Users» → `account-switch/settings`، بصلاحية `account_switch.browse-account-limit`.
- **شاشة اللوحة:** `account-switch/settings` (get و post `store`) في `Modules\SwitchAccount\Admin\Controllers\AccountLimitController`.
- **أمر مرة واحدة (سليم بس، وقت الرفع بعد dump):** `php artisan switch-account:purge-login-links --dry-run|--apply [--include-unprovable]`. مش ميجريشن ولا scheduler.
