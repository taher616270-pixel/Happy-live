# الهدايا

## بتعمل إيه
- كتالوج الهدايا وفئاتها (`gifts`, `gift_categories`) بتتدار من اللوحة، والتطبيق بيجيبها من `GET api/gifts/v2` ومعاها بانرات الهدية الغالية.
- **بانر الهدية الغالية بالنطاقات** (قرار المالك 11-11/11-12): الهدية اللي قيمتها توصل الحد (`total_gift_price`، الافتراضي 2000، بيتعدّل من «إعدادات الهدايا ← بانر الهدية») بيطلع لها شريط. شكله بالترتيب: شريط VIP المرسل (امتياز VIP نوع 40 «بانر الهدية» بتسجّله الهدايا، منتج لكل مستوى زي أيقونة VIP؛ بيتقرا بالنداء `vip.privilege_item(userId, kind)` اللي VIP هو صاحبه) ثم شريط النطاق (شاشة «نطاقات بانر الهدية»، جدول `f_gifts__banner_ranges` وصلاحيات `gifts.browse|create|edit|delete-banner-ranges`) ثم الافتراضي (إعدادين، والفاضي = شريط التطبيق المدمج). الاختيار كله في `GiftBannerLook::for($total, $senderId)`؛ المكان اللي بيعلن الهدية (الغرفة) هو اللي بيبعت النتيجة في الحمولة. من غير VIP النداء مش مسجّل فالنطاق هو اللي بيجاوب.
- **إرسال هدية** (`POST api/gifts/send`): المرسل بيدفع كوين من رصيده أو من حقيبته (`user_gifts`)، والمستقبل بياخد ماس، وبيتكتب صف في `gift_logs` لكل مستقبل. نفس المسار بيخدم الغرفة والبث، واللحظات والريلز بتستعمل نفس الخدمة من برّه عن طريق الـport `FeedGifts`.
- خبرة المرسل (ثروة) والمستقبل (جاذبية) من الهدية عن طريق النداء `levels.award_exp` (المصدران `gifts.sent` و`gifts.received` متسجّلين في slot `levels.exp_sources`؛ من غير ميزة المستويات الهدية بتعدّي ومفيش خبرة)، ونقاط PK، وكومبو الهدايا، وسطر الشات (`GiftChatLine`)، وبانر الهدية الغالية (`GiftBannerEvent`).
- **الداعمين:** `GET api/get-users-support` (أعلى المرسلين لمستخدم: كارت البروفايل وشاشة الداعمين). كانت في الأوسمة؛ بقت للهدايا. الأوسمة اللي لابسها الداعم بتيجي من `UserPayload` المفتاح `user_achievement_levels` والاسم الملوّن من `worn_pack` والإطار من `FeatureCalls mall.user_dress`: أي واحدة مش متركّبة بتطلع فاضية والكارت بيرد عادي. في التطبيق: `features/gift/presentation/supporters` (بلوك البروفايل ترتيب 35 + الشاشة).
- **سجل الهدايا:** `GET api/my_gifts`، وتاب «الهدايا» في بروفايل المستخدم في اللوحة (والبوابات)، وصفحة ملخص الهدايا `gift-summary`.
- اللوحة: شاشات `gifts` و`gift-categories` و`gift-summary` و`gift-settings` (الكومبو ونسبة المنصة، وإضافة الحظ بتحط قسمها فيها).

## إضافاتها
- **`lucky`** (`Modules/LuckyGifts`): هدايا الحظ: جولة واحدة لكل إرسال (ترانزاكشن واحدة) وبركتها وتقاريرها وإعداداتها. بتركب على إرسال الهدية من غير ما الإرسال العادي يعرفها.
- هدايا الحقيبة وبانر الهدية الغالية وسجل الهدايا **مش إضافات**: جزء من الميزة (طريقة دفع، وعرض، وسجل).
- هدايا الـVIP الحصرية (VIP) وجوائز الأحداث وa prize feature بتستهلك الهدايا من برّه (كتالوج + إرسال) ومش جزء منها.

