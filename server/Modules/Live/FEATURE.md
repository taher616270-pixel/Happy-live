# البث المباشر

## بتعمل إيه
- المضيف بيفتح بث فيديو. البث صف في جدول `rooms` بـ`type = 'live'` (صفوف الغرف ملك الغرف الصوتية، والبث بيعيش فوقها)، والمشاهدين بيدخلوا ويبعتوا هدايا ويكتبوا في الشات.
- **قايمة البثوث** (`GET api/live/streams`): البثوث اللي شغالة دلوقتي بس (`is_live` و`is_broadcasting`، والأخيرة بتتفتح أول ما المضيف ينشر فيديو فعلًا على المحرّك). مرتبة بالـtop ثم الأكتر مشاهدة، وبتتفلتر بالدولة وبالمحظورين.
- **إنهاء البث** (`POST api/live/streams/end`): المضيف بيقفل بثّه فورًا بدل ما يستنى مزامنة الحضور.
- **التكبيس** (`POST api/live/streams/taps`): عدّ قلوب المشاهدين. العدّاد الرسمي في Redis (`live:taps:{room}`، زيادة ذرية)، وكل ثانية يتبعت إجمالي واحد للغرفة مهما كان عدد الناس، وعند نهاية البث الإجمالي بيتسجّل في `live_tap_totals` (صف لكل بث). الحماية من الـauto-clickers: `ActionAbuseGuard` (5 ضغطات في الثانية).
- **المشاهدين الفريدين**: كل مشاهد بيتعدّ مرة واحدة في البث الجاري (`live_session_viewers` + العدّاد `rooms.live_viewers_total`) والاتنين بيتصفّروا مع نهاية البث. المضيف مش مشاهد لبثّه.
- **بلاغ على شخص جوه البث** (`POST api/live/reports`): `user_id` (المُبلَّغ عنه، ومش نفسك)، `type` (`functional_problem` أو `suggestion` أو `recharge` أو `other`)، `details` (10 لـ2000 حرف)، `image` اختيارية. بيتخزن في `f_live__reports`، وحد 5 طلبات في الدقيقة للشخص. صفحة «Live Reports» في اللوحة (صلاحية `live.browse-reports`) قراية بس. الحظر مش هنا (حظر الشات عند الشات).
- **شاشة اللوحة «Live Rooms»**: شاشة للأدمن وللدولة وللريجن (للريجن قراية بس).

## إضافاتها
| الإضافة | بتعمل إيه | سويتش التطبيق |
|---|---|---|
| `pk_live` (`Modules/LivePk`) | PK بين بثّين: خادم المعارك وتسجيلها وتسجيل نقاط الهدايا اللي اتبعتت وقت المعركة | `pk_live` |
| `live_team_pk` (`Modules/TaskStream`) | تحدي PK متعدد: فرق غرف بث، دعوات، جلسات PK بنقاط من الهدايا | `live_team_pk` |
| `live_beauty` (`Modules/LiveBeauty`) | الفلاتر والتجميل على كاميرا البث (بتشتغل على الموبايل، والسيرفر عنده السويتش بس) | `live_beauty` |

كل إضافة بتتركّب وتتشال لوحدها والبث شغّال. الإضافة بتوسّع البث؛ تعامل ميزة تانية مع البث (الهدايا مع PK مثلًا) بيمشي عبر port من الإضافة (راجع «الربط»).

## بتعتمد على إيه
- جدول البث `f_live__streams` (الموديل `LiveStream`) وجدول أدمنز ومقاعد البث بتوعه: البث ماعادش صف في `rooms` ومايقراش ولا يكتب في جداول الغرف. مصدر هدايا البث (`GiftRooms` kind='live') والإطارات بتاعته جوه الميزة.
- المستخدمين (`base:users@1`)، `ActionAbuseGuard`، `Common::sendToStream`، Redis، middleware `appFeatureEnable`.
- مفتاح `live` في `app_features`.

