# بوابات الدفع (payment_gateways)

## بتعمل إيه
- **باقات الكوين:** الأدمن بيعرّف الباقات لكل بوابة (`payment_coins` = البوابة و`coins` = الباقة)، باقات للمستخدم (`package_type = user`) وباقات لوكيل الشحن (`shipping_agency`). شاشات اللوحة: «Recharge Center» (`payment-coins`) و`shipping-agency-payment-coins` و`coins/{gateway}`.
- **بداية الشراء:** `GET api/coins/payment` بيرجّع البوابات المفتوحة بباقاتها، و`POST api/coins/buyCoins` بيكتب طلب `coin_logs` معلّق (`status = 0`) ويسأل سواق البوابة (`GatewayRegistry`) يبدأ الدفع ويرجّع رابطه. بوابة مالهاش سواق متركّب، أو مفتاحها (`appFeatureEnable`) مقفول، مفيش طلب بيتكتب لها (رد `un supported payment gateway` 400).
- **تسوية الشراء (فلوس):** `Traits/PaymentTrait` هي الخطوة الواحدة اللي كل البوابات بتسلّم بيها: claim على `coin_logs.trx` الفريد (أو قفل صف الطلب وقراية حالته تحته)، وبعدين `CoinCredit::credit(PAYMENT, key = "gateway:<رقم الطلب>")` (زيادة ذرية على `users.coin_balance` + سطر الدفتر + حدث `CoinsRecharged` بعد الـcommit)، ومستوى الشحن، وتقدّم أوسمة الشحن. الطلب الواحد = سطر دفتر واحد مهما اتسلّم كام مرة. طلب بصفر كوين مابيتعلّمش مدفوع (بيفضل معلّق ويتسجّل `critical`).
- **إعدادات البوابات:** أسرار (مفاتيح، webhook secrets) ومفاتيح التفعيل `is_<type>_active` في `settings`؛ `GatewaySettingsRule` (قاعدة `SettingsGuard` اسمها `payment_gateways`) بتمنع تفعيل بوابة من غير أسرارها، وبتحمي الأسرار من المسح بكتابة فاضية. أسماء الأسرار مكتوبة في `GatewaySecrets::KEYS` على قصد: بوابة اتشالت بيفضل سرّها سرّ.
- **تقارير الشراء للتطبيق:** `GET api/coins/list` (الرصيد وباقات المستخدم) (تقارير الشراء القديمة `user-report` و`shipping-agency-report` اتشالت 11-11).
- **الاستردادات (قرار المالك 11-21 لـGoogle Play و11-25 لكل البوابات):** لو شراء اتسلّمت كوينزه ورجّعت البوابة أو البنك الفلوس (refund أو chargeback أو dispute) **مفيش أي خصم أوتوماتيك والرصيد والدفتر والطلب مايتلمسوش**. الاسترداد بيتسجّل مرة واحدة في صفحة «Payment refunds» (`payment-refunds`، الصلاحية `payment_gateways.browse-refunds`) والأدمن بيتبعتله إشعار `payment_gateways.refund_recorded`، والأدمن هو اللي يتصرف (غالبًا يبلوك الحساب). الكاتب الوحيد `Services/PaymentRefunds::record`، والجدول `f_payment_gateways__refunds` (سطر لكل بوابة ومرجع وطلب، فنفس الحدث لو اتكرر مايتسجّلش مرتين). اللي بيبعت حدث استرداد: Stripe (`charge.refunded`, `charge.dispute.created`)، PayPal (`PAYMENT.CAPTURE.REFUNDED/REVERSED`)، NowPayments (IPN بحالة `refunded` أو `failed` بعد التسليم)، Google Play (إشعار فوري + فحص كل ساعة). **OPay وCashFree وCodapay مالهمش حدث استرداد بيوصلنا** فمفيش اللي يتسجّل لهم. صفّ Google القديم اتنسخ بميجريشن `2026_11_25_110000` (الجدول القديم فضل زي ما هو).
- **أزرار الشحن اليدوي والإنقاص في لوحة المستخدمين** (`UsersChargeAction`, `ChargeAction2`): بتتسجّل من هنا في `HandleActionRegistry` وفي عمود `charge` بجدول المستخدمين. الشحن الداخلي مؤجّل بقرار المالك: الأزرار زي ما هي.
- **شاشات الشحن وفورم تعديل البوابة (اتنقلت من البيس 10-22؛ تاب «الدفع» اتشال من الإعدادات 11-08):** `Admin/Controllers/{ChargesDetails,ChargeValue,ChargesSetting,UsersCharge,UserChargeHistory}Controller` وعرض `charges_settings`، وتاب «Payment» (`Resources/views/settings/payment.blade.php`) بيتسجّل في فتحة `settings.section` (المفتاح `payment`). صلاحيات فئة `charge system` معلنة في `feature.json`.

## إضافاتها (كل بوابة إضافة، `parent: payment_gateways`)
| الإضافة (slug) | الموديول | بتعمل إيه | تفعيلها |
|---|---|---|---|
| `payment_stripe` | `Modules/PaymentStripe` | رابط الدفع (`GET stripe-pay`، `POST coins/buyCoins` بنوع `strip`) + webhook موقّع + صفحات الرجوع | `is_strip_active` + المفتاح + `stripe_webhook_secret` |
| `payment_google_play` | `Modules/PaymentGooglePlay` | `POST google-pay-purchased`: التحقق من الشراء عند الـverifier ثم التسليم | `is_google_pay_active` |
| `payment_paypal` | `Modules/PaymentPayPal` | لينك موقّع من `buyCoins` ← صفحة الدفع ← `paypal/create-order` ← الرجوع بيسلّم + webhook موقّع | `is_paypal_active` + `paypal_client_secret` |
| `payment_codapay` | `Modules/PaymentCodapay` | رابط الدفع من `buyCoins` (لو Codapay ما رجّعش رقم معاملة الطلب بيتعلّم فاشل والرد 502) + callback بـchecksum + صفحة نجاح بتتفتح برابط موقّع للطلب بس + صفحات الهبوط | `is_codapay_active` + `codapay_api_key` |
| `payment_opay` | `Modules/PaymentOpay` | رابط الـcashier من `buyCoins` + `GET payment-callback` (بيتحقق عند OPay بنداء موقّع ويسلّم مرة واحدة) + `POST payment-callback` (نداء OPay نفسه، شغّال حتى في وضع الصيانة) | `is_opay_active` + `opay_secret_key` |
| `payment_cashfree` | `Modules/PaymentCashFree` | رابط صفحة الدفع من `buyCoins` (سكربت CashFree الرسمي) + webhook موقّع + صفحة الرجوع | `is_cash_free_active` + `cashfree_secret_key` |
| `payment_nowpayments` | `Modules/PaymentNowPayments` | لينك موقّع من `buyCoins` ← صفحة اختيار العملة ← فاتورة NowPayments ← IPN موقّع بيسلّم مرة واحدة | `is_nowpayments_active` + `nowpayments_api_key` + `nowpayments_ipn_secret` |

