# الفعاليات (Events)

## بتعمل إيه
- الأساس المشترك لكل أنواع الفعاليات: جداول الفعاليات الأسبوعية وجوايزها (`weekly_stars`, `weekly_star_gifts`, `rewards`, `winners`, `winner_rewards`)، وصفحات قواعد الفعاليات (`general_roles`).
- **جوايز كل الفعاليات من ميزة Rewards**، من غير ما فعالية تسمّي نوع جايزة: `EventPrizes` بيسأل Rewards عن الأنواع اللي بتظهر في الفورم (لكل «سطح» تعلنه الفعالية: `weekly_star` و`weekly_cp` و`charge_king`)، وهل الجايزة المخزّنة تتدفع، ودفعها (بمفتاح الدفعة، فالمحفظة مابتدفعش مرتين)، واسمها وصورتها. نوع تسجّله ميزة تانية بيظهر ويتدفع من غير سطر هنا، ونوع ميزته مش متركّبة مابيظهرش.
- **صفحات الويب بتاعة الفعاليات** (اللي التطبيق بيفتحها WebView: ملك الشحن ونجم الأسبوع وصفحتين الـCP الأسبوعي) كل واحدة على لوك الإضافة بتاعتها (`events/<الإضافة>/tokens.css` و`look.css` والـSVG جوه الإضافة، وبيتنسخوا لـ`public/` مع التركيب): مفيش قالب مشترك ولا قراية من ثيم التطبيق أو اللوحة، فنفس الشكل فاتح وغامق وفي أي ثيم عميل، والـ`theme` في الرابط بيتتجاهل. اللغة والاتجاه من `lang` (RTL للعربي)، وأقل خط 12px. القالب المشترك `events::webview.look` و`WebviewLook` اتشالوا في 1.4.0.
- شاشتين في اللوحة: **Event Reports** (تقارير الجوايز اللي اتدفعت، مع زرار «استرجاع الجايزة») و**Event Rules** (نص قواعد كل فعالية بالتراجم).
- بيربط أربع ports بيسألها غيره (في `Modules\Events\Ports`): `EventRewardReports` (قايمة الجوايز وتقرير الكوينز واسترجاع جايزة)، `EventSpotlight` (آخر فايز في كارت البانر)، `EventMedalCatalogue` (أوسمة الفعاليات في شاشة الأوسمة)، `EventBadgePrizes` (جوايز الشارات للفعاليات اللي لسه ماخلصتش). وبيملك port خامس بيحقنه بنفسه: `GiftCatalogue` (هدايا الفعالية، والبديل `NullGiftCatalogue`).
- **تاب الفعاليات في التطبيق:** `GET /api/events` (`auth:sanctum` و`appFeatureEnable:events`) بيرجّع كارت لكل فعالية سويتشها شغّال، والـstate (`live` أو `upcoming` أو `ended`) متحسوب في السيرفر، ومعاه `title` و`subtitle` بلغة الشخص و`starts_at` و`ends_at` و`url` (صفحة الفعالية من `general_roles`) و`order`. الترتيب: الشغّالة (الأقرب نهاية)، ثم الجاية (الأقرب بداية)، ثم اللي خلصت (آخر خلصانة الأول)، واللي خلصت من أكتر من 7 أيام مابتظهرش. كل إضافة بتسجّل كارتها بـ`EventHubCards` (الـPK الرسمي ما عندوش كارت). التطبيق: `lib/src/features/events` (`EventsModule`، وقراية `events_hub_repository.dart`).
- **كل نوع فعالية إضافة جواه** وبتسجّل نفسها عنده من الـprovider بتاعها. من غير إضافة، التاب بتاعها والكارت والأوسمة بتاعتها مش موجودين بس.

