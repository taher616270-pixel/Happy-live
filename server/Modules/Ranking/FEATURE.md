# الترتيب

## بتعمل إيه
- لوحات الترتيب في التطبيق: الثروة (المرسلين) والجاذبية (المستقبلين) واللاكي والألعاب، على اليوم والأسبوع والشهر. لوحة الوكالات وتابها بتسجّلهم ميزة الوكالات من عندها (`RankingSource`) فبتظهر لما تتركّب بس؛ والـCP مش جزء من الترتيب (قرار المالك 11-24: ليه حدثه).
- كل لوحة بتتقرا من Redis (sorted set لكل قسم وفترة)، وكل 15 دقيقة `ranking:backfill` بيعيد بناء الفترة الحالية من اللي طلّعته الهدايا واللاكي والألعاب (`ScoreHistory`)، فأي فقد في Redis بيتصلح لوحده.
- لوحة أعلى المستخدمين في الرئيسية (`ranking/top_user_ranking`).
- **الفترات:** اليوم من 00:00 والشهر من أول يوم فيه، والأسبوع من الأحد للسبت ثابت (قرار المالك 11-26): مفيش إعداد بيحرّكه، والنافذة كلها في `RankingScoreService::weekWindowAt`. الأسبوع اللي كان مفتوح وقت النشر بيكمّل لنهايته القديمة (مفتاح `ranking_legacy_week` اللي بيكتبه الأمر لمرة واحدة `ranking:freeze-legacy-week`)، والأيام بعده لحد أول أحد فترة قصيرة لوحدها (سيرفر أسبوعه من السبت: السبت لوحده).
- **صور اللوحة من لوحة التحكم:** لكل قسم (الثروة والجاذبية واللاكي والألعاب) 3 إطارات للبوديوم وخلفية، الأدمن بيبدّلهم من صفحة «Ranking > Podium frames» (`ranking.frames.manage`)، والتطبيق بيرسم المرفوع بس وباقي اللوحة بتفضل بالمدمج؛ وزرار الكأس في هيدر الصفحة أيقونة ممكن تتبدّل (`ranking.header.prizes`).
- **لوحة الترتيب في لوحة التحكم (قراية بس):** صفحة «Ranking > Ranking board» (`ranking-board`، صلاحية `ranking.board.view`) بتعرض نفس لوحات التطبيق (الثراء والجاذبية والألعاب وهدايا الحظ، والوكالات لو الميزة مركّبة) لكل ساعة/يومي/أسبوعي/شهري، من نفس القراية والبناء بتوع الـAPI (`RankingService::panelBoard`) فالأرقام هي أرقام التطبيق؛ بتظهر كل الدرجات للي معاه الصلاحية، والرقم المعروض هو الرقم العلني للشخص مش users.id.
- أرقام الدرجات (score) مابتخرجش غير لصاحبها ولمدير وكالته (`RankingVisibility`)، والفرق عن اللي فوقه (`gap_to_above`) بيطلع على كل الصفوف بقرار المالك.

## إضافاتها
- `ranking_rewards` (مكافآت الترتيب اليومية والأسبوعية والشهرية): `Modules/RankingReward`، بتتطلب `ranking@^1.7.1` و`rewards@^1.2`.

## بتعتمد على إيه
مستخدمين البيس (`base:users@1`) بس. **مابتقراش جدول ولا كلاس ميزة تانية:** الدرجات بتيجي من اللي بيطلّعها (الهدايا واللاكي والألعاب) عن طريق `RankingFeed` وقت ما تحصل، وبتتعاد من تاريخها عن طريق `ScoreHistory` وقت إعادة البناء (`ranking:backfill`) وحساب الجوايز. اللي بيعرف يشوف درجات وكالة بيجيب من الوكالات عن طريق `AgencyDirectory::managedAgencyIds` (من غيرها: محدش). الهدايا والأحداث بتجاوب عن طريق `FeatureCalls` و`UserPayload`. الوكالات بتسجّل لوحتها في `RankingSources` وتابها في التطبيق (`ranking.tab`) من ميزتها هي. من غير أي واحدة من دول اللوحة بتبقى فاضية ومفيش حاجة بتقع.

