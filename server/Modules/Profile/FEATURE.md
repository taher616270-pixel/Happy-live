# البروفايل

ميزة واحدة بتشمل: صفحة البروفايل وتعديله، المتابعة والأصدقاء والزوار، الحظر الشخصي بين المستخدمين، تاريخ الميلاد ودولة المستخدم (وقايمة دول العالم)، والـUID. سويتش واحد (`app_features.profile`)، وموديول واحد (`Modules/Profile`)، وفولدر واحد في التطبيق (`lib/src/features/profile`). شرحها للمشتري وجدول اللي بتضيفه للأساس في `LISTING.md`.

## بتعمل إيه
- **فتح بروفايل حد:** `GET /api/profile/get/{id}`. بيسجّل زيارة (ويبعت push) بس مع `is_visit=true` زي مساري الشاشة التانيين، ويرجّع كارت المستخدم ومعاه `extensions` (حقول الميزات التانية بالشكل اللي المشاهد يشوفه).
- **تعديل بروفايلي:** `POST /api/profile/update`. الراوت والاسم في الأساس؛ الميزة بتضيف عليه بـ`ProfileUpdateParts` (الاسم المستعار، النبذة، الصورة، صور إضافية، تاريخ الميلاد، الدولة). تاريخ الميلاد لازم 18 سنة أو أكتر (`AtLeast18`). الصورة المتحركة (GIF) محتاجة امتياز نوع 22 والتحقق من نوع الملف الحقيقي.
- **المتابعة:** `POST /api/relations/follow` و`un-follow`. المتابَع بيتبلّغ (إشعار + عدّاد)، ولو كان بيتابعه بيوصله «رجّع المتابعة».
- **طلبات الصداقة (11-02):** المكان الوحيد للطلبات في التطبيق كله. `POST /api/friend-requests` (`user_id`) إرسال، و`POST /api/friend-requests/{id}/accept|decline|cancel`، و`GET /api/friend-requests?type=received|sent` (صفحات)، و`GET /api/friend-requests/unseen-count`، و`POST /api/friend-requests/seen`، و`GET /api/friend-requests/status/{userId}` (`self|friends|sent|received|none` ومعاه `request_id`). الصداقة فضلت متابعتين فعّالتين في الاتجاهين (كل المستهلكين بيقروها من `follows`): القبول بيكتبهم في ترانزاك ويعيد العدّ ويطلق `social.followed` للاتجاهين، والرفض والإلغاء ما بيلمسوش `follows`. مفيش طلب لنفسك ولا لمحظور (في الاتجاهين، والحظر بيلغي الطلبات المعلّقة)، ولو الطرفين بعتوا لبعض يبقوا أصدقاء من غير خطوة تانية، وقبول/رفض/إلغاء طلب مش بتاعك = 404. جدول `f_profile__friend_requests` (صف لكل زوج مرتّب). إشعارين: `profile.friend_request` للمستقبِل (بـ`request_id`) و`profile.friend_request_accepted` للمُرسِل.
- **علامات الأشخاص:** في كل قايمة وكل payload `is_follow` = أنا متابعه، و`is_followed` = هو متابعني (عقد واحد)؛ تاب «يتابعوني» بيكتب «رد المتابعة» لحد ما أتابعه، وتاب الأصدقاء ما فيهوش متابعة خالص (زر «إلغاء الصداقة» بس).
- **القوايم:** `GET /api/relations?type=` : 1 اللي بتابعهم (أتابعهم)، 2 اللي بيتابعوني (يتابعوني)، 3 الأصدقاء). بحث بالـID (كلمة فاضية = من غير فلتر). الأصدقاء = اتنين بيتابعوا بعض. قراية القايمة = الشخص فتحها، فبتمسح النقطة الحمرا بتاعتها؛ ومع `refresh=1` (التطبيق بيحدّث القوايم لوحده من push أو من سحب صفحة «أنا») القراية مابتمسحش حاجة، ومع `refresh=0` أو من غيره هي فتح. التطبيق بيبعت `refresh=1` كمان لقراية الأصدقاء اللي بتعملها ميزة تانية (اختيار صديق في الشات والـCP والجروبات وPK، ورجوع الأصدقاء بعد فك حظر)، لأنها مش فتح قايمة؛ والقايمة المفتوحة على الشاشة وقت وصول push بتتقرا من غير الفلاج (الشخص قاعد يبصّ عليها) وبعدها بيتطلب my-data تاني، فالنقطة ماتفضلش 1.
- **الزوار:** `GET /api/profile/visitors`. الزوج (الزائر، صاحب البروفايل) صف واحد، وكل زيارة بتحدّث وقته وبتبعت push، وأول زيارة في اليوم هي اللي بتتحسب (حدث العدّاد + النقطة الحمرا)، وصف الجرس واحد لكل زائر في اليوم: الزيارة التانية في نفس اليوم بتحرّكه للوقت الحالي وبترجّعه غير مقروء (`Notifier::send` بخيار `replace`)، ونفس القاعدة على المسارات التلاتة (`users/{id}` بالجوب، و`users/v2/{id}`، و`profile/get/{id}`). بتتخفى لو الزائر عنده امتياز «إخفاء الزيارات» (نوع 19)، والمحظورين (في الاتجاهين) مش بيظهروا. قراية القايمة بتمسح نقطة الزوار، ومع `refresh=1` لأ (زي القوايم).
- **العدّادات:** `users.number_of_fans/followings/friends` كاش بيتعاد من جدول `follows` في UPDATE واحد تحت قفل، والحسابات المحذوفة مش بتتعدّ.
- **الحظر الشخصي (قرار المالك 10/25):** جدول `social_blocks` و`relations/block` و`relations/unblock` و`relations/blocked` و`relations/blocked/check/{userId}`. بيخفي البروفايلين عن بعض وبيمسح المتابعتين. أول تركيب بينسخ صفوف `black_lists` القديمة (`INSERT IGNORE`).
- **حظر واحد في التطبيق (قرار المالك 11-03):** الحظر بين مستخدم ومستخدم ملك البروفايل وبس، وقايمة المحظورين كمان (شاشة «المحظورون» في الإعدادات). الشات مابقاش عنده حظر لنفسه: بيسأل `profile.is_blocked` وبينادي `profile.block_user`/`profile.unblock_user` ويخفي زرار الحظر لو الاسم مش مسجّل. ميجريشن `2026_11_03_140000_copy_the_chat_blocks_into_social_blocks` بتنسخ صفوف `chat_blocks` (اللي status فيها شغال) لـ`social_blocks` لو الجدول موجود (INSERT IGNORE، وزوج مقفول عندنا بيتفتح لأن الشخص حاظره في الشات)، من غير ما تلمس جدول الشات؛ والتشغيل مرتين مابيغيّرش حاجة. **ترتيب الشات:** الميجريشن دي لازم تتشغّل قبل ما الشات يمسح `chat_blocks` (اسم ميجريشن المسح لازم يترتب بعدها، أو يعمل نفس النسخ بنفسه لو `social_blocks` موجود، ولو مش موجود يسيب الجدول).
- **البلاغ عن مستخدم (قرار المالك 11-03):** `POST /api/profile/reports`: `user_id` (المُبلَّغ عنه، لازم موجود ومش نفسك → 422)، `type` (`functional_problem` أو `suggestion` أو `recharge` أو `other`)، `details` (10 لـ2000 حرف)، `image` اختيارية. بيتخزن في `f_profile__reports`، وحد 5 طلبات في الدقيقة للشخص على limiter مسمّى `profile-report` (مش `throttle:N,1`، فمفيش راوت تاني بيشاركه العدّاد). في اللوحة صفحة «Profile Reports» (تحت قسم «Support» من 2.11.12 بأمر المالك 11-14؛ لو ميزة الدعم مش متركّبة الميزة بتزرع القسم بنفسها، ولو الدعم مقفول القسم يفضل ظاهر ما دام فيه صف ميزة شغّالة، وسيرفر رسمها تحت «Profile» قبل كده بينقلها ميجريشن `2026_11_14_100000`) قراية بس بفلاتر (النوع، مقدّم البلاغ، المُبلَّغ عنه) وصلاحية `profile.browse-reports`. في التطبيق زرار «إبلاغ» في شيت More لبروفايل الزائر بيفتح نافذة من الكيت.
- **الدولة:** قايمة دول العالم (`countries`، الأسماء بكل اللغات، العلم، ISO، كود الاتصال)، `GET me/country` و`countries` و`countries/change-request`. `WorldCountriesSeeder` بيكمّل الناقص بس. **وضع الدولة** (`country_mode`، صفحة في لوحة المستخدمين): `user` (المستخدم بيختار) أو `auto` (من الـIP وقت التسجيل؛ هيدر الـCDN مابيتصدّقش غير لما `PROFILE_COUNTRY_TRUST_HEADER=true` والاتصال جاي من `PROFILE_COUNTRY_CDN_RANGES`؛ الدولة اللي اتحددت مابتتعدّلش، وردود المستخدم فيها `country_required` و`country_locked`).
- **اسم الدولة (حقل واحد):** فورم الدول فيه صندوق اسم واحد بلغة اللوحة الافتراضية، بيتخزّن في `countries.translations[<اللغة الافتراضية>]` وباقي اللغات من صفحة الترجمة. عمودَي `name` (عربي) و`e_name` (إنجليزي) مرايا لمدخلَي ar وen في الخريطة، و`e_name` بيرد بلغة القارئ. لو اللغة الافتراضية لغة تالتة (مثلًا tr) الاسم بيتحط في مدخلها، والمرايا ما بتتغيّرش (بس بتتملي لو فاضية، لأن العمودين NOT NULL)، والقرّاء اللي لسه بيقروا `name`/`e_name` بيشوفوا الاسم بلغتهم من نفس الخريطة.
- **الـUID:** رقم من 7 أرقام بيتسحب مع الحساب (عمود `users.uid`)، العرض والبحث بيه (والبحث بيلاقي بالـID العادي كمان). فورمات اللوحة بترسم حقله.
- **معرّف الإشعارات:** `POST /api/profile/notification-id` راوت الأساس (توكن الـpush)، مش بتاع الميزة.

