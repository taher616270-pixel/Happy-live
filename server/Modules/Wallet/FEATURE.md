# المحفظة («محفظتي» / «الكوينز»)

## بتعمل إيه
- **العملة الذهبية (الكوين) كلها**: رصيد كل مستخدم (`users.coin_balance`) ودفتر كل حركة عليه (`user_coin_logs`) والبوابة الوحيدة اللي بتغيّرهم (`CoinCredit` و`CoinDebit` و`CoinReclaim`، بمفتاح عدم تكرار لكل حركة).
- في التطبيق: شاشة «الكوينز»/«المحفظة» (الرصيد، صفوف الشحن، تاب الأرباح اللي الميزات بتضيفه)، وزرار «سجل» بيفتح قايمة بكل حركة كوين على المستخدم نفسه (`GET api/coins-log`، 15 سطر في الصفحة، بحث بنوع الحركة أو اسم العنصر)، وتقارير الكوين (`coin-reports`, `event-coin-reports`)، و`SpendGuard` (نافذة «السعر والرصيد والباقي» قبل أي صرف).
- في اللوحة: «محفظة التطبيق» (محافظ الشركة وتحويل بينها)، حركات المحافظ، أرصدة المستخدمين وتصحيحها بسبب وسقف، تقرير الشحنات (الفواتير) وتقارير الكوين، قسم الفاينانس في الداشبورد، تجميد المحفظة، وزرار تفعيل/إيقاف تحويل الأرباح في قوايم المستخدمين. أزرار التصدير موجودة على السجلات بس (حركات المحافظ الأساسية، حركات المحافظ، تقارير الكوين).

## إيه اللي جواها وإيه اللي اتفصل عنها (قرار المالك 11-10)
الذهب **والدولار** في المحفظة، والفضة اتشالت بقرار المالك (11-03)، والماس تبع الوكالات. الحالة الفعلية:
- **الدولارات:** جزء من المحفظة من 1.15.0 (كانت إضافة `wallet_dollars`؛ صف مفتاحها القديم في `app_features` بيتقفل في الترقية وحالته القديمة محفوظة في `f_wallet__app_features_backup`، والدولار بقى بيفتح ويتقفل مع المحفظة): `users_wallets`, `wallet_logs`, `user_withdrawals`, `wallet_templates`, `wallet_fields`, `usd_transfers`، وشاشات السحب، و`api/wallets/*` (ما عدا الاستبدال).
- **الماس:** عند ميزة الوكالات (`Modules/AgencyApp`): `user_diamond_logs`, `monthly_diamond_receives`, `exchanges`, `exchange_logs`، واستبدال الماس بكوين (`exchange/*`)، وتاب الماس (`wallets/diamonds-statistic`). المحفظة بتسأل الوكالات بـ`diamonds.exchange_report` (تقرير الاستبدال) و`diamonds.log_admin_adjustment` (سطر دفتر الماس لتصحيح الأدمن).
- **ملك ميزات تانية وقاعد هنا:** كيان `CoinLog` (جدول `coin_logs` بتاع بوابات الدفع).

## بتعتمد على إيه
- الأساس: المستخدمين (`base:users@1`) فقط. أسماء الدول وأعلامها في عرض أطراف الشحنة بتيجي بسؤال `countries.names` من `personal_data` لو متركّبة (من غيرها الخانة فاضية).
- **الحاجات اللي بتبقى من ميزات تانية لو موجودة بس** (من غيرها الميزة بتشتغل): عمود `users.new_gift` (الهدايا: بيتزوّد مع كل إضافة كوين لو العمود موجود، ومن غيره الإضافة بتعدّي عادي).