## الماس (مسؤولية الوكالات، port)
هدية بـ1000 كوين = 1000 ماسة للمستلم، والماس تبع الوكالات (قابل للتبديل لمستلم بلا وكالة، ودخل شهري للمضيف اللي ليه وكالة). الهدايا مابتكتبش `users.total_diamond_received` ولا `total_diamond_send` (خبرة المستويات هي اللي بتزوّدهم). الباقي بيتطلب من صاحب الماس عبر `Modules\Gifts\Support\GiftDiamonds` بأربع `FeatureCalls` بقيم بسيطة: `diamonds.credit_gift(int[] ids, coins)` (جوّه ترانزاكشن الهدية)، `diamonds.book_gift_month(array agencyByUser, coins, ?sentAt)` (جوّه الترانزاكشن)، `diamonds.book_gift_month_later(userId, coins, sentAt, agencyId)` (بعد الـcommit، في الطابور، بمفتاح منع تكرار)، `diamonds.log_gift(ids, surface, coins, senderId)` (سطور دفتر الماس؛ `surface` قيمة `GiftSurface`). ميزة الوكالات بتسجّلهم (`GiftDiamondsFeed`). من غير صاحب ماس: الهدية بتعدّي ومفيش ماس بيتحسب ولا بيتسجّل (مفيش أرقام بتتحرك غير سجل الهدية).

## بتعتمد على إيه
المحفظة (خصم المرسل الذري على `users.coin_balance`، `UserCoinLogHelper`)، المستخدمين (الحظر `banned:send_gift` و`BanGuard`)، المستويات اختيارية (النداء `levels.award_exp`؛ مش متركّبة = صفر خبرة)، الإعدادات (`settings()`: `close_open_gifts`, `total_gift_price`, `gift_combo_*`)، `AfterCommit` وmiddleware `idempotent`. **مفيش كلاس ميزة تانية بيتسمّى في كود الهدايا:** المكان (النوع + المعرّف) بيجي من سجلّ `GiftPlaces` (كل ميزة بتبعت فيها هدايا بتسجّل `gift_place.<kind>` وقت الإرسال، والهدايا ما بتسمّيها)، وإضافات المكان (الأهداف، الجوايز، PK، الكاريزما) بتسمع أحداث `Modules\Gifts\Events\*`، ونقاط الأهداف عن طريق `UnitTargets`، وسطر الشات عن طريق `UserPayload chat_decor`. التفاصيل في `feature.json` (`requires: base:users@1`) واختبار `GiftsNameNoOtherFeatureTest` بيثبّت ده.

## الربط بالبيس
- **راوتات API** في `Routes/api.php`: `GET gifts/v2`, `POST gifts/send` (`banned:send_gift` + `idempotent:gift.send`), `GET gift-categories`, `GET my_gifts`, و`POST gifts/v2/send` (راوت إرسال عام: `place` + `place_id` + `id` + `toUid` + `num`؛ `banned:send_gift` + `idempotent:gift.place_send` + `throttle:120,1`). المكان بيتحل من `gift_place.<kind>` ولازم يعلن `send_check` (بيرجّع المستلم أو null = 404) ويقدر يعلن `send_record` (جوه الـtransaction) و`send_notify` (بعد الـcommit)؛ مكان مجهول أو ميزته مقفولة أو من غير `send_check` = 404 قبل أي خصم. اتشالت 2026-10-21 أربع راوتات ميتة: `GET gifts`, `GET gifts/images`, `GET user-gifts`, `GET gifts-by-id` (صفر طلبات بقياس سامي على كل العملاء، ومفيش مستدعي في التطبيق ولا اللوحة ولا السيرفر).
- **اللوحة (feature.json):** `panel_screens` (الشاشات الخمس + preview الهدايا + `close-open-gift`)، `panel_menu` (قسم Gifts بعد Music)، `panel_permissions` (12 صلاحية legacy). ميجريشن `2026_10_20_100000` بتسجّل الصفوف الموجودة على السيرفرات القديمة كصفوف الميزة (تسجيل بس)، و`2026_10_20_110000` بتظبط صف `app_features.gifts`: **مفتوح** على سيرفر عنده هدايا، **مقفول** على تركيب جديد (`php artisan feature:open gifts`).
- **أوامر:** `update-gift-weakly:cron` (أسبوعي، مجدول من الـprovider)، `gift-logs:backfill-pk-for-stream-battles`، (أداة `diamonds:recompute-totals` وأمر `gift-logs:fix-total-diff` اتشالوا: العمودين `total_diamond_*` بقوا خبرة من كل المصادر والمستويات هي اللي بتكتبهم، وإعادة حسابهم من `gift_logs` كانت هتمسح خبرة VIP والمتجر؛ وأداتا `diamonds:purge-synthetic-rows` و`diamonds:shadow-compare` اتنقلت الأولى لميزة الوكالات واتشالت التانية: كانت مقارنة قبل التحويل لـ`DiamondReadService`).
- **ما بتسجّله الميزة في الأساس:** `GiftLedger` (دفتر القراية)، `ProfitSources` (جدول `gift_logs`)، `AppEarnedIndicators`، `SettingsGuard` (`gifts`)، `ExpSources`، `ProfileTabs` (`gift-log`)، `ProfileTabData` (`portal.gifts`)، `UserPayload` (`top_gifts`)، `VersionPayload` (`gift_combo`)، `FeatureCalls` (`gifts.supporters`, `gifts.combo_payload`)، `HandleActionRegistry`، `MediaAuditTargets`، ومراقب `Gift`.
- **علاقات الموديلات:** الميزة بتسجّل `User::giftLogs/giftLogsSender/myGifts` بس. علاقات `GiftLog::agency/cps/cp` و`Gift::vip` و`Agency::giftLogs` بتسجّلها الميزات اللي بتملك الطرف التاني (الغرف، الوكالات، CP، VIP) من الـproviders بتاعتها، ومن غيرها العلاقة بترجّع null/فاضي (`NullRelations`).
- **جوّه صفحة الدولة (فصل 10-21):** أكتر المرسلين وأحسن المستقبلين في آخر 30 يوم بيتسجّلوا في `AreaBoards` (`GiftsAreaSources`) فصفحة الدولة في المناصب الإدارية بتعرضهم من غير ما تقرا جدول الهدايا.