## الربط بالبيس
- **راوتات** (`Modules/Live/Routes/api.php`): `GET live/streams` و`POST live/streams/end` و`POST live/streams/taps` (throttle 120 في الدقيقة)، كلها تحت `appFeatureEnable:live` وبنفس ستاك الغرف (`auth:sanctum`, `checkLatestToken`, `generalBan`, `update.last.seen`).
- **مفيش port للغرف**: الغرف ماتعرفش البث خالص (اتشال `LiveBroadcast`). البث بيجاوب بنفسه `FeatureCalls` `live.stream_of` و`live.streams` (فريق PK بيسألهم)، وبيدّي المستخدم العلاقة `ownerLiveStream`، وبيلفّ بورت `GiftRooms` عشان الهدايا للبث.
- **حدث الويب هوك `Modules\Live\Events\LiveStreamWebhookReceived`**: راوت الويب هوك بتاع البث (`POST /api/live-utd-stream-webhook`، بتوقيع `live.utd_stream.callback_secret`) بيطلقه لـ`track_published` و`track_unpublished` و`pk_started` و`pk_ended`. البث بيسمع تراك الفيديو بتاع صاحب الغرفة (`BroadcastOnAirListener`): النشر ⇒ `is_broadcasting = 1` (البث بيظهر في القايمة)، والإيقاف ⇒ `0`. جزء المايك (الصوت ⇒ `live_times`) لسه في الويب هوك للوكالات.
- **جداول**: `live_tap_totals`, `live_session_viewers` + عمود `rooms.live_viewers_total` (ميجريشن `2026_06_12_120100`). الأسماء والـbytes زي ما كانت (اتنقلت من `database/migrations`)، فكل سيرفر قديم ليه الـ"Ran".
- **اللوحة** (`feature.json`): `panel_screens` تلات شاشات على نفس المسار `live-rooms` (أدمن: `Admin/Controllers/LiveStreamController`، دولة وريجن: ألياسات صغيرة فوق `PortalLiveStreamsController` + `LiveStreamsPortalTrait`). `panel_menu`: صف «Live Rooms» جوه قسم «Rooms & Live» (صلاحيته `browse-rooms` زي ما كانت). `panel_permissions`: `browse/show/edit/delete/create-live-rooms` (legacy). ميجريشن `2026_10_20_110000` بتسجّل الصف والصلاحيات الموجودة على السيرفرات القديمة كصفوف الميزة (تسجيل بس).
- **كروت لوحة التحكم (الرئيسية)**: البث بيسجّل أرقامه في كروت الغرف من غير ما الغرف تعرفه. صف «Live Rooms» في كارت توزيع الغرف (`dashboard.distribution_row`، بعد Audio Rooms) = عدد بثوث `f_live__streams` اللي صاحبها داخل نطاق لوحة الدخول. وفي كارت إحصاءات الغرف (`dashboard.room_stat`، رد `statistics/room-stats`) تلات أرقام: `active` (بثوث `is_live = 1`) و`inactive` (`is_live = 0`) و`live` = **بثوث فيها زوار حاليًا** (لها صف في `live_session_viewers`، والجدول بيتفضى لما البث ينتهي). تعريف `live` مختلف عن القديم عمدًا: القديم كان يعد الغرف اللي زارها حد في أي وقت من `room_visitors`، ومفيش مصدر بيحفظ التاريخ للبث.
- **السويتش**: صف `app_features.live`. ميجريشن `2026_10_20_100000` بتحطه مفتوح على سيرفر شغّال (فيه غرف أو بيانات بث) ومقفول على تركيب جديد؛ صف موجود (مفتوح أو مقفول) عمرها ما بتلمسه. والتطبيق بيقرا `features.live` من app-check (تاب «لايف» في الرئيسية بيظهر لما الميزة متركّبة ومفتوحة).

