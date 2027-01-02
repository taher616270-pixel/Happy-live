# كود الدعوة

## بتعمل إيه
- المستخدم الجديد (خلال 48 ساعة من تسجيله) بيكتب كود واحد من صاحبه (الـuid بتاعه) فيتربطوا: الداعي والمدعو.
- الداعي بياخد عمولة بنسبة (`earn_from_invitation`) من كل شحنة بتتحجز للمدعو. **كتابة الكود نفسها ما بتدّي كوينز لأي طرف** (من 1.3.0: مكافأتي الانضمام اتشالوا، حسابات وهمية كانت بتكتب كود وتاخد 200 + 200 كوينز ببلاش). العمولة بتتسجل في دفتر الدعوات «غير مصروفة» الأول.
- الداعي بيسحب العمولة (حد سحب في الطلب) من شاشة الدعوة. المدعو مالوش حاجة يطالب بيها.
- **كل عملة بتتكتب أو بتتدفع أو بتتقال عدد صحيح** (من 1.2.43، `InvitationEarningHelper::wholeCoins`): الفورم بيرفض الكسور في حد السحب وأيام العمولة (ونسبة العمولة بتقبل خانتين عشريتين بس)، و`extract` بيدفع `floor` لكل صف وبيقفل الصف حتى لو دفع صفر (من غير سطر دفتر ومن غير خطأ)، وسطر الدفتر = اللي دخل الرصيد بالظبط، وشاشة الدعوة بتعرض اللي الزرار هيدفعه. السبب: الرصيد (`coin_balance`) وسطر الدفتر (`user_coin_logs.amount`) أعمدة أعداد صحيحة وكل واحد بيقرّب الكسر بطريقته (الرصيد نص-لزوج، الدفتر لفوق).

## إضافاتها
مفيش.

## بتعتمد على إيه
**مفيش اعتماد على ميزة تانية** (من 1.1.0: كارت المدعو في اللوحة ما بيعرضش مستويات). كله من البيس: المحفظة (`CoinCredit` للصرف)، `CustomNotification` (إشعارين)، مستخدمين البيس (الموديل وإعدادات `show_invite_code`)، `UserDevicesHistory` من التبديل بين الحسابات (فحص جهاز مختلف).