## إضافاتها
مفيش إضافة بتعتمد على الأحداث من غير النواة دي (`requires: events`):
- `weekly_star`: نجم الأسبوع (`Modules/EventWeeklyStar`، لوحتين: المرسل والمستلم لحد 10)
- `pk_event`: الـPK الرسمي (`Modules/EventPk`، من غير كارت في تاب التطبيق)
- `charge_king`: ملك الشحن بمستوياته (`Modules/EventChargeKing`). **مستويات التارجت الشهرية (`target_events`) اتدمجت فيها**، والفعالية بفترة مخصصة (`period_event`) اتشالت.
- `event_weekly_cp`: حدث الـCP الأسبوعي (`Modules/EventWeeklyCp`، `requires: cp`) — راجع FEATURE.md بتاعها.
- `game_welfare`: رفاهية الألعاب، فعالية يومية بمستويات رهان (`Modules/EventGameWelfare`، الألعاب اختيارية).

## بتعتمد على إيه
المستخدمين (`base:users@1`)، والمتجر (`mall@^1`)، و**Rewards** (`rewards@^1`: كل الجوايز تتدفع وتتسمّى منها)، والمحفظة (`wallet@^1`: الكوينز بتتدفع من Rewards، والاسترجاع بـ`CoinReclaim`)، وجدول الشحن `charges` (ملك الشحن). اختياري: `banners_splash`.

**ميزات تانية بيبصّ عليها من غير ما يسمّي كلاس منها (كلها اختيارية، `optional` في `feature.json`، ولكل واحدة Null في البيس):**
| الميزة | بتيجي عن طريق | من غيرها |
|---|---|---|
| الهدايا | `GiftCatalogue` (هدايا الفعالية، والـpicker، وأول 3 هدايا للسيدر) و`GiftLedger::eventBoard/eventTotal/eventTotalsAbove` (ترتيب المرسلين والمستلمين وأصحاب الأماكن؛ جانب صاحب المكان اسمه `place_owner`) | الفعالية مابتعدّش هدية: التوب فاضي والأمر مابيدفعش حد، والفورم مابيعرضش اختيار الهدايا |
| الـCP | `CoupleGiftTotals` (للـ`event_weekly_cp` بس) | مفيش CP: مفيش ترتيب |
| ميزة بتسجّل نوع جايزة (VIP والمتجر والأوسمة والشارات...) | Rewards (`EventPrizes`) | النوع مابيظهرش في الفورم ولا بيتدفع |
| البانرات | `BannerMarketplace` (الأحداث بتضيف علاقة `generalRole` على موديل البانر اللي الـport بيدّيه) | العلاقة مابتتسجّلش |

## الربط بالبيس
- **اللوحة (feature.json):** `panel_screens`: `general-rols` و`event-reports`. `panel_menu`: قسم Events (الإضافات بتحط عناصرها فيه). `panel_permissions`: `*-general-roles` و`browse-event_report` و`return-switch-event_report` (كلها legacy).
- **الميجريشن:** 22 ملف في `Database/Migrations` (آخرها `2026_11_15_100000` لأعمدة `rewards.side/rank_from/rank_to` و`winners.side`).
- **ميجريشن `2026_10_20_100000`** بتسجّل الصفوف الموجودة على السيرفرات القديمة كصفوف الميزة (تسجيل بس، ماتغيّرش حاجة).
- **علاقة البانر:** `generalRole` بتتسجّل من الـprovider على موديل البانر اللي `BannerMarketplace::bannerModel()` بيرجّعه (`resolveRelationUsing`)، ولو البانرات مش متركّبة مابتتسجّلش.
- **حارس حذف جوايز Room Boom** (`RoomBoomRewardDeleteGuard`) مابقاش بيتسجّل من هنا: بيتسجّل من الـprovider بتاع Room Boom (ملكه).