## الملفات
- `Modules/Gifts/**`: Entities (`Gift`, `GiftCategory`, `GiftLog`, `GiftLogSummary`, `UserGift`)، Services (`SendGiftService` الكاتب الوحيد لـ`gift_logs`، `GiftPayment`, `UpdateUserWhenSendGift`, `FeedGiftSendService`, `GiftLogService`, `GiftContext`...)، Repositories، Http (Api + Web + Resources)، Console، Observers، Support، views.
- جداول: `gifts`, `gift_categories`, `gift_logs`, `user_gifts` (CHECK `quantity >= 0`). 42 ميجريشن اتنقلت بنفس الاسم والمحتوى.
- تطبيق: `lib/src/features/gift/**` (راجع «للمطورين»).
- تستات: `tests/Feature/Gifts/*`, `tests/Feature/Regression/Gift*`, `tests/Feature/Purchases/*Gift*`، وتستات الدفتر والمستويات اللي بتلمس الإرسال.

## إزاي تتشال
1. تشيل `Modules/Gifts` (و`Modules/LuckyGifts` الأول) من `modules_statuses.json`: الراوتات والمنيو والشاشات والتاب والأوامر المجدولة بيختفوا.
2. الجداول والصفوف بتفضل زي ما هي. **جوبات الحظ** اللي لسه في الكيو بتفضل تتنفذ لو الإضافة متركّبة؛ شيل الإضافة بعد ما الكيو تفضى.
3. **اللي هيتكسر لو اتشالت:** ميزات بتقرا `gift_logs`/`Gift` مباشرة (الأحداث، CP، الوكالات، اللحظات، الريلز، a prize feature...) — كل واحدة لازم تعلن `requires: gifts` لما يبقى ليها `feature.json`.

## يتراجع وقت التركيب
- **اتقفل:** view الغرف `places_view_with_today_rank` اتشال (مفيش مستدعي، وكان مكسور من 2026-06-12)؛ ميجريشن إنشائه وإعادة بنائه فضلوا للتاريخ بنفس الاسم والبايتات. views العائلة ميجريشن ميتة (no-op) ما بتعمل حاجة. ميجريشن الفهارس المشتركة (`2025_05_06_134100`, `2026_04_21_000006`, `2026_05_12_100001`, `2026_05_18_053056`, `2026_05_25_000001`...) فيها حارس `hasTable` على جداول الهدايا، و`2026_10_20_120000_ensure_the_gifts_indexes` بترجّع أي فهرس ناقص لما الهدايا تتركّب على بيس شغّال. اثبات: `BaseMigratesAloneTest` (ميجريشن + seed على قاعدة فاضية والموديولات كلها مقفولة) و`GiftsBaseInstallsAloneTest`.
- ترجمات مفاتيح الهدايا (`api.*`) لسه في ملفات lang الأساس.

