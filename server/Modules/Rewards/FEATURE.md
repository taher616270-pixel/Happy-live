# المكافآت (Rewards)

## بتعمل إيه
مصدر واحد لـ«نوع المكافأة». أي ميزة بتدي جايزة (الترتيب، الأحداث، المهام، مستوى المضيف...) بتسأل Rewards بدل ما تعرف المتجر أو الـVIP بالاسم: إيه الأنواع اللي أعرضها في الفورم، الجايزة دي تتدفع ولا لأ، ادفعها.
- **نوع المكافأة** (`Contracts\RewardKind`): المفتاح (`coins`، `ware`...)، الاسم، `available()` (الميزة صاحبة النوع شغالة ولا لأ)، `offeredAt($surface)` (بيتعرض فين)، شاشة اختيار العنصر (`selectable`) أو مبلغ مكتوب (`isAmount`)، `check`، `grant`، `labels`. نوع بيعرف يسمّي عناصره بلغة القارئ بيطبّق كمان `Contracts\LocalizedRewardKind` (`labelsIn`)، و`Rewards::label($kind, $target, $lang)` بتسأله باللغة؛ النوع اللي مايطبّقهاش بيتسأل زي الأول.
- **التسجيل:** الميزة صاحبة العناصر تسجّل نوعها من الـprovider بتاعها: `$this->callAfterResolving(RewardKinds::class, fn ($k) => $k->register(new MyKind()))`. Rewards ماتعرفش اسم أي ميزة. لو الميزة مش متركّبة النوع مش موجود، من غير أي `if` باسم ميزة.
- **الأنواع القديمة:** صاحب النوع اللي لسه مسجّل في بورتات الأساس (`RewardGrant` للمنح و`RewardPickers` للشاشة) بيتعرض ويتمنح زي ما هو عن طريق `LegacyKind`، لحد ما صاحبه ينقل تسجيله. التسجيل الجديد لنفس المفتاح بيكسب.
- **الكوينز** (`Modules\Wallet\Services\Rewards\CoinsKind`، المحفظة هي اللي بتسجّله من الـprovider بتاعها من 1.4.1): بتتدفع عن طريق `wallet.credit_coins` ومحتاجة المحفظة، والمبلغ رقم صحيح موجب لحد 1,000,000,000,000 (نص أرقام أطول من كده بيتحسب 0 مش بيتحوّل لأكبر رقم). بقرار المالك 2026-10-08 مش بتتعرض في الأسطح اللي بتعلن `excludes: ['coins']` بنفسها (حزمة الأدمن `admin_package` ومناصب الوكالات `agency_position` ومكافآت الدولة/المنطقة `country_region`)؛ بتتعرض في الباقي (الأحداث، الترتيب، مستوى المضيف، تارجت الغرفة). كل `surface` اسم نص بتعلنه الميزة اللي بتعرض الفورم.
- **السطح والاسم:** كل سؤال بيحدد السطح اللي بيتسأل عليه (`options($surface)` و`pickers($surface)` و`payable($surface, ...)` و`grant($surface, ...)`)، فقرار «النوع ده مايتعرضش هنا» بيمسك في الفورم وفي الدفع لو الصف اتكتب بإيد حد. و`grant` بياخد `$key` اختياري هو اسم الدفعة دي (مطالبة الميزة الدافعة): نوع الكوينز بيبعته للمحفظة فبتضيف الكوينز مرة واحدة لنفس الاسم، وسيب المحفظة من غير رد مش دفع. اليوم السالب «من غير مدة» مش مدة العنصر الأصلية.
- **أيام الجايزة بيقولها النوع:** `selectable()` بترجّع مفتاح اختياري `days` (غيابه = `true`). `days => false` معناها إن عنصر النوع ده ليه مدته الخاصة (بتفضل زي ما هي لما يتشترى)، فالنوع بيقولها بنفسه من غير ما أي ميزة تتسمّى هنا. `pickers($surface)` بترجّع `days` لكل نوع كـbool (`true` إلا لو النوع كتب `false` نفسها؛ أي قيمة تانية = أيام)، فشاشة المكافآت ماترسمش حقل أيام للنوع ده ولا تطلبها ولا تخزّنها ولا تكتبها في وصف الجايزة. وRewards نفسها (`payable` و`grant`) مابتبعتش للنوع ده عدد أيام أبدًا مهما كان الصف المخزّن فيه (صف قديم ممكن يشيل أيام اتكتبت لما الفورم كان لسه بيطلبها): النوع بياخد المدة الأصلية لعنصره، والعدد السالب مش رفض بالنسبة له.
- **المنتج الموقوف بيتمنح** (قرار المالك): الموقوف في المتجر مابيتعرضش للمستخدمين لكنه بيتمنح كجايزة؛ الرفض بس لمنتج اتحذف أو مش موجود.
- **«مستخدم فين»** (`Support\RewardUsage`): كل ميزة بتدفع جوايز بتسجّل reporter واحد، ومالك العنصر (المتجر قبل حذف منتج) بيسأل: `FeatureCalls::call('rewards.used_by', [], $kind, $ids)` فيرجع `[['target','reward','url','feature'], ...]`. المتجر نفسه بيسأل من خلال `WareUsage` اللي Rewards بتسجّل فيه لو المتجر متركّب.

## بتعتمد على إيه
مستخدمين البيس بس. المحفظة اختيارية: من غيرها نوع الكوينز مش متاح. المتجر (`ware` و`event_ware`) والـVIP (`vip`) والشارات (`badge`) والهدايا (`gift`) والـID المميز (`special_id`) مش ليهم ذكر في كود الميزة دي؛ كل واحد بيظهر بس لما يسجّل نفسه. الوسام مش جايزة (قرار المالك 2026-11-11): مفيش نوع ليه.