## الملفات
- `Modules/Events/**`: Entities (`WeeklyStar`, `Winner`, `Reward`, `WinnerReward`, `GeneralRole`)، Services (`EventRewardReportsService`, `EventSpotlightService`, `EventMedalCatalogueService`, `EventBadgePrizesService`, `EventHubService`, `CoinReportSources`, `RechargeTotals`: اللي اتشحن في فترة، بتخدم ملك الشحن)، Support (الـregistries، وكلاسات التقارير، والمشترك بين الإضافات: `EventPrizes` (الجوايز عن طريق Rewards) و`GiftBoards` و`GiftFields` و`PrizeChoices` و`PrizeGrid` و`EventHubCards` و`EventGiftBadges`)، Http (`EventHubController` للتطبيق، وللوحة `GeneralRoleController`, `EventReportController`, `EventReportAction`)، Transformers المشتركة، view `event-reports`.
- جداول: `weekly_stars`, `weekly_star_gifts`, `rewards`, `winners`, `winner_rewards`, `general_roles`.
- تستات: `Modules/Events/Tests/Feature/*` (منها `EventPrizesTest` و`EventPagesWordsTest` و`EventsInstallRemoveTest`).

## إزاي تتشال
1. `php artisan feature:remove events --apply`: بترفض لو أي إضافة لسه متركّبة (بتتشال الأول).
2. الجداول والبيانات بتفضل. شاشتي التقارير والقواعد بيختفوا من المنيو.

## يتراجع وقت التركيب
- ترجمات مفاتيح الفعاليات (`admin.weekly_star` و`event_period` وصفحات `*_page_*` وغيرها) لسه في ملفات lang البيس.
- `RechargeTotals` (ومعاها ترتيب ملك الشحن) بيقروا `charges` و`coin_logs` (جداول بيس) مباشرة، ويتحوّلوا لـport الشحن لما ميزة الشحن تتفصل.
- ناس بره الأحداث لسه بتسمّي كلاس منها (مالكها يصلّحها): view `partials/language-tabs.blade.php` في `HostLevel` (`GeneralRole`)، وتستات في `Achievement` و`Wallet` و`AgencyApp` بتقرا `Reward` و`ChargeKing`.
- **الـPK الرسمي:** اسمه الداخلي لجانب صاحب الغرفة لسه `roomowner` في أمر الفايزين، لكنه بيتحوّل لـ`place_owner` قبل ما يسأل دفتر الهدايا.

## للمطورين
**الأحداث: استخدمها، واعمل نوع فعالية جواها.**

**الخلاصة:** الأحداث بتقدّم **أربع ports** للبيس والميزات التانية، و**registries في السيرفر** بتسجّل فيها أي إضافة نوع فعالية جديد، والجداول المشتركة (`weekly_stars` وجوايزها). كل نوع فعالية **إضافة جوه الأحداث**، والاتجاه واحد: الإضافة بتسأل الميزة اللي فوقها (بالـport بتاعها) وبتسجّل نفسها عند الأحداث، والأحداث ما بتعرفش أسماء الإضافات.

### 1) استخدم الميزة من ميزتك
الـports كلها في `Modules\Events\Ports`، بتجيبها بـ`app(...)`، ومتربطة دايمًا: لو `events` مش متركّبة بتديك Null بيرجّع فاضي من غير ما يرمي استثناء.

| الـport | الـmethods وبترجّع إيه | من غير الأحداث (Null) |
|---|---|---|
| `EventRewardReports` | `list(string $type, ?int $id, int $perPage, int $page): array{items, total}` (النوع: `weekly_star` أو `pk_event`)، و`reclaim(string $type, int $rewardId): bool` (النوع: `weekly` أو `pk`؛ `true` بس لو الجايزة اتشالت واللي منحته اتسحب)، و`userCoinReport(int $userId, ?string $startDate, ?string $endDate): array` (صفوف كوينز الفعاليات والجايزة اليومية لتقرير الكوينز) | `['items' => [], 'total' => 0]` و`false` و`[]` |
| `EventSpotlight` | `previousWinnerCard(string $eventType): array` ← `[avatar, avatar2, name, name2]`، والنوع: `pk_event` أو `weekly_star` أو `charge_event` أو `weekly_cp` | `[null, null, '', '']` |
| `EventMedalCatalogue` | `levels(array $append): array` ← صفوف مستويات أوسمة الفعاليات لتاب الأوسمة المخصصة | `[]` |
| `EventBadgePrizes` | `current(string $today): array` (`Y-m-d`) ← جوايز الشارات للفعاليات اللي لسه ماخلصتش، من الأقدم، ثم بالمركز | `[]` |