## الربط بالبيس
- **واجهة في البيس:** `Modules\Wallet\Support\Recharge\RechargeCommission::book(userId, amount, chargeId)`. البيس (`UserCommon::UserEarnedInvitation`) بينادي الواجهة والميزة بتربط التنفيذ من `InvitationServiceProvider::register()`. من غير الميزة بتتربط Null ومحدش بياخد عمولة.
- **العمولة على فلوس حقيقية بس (من 1.4.0، قرار المالك 11-16):** `book(userId, amount, chargeId, source)` و`dispatchForCharge(..., source)` بياخدوا مصدر الكوينز، و`InvitationCommission::PAID_SOURCES` قايمة سماح صريحة فيها `gateway` (شحن من بوابة دفع) و`agency_sale` (شراء مستخدم من وكيل شحن) بس. أي مصدر تاني ما بيدّيش عمولة وبيتردّ قبل أي صف أو جوب: `admin_charge` و`earnings_conversion` و`coin_transfer` و`dollar_transfer`، ومصدر فاضي أو مجهول (بيقفل عند الجهل). بيع وكيل الشحن لمدعو صاحب الوكالة نفسه ما بيدّيش عمولة (من 1.4.2: المشتري المدعو من البايع نفسه، والبايع هو المستخدم الداخل في الطلب)؛ مدعو أي حد تاني بيدّي العمولة عادي. مصدر جديد لازم يتضاف للقايمة بإيد صاحب الميزة. الجوب بيشيل المصدر (جوب اتحط في الكيو قبل 1.4.0 بيتفتح من غير مصدر وما بيحجزش حاجة).
- **جوب:** `ApplyChargeInvitationCommissionJob` (queue `wallet`) في `Modules/Invitation/Jobs`. البيس بينادي `RechargeCommission::dispatchForCharge` (نفس الواجهة) من غير ما يسمّي الجوب، والجوب بينادي `InvitationCommission` بعد commit الشحنة. الاسم القديم `App\Jobs\ApplyChargeInvitationCommissionJob` عامل class_alias من الـprovider عشان الجوبات اللي في الكيو أو `failed_jobs` قبل النقل تتنفّذ وتتعاد، وقاعدة «احتفظ بيها» (`FailedJobRules`) بتطابق الجوب بالاسم القصير فصفوف `failed_jobs` القديمة محمية برضه.
- **راوتات:** 5 راوتات بس (اللي التطبيق بيندهها): `explain-invitation` و`user-earn-from-invitation` و`add-code-invitation` و`invitations/summary` و`invitations/extract`، في `Modules/Invitation/Routes/api.php`. الخمسة التانيين (`parent-statistic` و`parent-user` و`create-code-invitation` و`invitations/earnings` و`invitations/earnings/{id}/claim`) اتشالوا في 1.1.0 لأن مفيش تطبيق ولا لوحة ولا سكربت بيندهم (قياس سامي 5 عملاء = صفر)؛ السحب بقى `extract` بس. (و`invitations/bonus/claim` اتشال في 1.3.0 مع مكافأة المدعو.)
- **ردود `extract`:** كل رد فيه `message` بجملة والتطبيق بيعرضها توست زي ما هي: 200 بعدد الكوينز اللي اتضافت، أو 422 (`success=false`) بسبب الرفض (`data.status` = `empty` أو `limit_exceeded` أو `stopped`؛ `empty` كمان لما كل الصفوف كسور أقل من عملة: بتتقفل ومفيش دفع). الجمل في `Resources/lang/{ar,en}/invitation.php` بنفس كلمات التطبيق (كوينز، استخراج)، وتست `InvitationLedgerReplyTest` بيثبّتها بالعربي والإنجليزي.
- **اللوحة (feature.json):** `panel_screens` (سجل الراوتات `parent-users` و`invitation-code[/settings]` للأدمن والـpreview، ومسار `send-request-invite-code` للقفل)، `panel_menu` (قسم Invitation Code)، `panel_permissions` (6 صلاحيات legacy)، `panel_settings` (`invitation_code_date` بس؛ نسبة العمولة وحد السحب فلوس فالميزة ماتزرعهاش وهي بتتكتب من شاشة الإعدادات). ميجريشن `2026_10_18_100000` بتسجّل الصفوف الموجودة أصلًا على السيرفرات كصفوف الميزة (تسجيل بس).
- **علاقات `User`:** `codeInvitations` و`codeInvitationsEarn` و`userCodeInvite` بتتسجّل من الـprovider (`resolveRelationUsing`) بنفس الأسماء بالحروف.
- **مفتاح «غلق كود الدعوة للجميع»** (`stop_invite_code`) بقى بتاع الميزة: زرار على صفحة `invitation-code/settings` (يظهر للأدمن الأساسي بس) وراوت `send-request-invite-code` → `InvitationSettingsController@closeInvitations` (403 لغير `*`، الكتابة جوه `withGuardedKeyWrite`). اتحذف بالكامل من شاشة الأساس (`users-settings`/`UserController`/`SharedUserListScreen`/`userChargeViewNew`/`portal_screens` ومفتاح الترجمة `dashboard.closeCose`). الاسم والصف ما اتغيروش؛ ميجريشن `2026_10_22_100000` بتزرع الصف `0` لو مش موجود (من غير ما يتقفل بالغلط: القراية fail-closed). لسه بيسمّوه خارج الميزة: `AgencySettingsController` (متغيّر ميت) وسطر JS ميت في `agency_settings.blade.php` و`group_chat_settings.blade.php`.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** كود الدعوة بتنفّذ port من البيس (للعمولة) وبتقدّم لميزتك **حدث واحد: `InvitationAccepted`** + قراية جدولين + علاقات `User` + مفتاح التشغيل. مفيش port ولا slot تاني بتقدّمه. اللي مش موجود مكتوب إنه مش موجود.