## الملفات
- `Modules/Live/**`: `Http/Controllers/Api` (`LiveRoomsController`, `LiveTapsController`)، `Services` (`LiveRoomList`, `EloquentLiveBroadcast`)، `Listeners/BroadcastOnAirListener`، `Admin/Controllers` (اللوحة)، `Database/Migrations`، `Routes/api.php`، `Providers/LiveServiceProvider`.
- في البيس (واجهات بس): `app/Contracts/LiveBroadcast.php`, `app/Support/NullPorts/NullLiveBroadcast.php`.
- تطبيق: `lib/src/features/live/**` (و`pk_live` و`live_beauty` جنبه كإضافات).
- تستات: `tests/Feature/Live/*`, `tests/Unit/Http/Controllers/LiveBroadcastGateTest`, `Regression/LiveBugsRegressionTest`, `Regression/LiveRoom*` (اللوحة).

## إزاي تتشال
1. `php artisan feature:remove live --apply` (من غير `--apply` dry-run). الإضافات الأول: `pk_live` و`live_team_pk` و`live_beauty` (الإزالة بترفض لو فيه إضافة متركّبة وبتسمّيها).
2. الراوتات التلاتة وشاشات اللوحة وصف المنيو بيختفوا. الجداول وصفوف `rooms` من نوع `live` والتكبيس المحفوظ بتفضل زي ما هي (صفر DROP). البثوث الجارية لازم تتقفل قبل الإزالة (`live/streams/end` أو الإنهاء من اللوحة)، لأن من غير الميزة محدش بيصفّر العدّادات.
3. من غير الميزة البيس بيربط `NullLiveBroadcast`: رد دخول الغرفة بيفضل بنفس المفاتيح (`live_taps_total` و`live_viewers_total` بصفر)، وصفوف البث اللي فضلت في `rooms` **مابتظهرش**: مفتاح `live` في `rooms/mine` و`rooms/user/{id}` بيفضل بس فاضي، وبحث الغرف (`EloquentRoomDirectory`) مابيرجّعش غرفة بث. (`isInstalled()` هو اللي بيحسم.)
4. التطبيق: شيل `live` (وإضافاته) من `tools/features.yaml`؛ الغرف الصوتية بتشتغل.

## يتراجع وقت التركيب
- **صفوف `rooms` من نوع `live` القديمة:** بتفضل في جدول الغرف لحد ما سكريبت `live:copy-streams --apply` يتشغّل وبعده يتمسحوا بسكريبت المنسق؛ ماحدش بيقراها بعد الفصل.
- **`live_times`** (ساعات المذيع، بتغذّي الوكالات): بتتكتب من تراك الصوت في الويب هوك، مش بتاعة البث.
- **`live_status`** (كارت «Live Feature» في صفحة المميزات + مفتاح app-check): سويتش قديم بالإعدادات، بيفضل لحد ما التطبيقات القديمة تختفي؛ السويتش الجديد هو صف `live`.
- **منيو بوابات الدولة والريجن** (`config/portal_menu.php`) لسه فيه رابط «Live Rooms»؛ من غير الميزة الرابط مالوش شاشة (قرار الشامي).
- منطق `os` في توكن المحرّك (بيمنح فلاتر الفيديو) ملك التوكن مش البث.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** البث بيقدّم للغير **port واحد** (`LiveBroadcast`، للغرف) و**حدث ويب هوك واحد** تسمعه (`LiveStreamWebhookReceived`، جوّه الميزة نفسها) وست أماكن في التطبيق للإضافات. مفيش حاجة تتنادى من ميزة تانية، وما بتنادّيش أي كلاس جوه `Modules/Live` مباشرة.

### التثبيت والإزالة
- **تثبيت:** `php artisan feature:install live --apply` (من غير `--apply` dry-run): ميجريشن البث، صف المنيو والصلاحيات، والسويتش **مقفول**؛ تفتحه بـ`php artisan feature:open live`.
- **إزالة:** `php artisan feature:remove live --apply`.
- **اعتماداتها:** `base:users@1`، والغرف (بتتركّب مع البيس).