وواجهة عامة بتتسأل بـ`FeatureCalls` (من غير الأحداث بترجّع إجابة المستهلك): `event_spotlight.previous_winner_card` (النوع) ← `[avatar, avatar2, name, name2]` لكارت البانر، و`events.rule_text` (النوع، اللغة) ← نص القواعد.

```php
use Modules\Events\Ports\EventRewardReports;
use Modules\Events\Ports\EventSpotlight;

$prizes = app(EventRewardReports::class)->list('pk_event', null, 20, 1);   // ['items' => [...], 'total' => N]
[$avatar, , $name] = app(EventSpotlight::class)->previousWinnerCard('weekly_star');
```
في التطبيق (Dart): الأحداث ميزة في `lib/src/features/events` (`feature.yaml`، `id: events`، مكوّنها `web_view`) وبتنادي `GET /api/events` (`EventsEndPoints.hub`) وبترسم تاب الفعاليات (`EventHubItem` و`EventsHubRepository`). مفيش API تانية بتستخدمها ميزة تانية. التطبيق بيفتح صفحة ويب الفعالية من الكارت أو من بانر `type=event` بـ`openEventPage(context, url)` (`lib/src/core/utils/open_event_page.dart`)، والـurl جاي من `general_roles.url` اللي بيتظبط في اللوحة.

### 2) الأحداث والأماكن (events / slots)
- **الأحداث (events) اللي بتطلع:** الأحداث نفسها مابتطلّعش حدث. إضافاتها بتبعت إشعار الفايز (`CustomNotification::weeklyStarWinner($user, $rank)` من نجم الأسبوع، و`CustomNotification::pkEventWinner($user, $rank, $pkType)` من الـPK). مفيش حدث وسام (الأوسمة المخصصة اتشالت 11-11). **اللي بتسمعه:** مفيش.
- **الـslots في السيرفر:** الـregistries، كلها static وبتسجّل من `boot()` بتاع الـprovider بتاع إضافتك. كل مفتاح ليه مالك واحد (`$owner`): تسجيل تاني من مالك مختلف بيرمي `LogicException`، ومن نفس المالك بيستبدل، والمفتاح لازم يطابق `^[a-z][a-z0-9_]*$` وإلا `InvalidArgumentException`.

| الكلاس | بتسجّل إيه | لو إضافتك مش متركّبة |
|---|---|---|
| `Modules\Events\Support\EventReportTabs::register($name, $label, $order, $owner, fn (string $permission): Grid)` | تاب في شاشة Event Reports | التاب مش موجود |
| `Modules\Events\Support\EventSpotlightSources::register($eventType, $owner, fn (): array)` | آخر فايز لكارت البانر `[avatar, avatar2, name, name2]` | `[null, null, '', '']` |
| `Modules\Events\Support\EventMedalSources::register($key, $order, $owner, fn (array $append): array)` | صفوف الأوسمة (جوايز `achievement`) | مفيش صفوف |
| `Modules\Events\Support\EventRewardKinds::registerReclaim($kind, $owner, $receiveType, $find, $winner, $coinLogType)` و`registerList($type, $owner, $list)` | استرجاع جايزة محفوظة في جدول إضافتك + قايمتها لـ`EventRewardReports` | الاسترجاع بيرجّع «الجايزة مش موجودة»، والقايمة فاضية |
| `Modules\Events\Support\GeneralRoleDefaults::seed($type, $attributes)` | صفحة قواعد فعاليتك (create-only، مابتكتبش فوق تعديل الأدمن) | — |
| `Modules\Events\Services\CoinReportSources::register($type, $owner, fn (int $userId): Builder)` | صفوف كوين نوع جديد في تقرير كوينز المستخدم (زي `daily_prize` في `Modules/DailyPrize`) | — |
| `Modules\Events\Support\EventHubCards::register($type, $owner, $order, $titleKey, $subtitleKey, fn (): ?array)` | كارت فعاليتك في تاب التطبيق (النافذة: `['starts_at' => Carbon, 'ends_at' => Carbon]` أو `null`؛ النوع هو نوع صف `general_roles` اللي رابطه صفحة الفعالية) | الكارت مش موجود |
| `Modules\Events\Support\EventGiftBadges::register($eventType, $owner, $nameKey)` | الشارة اللي بتتحط على هدايا الجولة الشغّالة لفعالية بتختار هدايا (يجاوب `gift_badges.events`) | مفيش شارة |
| `Modules\Events\Support\EventBadgePrizeSources::register($eventType, $owner, fn (string $today): array)` | صفوف جوايز الشارات اللي لسه ماخلصتش (يجاوب port `EventBadgePrizes`) | مفيش صفوف |
| `Modules\Events\Support\EventRewardUsage::for($kind, $targets, $shape)` | جواب «العنصر ده مستخدم فين» لـRewards من جدول جوايز إضافتك (من `RewardUsage->register` في الـprovider) | — |