اتمسح (قرار المالك 10/25): الإعجاب والتجاهل وقايمة «الناس القريبين» (`profile/liked` و`profile/ignored` و`profile/users`) وجدولين `profile_user_likes` و`profile_user_ignores`. المحافظة والمدينة اتشالوا خالص.

## إضافاتها
مفيش. (المتابعة والبيانات الشخصية والـUID كانوا تلات إضافات، وبقوا جزء من الميزة في 2.0.0 بقرار المالك.)

## بتعتمد على إيه
مستخدمين الأساس (`base:users@1`) والإشعارات بمستوى 2 (`base:notifier@2`)، لأن زيارة البروفايل بتبعت `opts.replace` (إشعار الزيارة في اليوم صف واحد بيتحدّث)؛ والأساس الأقدم بيرفضها وقت التركيب. اختياري: الحقيبة (`mall`، الصورة المتحركة) والمستويات (`levels`، شارات القوايم) وVIP. من غير الاختياري: العلاقات بتيجي `Null` والقوايم بترد، وحقول الميزة التانية `null`/صفر. من غير الميزة كلها: نهايات `profile/*` و`relations/*` و`countries` مش موجودة، وإجابة `my-data` مفيهاش `extensions`.

## الربط بالبيس
- **راوتات:** `Routes/api.php` تحت `appFeatureEnable:profile`.
- **تسجيلات البيس:** سجل `ProfileUpdateParts` وسجل `UserPayload::extend` واحد لكل owner، فالميزة بتجمّع كل أجزائها في `Support/ProfileParts` (أي تسجيل جديد بنفس الـowner على نفس الشاشة يدخل منه). `extensions` في `my-data` من `UserPayload::extend('my_data', 'profile', ...)`.
- **أحداث البيس اللي بتسمعها:** `UserDeleting`/`UserDeleted` (العدّادات تتعاد، وحذف نهائي بيمسح الحواف) و`UserBlocked` الداخلي بتاع الميزة (بيمسح المتابعتين وبيعيد العدّ جوّه نفس ترانزاكشن الحجب).
- **علاقات ميزات تانية** (`chatRoomsAsUser` للشات و`UserVip` و`specialId` و`ware`) بتتطلب بالاسم وبتجي `NullRelation` لو مش متركّبة.
- **جدول `profiles` وموديل `Profile`** (الصورة والنبذة وتاريخ الميلاد) وعلاقتي `User::profile()` و`User::images()` فضلوا في البيس (مستخدمين في 229 ملف).
- **جوبز:** `FollowJob` و`UserVisitJob` (queue `default`)، والأسماء القديمة `App\Jobs\*` شغالة بـ`class_alias`.
- **نقط الإشعار الحمرا:** `UnreadCounters::register` لأربع أنواع (followeds/followers/friend/visitor). النقطة = عدد اللي أحدث من علامة القايمة (`user_counters`)، والعلامة بتتحرك بفتح القايمة بس (`GET relations` أو `profile/visitors` من غير `refresh=1`)، مش بتحديث التطبيق لنفسه ولا بقراية بروفايل حد. الشخص اللي ماعندوش علامة ماعندوش نقطة، فأول متابعة (`FollowJob`) وأول زيارة في اليوم وأول صديق (للي بعت الطلب، والقابل مش بيتبلّغ) بيدّوه العلامة قبل الصف بثانية، والعلامة اللي موجودة مابتتحركش.
- **إشعارات الميزة:** `profile.follow` و`profile.visit_profile` و`profile.friend_request` و`profile.friend_request_accepted` في `slots.notification_types`.