### الـports (سيرفر)
- **اللي الميزة بتقدّمه للغير: مفيش.** مفيش `interface` في `Modules/Invitation` تقدر تربط عليه.
- **اللي الميزة بتنفّذه (مش بتقدّمه):** `Modules\Wallet\Support\Recharge\RechargeCommission` (`book(userId, amount, chargeId)` و`dispatchForCharge(...)`) بتاع البيس، والتنفيذ `InvitationCommission` بيتربط من `InvitationServiceProvider::register()`. من غير الميزة البيس بيربط `NullRechargeCommission`: **مفيش عمولة وبيتكتب `Log::warning`**، والشحن بيكمّل عادي. ماتربطش تنفيذ تاني على نفس الـport (الميزة هي صاحبته).
- **تقدّم حاجة للـport ده من ميزتك؟** لأ. هو للشحن بس: «شحنة اتحجزت للمستخدم» وبيدفع عمولة الداعي.

### الأحداث اللي الميزة بتطلّعها
معلنة في `feature.json` تحت `slots.events.emits`:

| الاسم | الإصدار | الكلاس | الـpayload |
|---|---|---|---|
| `invite_code.invitation_accepted` | 1 | `Modules\Invitation\Events\InvitationAccepted` | `inviterId` (int، الداعي)، `inviteeId` (int، المدعو)، `code` (string، الكود اللي اتكتب) |

- **بيتبعت مرة واحدة لكل ربط، بعد الـcommit** (`DB::afterCommit` جوّه `InvitationRedeemer::redeem`)، فمستمعك مايشوفش ربط اتعمله rollback، ولو الربط التاني لنفس المدعو اترفض (`already_invited`) مفيش حدث.
- **فشل مستمعك مابيفشّلش الدعوة:** الاستثناء بيتسجّل (`report`) والمدعو بياخد نجاح.
- مش متزامن مع الكيو: ده `event()` عادي، يعني مستمعك بيتنفّذ في نفس الطلب؛ لو شغلك تقيل ابعته لجوب.
- ماتقرّرش فلوس من الـpayload لوحده: اقرا الصف (`user_code_invitations.invited_id = inviteeId`) وخلّي الـidempotency بتاعك على `inviteeId` (ربط واحد لكل مدعو).
- **مش موجود (مفيش حدث له):** «الداعي كسب عمولة» و«الداعي سحب». لو محتاجهم اطلبهم كارت؛ ماتخترعهمش.
- من البيس كمان: `Modules\Wallet\Events\CoinsRecharged` (userId, amount, type, source, ledgerId, idempotencyKey, balanceAfter) لما مستخدم يشحن.

### الداتا اللي تقدر تقراها
- `Modules\Invitation\Entities\UserCodeInvitation` (جدول `user_code_invitations`): `user_id` = الداعي، `invited_id` = المدعو، `invited_charge` = مجموع شحن المدعو، `user_percentage` = مجموع عمولة الداعي (الاسم مضلل). `created_at` وقت الربط. صف واحد لكل مدعو. (العمود `code` اتشال في 1.1.0: مفيش كود بيتخزّن؛ الكود هو `uid` الداعي ويوصلك في الحدث.)
- `Modules\Invitation\Entities\UserEarnInvitation` (جدول `user_earn_invitations`): `parent_id` الداعي، `user_id` المدعو، `source_type` (`charge_percentage` هو الوحيد اللي بيتكتب؛ `first_join_reward_host` و`first_join_reward_invitee` صفوف قديمة من قبل 1.3.0: تاريخ، ومحدش بيصرفها)، `amount`، `is_claimed`.
- علاقات على `User` (بتتسجّل من الـprovider، يعني **موجودة بس والميزة شغّالة**): `$user->userCodeInvite` (اللي دعاهم)، `$user->codeInvitationsEarn` (أرباحه)، `$user->codeInvitations`.
- **اقرا بس. ماتكتبش** في الجدولين ولا ترصد فلوس من محفظة الدعوة؛ الكتابة بس من `InvitationRedeemer`/`InvitationCommission`/`InvitationEarnings` (فيها قفل وUNIQUE).
- مفيش علاقة «مين دعاني» على المدعو؛ استعلم بـ`invited_id`.