## الربط بالبيس
- **واجهة في البيس:** `Modules\Ranking\Ports\RankingFeed` (`add` و`addBatch` و`gamePlayed`). مسار الهدايا (`SendGiftService`) وجوب اللاكي (`ProcessLuckyGiftPostJob`) ولعبة الليدر (`LeaderCCgameController`) بيناديوها من غير ما يسمّوا الميزة. من غير الميزة بتتربط `NullRankingFeed` ومحدش بيتحسب له شيء. كل نداء best-effort محاط بـtry/catch عند صاحبه.
- **واجهة القراية (تاريخ الدرجات):** `Modules\Ranking\Ports\ScoreHistory` وسجلها `ScoreHistories`: كل ميزة بتطلّع نقط (الهدايا: `GiftsScoreHistory`، اللاكي: `LuckyScoreHistory`، الألعاب: `GamesScoreHistory`) بتسجّل نفسها من provider بتاعها وبتقول «كام نقطة لكل عضو في نافذة وقت». الترتيب بيجمع الإجابات عضو عضو (الثروة = giftPrice الهدايا العادية + دوران اللاكي). قسم ماحدش مسجّله = لوحة فاضية.
- **واجهة تانية:** `Modules\Ranking\Ports\ScoreVisibility` (`isSelf` و`maySeeScoreOf` و`maySeeAgencyScore`) للميزات اللي بترسم صفوف (التريب). من غير الميزة `HiddenScores`: ولا درجة بتظهر.
- **راوتات:** راوتين API بنفس المسارات والـmiddleware القديمة في `Modules/Ranking/Routes/api.php` (`POST ranking` و`GET ranking/top_user_ranking`)، و3 راوتات أدمن في `Routes/web.php` لصفحة الإطارات (`ranking-frames` و`ranking-frames/update` و`ranking-frames/reset`).
- **الجدولة والأوامر:** `ranking:backfill` (كل 15 دقيقة) و`game:backfill-ranking` من `RankingServiceProvider` بنفس الأسماء.
- **اللوحة:** شاشة `ranking-frames` (`panel_screens`)، قسم «Ranking» في المنيو فيه «Podium frames»، وصلاحية `ranking.frames.manage` (للأدمن افتراضيًا).
- **التبديل:** صف `app_features` بـslug `ranking`. ميجريشن `2026_10_18_120000` بتفتحه على السيرفرات اللي الميزة شغالة عليها (insert-if-missing، ومابتشتغلش غير والموديول مفعّل)، والتركيب الجديد بيعمله مقفول.

## الملفات
- باك: `Modules/Ranking/**`: `Services/{RankingService,RankingScoreService,GameRankingService,RankingVisibility}`، `Repositories/RankingRepository`، `Http/Controllers/{RankingController,RankingFramesController}`، `Support/{RankingHelper,ScoreFeed}`، `Console/*`، `Routes/api.php`.
- جداول: مفيش (ميجريشن الميزة التلاتة: علمين قديمين في الإعدادات وصف التبديل `2026_10_18_120000`). الميزة بتكتب Redis بس، ومابتقراش جدول ميزة تانية (كل الدرجات من `ScoreHistory`).
- إعدادات: ماعندهاش (الأسبوع من الأحد ثابت)؛ الأمر لمرة واحدة بيكتب `ranking_legacy_week` و`week_freeze_done_at.ranking`. ومفاتيح الإطارات في إعدادات التطبيق (`app_icons`)، مفاتيح Redis `rank:{section}:{period}:{bucket}` ومعاها watermark وsnapshot.
- تطبيق: `lib/src/features/ranking/**` (موجود)، والتماس اللي لسه في البيس مدوّن في كارت التطبيق.
- تستات: `Modules/Ranking/Tests/Feature/*` (منها `RankingStandsAloneTest` للفصل و`RankingPortsTest` و`RankingPodiumFramesTest` و`RankingFramesPageTest` و`RankingInstallRemoveTest`).