## الجداول
`profiles`, `profile_gallaries`, `follows`, `profile_visitors`, `social_blocks`, `f_profile__friend_requests`, `countries` + أعمدة `users` (`uid`, `country_id`, `number_of_*`). ميجريشن البيس `2026_10_21_110000_drop_the_dead_follow_columns_of_users` بتشيل أعمدة المتابعة الميتة (بنسخة احتياطية `users_follow_dead_columns_backup_20261021` و`down()` بيرجّعها).

## الترقية من 1.x
سيرفر كان عنده `social` أو `user_uid` أو `personal_data` مركّبين: `feature:install profile --apply` بيشغّل ميجريشن `2026_11_01_100000_retire_the_folded_addons`. كل الجداول والصفوف والأعمدة بتفضل، والميجريشن بتنسى التسجيلات القديمة بس: صفوفها في `app_features` وسطورها في ملفات الميزات المركّبة، وبتعيد تسمية إشعارات `social.follow|follow_back|visit_profile` لـ`profile.*` (نصوص الأدمن بتفضل). سويتش `profile` هو اللي بيتحكم. مفيش تراجع (التسجيلات القديمة مابتتعملش تاني). أسماء `FeatureCalls` والأحداث `social.*` (`social.friends_of` و`social.is_following` و`social.followed`) فضلت زي ما هي: عقد ثابت بيستعمله الشات. حارسها: `Modules/Profile/Tests/Feature/ProfileInstallRemoveTest`.