### Slots (التطبيق)
- **اللي الميزة بتقدّمه: مفيش slot جديد.**
- **اللي بتسجّله في slots البيس:** `profileMenuEntries` (صف «الدعوة» `id: invite_code`، ظاهر لو المفتاح مفتوح و`showInvitationCode == true` للمستخدم) و`DeepLinkProvider` (رابط `invitation_code_<base64url(json(code))>`) وراوتين `Routes.inviteBonus` و`Routes.inviteUser`.
- اللي تقدر تستخدمه من ميزتك: الثابت `inviteCodeFeature = 'invite_code'` و`inviteCodeMenuEntryId` من `lib/src/features/invitation/invitation_module.dart`، و`Navigator.pushNamed(context, Routes.inviteBonus)` لفتح شاشة الدعوة (لو المفتاح مقفول `generateRoute` بيرجع `null` فالراوت مش بيتحل).

### مثال سيرفر: ميزة تكافئ الداعي
**أ) لما المدعو يستخدم الكود (بالحدث).** في provider ميزتك. اسم الحدث نص مش `use`، عشان لو كود الدعوة مش متركّبة ماتقعش:
```php
use App\Models\User;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Illuminate\Support\Facades\Event;

// MyFeatureServiceProvider::boot()
Event::listen('Modules\Invitation\Events\InvitationAccepted', function (object $e) {
    $inviter = User::find($e->inviterId);
    if (! $inviter) {
        return;
    }
    // المفتاح بيمنع التكرار لو المستمع اتنفّذ تاني: نفس المفتاح مرة واحدة بس
    CoinCredit::credit($inviter, 50, UserCoinLogType::FEATURE_REWARD /* شوف الملاحظة تحت */, 'my_feature:inviter_bonus', "my_feature:invite_accepted:{$e->inviteeId}");
});
```
**ب) لما المدعو يعمل حاجة تانية بعدين** (مفيش حدث ليها، فاسأل الجدول):
```php
use App\Services\AppFeatureService;
use Illuminate\Support\Facades\Schema;
use Modules\Invitation\Entities\UserCodeInvitation;

function rewardInviterFor(int $inviteeId, int $taskId): void
{
    // المفتاح مقفول من اللوحة (مفيش صف = مفتوح) أو الجدول مش موجود ⇒ مفيش مكافأة
    if (! AppFeatureService::isEnable('invite_code') || ! Schema::hasTable('user_code_invitations')) {
        return;
    }
    $inviterId = UserCodeInvitation::where('invited_id', $inviteeId)->value('user_id');
    $inviter = $inviterId ? \App\Models\User::find($inviterId) : null;
    if (! $inviter) {
        return; // المدعو ماجاش بكود دعوة
    }
    \Modules\Wallet\Services\Ledger\CoinCredit::credit($inviter, 50, \Modules\Wallet\Enum\UserCoinLogType::FEATURE_REWARD, 'my_feature:inviter_bonus', "my_feature:task:{$taskId}");
}
```
- المكافأة من **ميزتك** (محفظتك وميزانيتك)، مش من محفظة الدعوة. **تحذير (11-16): الكود نفسه شال مكافآت قبول الدعوة لأن حسابات وهمية بتكتب كود وتاخد كوينز ببلاش؛ ماتصرفش كوينز على «قبول دعوة» لوحده في ميزتك، اربط الصرف بحاجة بتتكلف فلوس (شحنة).**
- نوع الدفتر: **`UserCoinLogType::FEATURE_REWARD` (`feature_reward`) مش موجود لسه في البيس، جون هيضيفه (كارت عنده)**، واسمه لسه بيتراجع معاه قبل ما يتثبّت؛ ماتشغّلش المثال قبل ما ينزل. `itemName` = `<slug>:<سبب>` و`key` للـidempotency. ميزة خارجية ماتقدرش تضيف case للـenum، وممنوع تستخدم `INVITATION_CODE` (بتاع الدعوة) ولا `ADMIN_REWARD` (للأدمن).
- المثالين ماتشغّلوش، مبنيين على توقيع `CoinCredit::credit` وعلى تست الحدث `tests/Feature/Invitation/InvitationSwitchGuardAndAcceptedEventTest.php`.
- **لازم تعلن** في `feature.json` بتاعك `"optional": ["invite_code"]` عشان مايبقاش اعتماد مخفي (الصيغة في `docs/feature-contract/contract-naming-map.md`).