## قيم مخزّنة محتاجة قراية
- أي job كان في الكيو وقت النشر بالاسم القديم (`App\Jobs\*` لهدايا الحظ) بيتنفذ عن طريق alias في الإضافة؛ مفيش job للهدايا العادية في الكيو.
- Cache فيه موديلات `Gift` متسلسلة بالاسم القديم `Modules\Gifts\Entities\Gift`: يتفضى كاش الهدايا (`gifts:*`) بعد النشر.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** الهدايا بتقدّم لميزتك أربعة ports (من غير ما تكتب اسم كلاس هدايا): **الدفتر** `GiftLedger` (قراية، ومعاه `logs()` استعلام للقراية بس)، **الكتالوج** `GiftCatalogue` (هدية بالـid، وكلاس الموديل للعلاقات، وشاشة اختيار الهدية)، **الحقيبة** `GiftBag` (جائزة هدية)، **اللحظات والريلز** `FeedGifts` (ادفع هدية على بوست). **الكتابة في `gift_logs` من غير `SendGiftService` ممنوعة** (هو الكاتب الوحيد، ومعاه الدفتر والمستويات والـPK). وللميزات اللي جوّه الغرفة: أحداث `Modules\Gifts\Events\*` (تحت).

### التثبيت والإزالة
- **تثبيت:** `php artisan feature:install gifts --apply` (من غير `--apply` dry-run)؛ بيزرع المنيو والصلاحيات وصف التحكم **مقفول**، وتفتحه بـ`php artisan feature:open gifts`.
- **إزالة:** `php artisan feature:remove gifts --apply`. الجداول بتفضل.
- **اعتماداتها:** `base:users@1` بس. الإضافة `lucky` بتطلب `gifts@^1`.