## إزاي تتشال
1. تشيل `Ranking` من `modules_statuses.json`: الواجهتان بيتربطوا Null (الهدايا والألعاب تكمل من غير ترتيب)، والراوتات الأربعة بتختفي.
2. مفتاح Redis بيفضل لحد ما ينتهي (TTL)، ومفيش جداول فبالتالي مفيش بيانات تتأثر.
3. إضافة `ranking_rewards` لازم تتشال قبلها (بتتطلب `ranking`).

## محتاج تطوير
- مفيش حاجة معلّقة داخل الميزة. اتشال: جدول `gift_rankings` (ميت، ميجريشن `2026_10_21_130000` في البيس بتعمل نسخة `gift_rankings_backup_20261021` لو فيه صفوف)، موديل `GiftRanking`، `RankingUserResource`، ومراقب `CoinGameUserObserver` ومنفذ `gameBoardsChanged` (كانوا بيمسحوا كاش `game_rank_db:*` وماحدش بيكتبه)؛ و`GameRankingResource` و`NewAgencyRankingResource` اتنقلوا لأصحابهم (الألعاب والوكالات).

## للمطورين
**الخلاصة بصراحة:** هنا الـslots والأحداث والأفعال والمحفظة والاعتماديات بالترتيب (الأقسام تحت). الترتيب بيقدّم لميزتك **4 ports**: `RankingFeed` (تقوله إن حاجة اتحسبت)، و`ScoreHistory` (تقوله كام اتحسب في فترة، لما يحتاج يعيد البناء)، و`ScoreVisibility` (تسأله مين يشوف الدرجة)، و`RankingSource` (تسجّل لوحتك جواه). **مابيبعتش أي حدث ومابيسمعش أي حدث.** اللي مش موجود مكتوب إنه مش موجود.

### التثبيت والإزالة
```bash
php artisan feature:install ranking      # راوتين API و3 راوتات أدمن، شاشة الإطارات، جدولة ranking:backfill، مفتاح تشغيل (مفيش جداول)
php artisan feature:remove ranking --apply   # الراوتات بتختفي والـports بترجع Null؛ مفيش داتا بتتمسح (صور الإطارات المرفوعة بتفضل)
```
- بيرفض الإزالة لو `ranking_rewards` مركّبة: شيلها الأول. التطبيق بيشوف `ranking` مقفول من `app-check` فالتابات بتختفي.

### الـports (سيرفر)
- **`Modules\Ranking\Ports\RankingFeed`**: `add($section, $member, $points)` و`addBatch([section => [member => points]])` و`gamePlayed($userId, $coins)`. الأقسام: `wealth|charm|agency|lucky|games`. بتناديه **بعد ما الفلوس تتأكد**، جوّه try/catch عندك (best-effort: لو Redis وقع، `ranking:backfill` بيصلح كل 15 دقيقة من تاريخ الميزات اللي بتطلّع نقط). من غير الميزة بيتربط `NullRankingFeed` ومفيش حاجة بتتحسب.
- **`Modules\Ranking\Ports\ScoreVisibility`**: `isSelf` و`maySeeScoreOf($member, $agencyId)` و`maySeeAgencyScore($agencyId)`. استخدمه قبل ما تطلّع أي درجة في صف لوحة. من غير الميزة `HiddenScores` بيرد لا على كله.
- **`Modules\Ranking\Ports\RankingSource`** (تسجيل لوحة من عندك): ممكن تضيف قسم جديد للوحة. نفّذ `section()` و`hydrate($topN)` و`present($rows)`، وسجّله من provider بتاعك:
```php
$this->callAfterResolving(RankingSources::class, fn (RankingSources $s) => $s->register(new MyRankingSource()));
```
  قسمين مش ممكن يتسجّلوا بنفس الاسم من كلاسين (بيرمي `LogicException`). مثال شغّال: `Modules/AgencyApp/Services/AgencyRankingSource`.