## الربط بالبيس
- **راوت:** `GET api/coins-log` و`coin-reports` و`event-coin-reports` في `Routes/api.php` (الاستبدال عند الوكالات، وـ`api/wallets/*` للدولار في نفس الملف)، وراوتات اللوحة في `Routes/admin.php` و`panel_screens` في `feature.json`.
- **مفتاح التشغيل:** `app_features.wallet`. السيرفر مابيفحصش المفتاح في الراوت؛ التطبيق بيخفي الشاشة والزرار لما المفتاح يتقفل.
- **التطبيق:** الـport `CoinRecords` (في `core/base/coin_record.dart`): المحفظة بتسجّل مسار الشاشة (`Routes.coinsLogScreen`) فيه، وكارت الكوين بيرسم زرار «سجل» لما المسار موجود والمفتاح مفتوح.
- **نصوص التطبيق:** `Resources/i18n/app/ar.json` (والإنجليزي هو المفتاح نفسه).

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة:** أي ميزة بتحرّك كوين بتنادي `CoinCredit`/`CoinDebit` من هنا، وبتركّب المحفظة قبلها (`requires: wallet@^1`). اللي مش موجود مكتوب إنه مش موجود.


### مكان إصدار الكوينز
الكوينز اللي بتطلع من ميزة بتتسجّل في الدفتر بعمود `feature` = الميزة اللي مالكة النوع (الميزة الموقّعة الوحيدة اللي بتعلنه في `wallet_credit_types`)، وعمود `reason` = السبب اللي سمّته (النوع نفسه في `legacy_type`)، وعمود `actor_admin_id` = الأدمن اللي أصدرها لو اتبعت (`wallet.credit_coins` بياخده كوسيط اختياري ويرفض أدمن مش موجود في `admin_users` أو ممسوح soft). **«مكان الإصدار» هو خطوط الاتجاه credit** (المبلغ موجب على ساق المستخدم) مجمّعة بـ`feature`؛ الخصم (debit) بيتسجّل باسم الميزة برضو، فالتقرير بيفرّق بالاتجاه. نوع لأكتر من مالك أو من غير مالك بيتسجّل `feature=wallet` و`reason`=النوع.

### التثبيت والإزالة
- **تثبيت:** `php artisan feature:install wallet --apply` (من غير `--apply` بيعمل dry-run): بيعمل جداول الميزة وأعمدة `users` بتاعتها وصف المفتاح `app_features.wallet` (مقفول لحد `php artisan feature:open wallet`). على السيرفرات القديمة ميجريشن `2026_10_20_100000_open_the_wallet_switch_row` بتحط الصف **مفتوح**.
- **إزالة:** `php artisan feature:remove wallet --apply`. الرصيد والدفتر والجداول ما بيتمسحوش، بس الشحن والصرف بالكوين بيقفوا لأن البوابة بتروح معاها. ميزة بتحرّك كوين لازم تكون متشالة أو متعلنة `requires wallet`.
- **اعتمادها:** `base:users@1`. على التطبيق: سطر `wallet: {paths: [features/wallet]}` في `tools/features.yaml`.

### الـports (سيرفر)
- **اللي الميزة بتقدّمه للغير:** `CoinCredit` و`CoinDebit` و`CoinReclaim` ودفتر الكوين (تحت)؛ والسجل نقطة API للتطبيق.
- **اللي ميزتك تستخدمه (لازم المحفظة تكون متركّبة):**
  - **تدّي كوين:** `Modules\Wallet\Services\Ledger\CoinCredit::credit($user, $coins, UserCoinLogType::X, $itemName, $key)` أو `creditWithReceipt(...)` (بيرجّع `CreditReceipt` فيه `replayed`). الـ`$key` (حروف وأرقام و`: _ . | -` لحد 191) هو مفتاح عدم التكرار: نفس المفتاح مرتين = مفيش حركة تانية.
  - **تاخد كوين:** `Modules\Wallet\Services\Ledger\CoinDebit::charge($user, $amount, UserCoinLogType::X, $key, $itemName)` بيرجّع `DebitResult` (`balanceAfter`, `replayed`, `ledgerId`). لو الرصيد مش كفاية بيرمي `NotInfMoneyException` والمفتاح بيرجع متاح تاني. لو `replayed` = true ماتعملش السلعة تاني.
  - **ممنوع** `$user->coin_balance += ...` ولا `save()` على الرصيد ولا `UPDATE users SET coin_balance = coin_balance + ?` بإيدك. دول الاتنين بس اللي ذريّين وبيكتبوا سطر الدفتر مع الحركة.
  - لو الحركة محتاجة نوع جديد في الدفتر: ضيف حالة في `Modules\Wallet\Enum\UserCoinLogType` (في ملف المحفظة نفسها).