### الـports (سيرفر)
| بتعمل إيه | إزاي تناديها | من غير الميزة |
|---|---|---|
| قراية الدفتر (إجماليات/أعلى المرسلين/هدايا مستخدم) | `app(\Modules\Gifts\Support\GiftLedger\GiftLedger::class)` (query / summary / top) | `NullGiftLedger`: أصفار وقوائم فاضية |
| إرسال هدية من سطح جديد (مش غرفة ولا لحظة ولا ريل) | `SendGiftService` + `GiftContext::at($kind, $placeId, $columns)` + `GiftPayment` (الميزة الجديدة تعلن `requires: gifts` أو بتطلب سطح جديد من مالك الهدايا) | الكلاس مش موجود: ميزتك تعلن `requires: gifts` |
| أعلى مرسلين لغرفة / أعلى داعمين لمستخدم | `FeatureCalls::call('gifts.supporters', ...)` | القيمة الافتراضية اللي إنت بتعطيها |
| إضافة قسم في صفحة إعدادات الهدايا | `GiftSettingsSections::register($name, $owner, fn () => html)` | الصفحة من غير القسم |
| قراية الدفتر بشكل حر (تقرير، لوحة، نافذة حدث) | `app(\Modules\Gifts\Support\GiftLedger\GiftLedger::class)->logs()` ← استعلام على `gift_logs` للقراية بس (`where/whereBetween/groupBy/with('sender','receiver','gift')/paginate`) | استعلام فاضي: كل قراية بتجاوب "مفيش" من غير SQL (`EmptyQuery`) |
| هدية بالـid، أو كلاس الهدية لعلاقة، أو شاشة اختيار الهدية | `app(\Modules\Gifts\Support\Gifts\GiftCatalogue::class)`: `installed() / find($id) / findMany($ids) / modelClass() / selectableClass() / query()` | `NullGiftCatalogue`: `installed()=false`، الكلاسات `''`، والبحث فاضي |
| جائزة هدية في حقيبة مستخدم | `app(\Modules\Gifts\Support\Gifts\GiftBag::class)->grant([['user_id'=>..,'gift_id'=>..,'quantity'=>..,'expire'=>..,'created_at'=>..,'updated_at'=>..]])` | `NullGiftBag`: مفيش حقيبة |
| دفع هدية على لحظة أو ريل | `app(\Modules\Gifts\Support\Gifts\FeedGifts::class)`: `find($giftId)` ثم `send($sender,$gift,$number,$type,$receiver,'moment' أو 'reel',$postId,$recordPostRow,$notify,$logMsg)`؛ الرفض `\Modules\Gifts\Exceptions\GiftNotSendableException` والرصيد `\Modules\Wallet\Exceptions\NotInfMoneyException` | `NullFeedGifts`: `find()=null` فالمستدعي بيرد "الهدية مش موجودة" قبل أي خصم |
| بادج حدث على هدايا (اسم الحدث يظهر على كارت الهدية في أي قسم) | ميزتك تعلن `requires: gifts`، ومن الـprovider (لما الهدايا مفتوحة): `\Modules\Gifts\Support\Gifts\GiftBadges::register('<owner>', '<key>', fn (array $giftIds, ?int $userId): array => [$giftId => [['text' => 'نص جاهز بلغة الطالب', 'color' => '#RRGGBB اختياري', 'icon' => 'https://… اختياري', 'event' => 'weekly_cp اختياري: حروف صغيرة و_ فقط، حتى 32']]])`. بتتنده مرة واحدة لكل رد بآيديهات الصفحة كلها (مفيش N+1)، وبترجّع الهدايا اللي ليها بادج بس. حد أقصى بادجين للهدية، النص 24 حرف، ومصدر بيرمي استثناء بيتسجّل ويتخطّى. الرد: `badges: [{text,color,icon,event?}]`، والتطبيق بيلوّن البادج اللي ليه `event` من الـplace `gift.badge_style` (الـid = مفتاح الحدث، data `color` = `#RRGGBB`) اللي ميزة الفعاليات بتسجّله؛ من غيره بيرسم لون الستايل الافتراضي على كل هدية في `gifts/v2` والحقيبة، والتطبيق بيرسمها جنب «VIP n» ومايغطّيش السعر | مفيش بادج؛ الميزة اللي ماتفتحتش بادجاتها بتختفي (التسجيل FeatureCall باسم `gift_badges.<key>`) |
| تاب في صفحة ملخص الهدايا | `GiftSummaryTabs::register($key,$owner,['label','order','model','card','filters'])` و`GiftSummaryTabs::column($tab,$key,$owner,$label,$cell)` | الصفحة بتفضل بتابين (مستخدمين من غير وكالة، والترتيب الشهري) |
| تفاصيل الدفتر المتخصصة (لوحة وكالة، كروت المضيف، الداعمين) | `GiftLedger`: `agencyBoard / receivedObtainToday / receivedPriceOnDay / receivedPriceThisMonth / receivedPerDay / receivedOnDay` | `NullGiftLedger`: `null` وأصفار وصفحة فاضية |
| قفل صفوف الوكالة لما مضيف يتحرك | `GiftLedger::closeAgencyLogs($receiverId, $agencyId)` (الكتابة الوحيدة المسموحة برّه الميزة، غير carry) | لا شيء |
| ترحيل الماس المتبقي (مال، كتابة) | `GiftLedger::recordCarry($receiverId, $diamonds, $agencyId, $at, $key)` | `NullGiftLedger` |
| عرض صفوف الدفتر في API (نجوم/أبطال الوكالة، كاتيجوري الإيموجي) | `app(\Modules\Gifts\Support\Gifts\GiftPresenter::class)`: `senders / receivers / receiversKicked / categories` | `NullGiftPresenter`: قوائم فاضية |
| قراية صفوف الهدايا/الدفتر من أي ميزة (للقراية بس) | `\Modules\Gifts\Support\Gifts\Rows`: `logs() / gifts() / giftModel() / logModel() / giftSelectable() / installed()` (الاستعلام `ReadOnlyBuilder`: أي كتابة عليه `LogicException`، لكن ده حاجز غلط مش sandbox: `getQuery()` و`toBase()` ومودل راجع من `first()` بيكتبوا لو حد قصد) | استعلام فاضي، والكلاسات `AbsentGift/AbsentGiftLog` |
| هدية ديمو في غرفة (للـseeder بس) | `app(\Modules\Gifts\Support\Gifts\DemoGifts::class)`: `pick() / recordGift(..., $kind, $placeId, $columns)` | `NullDemoGifts` |

- **ماتربطش تنفيذ تاني** على نفس الـport، وماتكتبش في `user_gifts` ولا `gift_logs` بـSQL.

- **ديون معروفة (حدّ الدفتر):** `Rows::logs()` بيسيب ميزة تانية تعمل `where/whereHas/groupBy/select` معقدة على `gift_logs` (قراية بس)؛ لسه ما اتحوّلتش لدوال typed في `GiftLedger`: لوحات الأحداث (EventPk, EventWeeklyCp, EventWeeklyStar, EventPeriod)، `CpRepository`، `TribeReward`، `TaskStream` PK, `HostLevel`, `Levels`, وتبويبات الأدمن. أي واحدة منهم محتاجة صف جديد في `GiftLedger` لو الشكل اتثبّت.