### مثال تطبيق: شاشة في ميزتك تفتح الدعوة
```dart
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/features/invitation/invitation_module.dart' show inviteCodeFeature;

Widget inviteShortcut(BuildContext context) {
  // المفتاح مقفول أو الميزة مش متركّبة ⇒ ماترسمش الزرار
  if (!AppFeatures.isEnabled(inviteCodeFeature)) return const SizedBox.shrink();
  return TextButton(
    onPressed: () => Navigator.pushNamed(context, Routes.inviteBonus),
    child: const Text('ادعُ صاحبك'),
  );
}
```
الـimport المباشر لملف `invitation_module.dart` تماسّ مؤقت: لما الميزة تتفصل كباكدج هيبقى الثابت `'invite_code'` نصًا، والمفتاح بيتفحص بـ`AppFeatures.isEnabled('invite_code')`. مفيش API تطبيق تاني للميزة، والتطبيق مابيستقبلش `InvitationAccepted` (حدث سيرفر بس؛ مفيش حدث لحظي ليها).

### لو الميزة مش متركّبة (أو مقفولة)
- **السيرفر:** الـ5 راوتات بتختفي (404)؛ الشحن بيكمّل ومفيش عمولة (`NullRechargeCommission` + `Log::warning`)؛ علاقات `User` الثلاث مش موجودة (استدعاؤها = `Error`)؛ الكلاسات `Modules\Invitation\...` ممكن تفضل قابلة للتحميل بس (الـautoload على الفولدر) **فماتعتمدش على `class_exists` لوحدها**، والجدولين بيفضلوا بداتاهم. مفتاح `app_features.invite_code` المقفول من اللوحة بيرجّع **403** على الـ5 راوتات (`FeatureRouteGuard`، مفيش صف = مفتوح) وبيوصل للتطبيق (app-check). لو الميزة متركّبة والمفتاح مقفول: الحدث `InvitationAccepted` ما بيتبعتش لأن مفيش راوت يربط. العمولة بتوقف بـ`stop_invite_code` (غيابه = موقوف).
- **التطبيق:** `AppFeatures.isEnabled('invite_code') == false` ⇒ الصف والراوتان والـdeep link بيختفوا (الراوت بيرجع `null`).
- ميزتك لازم تشتغل كاملة من غيرها: اعمل `return` بدري زي المثال، ماترميش استثناء ولا تفترض إن الداعي موجود.

### اعمل إضافة جوّه كود الدعوة
**الحالة بصراحة:** كود الدعوة **مفيهاش إضافات النهارده**، الإضافة الحقيقية الوحيدة اللي تقدر تعملها دلوقتي تبقى مبنية على الحدث `InvitationAccepted` وعلى قراية الجدولين (فوق)، لحد ما نعلن نقاط تمديد بكارت.