## شروط النشر عند العملاء
- جدولين `profile_user_likes` و`profile_user_ignores` بيتشالوا **بأمر يدوي** `php artisan appgo:drop-dead-tables` (من غير `--force` بيطبع عدد الصفوف بس، ومع `--force` بيطلب `DUMPED`، و`--restore` بيرجّعهم فاضيين). ما بيتشغّلش على قاعدة عميل غير بإذن المالك وعن طريق سامي بعد dump للجدولين. أي نسخة تطبيق قديمة بتنادي `profile/liked` و`ignored` و`users` هتاخد 404.
- ميجريشن `2026_10_25_100000_open_the_profile_switch_row` بتزرع صف `app_features.profile` مفتوح على سيرفر كان عنده الشاشة، ومقفول على تركيب جديد.
- عمود `profiles.gender` اتشال بأمر يدوي `deploy/oneoff/drop-profiles-gender.php`، والمحافظة والمدينة بـ`deploy/oneoff/drop-profiles-province-city.php` (تشغيل تجريبي، ملف نسخة، `--undo`).

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
ميزتك مابتستورد حاجة من جوّه Profile: بتكلّمها من بوابة واحدة في السيرفر (`Social` و`FeatureCalls` والأحداث) ومن الـPlaces في التطبيق. من غير Profile كل بوابة بترجّع قيمة فاضية آمنة (قايمة فاضية، `false`، صفر)، فميزتك تفضل شغالة.