- **الـslots في التطبيق:** مفيش. نقطة الدخول الوحيدة بانر `type=event` (`event_type` = نوع الفعالية) والكاروسيل الرئيسي (`lib/src/features/home/presentation/banner/view/banner_screen.dart` و`.../home/view/components/carousel_page_view.dart`).
- **الـslots في اللوحة (panel):** الأحداث بتملك قسم المنيو «Events» وكل إضافة بتحط عنصرها فيه من `feature.json` بتاعها (`panel_menu`). وفيها `HandleActionRegistry::register('<slug>', [...])` بتسجّل بيها الإضافة صلاحية حذف موديلاتها (`deletePermissions`) وأزرار الصف (`actions`، زي زرار استرجاع الجايزة في Event Reports).
- الجداول المشتركة (`weekly_stars` بعمود `type`، `winners`, `rewards`, `winner_rewards`) تقدر تكتب فيها بنوع فعاليتك (`type` جديد)؛ **ماتعدّلش صفوف نوع تاني.**

### المحفظة المطلوبة
الأحداث بتعلن في `wallet_credit_types` التلات أنواع `weekly_cp` و`charge_event` و`weekly_star` (والـPK بيعلن `pk_event` في إضافته، ورفاهية الألعاب `game_welfare`). كل الكوينز بتتدفع من Rewards بمفتاح دفعة (فالدفع مابيتكررش)، والاسترجاع بـ`CoinReclaim` (`EventRewardReports::reclaim`). مفيش أنواع سجل (ledger) خاصة بالأحداث نفسها غير دي.

### 3) اعمل إضافة جوّه الميزة دي
**شكل `feature.json`** (نموذج حقيقي: `Modules/EventPk/feature.json`):
```json
{
    "contract": "2.1",
    "slug": "pk_event",
    "kind": "addon",
    "parent": "events",
    "version": "1.0.0",
    "name": { "key": "pk_event::feature.name" },
    "description": { "key": "pk_event::feature.description" },
    "app_switch": "pk_event",
    "requires": ["base:users@1", "events@^1"],
    "namespace": "Modules\\EventPk"
}
```
المفتاح اللي بيربطها بالأم في الباك‌إند اسمه `parent` (مش `of`؛ `of` اسم المفتاح في `tools/features.yaml` بتاع التطبيق). لو إيفنتك مبني على ميزة تانية ضيفها في `requires` (`"cp@^1"` في `event_weekly_cp`، و`"wallet@^1"` في `charge_king`).
- جوه `slots` في نفس الملف: `routes` (`api`/`web`)، و`data` (الجداول والميجريشنات)، و`schedules` (الأوامر المجدولة)، و`panel_permissions`، و`panel_screens`، و`panel_menu`.

