# Glossary / القاموس

One name per concept, in every text a developer or an administrator reads (server, panel, app). The guard is `tests/Feature/I18n/GlossaryTest.php` over `App\Support\I18n\Glossary::RETIRED`: a retired word may not appear in the base translations; a feature's texts (`Modules/<slug>/Resources/lang`) are checked with `Glossary::violations(Glossary::textsOf($dir, $lang), $lang)`.

اسم واحد لكل مفهوم في كل نص يقرأه مطوّر أو أدمن (سيرفر ولوحة وتطبيق). الحارس: `GlossaryTest` على `Glossary::RETIRED`؛ الكلمة المتقاعدة ممنوعة في ترجمات الأساس، ونصوص الميزة تتفحص بنفس الدالة.

| Concept / المفهوم | English | العربية | Retired (do not write) / ممنوع |
|---|---|---|---|
| Number of a user | ID | ID | الآيدي, آيدي, المعرف, المعرّف |
| The public number of a user that the owner picks (Special ID) | Special ID | المعرّف المميز | الآيدي المميز, المعرّف (alone), المعرف (alone) |
| The currency of the app | Coins | الكوينز | العملات المعدنية, عملات معدنية, النقاط / النقطة in a text about coins |
| Email | Email | البريد الإلكتروني | E-mail, الإيميل, الايميل |
| The admin interface | Panel | لوحة التحكم | Admin panel, Control panel, Backoffice, اللوحة, لوحة الإدارة |
| The panel's home page | Dashboard | لوحة التحكم (الرئيسية) | — |
| A person who signs in to the panel | Panel user(s) | مستخدم / مستخدمو لوحة التحكم | Admin Users, مستخدمي الإدارة, الأدمن, المشرف |
| A person of the app | User | المستخدم | — |
| Set of permissions given to a panel user | Role(s) | الدور / الأدوار | — |
| One thing a role may do | Permission(s) | الصلاحية / الصلاحيات | — |
| Sign in to the panel or the app (noun / verb) | Login / log in | تسجيل الدخول | Sign in, تسجيل دخول (as a title) |
| Leave | Logout / log out | تسجيل الخروج | Sign out |
| Make something (the panel's Add button too) | Create | إنشاء | انشاء, الانشاء; «إضافة» is for add-ons only |
| Permanent removal | Delete | حذف | — |
| Take out of a list or detach (reversible) | Remove | إزالة | — |
| Store what was typed | Save | حفظ | — |
| Notification a person receives (the type `announcement` too) | Notification | إشعار / إشعارات | رسائل الإدارة (that is a contact's name in Chat) |
| Sending an official notification | Send notification | إرسال إشعار | — |
| A message inside the notice box of a page | Alert | تنبيه | — |
| What a user sends to support | Complaint | شكوى / شكاوى | Ticket, تذكرة, تذاكر |
| Filing it from the app | Submit a complaint | تقديم شكوى | — |
| Stop an account from using the app | Account ban | حظر الحساب | إيقاف الحساب, حساب موقوف |
| Stop a device from using the app | Device ban | حظر الجهاز | إيقاف الجهاز |
| What the panel user typed (gift names, frames) | Panel content | محتوى لوحة التحكم (in every language) | محتوى الأدمن, محتوى اللوحة |
| Currency of the Wallet feature | Gold coin | جولد كوين | — |
| Currency added to the Wallet (add-on) | Silver coin | سيلفر كوين | — |
| Currency added to the Wallet (add-on) | Dollars | دولارات | — |
| Currency of the Agencies (a gift of 1000 coins gives its receiver 1000) | Diamond | ماس | — |
| The part that is always installed | Base | الأساس | البيس |
| A unit of product that is installed or removed | Feature | ميزة | خاصية, الميزه |
| Small extension of a feature | Add-on | إضافة | Plugin, Addon, ملحق |
| Contact phone | Phone | الهاتف | الموبايل, الجوال, التليفون |
| Secret to sign in | Password | كلمة المرور | كلمة السر, الرقم السري |
| The app on a phone | App | التطبيق | تطبيق الموبايل |

Words that stay English in EVERY language, never translated or transliterated: ID, UID, URL, URI, API, OTP, PIN, QR, PDF, CSV, IP, MAC, SMS, VIP, PK, Token, Webhook, SDK, JSON, SMTP, Firebase, Pusher, Google, Facebook, TikTok, Snapchat, Cloudflare, WhatsApp, FCM, Crashlytics, Android, iOS, App Keys, Apple, Huawei, PayPal, Stripe, OPay, NowPayments, Twilio, App Go, App Go Market, UTD, UTD Stream, UTD Games, BD (the business-development role, with its plural BDs), Lv (the level chip: Lv.6) (`Glossary::KEEP`: `GlossaryTest` and `TranslationGuard` read this one list, so the importer of a sheet, the AI and the panel's translation editor refuse a text that lost one).

كلمات تفضل بالإنجليزي في كل اللغات: ID, UID, URL, URI, API, Token, Webhook, SDK, JSON, SMTP, Firebase, Pusher, Apple, Huawei, PayPal, Stripe, OPay, NowPayments, Twilio, Android, iOS, App Go, UTD وأسماء المنتجات (القايمة كاملة في `Glossary::KEEP`).

### Provider field names / أسماء حقول المزوّد الخارجي

What a person copies from another company's dashboard into a panel field (Settings > Third Party Settings: Pusher, Firebase, Notification Settings, Email): the NAME of the field is written exactly as that company writes it, the same in every language (`App ID`, `Key`, `Secret`, `Cluster`, `Server Key`, `Project ID`, `API Key`, `Sender ID`, `SMTP host`...). Only the help text and the description of the card are translated, and they keep the product names (Pusher Channels, App Keys, Firebase) in English. The list is `Glossary::KEEP_FIELD_NAMES`; the app's own labels of those tabs are `Glossary::THIRD_PARTY_OWN_LABELS`. `GlossaryTest` fails when a label of the base's third-party views is in neither list, when an Arabic name differs from the English one, or when a help text is missing in Arabic.

اسم الحقل اللي المستخدم بينسخ قيمته من لوحة مزوّد خارجي بيتكتب بالإنجليزي بالظبط زي ما المزوّد كاتبه في كل اللغات؛ الوصف والمساعدة بس هما اللي بيتترجموا. أي حقل جديد في تابات الطرف الثالث لازم يتحط في `KEEP_FIELD_NAMES` (من مزوّد) أو `THIRD_PARTY_OWN_LABELS` (كلام التطبيق).

Only a feature may own a ban other than the account and device ban (reels, chat writing...); the base names none. A feature's texts are held to the 10-30 words (`Glossary::RETIRED_IN_BASE`) once that feature is brought to them.

## Needs the owner's decision / يحتاج قرار المالك

1. «تم تقييد حسابك» / «Your account is restricted» (notification `restriction_applied`): a feature ban shown by the base engine; waits for the decision on the restriction engine.


## Decisions of 11-08 / قرارات 11-08

- **Special ID** (owner, 11-08: «اي دي كلمة انجليزية»): in Arabic it is «المعرّف المميز», not «الآيدي المميز». This is the ONE place «المعرّف» is allowed: `ID` alone stays in `KEEP` and «المعرّف / المعرف / معرّف» alone stays retired. In code: the lookahead `(?! المميز)` in `Glossary::RETIRED` / `RETIRED_IN_BASE`, and `Glossary::termsLost` drops the phrase `Special ID(s)` from the source when the text holds «المعرّف المميز» (so `TranslationGuard` accepts it); an `ID` elsewhere in the same source is still required.
- **Coins** (owner, 11-08: coins are not «نقاط»): Arabic is «الكوينز». «العملات المعدنية / عملات معدنية / عملة معدنية» are retired everywhere (`Glossary::RETIRED`, so `feature:contract` item `terminology` holds every feature). A text whose key holds `coin` and whose Arabic says «نقاط / نقطة» is retired too. Not caught: keys that are Points / XP / experience, «نقطة/نقاط خبرة» (experience points are points), and the counted form «:amount عملة».

- المعرّف المميز (Special ID): الاستثناء الوحيد اللي «المعرّف» يتكتب فيه؛ ID لوحدها بتفضل بالإنجليزي. الكوينز: مش «عملات معدنية» ولا «نقاط» (نقاط الخبرة نقاط فعلًا).

## Terms that are not translated / مصطلحات لا تُترجم

Written in English in every language, as the owner decided (10-30, 11-01): `ID`, `UID`, `URL`, `API`, `OTP`, `PIN`, `QR`, `PDF`, `CSV`, `IP`, `MAC`, `SMS`, `VIP`, `PK`, `Token`, `Webhook`, `SDK`, `JSON`, `SMTP` (and `URI`). The base knows `ID` only; an add-on that brings its own number term (its own text, in its own lang files) passes it to `Glossary::translatedTerms($texts, $extra)`. The list is `Glossary::KEEP_TECHNICAL`; `GlossaryTest` fails when a lang file translates one of them (`Glossary::translatedTerms`).

تتكتب بالإنجليزي في كل اللغات (قرار المالك): ID وURL وAPI وOTP وPIN وQR وPDF وCSV وIP وMAC وSMS وVIP وPK. الأساس يعرف ID بس؛ الإضافة اللي ليها مصطلح رقم خاص بتمرّره لـ translatedTerms في نصوصها هي.