### تعلن إنك محتاج Profile (`requires`)
في `feature.json` بتاع ميزتك. لو Profile لازمة لميزتك اكتبها في `requires`، ولو ميزتك شغالة من غيرها (زي الشات) سيبيها اختيارية واسألي عنها وقت التشغيل:
```json
// required by your feature
{ "slug": "my_feature", "requires": ["base:users@1", "profile@^2"] }

// or optional (your feature works without it and asks at run time)
{ "slug": "my_feature", "requires": ["base:users@1"], "optional": ["profile"] }
```
الإصدار `^2` لأن 2.0.0 هو اللي جمع المتابعة والأصدقاء والـUID والدولة في ميزة واحدة (الإضافات التلاتة القديمة مابقوش ميزات تعلنها). سويتش واحد بيتحكم في الكل: `profile`.

### الأماكن (Places) في التطبيق
ميزتك بتقرا المكان بمفتاحه ومابتعملش import لـProfile. `PlaceView` بيرسم الـbuilder، و`Places.call` بينفّذ عملية، و`Places.read` بيقرا قيمة. لو Profile مش متركّبة الرسم بيطلع فاضي و`call` بترجّع `null`.

| المكان | الشكل | بيعمل إيه |
|---|---|---|
| `user.flag` | builder | علم المستخدم: `user` أو `iso`/`photo`/`hidden`، و`height`/`width`/`cover`/`padEnd`/`gap`/`ignoreHidden` |
| `country.picker` | `call` + بيانات | اختيار الدولة: `selected` و`mine` و`items`، وعمليات `clear` و`reload` و`open` (بيرجّع `{ok, changed}`) |
| `user.country` | `call` | `op: save`: الدولة اللي اتختارت تبقى دولة المستخدم نفسه |
| `user.public_id` | بيانات | الرقم اللي بيسمّي المستخدم: Profile بتعبّيه بالـUID (`identity` و`line`)؛ من غيرها هو الـ`id` |
| `social.follow` | `call` | `op: follow` أو `unfollow` (`userId`, `relationType`) ← `{ok, error}` |
| `social.relations` | `call` | `op: open` (`context`, `tab`: `following`/`followers`/`friends`/`visitors`) |
| `social.blocks` | `call` | `block` و`unblock` و`list` (`userId`) ← `{ok, error, message}` |
| `user.block` | `call` | الحظر الواحد: `confirm` (`context`, `userId`, `leaveScreen`: بيسأل ويحظر ويقفل الشاشة) ← `{ok, blocked}`، و`block`/`unblock` (`userId`) ← `{ok, error, message}`، و`is_blocked` (`userId`) ← `{ok, error, blocked}`. زرارك يظهر بس لو `PlaceActions.available('user.block')` |
| `profile.blocked_list` | وجود | المكان اللي بيتملي لما شاشة المحظورين موجودة؛ الراوت `SocialRoutes.blockedList` |
| `social.friends` | بيانات + `call` | قايمة الأصدقاء: `feed` و`loaded`، وعمليات `load` و`listen_scroll` |
| `social.friendship` | بيانات + `call` | طلبات الصداقة: بيانات `relation(userId)` (`ValueListenable<Map>`: `state` = `none`/`friends`/`sent`/`received`/`self` و`requestId`) و`unseen` (`ValueListenable<int>`)، وعمليات `send` و`accept` و`decline` و`cancel` (`userId`) ← `{ok, error}` و`refresh` (`userId`) و`open` (`context`) |