### الـport (سيرفر)
في البيس (`App\Contracts\LiveBroadcast`) والميزة بتربط التنفيذ من `LiveServiceProvider::register()`.

| الدالة | بترجّع/بتعمل إيه | من غير الميزة |
|---|---|---|
| `isInstalled()` | البث جزء من السيرفر ده؟ (قوايم الغرف والبحث بيعرضوا صفوف البث بس لو `true`) | `false` |
| `tapsTotal(roomId)` | إجمالي تكبيس البث الجاري | `0` |
| `ended(room)` | البث خلص: احفظ إجمالي التكبيس وصفّر المشاهدين | ولا حاجة |
| `viewerEntered(room, user)` | عدّ المشاهد مرة في البث الجاري | ولا حاجة |

جيبه بـ`app(\App\Contracts\LiveBroadcast::class)`؛ هو دايمًا متربط. **ماتربطش تنفيذ تاني.**

### الأحداث
- **اللي البث بيسمعه:** `Modules\Live\Events\LiveStreamWebhookReceived` (تراك الفيديو ⇒ البث على الهوا / وقف). **اللي الإضافات بتسمعه:** نفس الحدث لـ`pk_started` و`pk_ended` (إضافة `pk_live`). الحدث متزامن جوه الويب هوك؛ المستمع اللي بيرمي استثناء بيخلّي الويب هوك يرد 500 فالمحرّك يعيد المحاولة، فاكتب مستمعك idempotent.
- **اللي البث بيطلّعه:** رسايل الغرفة اللحظية (RTM) `live_taps_total` (إجمالي التكبيس، مرة في الثانية على الأكتر). مفيش أحداث Laravel.

### الداتا اللي تقدر تقراها
- `live_tap_totals` (إجمالي لكل بث انتهى) و`live_session_viewers` / `rooms.live_viewers_total` (البث الجاري). **اقرا بس، والكتابة من البث.**

### Slots (التطبيق) — أماكن البث للإضافات (`features/live/api.dart`)
| المكان | بيحط إيه |
|---|---|
| `liveControlSlot` | زرار في شريط تحكم البث (زرار PK) |
| `liveToolSlot` | أداة كاميرا في تجهيز البث وقايمة «المزيد» (التجميل) |
| `liveVideoProcessorSlot` | معالج الكاميرا (فريش لكل التقاط) |
| `livePkConfigSlot` | إعداد PK للـkit (من غيره الـkit من غير PK) |
| `liveSessionEndSlot` | تنضيف لما الغرفة تتقفل |
| `liveMessageLayerSlot` | طبقة فوق شات البث (رسالة مدفوعة طايرة على البث + مستمع رفض الإرسال بتاعها)؛ الإضافة بتستلم `LiveMessageContext{roomId, ownerId, isHost}` |

### مثال سيرفر: ميزة بتسمع بداية بث
```php
use Modules\Live\Events\LiveStreamWebhookReceived;
use Illuminate\Support\Facades\Event;

// في provider ميزتك (إضافة جوّه البث، requires live): الحدث ملك البث
Event::listen(LiveStreamWebhookReceived::class, function (LiveStreamWebhookReceived $w) {
    if ($w->name !== 'track_published' || $w->trackType() !== 'VIDEO') {
        return;
    }
    // $w->roomName() و$w->participantId()؛ لازم يكون idempotent (المحرّك بيعيد المحاولة)
});
```

### اعمل إضافة جوّه البث
الإضافة بتوسّع البث نفسه (زي PK والتجميل)؛ تعامل ميزة تانية مع البث (الهدايا مثلًا) مش إضافة، بيمشي عبر port.