- **شكل `feature.json` لإضافة:** في العقد الحالي (`app/Features/FeatureRegistry.php`) الخانة اللي بتربط الإضافة بالأب اسمها **`parent`** (مش `of`): `kind: "addon"` و`parent: "invite_code"`، والـ`requires` لازم يشمل الأب. من غير `parent` صحيح الـvalidator بيرفض (`an addon needs a valid parent slug`). مثال صغير (متبني على `Modules/ChargeAgency/feature.json`، مش متركّب عندنا):
```json
{
  "contract": "2.1",
  "slug": "invite_streak_bonus",
  "kind": "addon",
  "parent": "invite_code",
  "version": "1.0.0",
  "name": {"key": "invite_streak_bonus::feature.name"},
  "app_switch": "invite_streak_bonus",
  "requires": ["base:users@1", "invite_code@^1"],
  "slots": {"routes": {"api": {"file": "Routes/api.php"}}, "data": {"tables": ["invite_streak_bonuses"]}},
  "namespace": "Modules\\InviteStreakBonus"
}
```
- **الملفات:** موديول في `Modules/<الاسم>/` فيه `feature.json` و`module.json` (providers) و`Routes/api.php` ومايجريشن إضافية بس، وProvider بيسجّل المستمع بنص الاسم `Event::listen('Modules\Invitation\Events\InvitationAccepted', ...)` (زي المثال فوق). **ماتعدّلش في ملفات `Modules/Invitation`** ولا تكتب في جدوليها.
- **المسموح:** مستمع على `InvitationAccepted`، وقراية `user_code_invitations`/`user_earn_invitations`، وصرف مكافأتك من محفظتك أنت. **مش مسموح:** تغيّر نسبة العمولة، ولا تكتب في جدولين الدعوة.
- **التركيب والشيل (سيرفر):** `php artisan feature:install <slug>` (بدون `--apply` تقرير تجريبي؛ مع `--apply` بينفّذ مايجريشن الإضافة وبينشئ صف `app_features` **مقفول**)، وبعدها `php artisan feature:open <slug>`. الشيل: `php artisan feature:remove <slug>` (تقرير تجريبي، `--apply` ينفّذ). شيل **الأب** `invite_code` بيرفض لو فيه إضافة معتمدة عليه إلا بـ`--cascade`. الداتا مابتتمسحش.
- **التطبيق:** `python3 tools/apply_features.py --set <feature> on|off` (بيركّب أو يشيل الميزة من التطبيق)، و`--analyze-without <feature>` لتحليل اللي هيتأثر. مفيش slot تطبيق في كود الدعوة تسجّل عليه (فوق).
- **التوقيع:** أي تعديل جوّه `Modules/Invitation` (حتى هذا الملف) بيغيّر الهاش؛ التوقيع (`feature:catalogue invite_code --sign`) شغل سليم بس، مش إضافتك.

### الإعدادات والصلاحيات والمنيو
**الإعدادات (كلها من اللوحة، شاشة `invitation-code/settings`):**

| المفتاح | مكانه | تأثيره |
|---|---|---|
| `earn_from_invitation` | `configs` | نسبة عمولة الداعي من كل شحنة للمدعو |
| `invitation_code_date` | `configs` (و`panel_settings` بقيمة افتراضية 0) | عدد أيام العمولة؛ 0 = من غير حد زمني |
| `invitation_withdrawal_limit` | `configs` | حد السحب في الطلب (افتراضي 50000 لو مفيش قيمة) |
| `stop_invite_code` | `settings` (مفتاح فلوس محمي) | إيقاف العمولة والسحب؛ **غيابه = موقوف** |
| `f_invite_code__rules.content` | جدول `f_invite_code__rules` (صف واحد) | نص شرح الدعوة: مكتوب مرة واحدة باللغة الافتراضية، وباقي اللغات من صفحة الترجمة؛ الـAPI بيرجّعه بلغة المستخدم مع fallback. (الصفّين القدام `invitation_content_ar/en` في `settings` ما بيتقرواش ومابيتمسحوش) |

النسبة وحد السحب فلوس، فالميزة **ماتزرعهاش** في `panel_settings`؛ بتتكتب من الشاشة بس. حد السحب وأيام العمولة **أعداد صحيحة** (الفورم بيرفض الكسر)، والنسبة بتقبل خانتين عشريتين. المفتاح `app_switch: invite_code` (جدول `app_features`) هو مفتاح التشغيل العام: مقفول ⇒ 403 على الـ5 راوتات.