أمثلة من الكود الحقيقي:
```dart
// the user's flag next to the name (without Profile: no flag)
PlaceView('user.flag', args: {'iso': user.countryIso, 'photo': user.countryImage, 'hidden': user.isCountryHidden == true, 'height': 20.h, 'width': 25.w, 'cover': true});

// follow a user
final answer = await Places.call('social.follow', {'op': 'follow', 'userId': '$id'});
if (answer == null) return; // Profile is not installed
if (answer['ok'] != true) showError(answer['error']);

// open the followers list
await Places.call('social.relations', {'op': 'open', 'context': context, 'tab': 'followers'});
```
وفي الاتجاه التاني Profile هي اللي بتقرا من ميزتك: لو عايزة تلبّس اسم المستخدم أو تحط شارة على صورته، سجّلي مدخل في `profile.name_look` أو `profile.avatar_overlay` أو `profile.tiers` أو `profile.id_look` أو `profile.avatar_mark` (القيم عبارة عن maps ونصوص عادية، زي `emblem` و`nameColor` و`grade`)، وقدرات المستخدم في `user.capability` (مثلًا `image.upload_animated`).

### الـAPI العامة (سيرفر)
اقرا المتابعة والزيارات بـ`Modules\Profile\Social\Api\Social::graph()` و`Social::visits()` (دايمًا بترجّع كائن؛ `Null` من غير الميزة) مش بالجدول. ماتنادّيش أي كلاس تاني جوّه `Modules/Profile/Social`.

| `SocialGraph` | بترجّع إيه | من غير الميزة |
|---|---|---|
| `followedIds(user)` / `followerIds(user)` / `friendIds(user)` | معرفات الحسابات الحيّة، الأحدث أول | `[]` |
| `followedAmong(user, ids)` | منهم اللي المستخدم بيتابعهم (استعلام واحد للصفحة) | `[]` |
| `isFollowing(a, b)` / `isFriend(a, b)` | a بيتابع b / صداقة | `false` |
| `friendsOf(user)` / `followersOf(user)` | استعلام `User` | استعلام فاضي |
| `counts(user)` | `fans/followings/friends` حيّة | أصفار |
| `countsBetween(ids, from, to)` / `followsMadeBetween(user, from, to)` | أرقام لوحات الوكالات | أصفار |
| `withFollowerCount(query)` | بيضيف `followers_count` | العمود 0 |

| `ProfileVisits` | بترجّع إيه | من غير الميزة |
|---|---|---|
| `queueVisit` / `recordVisit` / `logVisit` | بيسجّل زيارة بنفس القاعدة (جوب / فوري) | مابيعملش حاجة |
| `count(user)` / `countBetween(ids, from, to)` | عدد الزوار | 0 |

### الأحداث و`FeatureCalls`
- **بتطلّع:** `Modules\Profile\Social\Events\UserFollowed` (بعد متابعة جديدة؛ الشات بيسمعه)، والحدث النصي `social.followed` `(int $userId, int $receiverId)`، و`country.changed` (دولة مستخدم اتغيّرت).
- **FeatureCalls:** `social.friends_of(userId)` (استعلام `User` للأصدقاء؛ `null` من غيرها)، `social.followed_of(userId)` (`list<int>` آيديهات المتابَعين الأحدث أول، بقراية واحدة وحد أقصى 500 (`SocialServiceProvider::FOLLOWED_OF_MAX`)؛ `[]` لمن لا يتابع أحدًا و`null` من غير الميزة)، `social.is_following(userId, otherId)` (`bool`)، `social.is_friend(a, b)` (`bool`: متابعة فعّالة في الاتجاهين، نفس `SocialGraph::isFriend`)، `profile.store_avatar` (LoginGoogle: صورة حساب جديد)، `countries.names(ids)` (`[id => ['name', 'flag']]`).
- **الحظر الواحد (FeatureCalls، `bool`):** `profile.block_user(userId, blockedId)` (`false` لنفسه أو مستخدم مش موجود)، `profile.unblock_user(userId, blockedId)`، `profile.is_blocked(a, b)` (حظر في أي اتجاه). و`profile.blocked_ids(userId)` ← `array<int>` بكل المحظورين حوالين الشخص في الاتجاهين باستعلام واحد (للحالة على آلاف جهات الاتصال)؛ من غير الميزة المستهلك ياخد `[]` كقيمته الافتراضية. من غير الميزة الاسم مش مسجّل: `FeatureCalls::call(name, null, ...)` بيرجّع `null` والمستهلك يخفي زرار الحظر ويعتبر `is_blocked` = `false`. الحدث النصي `social.unblocked` `(int $userId, int $blockedId)` بيطلع بعد فك حظر فعلي ومفيش حظر تاني بين الاتنين (الشات بيفتح المحادثة تاني بيه). بوابة `dm.open` (`AccessGates`) بتقفل الرسائل الخاصة في الاتجاهين.