### ترحيل الماس المتبقي: السلوك القبل والبعد (مال، للمراجع)
- **قبل:** `RemainingDiamondUsersCommand::processDiamonds` كان يكتب `GiftLog::create([giftId=>0, the owner column=>0, giftPrice=>$diamonds, giftNum=>1, sender_id=>0, receiver_id=>$user])` ومعاه في النافذة الأقل من شهر `agency_id`=وكالة المضيف و`created_at`/`updated_at`=`carry_at`. `source_type` بيفضل `NULL`. مفيش مفتاح؛ الحماية من التكرار قفل صف المستخدم + `alreadyConverted`/`windowAlreadyConverted` (صف `remaining_diamonds`).
- **بعد:** `GiftLedger::recordCarry($user, $diamonds, $window?agencyId:null, $window?carry_at:null, $key)` بنفس الأعمدة بالظبط، وزيادة `source_type = 'carry:'.$key`. المفتاح: شهري `remaining:{year}-{month}:{userId}`، نافذة `remaining:{type}:{start}:{userId}`؛ بيتحوّل `strtolower` واللي برّه `[a-z0-9:_.-]` بيبقى `-`. لو فيه صف لنفس المستلم ونفس المفتاح بيرجّع id الصف الأول ومابيكتبش حاجة (التكرار بيتمنع بشرط إن المستدعي ماسك قفل صف المستلم `FOR UPDATE` جوّه transaction بتاعته؛ مفيش UNIQUE في الجدول، لأن `source_type` بيحمل `coins`/`gift` في كل صف عادي فمفيش فهرس فريد عليه، وأي ALTER على `gift_logs` قرار المالك رافضه. نداءان بنفس المفتاح من غير القفل ده ممكن يكتبوا الاتنين). نفس القفل وuserId وtransaction وحارس `alreadyConverted` زي ما كانوا، فمفيش تغيير في الأرقام، والفرق الوحيد قيمة `source_type` واحتمال رجوع id قديم.
- مفيش قارئ بيفلتر `gift_logs.source_type` على قيمة غير `gift`/`coins`، فالقيمة الجديدة ماتأثرش على حساب.


### الأحداث
- **اللي الميزة بتطلّعه:** `GiftCredited(kind, placeId, total)` جوّه معاملة الإرسال (كوينز بس) و`GiftSent(kind, placeId, senderId, receiverIds, giftId, number, total, batchKey)` بعد الـcommit، وكلاهما في `Modules\Gifts\Events`. أي مكان بيسمعهم بالاسم كنص وبيفلتر بـ`kind`. أحداث المكان الخاصة بكل ميزة بتطلّعها الميزة صاحبة المكان.
- **اللي بتسمعه:** مفيش. المكان بيسجّل نفسه بـ`FeatureCalls::register('gift_place.<kind>', ...)`، ومكان مش متركّب = الإرسال له بيترفض قبل ما كوين يتحرّك.

### الداتا اللي تقدر تقراها
- اقرا `gift_logs` بالموديل `GiftLog` (للقراية بس) أو بـ`GiftLedger`. الأعمدة المهمة: `sender_id`, `receiver_id`, `giftId`, `giftPrice` (ماس/كوين السعر الكلي للصف)، `agency_id`, `source_type` (كوين/حقيبة)، `app_profit_coins`. صفوف الحظ **مش** هنا: دي في `user_lucky_gifts` (الإضافة).
- حقيبة المستخدم `user_gifts`: اقراها بـ`$user->myGifts` (علاقة الميزة).

### Slots (التطبيق)
الهدايا في التطبيق ميزة `gifts` (`lib/src/features/gift`): بتسجّل أدوات المكان (زرار الهدية)، طبقات العرض، `globalBanners` (`gift_normal`)، معالجات الرسائل، عناصر الترويسة (`gift_total`)، وإحصائيات المكان (`gift_total`).

### مثال سيرفر: ميزة بتعرض مجموع اللي المستخدم استلمه
```php
use Modules\Gifts\Support\GiftLedger\GiftLedger;

// صفر لو الهدايا مش متركّبة (Null ledger)
$received = app(GiftLedger::class)->receivedTotal($user->id);
```