**الصلاحيات (`panel_permissions`، كلها `legacy: true`، الوضع الافتراضي `admin`):** `browse-user-parent` (سجل الدعوات)، `browse-invitation-code`، `browse-invitation-code-setting` و`edit-invitation-code-setting` (الإعدادات)، `invite-switch-users` و`invite-switch-hosts` (زرار إيقاف الدعوة للمستخدم/المضيف).

**المنيو (`panel_menu`):** قسم «Invitation Code» (أيقونة `fa-ticket`، بعد «Achievements») وتحته صفّين: «Invitations Log» (`parent-users`، صلاحية `browse-user-parent`) و«Invitation Code Settings» (`invitation-code/settings`، صلاحية `browse-invitation-code-setting`).

**شاشات اللوحة (`panel_screens`):** `parent-users` (للأدمن والـpreview)، و`invitation-code/settings` (الإعدادات)، و`invitation-code` (العنوان القديم: بيحوّل 301 للإعدادات، ما بقاش ليه فورم)، ومسار القفل `send-request-invite-code`.

## الملفات
- باك: `Modules/Invitation/**` كله: Services (`InvitationCommission`، `InvitationEarnings`، `InvitationRedeemer`)؛ `Http/Controllers/InvitationController`؛ `Jobs/ApplyChargeInvitationCommissionJob`؛ `Entities/User{Code,Earn}Invitation`؛ `Support/Invitation{Earning,Wallet}Helper`؛ لوحة: `Admin/Controllers/{InvitationSettingsController,ParentUsersController}`، `Admin/Actions/InviteSwitchAction`؛ `Routes/api.php`.
- جداول: `user_code_invitations`، `user_earn_invitations`، `f_invite_code__rules` (نص شروط الدعوة)؛ UNIQUE `charge_id, source_type` على `user_earn_invitations`.
- إعدادات: `earn_from_invitation`، `invitation_code_date`، `invitation_withdrawal_limit` (configs)؛ `stop_invite_code` (settings، غيابه = موقوف)؛ نص الشرح في `f_invite_code__rules`.
- تطبيق: `lib/src/features/setting/presentation/invitation/**` (لسه عند حسني، هيتنقل لـ`features/invitation`).
- تستات: `Modules/Invitation/Tests/**` (الفلوس: `InvitationPaysWholeCoinsOnlyTest` و`InvitationDeletedAccountsEarnNothingTest` و`InvitationMoneyRaceTest` و`InvitationBooksCoinsInTheLedgerTest` (دفتر الكوين) و`InvitationLedgerCreditTest` و`InvitationClaimRaceTest` و`InvitationFeatureCopyParityTest`) و`Modules/AgencyApp/Tests/Feature/Regression/ChargeInvitationCommissionNeverFailsTheChargeTest.php`.

## إزاي تتشال
1. تشيل `Modules/Invitation` من `modules_statuses.json`: الواجهة بتتربط Null فالشحن يكمل من غير عمولة، والراوتات الـ5 بتختفي.
2. الجدولين والأرصدة غير المصروفة في `user_earn_invitations` بتفضل زي ما هي (مفيش حذف)؛ المبالغ غير المصروفة ما بتتصرفش لحد ما الميزة ترجع.