### سجل حقول البروفايل (`Modules\Profile\Support\ProfileFields`)
ميزة تحط حقول على بروفايل المستخدم بتسجّل نفسها: `ProfileFields::register($slug, $version, ['field' => 'public|self|admin'], fn (Collection $users): array => [...])`. الحقول بتطلع تحت `extensions.<slug>`؛ الرؤية `public` للكل، `self` لصاحب الحساب، `admin` مش في الـAPI؛ والمُسجّل يتنادى مرة لكل ميزة لكل الطلب. ميزة مقفولة من اللوحة مابتظهرش.

### مفاتيح `UserPayload` اللي الميزة بتسجّلها
`avatar` (الصورة في كل كارت/قايمة/إشعار)، `social_relation` (is_followed/is_follow/is_friend، افتراضي false)، `uid`، `birthday`، الدولة و`country_required`/`country_locked`، وبتسأل النداء العام `vip.privilege_has` (المستخدم، النوع) عن 19 (إخفاء الزيارات) و13 (إخفاء الدولة) و22 (الصورة المتحركة): الجواب `true` لو العضو بيملك الامتياز ومفتاحه في الإعدادات مفتوح، ولو مفيش حد سجّله الجواب `false`. الثلاثة متسجّلين `user_switch`.

### التطبيق (`lib/src/features/profile`)
`social/` (المتابعة والقوايم والزوار، `NotificationRoute` لـ`follow` و`visit-profile`، وراوت `Routes.friendFollowing`)، `PersonalData/` (تاريخ الميلاد والدولة في التسجيل وتعديل البروفايل)، `uid/`. باقي الميزات تدخل من `profile_places.dart` و`profile_reads.dart` بس.

### التثبيت والإزالة والصيانة
- `php artisan feature:install profile --apply` (من غير `--apply` dry-run؛ بيزرع الصف **مقفول**)، `feature:open profile`، `feature:remove profile --apply` (الجداول والصفوف بتفضل؛ جوبز المتابعة اللي في الكيو بتفشل: شيلها بعد ما الكيو يفضى).
- `php artisan users:recalc-follow-counters [--dry-run] [--chunk=1000]` بيعيد حساب الأعمدة الثلاثة من `follows`.
- مفيش صلاحيات لوحة للمتابعة. الدولة: `profile.browse-country-settings` و`profile.edit-country-settings`، وإعداد `country_mode`.

## الملفات
`Modules/Profile/**`: الأساسي (`Http`, `Services`, `Repositories`, `Support`)، `Social/` (المتابعة والزوار والحجب)، `PersonalData/` (الدولة وتاريخ الميلاد)، `Uid/`، `Database` (migrations)، `Resources/lang`. تستات: `Modules/Profile/Tests/**`.

## سجل التغييرات
- **2.0.0 (11-01):** المتابعة والأصدقاء والبيانات الشخصية (مع الدولة) والـUID بقوا جزء من الميزة؛ سويتش واحد وموديول واحد ومزوّد واحد (راجع «الترقية»). التفاصيل في `CHANGELOG.md`.

## الأصول والتراخيص
- **صورة الغلاف الافتراضية:** `Resources/public/images/profile-default-cover.jpg` (1080×760، JPEG) بتتنسخ لـ`public/images/` مع الميزة. الأدمن يستبدلها من «إعدادات الحسابات ← البروفايل ← صورة الغلاف الافتراضية» (`DefaultCover`: الرفع بيكسب، وزرار «الرجوع للافتراضية» بيمسح الرفع)، والتطبيق بيقرا رابطها من `/config/settings` (`profile_default_cover`) فتظهر من غير تحديث. المصدر: Pexels 29516360 (كوبري متنوّر بالليل)، تصوير Hao Liang، [Pexels License](https://www.pexels.com/license/) (استخدام تجاري مسموح، من غير إلزام بذكر المصور). معالجة: قص وتصغير لـ1080×760 وتدرّج لوني خفيف وطمس يافطة صغيرة عليها كتابة.