**وكالة الشحن مش إضافة:** `Modules/ChargeAgency` اندمجت جوه `payment_gateways` في 2026-11-03 (قرار المالك)، ومفيش `charge_agency` في `feature.json` ولا مفتاح تشغيل له؛ كل راوتاتها تحت `appFeatureEnable:payment_gateways`. شرحها في قسم «وكالة الشحن» تحت.


## بتعتمد على إيه
المحفظة: `CoinCredit` (زيادة الرصيد + الدفتر + `CoinsRecharged`)، `CoinLogOwners` (مشتري غير المستخدم: وكالة الشحن بتسجّل نفسها)، `ChargeTotal::add` (مجموع الشحن، وبعده الحدث user.charge_added)، `ChargeAchievementProgress` (port الأوسمة)، `SettingsGuard` و`SettingsService`، `AppFeatureService` (مفاتيح الإضافات). `base:users@1`.

## الربط بالبيس
- **راوتات (`Routes/api.php` لكل موديول):** الأساس بس `coins/list` و`coins/buyCoins` و`coins/payment`؛ كل إضافة بتركّب راوتاتها. `buyCoins` و`payment` تحت `appFeatureEnable:payment_gateways`، وكل مسار «يبدأ شراء» تحت مفتاح إضافته؛ **مسارات الـwebhook والـcallback برّه المفتاح عمدًا** (دفعة في الطريق لازم تتسلّم حتى لو المالك قفل المفتاح).
- **الـport بين الميزة وإضافاتها:** `Contracts/PaymentGatewayDriver` (+ `Support/GatewayDriver` بقيم افتراضية) و`Services/GatewayRegistry`. كل إضافة بتسجّل سوّاقها من provider بتاعها: `$this->app->extend(GatewayRegistry::class, fn ($r) => $r->register(new XDriver()))`. السواق بيقول: النوع (`payment_coins.type`)، الإضافة، قيم `coin_logs.method` اللي بيكتبها (callback بتسلّم طلباتها بس)، هل يتعرض دلوقتي، يبدأ الشراء إزاي، الأسرار المطلوبة لفتحه، وإعداده من `settings`.
- **إعدادات التشغيل:** كل سواق بيبني مجموعة الـconfig بتاعته (`stripe.*`, `paypal.*`, `codapay.*`, `googlePay.*`, `nafezly-payments.*`, `payment.cashfree.*`) ومفتاح `is_<type>_active` من `settings` مرة واحدة بعد ما كل الـproviders تقوم (`applyGatewayConfig`). ملفات الـconfig الافتراضية جوه الإضافات (`Config/`).
- **ports اللي في البيس وفضلت مربوطة:** `CoinPackageCatalog` (البيس بيسأل عن أنواع البوابات وعناوينها لتقارير الشحن وتبويب الدفع في الإعدادات؛ من غير الميزة `NullCoinPackageCatalog`)، `SettingsGuardRule`، `CoinLogOwners`، `HandleActionRegistry`، `UserGridColumns`، `FeatureCalls` (`gateways.connected_withdraw_methods`)، و`App\Support\MaintenanceExcept` (كل إضافة بتضيف URI الـcallback بتاعها).
- **اللوحة (feature.json):** `panel_screens`: مركز الشحن (`payment-coins`, `shipping-agency-payment-coins`, `coins`) وشاشات الشحن والطلبات المحجوزة وطلبات الوكالة (قايمتها الكاملة في `feature.json`)؛ `panel_menu`: «Charging ← Recharge Center»؛ الصلاحيات في «الإعدادات والصلاحيات والمنيو» تحت. ميجريشن `2026_10_20_100000` بتسجّل الصفوف الموجودة على السيرفرات القديمة كصفوف الميزة (تسجيل بس). تبويب «Payment» في الإعدادات (`settings/payment_credential`) فضل في البيس ورسم حقول كل بوابة بيجيلها من الإضافة (`admin.settings.partial_payments.<type>`).
- **الجداول:** `coins`, `payment_coins`, `user_coin_payments` (ملك الميزة، ميجريشنها جوه الموديول: `feature:move-migrations`). `coin_logs` ملك المحفظة (سجل الطلب). `payment_gateways` و`user_payment_gateways` (طرق دفع الوكيل) في ميجريشن البيس لأن `earning_withdrawal_requests` بتشير لها بمفتاح أجنبي، ووكالة الشحن (جزء من الميزة نفسها) بتقراها.
- **`f_payment_gateways__held_order_log`:** سجل دائم لكل ضغطة «سلّم» على طلب محجوز (`coin_log_id`, `admin_id`, `coins`, `result` = `ok` / `already_released` / `failed`, `reason`, `created_at`)؛ بيتكتب في نفس الترانزاكشن والقفل بتوع التسليم، وبعد الـcommit صاحب الطلب بيوصله إشعار `payment_gateways.held_order_delivered` إن طلبه كان محجوز ووصل.
- **`f_payment_gateways__refunds`:** سجل الاستردادات (راجع «الاستردادات» فوق): `gateway`, `reference`, `event`, `order_id`, `coin_log_id`, `user_id`, `coins`, `usd`, `balance_at_record`, `received_by` (`webhook` / `rtdn` / `poll`)، و`confirmed_at` (إشعار Google الفوري مش مؤكد لحد ما فحص Google نفسه يشوفه).
- **جداول إضافات:** `nowpayments_orders` ملك `payment_nowpayments`.