## الربط بالبيس
- بورتات الأساس `App\Services\Rewards\*` و`App\Support\Rewards\*` (واجهة فاضية بتفضل في الأساس لأن ميزات كتير بتسجّل فيها من غير ما تعتمد على Rewards) — الأنواع المسجّلة فيها بتتعرض هنا.
- `FeatureCalls`: `rewards.used_by`.
- مفيش راوتات ولا جداول ولا شاشات لوحة.

## الملفات
المحرّك نفسه في الأساس: `app/Rewards/**` (`RewardKinds` السجل الوحيد، `Contracts/{RewardKind,RevocableKind,LocalizedRewardKind}`، `Rewards` بـ`give` و`grant` و`revoke` و`options` و`pickers` و`payable` و`validate` و`label`، `RewardLedger` وجدول `reward_grants`، `RewardSurfaces`، `RewardContext` و`RewardItem` و`RewardResult`، `NullRewardKind`، `Admin/RewardField` و`Concerns/HoldsRewardTarget`). في الميزة دي: الـprovider (`rewards.used_by` وتقرير المتجر) والأسماء القديمة (`Modules\Rewards\Support\Rewards` وباقيها) بقت aliases deprecated في `Support/MovedClasses` لحد ما آخر منادي ينقل.

## إزاي تتشال
`php artisan feature:remove rewards --apply`. مفيش بيانات تتمسح. الميزات اللي بتدفع جوايز بتعتمد عليها (`requires`)، فالإزالة بتترفض والواحدة منهم شغالة.

## للمطورين

**الخلاصة بصراحة:** المحرّك نفسه في البيس (`App\Rewards`)؛ الميزة دي بس بتربطه بالمتجر وبتجاوب سؤال «العنصر ده مستخدم فين». ميزتك بتتعامل مع المحرّك، مش مع كلاس جوه `Modules/Rewards`. اللي مش موجود مكتوب إنه مش موجود.

### التثبيت والإزالة
```bash
php artisan feature:install rewards      # من غير راوتات ولا جداول ولا شاشات؛ بيسجّل rewards.used_by وتقرير المتجر
php artisan feature:remove rewards --apply   # بيترفض لو ميزة بتدفع جوايز لسه شغالة (requires)؛ مفيش بيانات بتتمسح
```
- جدول سجل الدفع `reward_grants` في البيس، مش في الميزة.

### الـslots (اللي بتعلنه واللي بتملاه)
- **بتعلن (للي بيدفع جوايز):** سطح دفع: `$this->callAfterResolving(RewardSurfaces::class, fn ($s) => $s->register('my_surface', owner: 'my_feature', coinReason: 'my-reason', excludes: []))`. بدونه `Rewards::give` بيرمي `InvalidArgumentException` (fail-closed). `excludes: ['coins']` معناها السطح ده مابيعرضش الكوينز ولا بيدفعها.
- **بتعلن (لصاحب العناصر):** نوع مكافأة: `$this->callAfterResolving(RewardKinds::class, fn ($k) => $k->register(new MyKind()))` (`Contracts\RewardKind`، ومعاه اختياريًا `LocalizedRewardKind` و`RevocableKind` و`CostedKind`). مسجّلين دلوقتي: `coins` (المحفظة) و`ware` و`event_ware` (المتجر) و`vip` و`badge` و`gift` و`special_id`.
- **بتعلن (للي بيملك عناصر):** مُبلّغ «مستخدم فين»: `RewardUsage::register($owner, fn (string $kind, array $targets): array => ...)`.
- **بتملا:** `WareUsage::register('rewards', ...)` في المتجر (لو متركّب) عشان يرفض حذف منتج مستخدم جايزة.

### الأحداث
- **بتطلّع:** مفيش. **بتسمع:** مفيش.

### الأفعال (FeatureCalls وAPI المحرّك)
- **FeatureCall:** `rewards.used_by($kind, array $targets)` بترجّع `[['target','reward','url','feature'], ...]`.
- **المحرّك (`App\Rewards\Rewards`، من الـcontainer):** `options($surface)` (الأنواع المعروضة) و`pickers($surface)` (شاشة الاختيار و`days`) و`validate($surface, $kind, $target, $days)` (سبب الرفض أو `null`) و`payable(...)` (bool) و`give($surface, $user, iterable<RewardItem>, RewardContext)` (بيرجّع `RewardResult`؛ `atomic` بيرمي `RewardNotGiven` ويرجّع كل حاجة) و`grant(...)` لعنصر واحد و`revoke($kind, $user, $target, $origin)` و`label($kind, $target, $lang)` (الاسم والصورة). مفتاح الدفعة `RewardContext::key` من 1 لـ96 حرف `A-Za-z0-9:_.|-` وبيبدأ باسم السطح + `:` (نفس المفتاح مرتين = دفعة واحدة).

### المحفظة المطلوبة
- **نوع الكوين:** الكوينز العادية (`coins`)، والمحفظة هي صاحبة النوع (`wallet.credit_coins`). السطح بيحدد سبب الكوينز في سجل المحفظة (`coinReason`، وإلا `origin`). تكلفة الجايزة بتتسجّل في `reward_grants` (`CostedKind`). من غير المحفظة نوع الكوينز مش موجود.

### اللي بتعتمد عليه (`requires`)
`base:users@1` بس؛ اختياري: `wallet`.