**السيرفر:** موديول `Modules/<X>/` فيه `feature.json` و`module.json` و`FEATURE.md` و`CHANGELOG.md` و`Providers/<X>ServiceProvider.php` (بيسجّل الـports والمستمعين ويحمّل الميجريشن) و`Database/Migrations` (إضافية بس) و`market/listing.json`. وفي `Database/Migrations` ميجريشن `settle_the_<slug>_switch_row` بتحط صف السويتش في `app_features` (مفتوح على سيرفر عنده بيانات، مقفول على تركيب جديد، وصف موجود عمره ما بتلمسه). شكل `feature.json` (من `Modules/LiveBeauty/feature.json` الحقيقي):
```json
{
    "contract": "2.1",
    "slug": "live_beauty",
    "kind": "addon",
    "parent": "live",
    "version": "1.0.0",
    "name": {"key": "live_beauty::feature.name"},
    "description": {"key": "live_beauty::feature.description"},
    "app_switch": "live_beauty",
    "requires": ["base:users@1", "live@^1"],
    "namespace": "Modules\\LiveBeauty"
}
```
`parent` هو `live`، و`requires` لازم فيه `live@^1`. راوتاتك تتغلّف بـ`appFeatureEnable:<slug>` (زي `live_team_pk` فوق `pk_live`). بعد أي ملف جديد: `php artisan feature:catalogue <slug> --sign`.

**التطبيق:** `lib/src/features/<slug>/` فيه `<slug>_module.dart` (`FeatureModule`)، وفي `registerDependencies` بتسجّل في أماكن البث اللي فوق، وبـ`feature: '<slug>'` في كل `InternalSlot`. وبتضيف سطرين في `tools/features.yaml`: `<slug>: {enabled: true, paths: [features/<slug>], components: [], of: live}` وسطر `modules:` لكلاس الموديول. الحزم والصلاحيات الأصلية بتتعلن في `deps.yaml` و`native.yaml` جنب الموديول (زي `features/live_beauty`).

**مثال حقيقي صغير (التجميل بيملا ثلاث أماكن):**
```dart
@override
void registerDependencies(GetIt di) {
  liveVideoProcessorSlot.register(liveBeautyProcessorEntry);
  liveToolSlot.register(liveBeautyToolEntry);
  liveSessionEndSlot.register(liveBeautySessionEndEntry);
}
```
**أوامر التركيب والشيل:** سيرفر `php artisan feature:install <slug> --apply` و`php artisan feature:remove <slug> --apply` (من غير `--apply` dry-run)؛ تطبيق `python tools/apply_features.py --set <slug> on|off` (و`--check` لو التوليد قديم، و`--analyze-without <slug>` يثبت إن الباقي بيتحلّل من غيرها). `feature:remove live` بيرفض لو فيه إضافة متركّبة.

### الإعدادات والصلاحيات والمنيو
- **السويتش:** صف `app_features.live` (يتفتح بـ`php artisan feature:open live`) هو اللي بيتحكم. التطبيق بيقرا `features.live` من app-check.
- **إعداد قديم:** `live_status` (جدول الإعدادات، كارت «Live Feature» في صفحة المميزات، والتطبيقات القديمة بتقراه من `VersionController`). بيفضل لحد ما التطبيقات القديمة تختفي؛ ماتبنيش عليه جديد.
- **حدود:** `POST live/streams/taps` عليه `throttle:120,1` وحماية `ActionAbuseGuard` (5 ضغطات في الثانية)، وغير كده مفيش مفاتيح إعدادات للبث.
- **الصلاحيات** (`panel_permissions`، كلها legacy، فئة Room): `browse-live-rooms` و`show-live-rooms` (أدمن ودولة وريجن)، `edit-live-rooms` و`delete-live-rooms` (أدمن)، `create-live-rooms` (دولة).
- **المنيو:** صف «Live Rooms» (`uri: live-rooms`، صلاحيته `browse-rooms`) جوه قسم «Rooms & Live». ثلاث شاشات على `live-rooms`: أدمن ودولة (من غير create/store) وريجن (قراية بس).
- **شاشة `live-engine-settings` من غير صف منيو (ومعلنة كده في `feature:contract` كتحذير):** هي شاشة `POST` بس بتحفظ إعدادات محرك البث (مفاتيح `live.utd_stream.*`)، وبتتفتح من تاب «Live Broadcast Settings» في صفحة Third Party Settings. مالهاش صفحة `GET` تتفتح بنفسها، فصف منيو ليها كان هيبقى رابط ميت. الصلاحية على الحفظ بيفحصها الكنترولر نفسه.