### الأحداث
- **اللي الميزة بتطلّعه:** `Modules\Wallet\Events\CoinsRecharged` بعد كل شحن.

### الداتا اللي تقدر تقراها
- `users.coin_balance` (الرصيد؛ `null` أو سالب يتعامل كصفر)، وسطور `user_coin_logs` (`user_id`, `type`, `amount`, `amount_before`, `item_name`, `idempotency_key`). **اقرا بس.**

### Slots (التطبيق)
- **اللي الميزة بتسجّله:** `CoinRecords.provide(Routes.coinsLogScreen, feature: 'wallet')`.
- **اللي تقدر تسجّله في شاشة العملات (أماكنها عند المحفظة):** `walletTopUpMethods` (صف «شحن» جديد، زي «الشحن من الوكالة») و`walletTabs` (تاب جنب الكوين والماس، زي «الأرباح»). بالتطبيق: `SpendGuard.confirm(...)` قبل أي صرف كوين (بيعرض السعر والرصيد والباقي)، و`CoinBalances.current` لقراية الرصيد.

### Slots (اللوحة)
- **`coin_report.tab`** (`PanelSlots::register('coin_report.tab', '<key>', '<owner>', ['label' => ..., 'grid' => fn, 'cards' => fn])`): تاب في شاشة تقرير الكوين (`CoinReportController`). المكان بتاع المحفظة (شاشة التقرير فيها)، والميزة اللي عايزة تاب تسجّل فيه؛ من غير المحفظة مفيش شاشة والتسجيل مالوش أثر.

### مثال سيرفر: ميزة بتبيع حاجة بالكوين
```php
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Illuminate\Support\Facades\DB;

// المفتاح = العملية نفسها (المستخدم + السلعة + رقم الطلب): الريكوست المكرر مايخصمش مرتين
$key = "myfeature:buy:{$order->id}";
DB::transaction(function () use ($user, $order, $key) {
    $paid = CoinDebit::charge($user, $order->price, UserCoinLogType::MY_FEATURE, $key, $order->title);
    if ($paid->replayed) {
        return; // اتخصم قبل كده، السلعة اتعملت قبل كده
    }
    $order->deliver();
});
```
- لو الدفع فشل بـ`NotInfMoneyException` رجّع للتطبيق رفض واضح، والتطبيق بيعرض نافذة «ناقصك كذا» عن طريق `SpendGuard.reportFailure`.

### مثال تطبيق: صرف كوين من شاشتك
```dart
final approval = await SpendGuard.confirm(context, title: item.name, price: item.price);
if (approval == null) return; // المستخدم لغى أو راح يشحن
final res = await api.buy(item.id);
if (!res.ok) {
  await SpendGuard.reportFailure(price: approval.price, message: res.message, context: context);
}
```

### لو الميزة مش متركّبة (أو مقفولة)
- **السيرفر:** `GET api/coins-log` 404؛ الرصيد والدفتر والشحن والصرف زي ما هم.
- **التطبيق:** كارت الكوين من غير زرار «سجل»، ومسار `coinsLogScreen` مايتفتحش. ميزتك لازم تشتغل من غيرها: ماتفترضش إن الزرار موجود ولا إن سجل الكوين متاح.

### اعمل إضافة جوّه المحفظة
نقط التوسّع في المحفظة: دفتر الكوين (`CoinCredit`/`CoinDebit`)، وأماكن اللوحة (`coin_report.tab`، `finance.stat`، `dashboard.card`)، وأماكن التطبيق (`wallet.topup`، `wallet.tab`، `wallet.coin_section`). الإضافة بتبقى موديول مستقل بيعتمد عليها. المثال الحقيقي الوحيد دلوقتي: `Modules/Wallet` (عملة الفضة، نايمة).
- **`feature.json` بتاع الإضافة** (من `Modules/Wallet/feature.json`):
```json
{ "contract": "2.1", "slug": "my_addon", "kind": "addon", "parent": "wallet",
  "app_switch": "my_addon", "requires": ["base:users@1", "wallet@^1"],
  "namespace": "Modules\\MyAddon" }
```
  الإضافة بتتعرّف بـ`kind: addon` و`parent: wallet`، و`requires` لازم فيها `wallet@^1`. سطر `app_switch` بيعمل صف مفتاحها في `app_features` (مقفول عند التركيب).