- **`Modules\Ranking\Ports\ScoreHistory`** (تاريخ نقطك للترتيب): لو ميزتك بتطلّع نقط، نفّذ `sections()` و`scores($section, $from, $to, $fromExclusive)` (عضو => نقط، من غير الأعضاء الصفر) وسجّله من الـprovider: `$this->callAfterResolving(ScoreHistories::class, fn ($h) => $h->register(new MyScoreHistory()));`. نفس تركيب النقط اللي بتبعتها `RankingFeed` وقت الحدث، وإلا اللوحة المعاد بناءها هتختلف عن الحية.

### الـslots والأحداث
- **أحداث سيرفر: اللي بتطلّعه مفيش، واللي بتسمعه مفيش.** لو عايز تضيف نقط: نادِ `RankingFeed`.
- **slot سيرفر:** `RankingSources` (تسجيل لوحة، فوق). **الـslots اللي الترتيب بيعلنها في `feature.json` (`slots`):** `routes` (api وadmin)، و`panel_screens` (`admin-ranking-frames`)، و`panel_menu` (قسم Ranking > Podium frames)، و`panel_permissions` (`ranking.frames.manage`)، و`app_icons` (مفاتيح `ranking.header.prizes` و`ranking.header.ranking` و`ranking.frame.<wealth|charm|games|lucky>.<first|second|third>` و`ranking.background.<wealth|charm|games|lucky>`)، و`theme_looks` (النقطة `ranking.board`: `classic` أو `unified`)، و`data` (سيدر الإعدادات وصف التبديل)، و`schedules` (`ranking:backfill` كل 15 دقيقة). **الترتيب مابيملاش slots في ميزات تانية** غير إنه بيسجّل في التطبيق `homeActions` و`ranking_cards`.
- **slot التطبيق:** `rankingTabs` (`SlotRegistry<RankingTab>('ranking.tab')` في `lib/src/core/base/ranking_tab.dart`): أي ميزة تضيف تاب لشاشة الترتيب من غير ما الشاشة تستورد الميزة. الحقول: `id` و`order` و`titleKey` (مفتاح ترجمة) و`feature` و`builder` أو `scopedBuilder` (ياخد `RankingTabScope`). مثال حقيقي: `lib/src/features/agency/presentation/ranking/agency_ranking_tab.dart` (تاب الوكالات، بيتسجّل في `ranking.tab`).
  اللي مش مسجّل (الوكالات) مش بيظهر: تاب بيظهر لما صاحبه يسجّله بس. الترتيب نفسه بيسجّل في `homeActions` زرار الكأس (`ranking`) وكروت الثروة والجاذبية (`ranking_cards`).
- **من التطبيق (للي بيقرا):** `lib/src/features/ranking/api.dart` بيصدّر `FetchRankingUC` و`RankingBloc` بس.

### الداتا اللي تقدر تقراها
- راوتين للتطبيق: `POST ranking` (الجسم: `class` للقسم 1=الجاذبية و2=الثروة و4=اللاكي و5=الوكالات و6=الألعاب، و`type` للفترة 0=ساعة و1=يوم و2=أسبوع و3=شهر) و`GET ranking/top_user_ranking`. مفيش جداول؛ الداتا في Redis (`rank:{section}:{period}:{bucket}`).
- **ممنوع** تقرا Redis ولا تستورد `RankingService` أو `RankingRepository` من ميزتك: استخدم الـports بس.