### اعمل إضافة جوّه الميزة دي
الإضافة الحقيقية عندنا هي `lucky` (`Modules/LuckyGifts`)، وهي المثال اللي تنسخ منه. الإضافة موديول لوحده، مش ملفات جوّه `Modules/Gifts`.

- **`feature.json`** (الحقول الحقيقية في `app/Features/FeatureValidator.php`: الأب بيتسمّى `parent` مش `of`):
```json
{
    "contract": "2.1",
    "slug": "my_gift_addon",
    "namespace": "Modules\\MyGiftAddon",
    "kind": "addon",
    "parent": "gifts",
    "version": "1.0.0",
    "app_switch": "my_gift_addon",
    "requires": ["base:users@1", "gifts@^1"]
}
```
- **الملفات:** `module.json` (فيه الـprovider)، `Providers/<X>ServiceProvider.php`، `Routes/api.php` لو عندك راوت، `Database/Migrations` لجداولك (وتعلنها في `slots.data.tables`)، و`market/listing.json` للماركت.
- **الإضافة بتسجّل نفسها في الـprovider** (زي `LuckyGiftsServiceProvider`)، مش بتعدّل ملف في الهدايا:
  - قسم في صفحة إعدادات الهدايا: `GiftSettingsSections::register('<name>', '<owner>', fn () => html)`. الاسم بيتسجّل مرة واحدة؛ مالك تاني ياخده = `LogicException`.
  - تاب في تقرير الكوين: `PanelSlots::register('coin_report.tab', '<key>', '<owner>', ['label' => ..., 'grid' => fn, 'cards' => fn])`.
  - مصدر أرباح: `app(ProfitSources::class)->register(...)`، وحماية جوب فاشل: `FailedJobRules::keep(...)`، وعلاقة على الموديل: `User::resolveRelationUsing('<name>', ...)`.
- **ممنوع** الإضافة تكتب في `gift_logs` بنفسها: لو بتبعت هدية تنادي `SendGiftService::send(GiftContext, Gift, $number, $sender, $receivers)`، وهو الكاتب الوحيد. (الحظ بيعمل كده من جوب `UpdateUserDataWhenSendGift`.)
- **التركيب والشيل:** `php artisan feature:install <slug> --apply` ثم `php artisan feature:open <slug>`، والشيل `php artisan feature:remove <slug> --apply`. الأب لازم يكون متركّب الأول (`requires: gifts@^1`). في التطبيق إضافات الميزات بتتركّب بـ`tools/apply_features.py`.
- **لو الهدايا اتشالت** الإضافة بتتشال قبلها (راجع «إزاي تتشال»).

### الإعدادات والصلاحيات والمنيو
- **مفاتيح الإعدادات (جدول `settings`، `settings()->get/set`):**
  - `close_open_gifts`: مفتاح إيقاف كل إرسال الهدايا. بيتغيّر من شاشة اللوحة `close-open-gift` (أدمن المنصة بس)، والإرسال (`GiftLogController`) بيرفض لو مقفول.
  - `gift_combo_normal_delay_seconds` و`gift_combo_lucky_session_seconds`: مدة الكومبو للهدية العادية ولهدية الحظ (بالثواني). بتتعدّل من صفحة `gift-settings`، وعليها حدود دنيا في `GiftComboSettings` (`GiftSettingsRule` بيرفض أي قيمة تحتها)، وبتتبعت للتطبيق في `VersionPayload` تحت `gift_combo`.
- **الصلاحيات (`panel_permissions` في `feature.json`، كلها legacy، تصنيف `Gift`، الافتراضي لـ`admin`):** `browse-gift`, `create-gift`, `edit-gift`, `delete-gift`, `show-gift`, `move-switch-gift`, `browse-gift-categories`, `create-gift-categories`, `edit-gift-categories`, `delete-gift-categories`, `show-gift-categories`, `browse-gift-logs`.
- **المنيو (`panel_menu`):** قسم «Gifts» بعد «Music»، فيه: «Gifts» (`gifts`, `browse-gift`)، «Gift Categories» (`gift-categories`, `browse-gift-categories`)، «Gift Settings» (`gift-settings`, `browse-gift`)، «Gift Summary» (`gift-summary`, `browse-gift-logs`). الإضافة تضيف صفها في نفس القسم (`title: Gifts` من غير `after`) زي ما بتعمل `lucky`.
- **الأوامر المجدولة:** `update-gift-weakly:cron` أسبوعيًا (الأحد 00:00).

### UserPayload keys