### جدول البث `f_live__streams` (فصل البث عن الغرف، خطوة B)
البث ماعادش صف في `rooms` بـ`type='live'`؛ ليه جدوله. الأعمدة هي اللي كان البث بيستخدمها في `rooms` بنفس المعنى: `id` (نفس id الغرفة القديمة لأن المحرك بيعرف البث بيه؛ الـid الجديد بيبدأ أعلى بمليون من أي غرفة)، `owner_id` (rooms.uid)، `numid`، `title` (room_name)، `cover` (room_cover)، `intro`، `status` (room_status: 1 مفتوح .. 4)، `is_live`، `is_broadcasting` (المضيف بيبثّ فيديو)، `live_viewers_total` (المشاهدين الفريدين للبث الجاري)، `pin` و`is_top` و`hot` و`hour_hot` (ترتيب قايمة البث)، `is_comment_closed`، `created_at`، `updated_at`. الموديل `Modules\Live\Models\LiveStream` (`owner()` = المضيف). نسخ البيانات: `php artisan live:copy-streams` (dry-run افتراضي، `--apply`، `--undo`)؛ مابيلمسش `rooms`. جدولا `live_session_viewers` و`live_tap_totals` لسه بعمود `room_id` (= id البث) لحد خطوة الأسماء.

### شرط النشر (نقل البث لجدوله)
- **الطابور يتفضّى قبل `live:copy-streams`:** الجوبز اللي في طابور الهدايا واللاكي قبل النقل مكتوب عليها النوع `room` (الافتراضي)، فلو الهدف كان بث قديم (صف `rooms` من نوع `live`) هتكتب `session` وصفوف المتصدرين والمستوى على صف `rooms` القديم مش على البث الجديد. لا بتحرّك كوينز ولا ماس (بتضيع عدّادات بس)، بس لازم الطابور يخلص قبل `--apply`. الجوبز الجديدة بتحمل `room_kind` من الطلب (`target = stream`).
- **الطلب من التطبيق:** هدية (عادية أو لاكي) لبث لازم تحمل `target = stream` والمعرّف `room_id = stream_id`؛ من غير الحقل بتروح للغرفة اللي نفس رقمها.

### UserPayload keys

مفاتيح `App\Support\UserPayload` اللي الميزة دي بتسجّلها أو بتجاوب عليها (الأساس ما بيعرفش أسماء الميزات؛ الشرح هنا). الافتراضي بيكتبه اللي بيسأل في مكانه.

- شاشة extras `live.stream.extras`: المفاتيح اللي الميزات تضيفها لرد دخول البث (ctx['viewer'] = المشاهد)

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `live.stream_of` (live team PK (the running broadcast a user owns: {id, uid}, null when none or without the live feature))
- `live.streams` (live team PK (which of some stream ids run a broadcast now: stream id => owner id; [] without the live feature))

## سجل التغييرات
- **1.0.0 (فصل الدفعة 1):** البث بقى ميزة بموديول `Modules/Live`: راوتات `live/streams|end-live|taps`، `LiveRoomList` (كان `RoomRepository::liveRooms`)، التكبيس والمشاهدين الفريدين وراء port `LiveBroadcast`، تراك الفيديو ⇒ `is_broadcasting` وراء حدث الويب هوك، شاشات اللوحة والمنيو والصلاحيات، سويتش `live`. اتشال كود ميت: `EnterRoomLiveCollection` (مفيش نداء). وإصلاح: `rooms/room-user` بقى بيرجّع الغرفة الصوتية بس (كان ممكن يرجّع صف البث لو المستخدم عنده الاتنين)؛ ومن غير الميزة قوايم الغرف والبحث بتشيل صفوف البث (راجع «إزاي تتشال»). ملحوظة تشغيل: السويتش `live` بيتحط مقفول على تركيب جديد، فتستات اللوحة والـAPI بتفتحه الأول. مفيش تغيير في الـpayload ولا الـURLs.