## الملفات
`Modules/PaymentGateways/**`: `Contracts`, `Support` (`GatewayDriver`, `GatewaySecrets`, `GatewaySettingsRule`, `EloquentCoinPackageCatalog`), `Services` (`CoinService`, `GatewayRegistry`), `Traits/PaymentTrait`, `Http` (`Controllers/Api/CoinController`, `Resources`, `Concerns/CreditsPaidOrders`), `Repositories`, `Admin/Controllers`, `Entities/UserCoinPayment`, `Enums/UserPaymentStatus`, `Database` (ميجريشن + `Seeders/PaymentGatewaysSeeder`), `Providers`, `Routes`.
نماذج `App\Models\{Coin, PaymentCoin, PaymentGateway}` فضلت في `app/Models` (مشتركة: `CoinLog::coin` والسحب بيقراوها).
تستات: `Modules/PaymentGateways/Tests/Feature/**` (منها `PaymentGatewaysFeatureTest` للتركيب والإزالة، و`PaymentPathsIdempotencyTest`)، وتستات كل إضافة جوه `Modules/Payment*/Tests`.
تطبيق: `lib/src/features/payment_gateways` (شاشات وكالة الشحن فيه كمان؛ فولدر `charge_agency` اندمج فيه) + `payment_google_play`.

## إزاي تتشال
1. `php artisan feature:remove payment_gateways --apply`: بيرفض لو فيه إضافة متركّبة لسه (شيل الإضافات الأول) أو طلبات معلّقة، وبيقفل مفتاح `payment_gateways`.
2. الراوتات والمنيو والشاشات والأزرار بتختفي. الجداول والطلبات والدفتر بتفضل زي ما هي.
3. **كوين ما اتسلّمش:** طلب معلّق وقت الإزالة مابيتسلّمش بعد ما callback بتاعه يوقف. اقفل المفتاح وسيب الإضافة لحد ما المعلّقات تخلص.

## اللي لسه برّه الميزة (وليه)
- `App\Models\{Coin, PaymentCoin, PaymentGateway}`: مشتركة (راجع فوق).
- شاشات الشحن الداخلي (`charges`, `charge_values`, `charges-settings`, `charges-details`, تقارير الشحن، بوابات الإقليم والدولة): الشحن الداخلي مؤجّل بقرار المالك، وده جزء من المحفظة والمناصب.
- ميجريشن `2025_08_13_105827_add_user_type_to_user_coin_logs_and_package_type_to_payment_coins` فضلت في البيس: بتضيف `user_type` لجدولين ملك المحفظة و`package_type` لـ`payment_coins` معًا، والـinventory بيمنع تعديل ميجريشن اتنفّذت. تركيب جديد من غير الميزة هيقع في الخطوة دي (الجدول مش موجود)؛ الميزة بتتركّب دايمًا مع البيس.
- مفيش `panel_screens` معلّمة `legacy: true` في `feature.json` دلوقتي (شاشة `payment-gateways` القديمة اتشالت في 1.2.1).
- مسار نجاح Stripe في المتصفح (`GET payment/payment-success?p_method=strip`) والـwebhook الموقّع بيسلّموا بنفس الخطوة المقفولة (`webhookPayment`: سطر دفتر بمفتاح `gateway:<order>`، مستوى شحن، وسام، حدث `CoinsRecharged`)، وبيتحقق الاتنين إن السنتات والعملة اللي بلّغ بيها Stripe هي `paid_usd` بتاع الطلب بالدولار (`StripeService::paidMatches`) قبل أي تسليم (GW-D3 اتصلح، `StripePaidAmountTest`).

## للمطورين
**الخلاصة:** بوابة دفع = إضافة (`kind: addon`, `parent: payment_gateways`) فيها **سواق واحد** بتسجّله في `GatewayRegistry`، وراوتاتها، وlayout قسمها في إعدادات اللوحة. ما بتنادّيش أي كلاس جوه `Modules/PaymentGateways` غير العقد والأدوات اللي تحت.

### 1) استخدم الميزة من ميزتك
ميزة تانية (تقرير شحن، لوحة، وسام) **ما بتناديش أي كلاس جوّه `Modules/PaymentGateways`**؛ بتسأل البورت اللي في البيس:
- `Modules\PaymentGateways\Support\CoinPackageCatalog` (الميزة بتربطه من provider بتاعها): `types()` أنواع البوابات (مرتّبة، سطر لكل صف)، `titles()` (`type => title`)، `gatewayRows()`، `typeOf($id)`، `setStatus($id, $status)`. من غير الميزة `NullCoinPackageCatalog`: صفر أنواع وصفر عناوين ومفيش حاجة تتغيّر.
- للإضافات بس (مش للميزات التانية): `Modules\PaymentGateways\Services\GatewayRegistry` (`register`, `find`, `open`, `all`) و`Traits\PaymentTrait` (`makePayment`, `webhookPayment`).
```php
$titles = app(\Modules\PaymentGateways\Support\CoinPackageCatalog::class)->titles();   // ['strip' => 'Stripe', ...] أو [] لو الميزة مش متركّبة
$label = $titles[$coinLog->method] ?? $coinLog->method;
```
في التطبيق (Dart): `paymentGatewayHandlerFor(String? type)` من `lib/src/features/payment_gateways/gateway_handlers.dart` بترجّع معالج البوابة المفتوح أو `null` (وقتها الشراء بالرابط العام من `coins/buyCoins`).

### 2) الأحداث والأماكن (events / slots)
- **اللي الميزة بتطلّعه:** `Modules\Wallet\Events\CoinsRecharged(userId, amount, type, source, ledgerId, idempotencyKey, balanceAfter)`، وبيطلعه `CoinCredit` (مش كود الميزة مباشرة) بـ`source = 'gateway'` لشراء البوابات، **بعد الـcommit**، ومش بيطلع لتسليم متكرر بنفس المفتاح. أي مستمع يبني الـidempotency بتاعه على `ledgerId`. **اللي بتسمعه:** مفيش.
- **أماكن السيرفر/اللوحة:** مفيش slot عام للغير؛ الميزة بتسجّل أزرار الشحن في `HandleActionRegistry` وعمود `charge` في `UserGridColumns`، والإضافة بتسجّل سواقها في `GatewayRegistry` (ده مكان التوسّع).