### اعمل إضافة جوّه الترتيب
- **الإضافة اللي موجودة مثال حقيقي: `ranking_rewards`** (`Modules/RankingReward/feature.json`): `"kind": "addon"` و`"parent": "ranking"` و`"requires": ["base:users@1", "ranking@^1.7.1", "rewards@^1.2"]` و`"optional": ["wallet", "mall"]` و`"app_switch": "ranking_rewards"`. الـ`slots` فيها: `routes.admin` (`Routes/web.php`)، و`data.tables`، و`panel_menu`، و`panel_permissions`.
- شكل `feature.json` لإضافة جديدة (الحد الأدنى):
```json
{ "contract": "2.1", "slug": "my_addon", "kind": "addon", "parent": "ranking",
  "requires": ["base:users@1", "ranking@1"], "namespace": "Modules\MyAddon",
  "slots": { "routes": { "api": { "file": "Routes/api.php" } } } }
```
- **الملفات:** `Modules/<X>/{feature.json,module.json,Providers/<X>ServiceProvider.php,Routes/*}`، وأي ميجريشن في `Database/Migrations` وتستات `Tests/` أو `tests/Feature/Ranking`. ممكن تقرا اللوحة من الترتيب عن طريق `RankingRepository` (زي ما بتعمل `ranking_rewards`)، لكن للإضافات الجديدة الأفضل الـports اللي فوق. الجدولة بتتسجّل من الـprovider بـ`callAfterResolving(Schedule::class, ...)` (زي `RankingRewardServiceProvider`).
- **التركيب والشيل:** `php artisan feature:install my_addon` و`php artisan feature:remove my_addon --apply`. الترتيب مايتشالش وإضافة شغالة (`feature:remove ranking` بيترفض).
- **التطبيق:** لو للإضافة جزء في التطبيق، في `tools/features.yaml` سطر بـ`of: ranking` وبعدها `python tools/apply_features.py`. تاب جديد بيتسجّل في `rankingTabs` (فوق).

### الإعدادات والصلاحيات والمنيو
- **الإعدادات:** الأسبوع من الأحد للسبت ثابت (قرار المالك 11-26): مفيش إعداد بيحرّكه، ونفس النافذة (`RankingScoreService::weekWindowAt`) بتخدم باكت Redis واللوحة الأسبوعية وجايزة الأسبوع، والأسبوع القديم المفتوح وقت النشر بيتقفل بـ`ranking:freeze-legacy-week` (dry-run افتراضيًا، `--apply` بيكتب الأسبوع والعلامة `week_freeze_done_at.ranking` في transaction واحدة وآخر خطوة). ماعندهوش مفاتيح إعدادات خاصة بيه. التطبيق بيختار شكل اللوحة من الثيم النشط (النقطة `ranking.board`). مفتاح التشغيل: `app_features` بـslug `ranking`.
- **الصلاحيات والمنيو:** الترتيب بيضيف صلاحية واحدة `ranking.frames.manage` وصف منيو واحد «Podium frames» تحت قسم «Ranking». مكافآت الترتيب بتضيف صفحتيها (`Ranking Prizes` و`Winners`) في نفس القسم و10 صلاحيات `browse|create|edit|delete|show` على `ranking-types` و`winner-rankings` (category `ranking rewards`، `default_positions: ["admin"]`).

### للمطورين: ranking_rewards
- **استخدامها من ميزتك:** مفيش port ولا حدث بتقدّمه (تفاصيله في `Modules/RankingReward/FEATURE.md`). تقدر تقرا `winner_rankings` بس، ماتكتبش فيه. ميزة بتملك لوحة وعايزة جوايز بتسجّلها في `RewardBoards::register` (زي ما بتعمل الألعاب).
- **الأحداث والـslots:** مفيش أحداث بتطلع (الأوسمة المخصصة اتشالت 2026-11-11)؛ مفيش slot لحد يسجّل فيه.
- **إضافة جواها:** مفيش حاجة مخصوصة لها؛ الإضافات بتتعمل على `ranking` نفسه (فوق).
- **الإعدادات والصلاحيات والمنيو:** مفيش إعدادات (الأسبوع من الأحد ثابت)، والصلاحيات العشرة وصفحتا قسم Ranking من `feature.json` بتاعها.

### الأفعال (FeatureCalls)
بتجاوب أربعة أفعال: `ranking_feed.add` (`$section, $member, $points`) و`ranking_feed.add_batch` (`[section => [member => points]]`) و`ranking_feed.game_played` (`$userId, $coins`)، وكلهم بيرجعوا `null` (إضافة نقاط، best-effort)؛ و`score_visibility.may_see_agency_score` (`$agencyId`) بترجّع `bool` (هل المشاهد يشوف رقم وكالة). من غير الميزة النداء بيرجع الـdefault اللي بتديه.

### المحفظة المطلوبة
مفيش: الترتيب مابيلمسش كوين ولا سجل محفظة. (جوايز الترتيب فلوس، وهي عند `ranking_rewards`.)

### اللي بتعتمد عليه (`requires`)
`base:users@1` بس.