- **الملفات اللي لازم تتعمل:** `Modules/<X>/{feature.json, module.json, FEATURE.md, CHANGELOG.md, Providers/<X>ServiceProvider.php}`، وميجريشن لصف المفتاح لو السيرفر قديم (`Database/Migrations/..._settle_the_..._rows`، insert-if-missing). الإضافة بتسجّل نفسها في الـprovider (`boot()`: `loadMigrationsFrom`، والراوت لو فيه، و`HandleActionRegistry::register(...)` للحذف العام في اللوحة) وفي `feature.json` (`slots.routes`، `slots.data.tables`، `slots.panel_permissions`، `slots.panel_screens`).
- **لو هتزوّد حركة كوين:** استخدم `CoinCredit`/`CoinDebit` (شوف فوق) بنوع دفتر جديد في `Modules\Wallet\Enum\UserCoinLogType`، ومفتاح عدم تكرار خاص بإضافتك. ماتكتبش على `users.coin_balance` بإيدك.
- **التطبيق:** سطر في `tools/features.yaml` بالشكل `my_addon: {enabled: true, paths: [features/my_addon], components: [], of: wallet}` (زي `groups: {... of: chats}`)، وموديول `FeatureModule` يتسجّل في `lib/src/app_modules.dart`. الإضافة تقدر تستورد من `features/wallet`، والمحفظة ماتستوردش منها.
- **التركيب والشيل:** `php artisan feature:install <slug> --apply` (من غير `--apply` dry-run، بيركّب الأم الأول لو ناقصة، والإضافة بتبدأ مقفولة) و`php artisan feature:open <slug>` و`php artisan feature:remove <slug> --apply`. شيل المحفظة وإضافاتها موجودة بيترفض على السيرفر إلا بـ`--cascade` (بيشيل الإضافات الأول). في التطبيق: `tools/apply_features.py`، وسطر `enabled: false` للمحفظة بيشيل إضافاتها (`of: wallet`) معاها.



### الصلاحيات والمنيو
- **إعدادات:** `app_features.wallet` (`status` 1 = مفتوح). فتحه: `php artisan feature:open wallet`.
- **صلاحيات اللوحة:** معلنة في `slots.panel_permissions` في `feature.json` (مثلًا `browse-coin-logs`)، وضبط الرصيد من اللوحة (`AdminBalanceAdjustment`) بسبب إلزامي وتأكيد للمبالغ الكبيرة.
- **المنيو:** ورقات المحفظة في قايمة اللوحة تتضاف من `panel_screens` عن طريق `BaseMenu::leaves`.

## الملفات
- باك: `Modules/Wallet/**`: `Services/Ledger/*` (CoinCredit/CoinDebit/CoinReclaim)، `Support/CoinBalance`، `Entities/UserCoinLog`، `Http/Controllers/Api/*`، `Admin/Controllers/*`، `Dashboard/FinanceCards`، `Database/Migrations`، `Resources/i18n/app/ar.json`.
- تطبيق: `lib/src/features/wallet/**` (الشاشة، البلوك، البيانات، `spend/`)، و`core/base/coin_record.dart` (الـport).
- جداول: `user_coin_logs`, `charges`, `charge_winners`, `exchanges`, `exchange_logs`, `coin_log_dispatch_claims`, `wallet_idempotency_keys`, `feature_settlements`.
- تستات: `Modules/Wallet/Tests/**`، وتست التطبيق `test/features/wallet/`. تستات الكوين بتشتغل على الأساس + المحفظة وحدهم (اللي محتاج وكالات أو هدايا أو بوابات دفع بيتخطى بسبب مكتوب).

## إزاي تتشال
1. `Wallet` false في `modules_statuses.json` أو `feature:remove wallet --apply`.
2. التطبيق: امسح `features/wallet` وسطرها من `tools/features.yaml`.