**الملفات اللي لازم تتعمل** في `Modules/<الاسم>/`: `feature.json`، و`module.json` (`providers` فيه الـprovider)، و`Providers/<الاسم>ServiceProvider.php`، وفولدر `Routes`، وميجريشنات إضافتك في `Database/Migrations`، وسيدر `Database/Seeders/<الاسم>BootstrapSeeder.php` بيستدعي `GeneralRoleDefaults::seed`، و`FEATURE.md`، و`market/listing.json`.

**المكان اللي بتسجّل فيه نفسها:** `boot()` في الـprovider، بالـregistries اللي فوق (مثال حقيقي من `Modules/EventPk/Providers/EventPkServiceProvider.php`):
```php
EventReportTabs::register('pk_event', 'admin.pk_event', 30, 'pk_event', fn (string $permission) => app(PkRewardReportGrid::class)->make($permission));
EventSpotlightSources::register('pk_event', 'pk_event', fn (): array => app(PkEventAnswers::class)->previousWinnerCard());
EventMedalSources::register('pk_event', 20, 'pk_event', fn (array $append): array => app(PkEventAnswers::class)->medalRows($append));
EventRewardKinds::registerList('pk_event', 'pk_event', fn (?int $id, int $perPage, int $page): array => app(PkEventAnswers::class)->listPrizes($id, $perPage, $page));
```
إيفنت مبني على ميزة تانية: `Modules/EventWeeklyCp` (بيسأل port الـCP: `Modules\CP\Ports\CoupleGiftTotals`) هو المثال الأقرب؛ قسمه «للمطورين» فيه التفاصيل. وأي إضافة بتبصّ على VIP أو الهدايا بتعمل زيها: `VipCatalog::relation($this)` في موديل الجايزة، و`GiftBoards`/`GiftFields` من الأحداث، من غير `use` لكلاس من الميزة التانية (التستين `EventsRunWithoutTheirNeighboursTest` و`EventsPortsCutTest` بيمسكوا أي حافة جديدة).

**اللي بتعتمد عليه الأحداث نفسها (`requires` الحقيقي):** `base:users@1` و`mall@^1` و`rewards@^1` و`wallet@^1` (اختياري `banners_splash`)، وإضافتك بتحط `events@^1.4.11` وفوقها اللي هي محتاجاه.

**التركيب والشيل:**
```bash
php artisan feature:install events --apply
php artisan feature:install pk_event --apply     # بتركّب events قبلها لو مش متركّبة؛ من غير --apply بتطلّع خطة بس (وفي الإنتاج محتاجة --backup-done)
php artisan feature:open pk_event                # السويتش بيتعمل مقفول
php artisan feature:remove pk_event --apply      # الإضافات الأول، وبعدها events
```
في التطبيق: `python3 tools/apply_features.py` بيقرا `feature.yaml` جوه كل ميزة؛ الأحداث ليها واحدة (`lib/src/features/events`) والإضافات ملهاش، فمفيش حاجة تتركّب من ناحية التطبيق للإضافة.

### 4) الإعدادات والصلاحيات والمنيو
- **الإعدادات:** مفيش مفاتيح إعدادات (`Config/config.php` فيه الاسم بس). المتحكم الوحيد سويتش `app_features` لكل إضافة (باسم الـslug، مقفول وقت التركيب، `feature:open` بيفتحه)، ونص قواعد كل فعالية في شاشة **Event Rules** (جدول `general_roles`، نوع الفعالية هو المفتاح).
- **الصلاحيات (كلها legacy، فئة `Events`):** `browse-general-roles` و`create-general-roles` و`edit-general-roles` و`delete-general-roles` و`show-general-roles` لقواعد الفعاليات، و`browse-event_report` و`return-switch-event_report` للتقارير وزرار «استرجاع الجايزة» (الأدمن بس).
- **شاشات اللوحة:** `general-rols` (resource كامل) و`event-reports`.
- **المنيو:** قسم **Events** فيه **Event Reports** (`event-reports`) و**Event Rules** (`general-rols`)، وكل إضافة بتضيف صف تحته.