## عقد الـAPI الجديد (فصل البث عن الغرف، خطوة C، التحديث إجباري: مفيش راوتات قديمة ولا alias)

- `GET /api/live/streams`: البثوث على الهوا دلوقتي (`is_live` و`is_broadcasting` و`status=1`)، مرتبة (pin ثم hour_hot ثم hot). فلتر اختياري `country_id`. الرد صفحة (15) من `StreamResource`: `stream_id`, `owner_id`, `owner_name`, `owner_image`, `title`, `cover`, `intro`, `status`, `is_live`, `is_broadcasting`, `viewers_total`, `pin`, `hot`, `comments_closed`, `created_at`. مفيش `room_id` ولا `room_name` فيه.
- `GET /api/live/streams/friends` (أصدقاء على الهوا): أصدقاء القارئ اللي بثهم شغال دلوقتي (`is_live` و`is_broadcasting` و`status=1`)، نفس شكل `StreamResource`، مرتبة (pin ثم hot ثم id). ids الأصدقاء من `SocialGraph::friendsOf` في الأساس، والفلتر من جدول البث. بيحل محل `GET /api/v1/users/friends` القديم (اتمسح من الأساس من غير alias). حسني يحوّل التطبيق عليه في F.
- `StreamResource` بقى فيه كمان: `session` (إجمالي ماسات هدايا البث الحالي، بيرجع صفر لما ينتهي) و`diamonds` (إجمالي ماسات البث كله) و`diamonds_text` (مختصر 1.2K). الهدايا للبث بتمر من مصدر `GiftRooms` بتاع الميزة (kind='live')، والعمودين بيزيدوا بـUPDATE ذري واحد.
- نداءات `FeatureCalls` اللي البث بيجاوبها: `live.stream_of` (البث الشغال بتاع مستخدم: `{id, uid}` أو null) و`live.streams` (أي ids من دي شغالة: id ⇒ owner) و`live.send_command` (أمر مخصص لغرفة البث في المحرك). علاقة المستخدم `ownerLiveStream`.
- `POST /api/live/streams/end`: المضيف يقفل بثه (آخر بث ليه على الهوا)؛ 404 لو مفيش. بيحفظ إجمالي التكبيس ويصفّر عدّ المشاهدين.
- `POST /api/live/streams/taps` `{stream_id, count}`: نفس التكبيس القديم (نفس الحد 5/ثانية و`throttle:120,1`)؛ 404 لو البث مش على الهوا، 422 لو المفتاح القديم `room_id`.
- الويب هوك `POST /api/live-utd-stream-webhook` بيستقبل كمان `participant_left` (المضيف) و`room_finished` و`live_ended` وبيسمّي البث بـ`stream_id` بالظبط (اسم غرفة المحرك).
- **بدء البث** `POST /api/live/streams` {title?, intro?, cover?(ملف صورة)}: المضيف يفتح بثّه (صف واحد لكل مضيف = نفس الاسم عند المحرك دايمًا)، بيرجّع `StreamResource`؛ بيبقى على الهوا لما المحرك يقول إن فيديو المضيف اتنشر. محظور بقيد البان `open_stream`.
- **الدخول** `POST /api/live/streams/{stream_id}/enter`: المشاهد بيتعدّ مرة واحدة للبث (والمضيف لا)، 404 لو مفيش، 422 لو مقفول، بيرجّع `StreamResource` + `taps_total`. محظور بقيد `enter_streams`.
- **توكن المحرك** `POST /api/live/streams/{stream_id}/token`: الدور من الصف (المضيف host وغيره audience، مهما طلب)، الاسم عند المحرك = stream_id، النوع `live_stream`؛ 503 لو مفاتيح المحرك مش متظبطة. القيدين `enter_streams` و`open_stream` بيتسجّلوا في محرك البان (Modules/Live/Support/StreamBans).
- **رد الدخول (1.0.27)**: بالإضافة لـ`StreamResource` و`taps_total`: `admins` (ids)، `admin_permissions` (`{user_id: [مفاتيح] | null}`، null = كل الصلاحيات)، `session_diamonds` (عمود ماسات البث، عدّاد البث نفسه)، `chat_tabs_enabled`، و`owner` (`id`, `name`, `avatar`, حقول الأيدي المعروض من `UserIdFields` (special_id وid_style بتيجي من الميزة اللي بتساهم فيه)، `vip`, حقول موجة المايك). ومكان فاضي `live.stream.extras` (`UserPayload::extend('live.stream.extras', owner, fn(LiveStream $s, ?object $r, array $ctx) => [...])`، الـctx فيه `viewer`): الميزات بتحط مفاتيحها فيه (هدايا الحظ `lucky_gift_coins`، والـsocial `is_following_owner`)، والبث مابيسمّيش ميزة. و`microphones` (مقاعد ضيوف البث، 1.0.28): `[{position, user_id (0 = فاضي), status}]` من جدول البث الخاص `f_live__stream_seats` (صف لكل position، فريد لكل بث)؛ البث مابيقراش `room_microphones` ولا بيكتب فيه، و`live:copy-streams` بينسخ المقاعد القديمة (لو position متكرر بيفضل الأول).
- **تعديل البث** `PATCH /api/live/streams/{stream_id}` {title?, intro?, cover?, chat_tabs_enabled?}: صاحب البث بس (403 لغيره)، اللي يتبعت هو اللي يتغيّر، وبيشتغل على بث مقفول كمان.
- **أدمنز البث** (جدول `f_live__stream_admins`، صاحب البث بس للكتابة): `GET /api/live/streams/{stream_id}/admins` (أي مستخدم داخل)، `POST` {user_id, permissions?} (409 لو أدمن بالفعل، 422 لو هو المالك أو الحد `max_room_admin` اتملّا)، `PATCH /admins/{user_id}` {permissions}، `DELETE /admins/{user_id}`. كل تعديل بيبعت أمر `updateAdmins` (`admins` و`admin_permissions`) لمشاهدي البث. `live:copy-streams` بينسخ أدمنز الغرف القديمة مع البثوث.
- **قايمة «عالمي» (1.0.106)**: `GET /api/live/streams/countries` بيرجّع `[{country_id, streams}]` للدول اللي فيها بث مفتوح دلوقتي (دولة المضيف)، الأكتر بث الأول؛ استعلام واحد، وبث منتهي أو مضيف من غير دولة مايتعدّش.
- **شرايح الهوم (1.0.102)**: `GET /api/live/streams/followed` (بث المتابَعين؛ بيقرا من `social.followed_of` (Profile، بيرجّع مصفوفة آيديهات)، وبدونه أو لو فاضي يرجع فاضي ومش الأصدقاء)، `GET /api/live/streams?sort=trend` (الأكثر مشاهدة)، `?country_id=` (دولة المضيف)، `?per_page=` (15 افتراضي، 30 أقصى)، و`owner_country_id` في كل بث.
- **ويبهوك الغرف (1.0.102)**: على سيرفر فيه غرف صوتية المحرّك بيبعت على `/api/utd-stream-webhook`، والبث بيسمع `UtdStreamWebhookReceived` (track_* والمضيف يخرج وroom_finished وlive_ended)؛ اسم غرفة مش stream id عندنا بيتجاهل، وتكرار الحدث على الرابطين مايغيّرش حاجة. يحتاج VoiceRooms 1.5.140 (عبدالله).