## محتاج تطوير
- `ExchangeService` (الماس إلى كوين، عند الوكالات دلوقتي) بيزوّد `users.coin_balance` في نفس الـ`UPDATE` الذري اللي بيخصم الماس، مش عن طريق `CoinCredit`.

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `wallet.credit_coins` (user أو id، مبلغ int موجب، سبب، مفتاح اختياري): بتضيف كوين لمحفظة المستخدم بسجل حركة في معاملة واحدة؛ الأسباب المسموحة قايمة مقفولة (`gift-ranking` و`level_interval`، في `CreditCoinsCall::REASONS`)، وأي مبلغ مش int موجب أو سبب برّه القايمة بيرمي `InvalidArgumentException`؛ المفتاح بيمنع الدفع مرتين لو العملية اتعادت. مستهلكها: الترتيب (الافتراضي عنده لو المحفظة مش متركّبة: ما يدفعش كوين)
- `wallet.record_usd_to_coin` (دافع `user` أو `agency`، رقم الدافع، الدولارات المخصومة نص عشري حتى 4 خانات، عدد الكوينز، السعر N نص، النسبة بنقاط أساس 1..10000، الوجهة `self|user|agent`، `refType`، `refId`): الجانب الدولاري من تحويل دولار المحفظة لكوينز؛ بيكتب عملية واحدة بالدفتر بوحدة usd وبتلات ساقات مجموعها صفر (الدافع، `burn:usd_to_coin` بقيمة الكوينز = coins ÷ N بتقطيع لتحت، `feature:convert_fee` بالفرق = إيراد محقق، وبيختفي لو الفرق صفر). **الكوينز ما بتتكتبش هنا:** المستدعي بيدخلها من `wallet.credit_coins` بسبب ساق `mint_dollar` ومفتاح `usd_to_coin:<kind>:<refType>:<refId>:coin` (النوع `user` أو `agency` أو النوع المسجّل؛ النوع في المفتاح دايمًا، و`refType` ما فيهوش `:`)، والمطابقة (`wallet-ledger:reconcile-dollars`) بتطلّع أي تحويل كوينزه ما وصلتش أو وصلت برقم تاني. نفس `(refType, refId)` = نفس العملية بلا كتابة لو الدولار والكوينز والوجهة نفسهم، وأي اختلاف = `IdempotencyKeyConflict`. بيرفض: دافع من غير محفظة دولار، نسبة فوق 100%، أو كوينز أكتر من usd × N × النسبة (خصم مش بونص). `refType` حروف صغيرة وأرقام وشرطة سفلية حتى 32؛ المستخدمين المعروفين: بوابات الدفع `charge_self|charge_user|charge_agent`، وكالة المضيفين `host_agency_charge`، BD `bd_to_user|bd_to_agent`. في وضع shadow الخطأ بيتسجّل والتحويل بيكمّل، والـdeadlock بيترمي في كل الأوضاع (المستدعي يعيد). **لسه ماحدش موصّله** (أصحاب الميزات اللي بتحوّل دولار لكوينز).
- `wallet.record_withdrawal` (رقم الطلب، رقم صاحب الطلب، مفتاح نوع السحب، `pricedByCoin` bool، المبلغ الخام نص، `payout` بالدولار نص بخانتين، الرسوم، الصافي، السعر، رقم الأدمن أو null): سطر الدفتر لسحب اتوافق عليه (الدولارات بتطلع من التطبيق للأبد). هو `WithdrawalLedger::approved` بنفس ترتيب الأرغيومنتس، والإجابة رقم المجموعة (null لو الدفتر مقفول أو فشل الكتابة في shadow). بيتنادى بـ`FeatureCalls::require` (دفعة اتقرّرت ومتكتبتش خسارة مش default)، والمحرّك اللي بيسحب ما بيسمّيش أي كلاس من المحفظة. القواعد: `payout = net + fee`، وسحب الكوين دايمًا رقم صحيح وبسعر الكوين الواحد.
- **أوعية الدولار حسب النوع (السجل في البيس `App\Support\Money\DollarPots`، واسم المحفظة `Modules\Wallet\Support\DollarPots` هو نفس الكلاس (`class_alias`، مش وراثة)):** المحفظة بتسجّل `user` (محفظة المستخدم) و`agency` (محفظة الوكالة) بنفسها وقت التشغيل (`WalletOwnPots::register` عن طريق `DollarPots::registrar`، والسجل بيرجّعهم بعد `flush`)، والاتنين محجوزين للمالك `wallet` أيًا كان ترتيب تشغيل الـproviders: أي مالك تاني ياخد `user` أو `agency` = `InvalidArgumentException`. نفس الحكاية لـ`NotInfMoneyException` و`WithdrawalWindow` (اسم المحفظة هو نفس كلاس البيس، فالـcatch بأي اسم بيمسك الرمي بالاسم التاني). أي نوع تاني ميزة تسجّله بدالة قفل واحدة: `DollarPots::register('<kind>', fn (int $id): bool => ...)` (حروف صغيرة، حتى 12): الدالة بتقفل صفوف الوعاء بترتيب ثابت جوه ترانزكشن المستدعي وبترجّع `true` لو الوعاء موجود. المحفظة ما بتعرفش اسم الميزة ولا جدولها، والنوع اللي محدش سجّله ملوش وعاء. `wallet.record_usd_to_coin` بتقبل أي نوع ليه وعاء، وبتقفله الأول، وساقها بتتكتب على الحساب بنوعه (`account_kind`) ورقمه (`account_ref`) من غير `user_id`.
- **`wallet.record_forfeit` (حذف حساب فيه رصيد):** بيتنادى جوه ترانزكشن الحذف، ولازم النداء يجي من كلاس جوه موديول الميزة نفسها مباشرةً (الـbacktrace بيقرا أول كلاس نادى `FeatureCalls::call`؛ كلاس من الأساس أو من ميزة تانية أو closure برّه موديول، يتم رفضه، والميزة اللي بتنادي هي اللي في المفتاح `forfeit:<user>:<feature>:<thing>` ومايتدّعاش). قيمة الماس بالدولار بتتسجّل على حساب نظام منفصل (`burn:forfeit_diamonds`) مش على دولار المستخدم، فتقرير `wallet-ledger:reconcile-dollars` يفضل clean، وسطر الربح بالقيمة موجود (`burn_forfeit`، وحدة usd).
- `wallet.coin_balance` (user أو id): الكوين اللي معاه دلوقتي، int.
- `wallet.charge_coins` (user أو id، مبلغ int موجب، سبب، مفتاح إجباري، اسم عنصر اختياري): بتخصم من المحفظة بسطر دفتر في معاملة المتصل (بقفل الصف ومفتاح عدم التكرار)؛ بترجّع `['balance','ledger_id','replayed']`، أو `null` لو الرصيد ناقص من غير ما تكتب حاجة؛ السبب من قايمة مقفولة (`packs` و`special_id_purchase` و`vip` في `ChargeCoinsCall::REASONS`) وأي قيمة غلط بترمي `InvalidArgumentException`. مستهلكها: المتجر والحقيبة (من غيرها: مفيش دفع).
- `wallet.insufficient_response` (المطلوب، المتاح): رد الـ407 الموحد «رصيد ناقص» (`InsufficientBalance::response`).
- `wallet.recent_logs` (the dashboard's financeTables / ajaxWalletLogs (latest wallet rows of an account's scope; [] without it)): بتجاوب عليها المحفظة نفسها (الدولار)

### أماكن بتسجّلها الميزة في عقد الميزات

- `ManifestSlots` «ledger_accounts»: مفتاح `slots.ledger_accounts` في `feature.json` (حساب بصيغة `pool.<slug>.<name>`) والمحفظة هي اللي تتحقق من شكله (`SettlementHooks`).
- `RemovalChecks` «wallet»: `feature:remove` بيرفض إزالة ميزة معلنة حسابات وفيها رصيد لسه ما اتسوّاش؛ والتجميد بيتسجّل بـ`feature:settle-and-freeze` وجدول `feature_settlements` (ميجريشن المحفظة).