### UserPayload keys

مفاتيح `App\Support\UserPayload` اللي الميزة دي بتسجّلها أو بتجاوب عليها (الأساس ما بيعرفش أسماء الميزات؛ الشرح هنا). الافتراضي بيكتبه اللي بيسأل في مكانه.

- `main_cp` (DataUserResource cp)

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `events.rule_text` (HostLevelService::ruleText (an event's rules in a language; '' without the feature))

## سجل التغييرات
الإصدارات بعد 1.4.0 في `CHANGELOG.md` (آخرها 1.4.20).
- **1.2.1 (11-07):** عدّاد الصفحات بيبدأ بالأيام من ناحية القراية (كان متثبّت يسار-يمين فبيتقري مقلوب بالعربي)، واسم جايزة المنتج بيطلع بلغة الصفحة (`EventPrizes::label($prize, $lang)`: عمود الإنجليزي لو فيه، وإلا الاسم الأصلي).
- **1.2.0 (11-07):** الأحداث ميزة والفعاليات إضافات جواها. الفعالية بفترة اتشالت (ميجريشن `retire_the_event_period_add_on`) ومستويات التارجت اتدمجت في ملك الشحن، وكل الجوايز عن طريق Rewards (`EventPrizes`). صفحات الويب كلها على القالب المشترك `events::webview.look` (توكنز، غامق، RTL، من غير لون مكتوب ولا خط أقل من 12px). جانب صاحب المكان في دفتر الهدايا بقى `place_owner`.
- **1.0.0 (فصل 10-20):** النواة بقت ميزة لوحدها (`events`) وكل نوع فعالية إضافة جواها بصف سويتش وميجريشن وصلاحيات ومنيو. الـregistries الأربعة بدل ما النواة تنادي كلاسات الإضافات. جدولة الأوامر اتنقلت من `Kernel` لكل إضافة. `EventsBootstrapSeeder` اتقسم على الإضافات. اتشالت 4 سيدرز ميتة (`PkEventSeed`, `WeeklyStarSeeder`, `PreviousWeeklyEventWinnersSeeder`, `RemoveChargeReward`) ومفيش حد بيناديها.
- **1.1.0 (فصل نضيف 10-21):** الأحداث وإضافاتها مابتسمّيش كلاس ميزة تانية: VIP عن طريق `VipCatalog::relation`، والهدايا عن طريق `GiftCatalogue` و`GiftLedger` (`eventBoard`/`eventTotal`/`eventTotalsAbove`)، والـCP عن طريق `CoupleGiftTotals` (بقى في `App\Contracts`)، والوكالات عن طريق feature calls، والبانرات عن طريق `BannerMarketplace`. حارس Room Boom اتنقل لـRoom Boom. اتشال الكود الميت (`WeeklyStarGift` وعلاقات وscopes ما حدّش بينادي عليها وكود معلّق وimports) والمكرر (`dayEnd` = `endToday`، وبناء قوايم الجوايز التلاتة، وتقريري الجوايز). ترتيب ملك الشحن راح لإضافته. جدول `charge_king_rewards` الميت اتمسح (ميجريشن في البيس + نسخة احتياطية).

## الواجهة العامة (FeatureCalls)
بتجاوب المفاتيح دي لباقي الميزات: event_reports.user_coin_report, event_spotlight.previous_winner_card, event_medals.levels, event_badges.current, gift_badges.events, events.rule_text.
- **1.4.0 (11-15):** لوك كل فعالية جواها (القالب المشترك اتشال)، و`EventPrizes::tiles` (بلاطة المنتج: صورة واسم ومدة، قراية واحدة لكل نوع)، و`GiftBoards::ranked` و`UserAvatars::profiles` (لوحتين وقراية واحدة للمستخدمين)، وميجريشن أعمدة `rewards.side/rank_from/rank_to` و`winners.side` للنجمة الأسبوعية.