### 3) اعمل إضافة جوّه الميزة دي (بوابة دفع)
- **`feature.json` للإضافة:** `"kind": "addon"`, `"parent": "payment_gateways"`, `"requires": ["base:users@1", "payment_gateways@^1"]`, `"app_switch": "<slug>"` (مثال حقيقي: `Modules/PaymentStripe/feature.json`). في التطبيق: `of: payment_gateways` في `tools/features.yaml` (مثال `payment_google_play`) ومعاها `PaymentGatewayHandler` في `paymentGatewayHandlers` لو الشراء بيبدأ من متجر التليفون.
- **تركيب وشيل:** `php artisan feature:install <slug> --apply` ثم `php artisan feature:open <slug>`؛ `php artisan feature:remove <slug> --apply`؛ في التطبيق `tools/apply_features.py`.
- الملفات والمثال الكامل في «إضافة بوابة جديدة» تحت.

### التركيب والإزالة
- **تركيب:** `php artisan feature:install payment_gateways --apply` وبعدها كل إضافة (`feature:install payment_stripe --apply` ...)؛ بتتزرع مقفولة وتتفتح بـ`php artisan feature:open <slug>`.
- **إزالة:** `php artisan feature:remove <slug> --apply`. شيل الإضافات قبل الأم.

### إضافة بوابة جديدة (مثال: Acme)
1. موديول `Modules/PaymentAcme` فيه `feature.json` (`kind: addon`, `parent: payment_gateways`, `requires: ["base:users@1","payment_gateways@^1"]`) و`module.json` و`Providers/PaymentAcmeServiceProvider`.
2. سواق يمدّ `Modules\PaymentGateways\Support\GatewayDriver`:
```php
final class AcmeDriver extends GatewayDriver
{
    public function type(): string { return 'acme'; }              // payment_coins.type اللي الأدمن بيعرّفه
    public function addon(): string { return 'payment_acme'; }
    public function requiredSecrets(): array { return ['acme_api_key']; }   // لازم يكون كمان في GatewaySecrets::KEYS
    public function begin(Request $request, Coin $coin, CoinLog $order, Model $payer): mixed
    {
        return Common::apiResponse(1, 'ok', $this->linkFor($order), 200);   // أو null لو بوابتك بتبدأ من مكان تاني
    }
    public function settingsToConfig(array $settings): array { return ['acme' => ['key' => $settings['acme_api_key'] ?? ''], 'is_acme_active' => $settings['is_acme_active'] ?? 0]; }
}
```
3. في الـprovider: `$this->app->extend(GatewayRegistry::class, fn ($r) => $r->register(new AcmeDriver()));`
4. التسليم **كله** من `Traits/PaymentTrait` (`use PaymentTrait;` في الكنترولر): `makePayment($orderId, $coinId, $userId, type: 'acme')` لما البوابة بترجّع مرجع دفع فريد، أو `webhookPayment($orderLogId, method: 'acme')` لما callback بيشاور على طلب انكتب في `buyCoins`. ماتكتبش `increment('coin_balance')` ولا سطر دفتر بإيدك (حارس: `PaymentGatewaysFeatureTest::test_the_delivery_goes_through_the_one_coin_writer`).
5. callback بتاعك لازم يتحقق بنفسه (توقيع/checksum) ويرد non-2xx عند الفشل، وتضيفه لـ`App\Support\MaintenanceExcept::add('api/acme-callback')`.
6. حقول الإعدادات: `Resources/views/gateway_form/acme.blade.php` (والـprovider بيسجّل الـslot `payment_gateways.edit_form` بنوع البوابة).
7. اسم البوابة في قوائم التطبيق: اكتب اسم الشركة بحروفها في `lib/src/features/payment_gateways/gateway_company_names.dart` (`'acme': 'Acme'` في `byType`، المفتاح هو `type`). الاسم بيتعرض زي ما هو في كل اللغات ومش مفتاح ترجمة (الشركة بتكتب اسمها بشكل واحد)، والنوع اللي مش مكتوب هناك بيتعرض زي ما السيرفر بعته.

### الداتا اللي تقدر تقراها
- أنواع البوابات وعناوينها: `app(\Modules\PaymentGateways\Support\CoinPackageCatalog::class)` (`types()`, `titles()`)، مش جدول `payment_coins`. سجل الطلب: `coin_logs` (ملك المحفظة).

### Slots (التطبيق)
- راجع `lib/src/features/payment_gateways/gateway_handlers.dart`: إضافة التطبيق بتسجّل `PaymentGatewayHandler` (النوع + «جهّز المنتجات» + «اشتري») ومحفظة التطبيق بترسم قسم الباقات من slot `walletCoinSections`.