## محتاج تطوير
- `chargeId = 0`: 3 مواقع شحن inline في `ChargeRepoService` (:113, :164, :824) بتنادي من غير id فمفيش حماية تكرار ولا replay؛ لو فشلت بعد الـcommit العمولة بتضيع (`AfterCommit::guarded`). الحل: مستمع `CoinsRecharged` بـ`claim_key`. أولوية متوسطة.
- قفل `User` في `extract` (ترتيب القفل بيمنع deadlock مع حجز العمولة): مغطّى بتست عمليتين في `InvitationMoneyRaceTest` (الـextract بيتمسك 400ms بعد قفل الصفوف والحجز بيبدأ لما الـextract يقول إنه ماسكها، فالحجز بيقابل الأقفال كل جولة؛ من غير القفل بيطلع 1213) وبتست عملية واحدة بترمي 1213 على أول قراية وتتأكد إن الدفع مرة واحدة (من غير `DatabaseTransactions` لأن الترانزاكشن المتداخلة ما بتتعادش). `InvitationClaimRaceTest` بيغطي `extract` مرتين و`redeem`. (بونص المدعو واختباراته راحوا مع المكافأة في 1.3.0.)
- `extract` بيحمّل ويقفل كل صفوف الداعي المفتوحة (`->get()` من غير حد): داعي بآلاف الصفوف = ترانزاكشن طويلة بتأخّر حجز عمولاته. تقييده بـ`limit` بيغيّر معنى `extractable_now` على الشاشة، فمحتاج قرار قبل ما يتعمل.
- قرارات منتج مفتوحة من مراجعة الفلوس (مريم 11-04، مش عيوب كود): مستخدم من غير `device_token` بيتخطى فحص «جهاز استعمله حساب تاني» (من 1.3.0 ده بيفتح بس العمولة على شحن حسابه، مش كوينز مجانية)؛ الداعي اللي الأدمن قفل كوده (`show_invite_code = 0`) لسه بيستقبل مدعوين (بس مابياخدش عمولة: `book` بيرفض)؛ دعوة متبادلة (A يدعو B وB يدعو A) مسموحة؛ صف أكبر من حد السحب بيوقف اللي وراه في نفس الطلب (`break`).
- فورم الإعدادات بيقبل لحد 1,000,000,000 كوين في حد السحب ولحد 36,500 يوم (`decimal(12,2)` في `amount` ما بيشيلش أكتر من 9,999,999,999.99)؛ `wholeCoins` بيرجّع صفر لسالب أو لرقم أكبر من 9e15 (كان بيلفّ لسالب)؛ و`extractable_now` بيتحسب بنفس حلقة `extract` (`fitUnderLimit`) فصف أكبر من الحد بيوقف اللي وراه على الشاشة كمان؛ و`total_earned`/`day_earned` `FLOOR` لكل صف وبيعدّوا العمولة والصفوف المصروفة بس (صف مكافأة قديم لسه مفتوح مش «مكسوب»).
- صفوف قديمة بكسور (`amount` decimal(12,2) من الفورم القديم اللي كان بيقبل 0.5 و2.5): من 1.2.43 `extract` بيدفع `floor` لكل صف وبيقفلوه، والشاشة بتعرض نفس الأرقام، والإعدادات اللي اتخزنت بكسر بتتقرا `floor` وبتظهر `floor` في الفورم (بتتصلّح لما الأدمن يحفظ الصفحة)، فمفيش حاجة لازمة على السيرفرات. تنضيف اختياري لمرة واحدة (سكربت مش ميجريشن، سليم هو اللي يشغّله بعد ما يعدّ بـSELECT بمهلة `SET SESSION max_statement_time=10;` على MariaDB أو `max_execution_time` على MySQL): `SELECT COUNT(*), SUM(amount) FROM user_earn_invitations WHERE is_claimed = 0 AND amount <> FLOOR(amount);` وبعدها `UPDATE user_earn_invitations SET amount = FLOOR(amount) WHERE is_claimed = 0 AND amount <> FLOOR(amount);` (من غير DROP ولا حذف، والصفوف المقفولة ما بتتلمسش).
- بلا `UNIQUE(invited_id)` على `user_code_invitations`: الحماية الآن قفل صف المدعو في `users`. الإضافة بعد فحص التكرار على العملاء.
- `getSettingCash('invite_code')` في `InvitationController::isStopInvitationValid` مفتاح ميت (الكارت c01).

## مراجع
- #922 (الميزة)، #572 (الحسبة)، #877 (المجلس).
- مراجعات: عمر (تغطية)، مريم وآدم (فلوس عدائية): يندمج، 10-11. الديون أعلاه مقبولة منهم صراحة.

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `invite_code.stopped` (MyDataResource / AppSettingResource (the setting that hides the invitation code, 1 = stopped; 0 without the feature))