مفاتيح `App\Support\UserPayload` اللي الميزة دي بتسجّلها أو بتجاوب عليها (الأساس ما بيعرفش أسماء الميزات؛ الشرح هنا). الافتراضي بيكتبه اللي بيسأل في مكانه.

- **مفاتيح بتضيفها للرد (`UserPayload::extend`):** `my_data`: new_gift. `user_v1`: top_three_support (`[]` ثابتة). `user_v2`: top_three_support (أكبر 3 مرسلين من دفتر الهدايا).
- `top_gifts` (DataUserResource gifts)

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `gifts.combo_payload` (مدخل المكان (the panel-set gift combo durations a place entry carries; [] without the feature))

## سجل التغييرات
- **1.2.154 (2026-11-16):** مفيش قسم VIP ولا CP في صندوق الهدايا (قرار المالك): ميجريشن `2026_11_16_100000` بتنقل هدايا القسمين لأول قسم عادي (sort ثم id، وبتحوّل الأول لعادي لو مفيش) وتمسح صفّيهم بعد نسخة احتياطية (`f_gifts__vip_cp_*_backup_20261116`)، ونوع القسم vip/cp اتشال من الكود والفورم. مستوى الـVIP بقى حقل في فورم أي هدية (كان مقفول على قسم VIP، وده سبب إن البادج ماظهرش)، ورسالة رفض الإرسال بقت مترجمة وفيها المستوى. وport جديد `GiftBadges` لبادجات الأحداث.
- **1.2.77 (2026-10-30):** راوت `get-users-support` اتنقل من الأوسمة للهدايا (الأوسمة عبر `UserPayload`، مش كلاس). الماس اتفصل عن الهدايا: أربع `FeatureCalls` (`diamonds.*`) بتجاوب عليها الوكالات؛ `GiftSurface::diamondLogType()` اتشالت (الخريطة عند الوكالات).
- **1.0.2 (فصل نضيف 2026-10-21):** ترتيبا المرسلين والمستقبلين في صفحة الدولة بيتسجّلوا من الميزة.
- **1.0.0 (فصل 2026-10-20):** الميزة بقت موديول `Modules/Gifts` بكل ملفاتها (كانت في `app/` موزعة على Classes/Domain/Models/Http/Admin). راوتات الـAPI والمنيو والصلاحيات والأوامر المجدولة والشاشات بقت من `feature.json` والـprovider. هدايا الحظ اتفصلت لإضافة `lucky`. علاقات `User/Place/Agency/Country` بتتسجّل من الـprovider. صفحة إعدادات الهدايا وتاب سجل الهدايا ولوحة تقرير الكوين اتفصلت عن الأساس بسجلّات (`GiftSettingsSections`, `PanelSlots` (coin_report.tab)).
- **1.1.0 (فصل نضيف 2026-10-21):** الميزة ما بتسمّيش ميزة تانية: المكان والأحداث `Modules\Gifts\Events\*` وإضافات المكان بتسمعها، و`UnitTargets` و`LevelTierCatalog` و`chat_decor` و`prizes.delete_blocker`، وعلاقات الغرف والوكالات وCP وVIP بتسجّلها ميزاتها. ports جديدة للمستهلكين: `GiftCatalogue` و`GiftBag` و`FeedGifts` و`GiftLedger::logs()`، وسجلّ `GiftSummaryTabs`. اتنقل لـPK: التسجيل و`PKWork` وجوب المكان. اتشال الميت: أربع راوتات (`gifts`, `gifts/images`, `user-gifts`, `gifts-by-id`) وكل كودها، وأدوات وجوبات ومعاملات ما ليهاش مستدعي، وأعمدة `gift_logs` (`place_gift_status`, `Summited`, `platform_obtain`, `place_boom_level`, `start_boom_ranking`) و`gifts.hot`/`international_gift` وview الغرف (ميجريشن الأساس `2026_10_21_110000` بنسخة `*_backup_20261021` الأول). `the owner-obtain column` فضل بقرار المالك 2026-09-04.

## الواجهة العامة (FeatureCalls)
بتجاوب: gift_ledger.{logs,event_board,event_total,event_totals_above,top_senders}, gift_catalogue.{installed,find_many,model_class,selectable_class,options,images}, gift_bag.grant, feed_gifts.{find,send}. المكان فتحة عند الهدايا (`GiftPlaces`): الميزة صاحبة المكان بتسجّل `gift_place.<kind>`.