### 4) الإعدادات والصلاحيات والمنيو
- **الإعدادات (جدول `settings`، فورم تعديل البوابة في مركز الشحن (الـslot `payment_gateways.edit_form`)، مفيش تبويب دفع في الإعدادات العامة):** `is_<type>_active` لتشغيل كل بوابة، وأسرارها في `GatewaySecrets::KEYS` (`stripe_secret_key`, `stripe_webhook_secret`, `paypal_client_secret`, `cashfree_secret_key`, `opay_secret_key`, `codapay_api_key`...): ما بتتعرضش وما بتتمسحش بكتابة فاضية، وبوابة من غير أسرارها ما بتتفعّلش (`GatewaySettingsRule`). كل إضافة بتضيف حقولها (قسمها تحت/في FEATURE.md بتاعها). مفتاح الميزة `payment_gateways` (`appFeatureEnable:payment_gateways`) بيقفل عرض الباقات وبداية شراء جديد بس، ومش callback.
- **الصلاحيات (`panel_permissions` في `feature.json`، فئة «Payment gateways»، للـadmin):** `browse|create|edit|delete|show-payment-coin`، و`browse|create|edit|delete|show-shipping-agency-payment-coin`، و`browse|create|edit|delete|show-coins`.
- **المنيو:** «Charging» (`fa-credit-card`) ← «Recharge Center» (`uri: payment-coins`، الصلاحية `browse-payment-coin`). شاشات اللوحة: `payment-coins`, `shipping-agency-payment-coins`, `coins/{paymentGatwayId}`.

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `secrets.is_saved` (x-panel.secret-input (whether a stored secret exists; false without the feature))
- `payments.coin_package_types` (the wallet's reports: `['types' => [...], 'titles' => [type => title]]`; empty without the feature)
- `payments.is_charge_reseller` (`int $userId` = `users.id`; `true` when that charger sells coins on; the asker answers `false` without the feature)
- `payments.exclude_charge_resellers` (`list<int|string> $userIds`; the ids that are not resellers, duplicates and non-positive ids dropped, order kept; the asker keeps its own list without the feature)


## سجل التغييرات
- **1.10.177 (استردادات كل البوابات، 2026-11-25):** صفحة الاستردادات وجدولها وإشعارها وصلاحيتها انتقلت من إضافة Google Play للميزة دي، بعمود `gateway`؛ Stripe وPayPal وNowPayments بيسجّلوا فيها، ومفيش خصم أوتوماتيك.
- **1.10.176 (مراجعة الإضافات الخمس، 2026-11-25):** تصليحات مراجعة يوسف في Stripe وPayPal وOPay وCashFree وCodapay (تفاصيلها في CHANGELOG كل إضافة)، وتصليح الكلام القديم في الملف ده: وكالة الشحن مش إضافة (اندمجت 11-03)، وسطر طلبات سحب الوكيل المقطوع، وترتيب «للمطورين»، وسجل التغييرات.
- **1.10.103 → 1.10.175 (2026-11-14 → 2026-11-23، الملخّص؛ التفاصيل نسخة نسخة في `CHANGELOG.md` جنب الملف ده):** (1) شحن الأدمن والإرسال بين المستخدمين على الدفتر (`CoinCredit/CoinDebit`)، ومفتاح الضغطة الواحدة `charge_key`، وإلغاء سبب الشحن (1.10.108 → 1.10.113)؛ (2) الأدمن يشحن وكالة الشحن مباشرة بصلاحية `add-coins-charge-agency` (1.10.114)، وطرق دفع الوكيل بالاسم والصورة (1.10.116)؛ (3) الأرقام الكبيرة 9e15 (1.10.118)، والطلب اللي يعدّي سقف الرصيد بيتحجز بدل ما يضيع وشاشة «الطلبات المحجوزة» (1.10.128 → 1.10.131)، وسجل دائم لتسليمها `f_payment_gateways__held_order_log` وإشعار المشتري (1.10.156)؛ (4) شحن رصيد الوكالة بتحويل يدوي يوافق عليه الأدمن وسحبها من إعدادات الوكالة (1.10.134 → 1.10.151)، وقرار الطلب بـ`UPDATE` واحد (1.10.148)؛ (5) كل محفظة تصرف من رصيدها بس (1.10.164)، وتصليحات يوسف لمدخلات `type` و`page` (1.10.165 → 1.10.169)، وبحث الوكيل عن الأرقام المميزة (1.10.172)؛ (6) شراء تجريبي من المتجر بيتسجّل `TEST_PURCHASE` ومش بيدخل مجاميع المبيعات (1.10.162، 1.10.163)؛ (7) ترجمات ونصوص التطبيق (1.10.173، 1.10.174).
- **1.10.102/1.10.104 (حذف وكالة الشحن، 2026-11-14):** حذف موديل `ShippingAgency` (`delete()` أو `forceDelete()`) بيشغّل مُصفّي وكالة الشحن في نفس الـtransaction، وكوينزها بتتسجّل ربح للتطبيق على حساب الوكالة؛ ولو المُصفّي رفض (سحب معلّق، المحفظة واقعة) الحذف ما بيحصلش. **حدّ معروف (issue مفتوح):** الـround ثابت = 1 (مفتاح السطر `forfeit:agency:<id>:1:...`)، فلو اتضاف restore لوكالة شحن بعد كده لازم ياخد round جديد قبل ما الوكالة تشيل كوينز تاني، وإلا الكوينز التانية هتتصفّر من غير سطر. حذف بـ`query()->delete()` أو SQL خام مش مغطّى.
- **1.0.3 (تنضيف 2026-10-21):** شاشتا الإدارة لبوابات الشحن (مركز الشحن لليوزر وبوابات وكلاء الشحن) كانتا نفس الكود دالة بدالة؛ بقت نسخة واحدة (`Concerns/PaymentCoinPackageScreen`) والكنترولرين فيهم الصلاحية والعنوان ونوع الباقة بس. السلوك زي ما هو.
- **1.0.0 (فصل 2026-10-20):** الميزة اتفصلت من البيس لـ`Modules/PaymentGateways` + 8 إضافات. الراوتات والـwebhooks والـconfig والمنيو والصلاحيات والجداول (ميجريشن) بقت جوّه الموديولات. `buyCoins` بقى بيسأل `GatewayRegistry` بدل ما يسمّي Stripe/Codapay. التسليم بقى بـ`CoinCredit` (زيادة ذرية + مفتاح فريد لكل طلب + حدث `CoinsRecharged`) بدل `increment('coin_balance')`. صفحة `GET /payment` (Hello World) ومسار `index` في OPay اتشالوا (كود ميت).

## وكالة الشحن (جزء من الميزة، قرار المالك 11-03: مش إضافة)
دمجت `Modules/ChargeAgency` هنا. بتشتغل بس لو الأساس الثلاثي (agencies وwallet_dollars وprofile) موجودين (مدرجين `optional` في `feature.json`)؛ الأسماء القديمة `ModulesChargeAgency*` بتفضل تشتغل عن طريق `Support/MovedClasses`. مزوّدها `Providers/ChargingAgentsServiceProvider`، وراوتاتها `Routes/{agency_api,admin,web,shipping_admin}.php`.



### بتعمل إيه
- **شحن الأدمن المباشر (أمر المالك 11-16، PG 1.10.114):** الأدمن يضيف أو يخصم من كوينز وكالة الشحن مباشرة جنب سلسلة المنطقة والدولة، بصلاحية مستقلة `payment_gateways.add-coins-charge-agency` (للأدمن بس؛ الدولة والمنطقة على `add-switch-coin-recharge` ومسارهم). القاعدة القديمة «الوكالة تُشحن عبر المناطق وليس مباشرة» اتشالت، والبورت `regions.direct_agency_charge_allowed` مابقاش المحرك يسأله.
- **«إضافة كوينز» لوكالة من اللوحة (`ChargeAction2`، أمر المالك 11-11: بلا أي حقل نصي):** الفورم فيه نوع الحركة والعدد وإيصال اختياري بس. التدقيق من الكود مش من الفورم: `ShippingAgencyCoinsEngine::panelChargeAgency` بيكتب على صف `charges` في نفس المعاملة `balance_after` و`actor_ip` و`actor_agent` و`actor_name` (أعمدة بميجريشن `2026_11_12_200000`، الجدول بلا تنضيف فبيعيش أكتر من سجل العمليات اللي 90 يوم)، والسقف (مليار كوين للحركة) جوه المحرك لأي مُنادي. أي خصم، أو إضافة فوق 10,000، من حد مش `*` بيبعت إشعار لوحة `payment_gateways.agency_coins_adjusted` (`Support/AgencyCoinsAudit`). **قيد معروف ومقبول دلوقتي:** الإشعار بيوصل لكل أدمن مفعّل نوع «تحذير» في إعدادات إشعاراته، مش للسوبر أدمن بس (واجهة `Notifier` للأدمن مفيهاش حصر بالدور)؛ التأكيد المزدوج والسقف اليومي لاحقًا. شراء الرصيد (`POST coins/buyCoins`) لوكالة مجمّدة بيرجّع 422 برسالة التجميد من غير طلب معلّق.
- **قراءات شاشات الشحن:** `GET api/search/charges` (مين نقدر نشحنله: مستخدم/وكيل/BD... حسب `type` و`q`، لوحة الأدمن أو مستخدم) (لوحة الأدمن بتناديه كمان: فلاتر الشحن في بروفايل وكالة الشحن). `GET api/users/charger_agency` اتشال 11-11 (مفيش نداء).
- **طرق دفع الوكيل:** `GET api/payment-gateway` (`select-payment-get-way` اتشال 11-11: مفيش نداء في 30 يوم).
- **اللوحة:** صفحة طرق الدفع `payment-gateways` وصفحة إعدادات وكيل الشحن `agency-setting-manger` (إضافة/تعديل/حذف طريقة دفع).
- **شاشات الشحن والتقارير (اتنقلت من البيس 10-22):** `Admin/Controllers/{Charge,ChargeReport,AdminRegionCharge,UserChargeReport}Controller` وبوابة الشاحن `ChargerControllers/{Home,Charge}Controller` وفيوهات `report/charge` و`report/usersCharge`. صلاحيات `coin-recharge` و`charger-reports` وباقي فئات «Charging Agencies» و«Internal Sales System» معلنة في `feature.json`.

### بتعتمد على إيه
`payment_gateways`، `App\Models\{User, PaymentGateway}`، `FilterChargeService` (جوّه الإضافة).

### الربط بالبيس
- **راوتات:** `Routes/api.php` كلها تحت `appFeatureEnable:payment_gateways`؛ `Routes/web.php` (5 راوتات CRUD لطرق الدفع داخل مجموعة الأدمن، أسماء `admin.*-payment-gateway`).
- **اللوحة (feature.json):** `panel_screens` (`agency-setting-manger` + preview) و`guard_paths` للـCRUD و`panel_permissions` (`agency-manger-setting`)؛ ميجريشن `2026_10_20_100000` بتسجّل الصفوف الموجودة.
- **مساعدات شاشات الشحن للوكيل:** `GET api/charge-country`، `POST api/agencies/search-agent`، `GET api/agencies/charge-agent-history` (`ChargeAgentLookupsController`)، وشاشات اللوحة `agent-earning-withdrawal-requests` (للقراية بس) و`agent-requests-history` و`charge-country` و`agency-country`. كيانات: `AgentEarningWithdrawalRequest` و`ChargeAgency` (من له حق الشحن) و`ChargeCountry`. المسار القديم لطلبات سحب الوكيل (`add-request` وقبول/رفض الطلب بـport السحب القديم) اتشال في 1.10.81 (قرار المالك 11-13)؛ وسحب الوكالة رجع جوه الميزة نفسها في 1.10.134 (قرار المالك 11-18) من غير إضافة Withdrawal، وشرحه في «سحب الوكالة» تحت.
- **شحن رصيد الوكالة:** تحويل يدوي يوافق عليه الأدمن، ومفيش كوين بينزل أوتوماتيك. `GET api/agencies/topup/methods` (صفوف `payment_coins` نوع `manual_transfer` و`package_type=shipping_agency`، بيانات التحويل في `description` كنص عادي)، `GET agencies/topup/methods/{id}/products` (الباقة + `discount_percent` + السعر بعد الخصم يتحسب وقت العرض)، `POST agencies/topup/requests` (الإيصال إجباري، لقطة سعر، حد المعلّق `agency_topup_max_pending` = 5)، `GET agencies/topup/requests`. الموافقة في `AgencyTopupService::decide`: قفل الطلب والوكالة، مرة واحدة، سقف 9e15، وسطر `charges` في نفس الـtransaction. `buyCoins` بيرفض أي باقة وكالة شحن.
- **سحب الوكالة:** `agencies/withdraw/overview|methods|quote|requests`؛ الكوينز ÷ N (سعر الكوين الواحد في المحفظة) ناقص عمولة الطريقة؛ الحجز في `agencies.pending_coins` عبر `ShippingAgencyCoinsEngine`؛ قبول الأدمن بيخصم الحجز ورفضه بيرجّعه (`AgencyWithdrawService::decide`). طرق السحب من إعدادات وكالة الشحن (شاشة `agency-withdraw-methods`) مش من إضافة Withdrawal. `ShippingAgencyWithdrawerKind` اتشال، وطلباته القديمة (`kind_key=shipping_agency`) اتنسخت بـ`2026_11_18_110000`.
- **رئيسية الوكالة:** `agencies/resolve?q=` (UID أو رقم وكالة أو الوكيل نفسه، المستخدم بالـUID فقط)، `agencies/stats?period=day|week|month`، `agencies/activity` (كل الحركات بفلاتر وcursor).
- **اللوحة:** شاشتا طلبات الشحن والسحب (موافقة/رفض بسبب) بصلاحيتي `payment_gateways.agency-topup-approve` و`agency-withdraw-approve`، وحد الطلبات المعلّقة في إعدادات الشحن.
- **من هو وكيل شحن:** port `Modules\PaymentGateways\Contracts\ChargeAgencyGrants` (`isGranted`, `grantedIds`, `grant`, `revoke`)؛ شاشات الوكالات والتصدير وشرط «الوكيل الموثّق» وظهور الألعاب بيسألوه بدل جدول `charge_agencies`. من غير الإضافة `NullChargeAgencyGrants`: محدش وكيل، والمنح بيترفض.
- **الجداول (ميجريشنها جوه الموديول):** `agent_earning_withdrawal_requests`, `charge_countries`, `charge_agencies`, `agency_countries`. علاقة `Country::chargeCountry` بتتسجّل من الـprovider.
- **تحذير معروف:** `agency_earning_transfers` مالهاش unique على (agency_id, month, year) فأول حركة في الشهر من عمليتين في نفس اللحظة ممكن تعمل صفين (الحركات اللي بعدها ذرية). التصليح ميجريشن عند صاحب الجدول (الشامي).
- **علاقة المستخدم:** `User::paymentGateways` بتتسجّل من الـprovider (`resolveRelationUsing`).
- **الجداول:** `payment_gateways` و`user_payment_gateways` **في ميجريشن البيس** (الإضافة بتقراها) لأن `earning_withdrawal_requests` بتشير لـ`payment_gateways` بمفتاح أجنبي.

### الملفات
`Modules/PaymentGateways/**`: `Http/Controllers/Api/{ChargeAgentsController, PaymentGetWayController}`, `Services/{FilterChargeService, PaymentGatewayService}`, `Repositories/PaymentGatewayRepository`, `Admin/Controllers/ManagerSettingController`, `Resources/views/managerSetting`, `Providers`, `Routes`.
تطبيق: `lib/src/features/payment_gateways`.

### إزاي تتشال
(بتتشال مع الميزة): الراوتات والصفحات تختفي وعلاقة `paymentGateways` تتشال. أي رصيد وكيل (`agencies.coins`) وطرق دفع الوكلاء وطلبات الشحن فاضلة. الأرصدة عند الوكلاء (`users.di`) محتاجة قرار جون قبل أي تفكير في الإزالة على عميل عنده وكلاء.

### للمطورين
**الخلاصة:** بتقدّم للغير **قراءتين فقط** (قايمة الوكلاء ومين يتشحن له)، والباقي شاشات لوحة. ميزة تانية محتاجة تعرف الوكيل تسأل البورتات اللي في البيس (`App\Contracts`)، مش الإضافة.

### 1) استخدم الإضافة من ميزتك
- **`ChargeAgencyGrants`** (الإضافة بتنفّذه: `Modules\PaymentGateways\Services\EloquentChargeAgencyGrants`): `isGranted(int $agencyId): bool`, `grantedIds(): array`, `grant(int $agencyId): void`, `revoke(int $agencyId): void`. من غير الإضافة `NullChargeAgencyGrants`: محدش وكيل، والمنح بيترفض.
```php
$granted = app(\Modules\PaymentGateways\Contracts\ChargeAgencyGrants::class)->isGranted($agencyId);   // false لو الإضافة مش متركّبة
```
قراءة API: `GET api/search/charges`؛ في التطبيق `lib/src/features/payment_gateways`.

### 2) الأحداث والأماكن (events / slots)
- **بتطلّع:** مفيش حدث. **بتسمع:** مفيش.
- **الأماكن:** علاقتين بتتسجّلوا من الـprovider بـ`resolveRelationUsing`: `User::paymentGateways` و`Country::chargeCountry`؛ وبتربط `ChargeAgencyGrants` بتنفيذها. شاشات اللوحة (`panel_screens` في `feature.json`) تحت «بتعمل إيه». في التطبيق: جزء من `payment_gateways` (مفيش مدخل `charge_agency` منفصل في `tools/features.yaml`).

### 3) اعمل إضافة جوّه الإضافة دي
وكالة الشحن مش إضافة ومالهاش `feature.json` ولا إضافات بتتعلّق بيها: هي جزء من `payment_gateways` (اندمجت 11-03). لو عايز وسيلة شحن جديدة اعملها إضافة بوابة لـ`payment_gateways` (`parent: payment_gateways`، `requires` فيها `payment_gateways@^1`) واتبع «إضافة بوابة جديدة» فوق؛ ولو عايز تضيف لوكلاء الشحن ميزة جديدة، اشتغل عبر البورتات اللي فوق. التركيب والشيل مع الميزة الأم: `php artisan feature:install payment_gateways --apply` و`feature:remove`؛ في التطبيق `tools/apply_features.py`.

### 4) الإعدادات والصلاحيات والمنيو
- **الإعدادات:** مفيش مفاتيح `settings` خاصة بوكالة الشحن، ومفيش مفتاح تشغيل لها لوحدها؛ راوتات الـAPI كلها تحت `appFeatureEnable:payment_gateways`.
- **الصلاحيات (`panel_permissions`، فئة «Charging Agencies»، للـadmin):** `browse|edit|delete-agency-manger-setting` (صلاحيات `payment-gat-way` الخمسة اتشالت مع شاشتها).
- **المنيو:** مفيش `panel_menu` في `feature.json`؛ الشاشات (شاشة `payment-gateways` القديمة اتشالت في 1.2.1): `agency-setting-manger`, `agent-earning-withdrawal-requests` (+ `agent-requests-history`, `charge-country`, `agency-country`).

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `earnings.agency_avg_wallet` (the dashboard's getStats (average agencies.coins; 0 without the feature))

### سجل التغييرات
تاريخ وحدة `ChargeAgency` قبل ما تندمج هنا (2026-11-03)، الأحدث الأول. أرقام النسخ قبل 1.10 فيه هي أرقام الوحدة القديمة مش أرقام `payment_gateways`.

- **1.10.28 (فورم وكالة الشحن، 2026-11-08):** الفورم (إنشاء وتعديل) بقى فيه اسم الوكالة وUID صاحبها والدولة بس. الهاتف وسويتش الحالة وسويتش التوثيق اتشالوا منه (الهاتف عمود في `agencies` بيعدّله صاحب الوكالة من التطبيق وبيطلع في كارت الوكيل، فالعمود فاضل). السيرفر بيحوّل الـUID لـ`users.id` ويخزّنه في `app_owner_id`؛ UID مالوش مستخدم أو رقم صغير مكتوب مكان الـUID أو مستخدم عنده وكالة بالفعل بيتم رفضهم. الوكالة الجديدة بتبدأ شغّالة وغير موثّقة. القايمة فيها صاحب الوكالة (الاسم والـUID) والدولة وسويتشين في كل صف (الحالة والتوثيق) بيغيّروا من مكانهم بـ`POST charge-agency/{id}/status` و`POST charge-agency/{id}/trusted` (`value=0|1`)، كل واحد بصلاحيته (`switch-status-charge-agency` و`switch-trusted-charge-agency`، ميجريشن `2026_11_08_100000` بتزرعهم وتدّيهم للأدوار اللي عندها `edit-charge-agency`)؛ الدور من غير الصلاحية بيشوف السويتش مقفول والمسار بيرفض 403.
- **1.7.0 (زرار تحويل الأرباح، 2026-11-04):** عندها زرار «تفعيل/إيقاف تحويل الأرباح» في صفوف قوايم المستخدمين (`ChargeSwitchAction`، مفتاح `charge-switch`، شاشتي `users` و`hosts`) وصلاحيتي `charge-switch-users` و`charge-switch-hosts`، لأن الـAPI بتاعها هو اللي بيفرض العمود `users.earnings_transfer_enabled` (1 = التحويل مقفول، 407). الزرار بيبعت القيمة المطلوبة صراحة (`blocked=0|1`) وبيكتبها في UPDATE واحد وبيرجّع الحالة بعد الحفظ. الميزة بتضمن العمود بنفسها (ميجريشن `2026_11_04_110000`)، والـAPI بتعتبر صف من غير العمود «مقفول». راوت البروفايل `POST admin/users/{id}/toggle-earnings-transfer` عند `wallet_dollars` (عشان تركيب من غير بوابات الدفع يفضل فيه طريق يوقف مستخدم).
- **1.5.0 (إصلاح مراجعة مريم، 2026-11-03):** (1) `GET coins/shipping-agency-report` بقى يرجّع حركة وكالة الشحن بتاعة المتصل بس (`app_owner_id`)؛ الـ`id` في الطلب بيتتجاهل (كان أي مستخدم يقرا حركة أي وكالة). (2) كتابات الفلوس اللي بتطلبها من ميزة تانية بتفشل مقفولة: `host_agency_wallet.reserve` و`.settle_reservation` و`.adjust_paid` و`user_earnings.cut` بيرموا `RuntimeException` لو محدش مسجّلها (قبل كده كانت «لا شيء» والكوينز بتتمنح من غير خصم)؛ والقراءات (`available`, `has_row`, …) ردّها الافتراضي زي ما هو (رفض). (3) قبول/رفض طلب سحب وكيل لما محفظة الوكالات مقفولة بيرجّع خطأ ومايغيّرش حاجة (الطلب يفضل معلّق ومفيش كوينز). (4) `get-info` من غير ميزة الوكالات بيرجّع كارت بحقول الصف نفسها بدل 500. (5) مفتاح عملية محفظة الشحن بقى تبع الفاعل اللي بيخصم (فريد على `operation_key` + `type` + `sender_id`، ميجريشن `2026_11_03_150000`)، وتحويل وكالة لنفسها مرفوض ومايكتبش صف، ورسايل استثناءات فورم محفظة بوابة الشحن مابتتعرضش خام (SQL أو اسم موديل). `optional` بقى فيه `agencies@^1.6` (أول نسخة بتسجّل كل نداءات المحفظة مع بعض).
- **1.2.1 (تنضيف 2026-10-21):** `ChargeAgentResource` (كارت مختار الوكلاء) كان نسخة طبق الأصل من كلاس بنفس الاسم في ميزة الوكالات؛ بقى كلاس واحد في البيس (`AppHttpResourcesApiV1`). وشاشة `payment-gateways` (CRUD تاني لنفس صفوف `payment_gateways`، مخفية من القائمة من 2026-08-19) اتشالت مع صلاحياتها الخمس (ميجريشن أساس `2026_10_22_100000` بنسخة `payment_gat_way_rows_backup_20261022` و`down()`)؛ صفحة إعدادات الوكيل هي الشاشة الوحيدة، وحذف الصف من الـHandle Action بصلاحية `agency-manger-setting`. وكمان الإضافة بقت ما بتسمّيش أي كلاس من الوكالات: وكالة المضيف (fallback كارت الوكيل) وكارته ومتوسط محفظة الوكالات بيمروا من port `AgencyDirectory` (`hostAgencyById`, `agencyCardResource`, `averageHostAgencyCoins`؛ الـNull بيرجّع «مفيش»).
- **1.2.0 (حل موديول SalaryTransaction، 2026-10-21):** اتنقل لها كارت وكيل الشحن (`GET agencies/get-info/{agency?}` و`POST agencies/update-info`، كان `SalaryTransaction/.../Api/AgencyController` وبقى `ChargeAgencyInfoController`، بنفس الـmiddleware والمسارين من غير بوابة `charge_agency` لأن العقد المجمّد مايسمحش)، وميجريشن العمود `user_payment_gateways.agency_id` ورصيد الوكيل `agencies.coins` (الثلاثة بنفس الاسم والمحتوى، في `legacy_migrations`)، ومتوسط رصيد الوكالات في لوحة الإحصائيات (`FeatureCalls` `earnings.agency_avg_wallet`)، وترجمة `chargeAgency::api_responses` (3 مفاتيح كانت مستعارة من `salaryTransaction`). والأسماء `salaryTransaction::` اتشالت.
- **1.1.3 (تنضيف 2026-10-21):** مبقتش بتسمّي أي كلاس من ميزة الوكالات (مختار الوكالات من port `AgencyDirectory`، وطلب السحب بيقرا وكالته من موديل الوكالات المشترك، ولها `ChargeAgentResource` بتاعها)، واتشال راوتين مالهمش مستدعي في التطبيق (`agencies/charge_co_for_users2` كمان اتشال بقرار المالك بعد قياس صفر طلبات؛ `agencies/shipping-agencies` كان بيرجّع 500 لأنه بيسأل عن علاقة مش موجودة، و`agencies/hosts-agency-dollars-history` نسخة من `charge_dollar_for_OwnerHistory` في البيس) وكل الكود الميت والـimports.
- **1.1.0 (فصل الشحن من SalaryTransaction، 2026-10-20):** اتنقل لها طلبات سحب الوكيل وشاشات الوكيل والكيانات الثلاثة والجداول الأربعة وستّ ميجريشن من `Modules/SalaryTransaction`؛ والاتصال بالبيس بقى بـportين (`ChargeAgencyGrants` و`AgentEarningsSettlement`). `requires: agencies@^1`.
- **1.0.0 (فصل 2026-10-20):** اتنقلت من `Modules/Payment` و`app/Admin/Controllers` و`app/Http/Controllers/Api/V1` و`routes`. مفتاح `charge_agency` بيقفل القراءتين وطرق الدفع.
