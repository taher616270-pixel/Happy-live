# الدردشة

## بتعمل إيه
- محادثات خاصة بين اتنين (`chat_rooms`: صحاب / ضيف)، رسايل نص وصورة وفيديو وصوت وكروت (رسالة نوعها اسم كارت وجسمها JSON، تسجّلها الميزة اللي بتملكها)، رد على رسالة، ريأكشن، حذف لنفسي أو للكل.
- مزامنة أوفلاين: التطبيق بيسحب الرسايل بترتيب `server_seq` (رقم متسلسل لكل غرفة، من غير فجوات) ويبعت برسالة بـ`client_key` فمفيش تكرار لو الشبكة وقعت.
- لحظي: كل رسالة بتتنشر على Pusher بعد الـcommit (القناة اللحظية العامة في البيس، الدردشة بتستخدمها).
- بلاغات: تبليغ على رسالة أو مجموعة أو مستخدم لمشرف اللوحة (`chat/report`). الحظر مش بتاع الشات: الحظر الواحد بين شخصين عند البروفايل (`profile.is_blocked`)، والشات بيسأله لما يبعت وعلى بوابة `dm.open` (من غير بروفايل مفيش حظر)، وإشارة `chat-unblocked` بتتبعت للطرفين لما البروفايل يعلن `social.unblocked`. جدول `chat_blocks` ومسارات `black_list` اتشالوا (ميجريشن بتنقل اللي ناقص للبروفايل وتحتفظ بنسخة).
- معاينة الروابط زي واتساب: أول لينك في الرسالة (خاص / جروب / قناة) بيطلع له كارت (صورة وعنوان ودومين) والسيرفر هو اللي يقرا الصفحة ويحفظ الكارت في الرسالة (`chat_messages.link_preview`)، فالمستلم يشوف نفس الكارت والرسايل القديمة ماتعملش طلبات. الجلب محمي من SSRF (http/https وبورتات 80/443 بس، رفض أي IP خاص بعد DNS وبعد كل redirect، ربط الاتصال بالـIP اللي اتفحص، مهلة وحجم وrate limit والصورة بتتخزن عندنا)، والفشل مايمنعش الإرسال، والإرسال نفسه مايستناش الشبكة أبدًا: لو الكارت في الكاش بيتكتب فورًا، ولو لأ job في الطابور يجيبه ويحدّث الرسالة وينشر حدث `link-preview` للطرفين (الكارت مرة واحدة على القناة المشفّرة للغرفة، خاص أو جروب أو قناة، وعلى `private-user.{id}` لكل عضو بيقرا الغرفة `{id, chat_room_id, server_seq}` بس عشان الجهاز اللي برّه المحادثة يقرا الرسالة تاني)، وjob يومي بينضف صور الكروت اللي مالهاش رسالة. الروابط اللي شكلها فيها سر (token أو reset أو magic login أو دعوة…) السيرفر مابيفتحهاش ولا بيعمل لها كارت أصلًا، لأن الـGET ممكن يستهلك token لمرة واحدة. مفتاح تشغيل في إعدادات الدردشة (تبويب الوسائط).
- تعديل الرسالة زي واتساب: كاتب الرسالة النصية بس يعدّل نصها (`PUT Chat-Message/{id}`، المسار الوحيد، `message_id` و`message`) خلال مدة تحددها اللوحة (`feature.chat.edit_window_minutes`، 15 دقيقة افتراضي، 0 يوقف التعديل، أقصى 1440). السيرفر بيكتب `edited_at` وبينشر `message-edited` (النص الجديد والكارت) مرة واحدة على القناة المشفّرة `private-encrypted-chat.dm.{a}_{b}` (الطرف التاني بيشوف النص الجديد وعلامة «تم التعديل»)، وعلى `private-user.{id}` لكل طرف إشارة `chat-updated` من غير نص ومن غير `seq` (`server_seq: null`) بتخلّي الجهاز اللي برّه المحادثة يلحّق الغرفة ويقرا التعديل من الـsync (`edited_since`)، ومن كان أوفلاين بياخدها في الـsync برضه؛ التعديل مايستهلكش `seq`. مش للصورة/الصوت/الفيديو/الكارت المشارَك ولا رسالة ممسوحة. الجروب والقناة ليهم مسارهم (`PUT|PATCH groups/{group}/messages/{message}` و`channels/{channel}/messages/{message}`) ومدة كل واحد من لوحته (`feature.chat_groups.edit_window_minutes` و`feature.chat_channels.edit_window_minutes`)، وبيرجّعها للمزامنة `RoomKinds::editWindowOf` في `paginates.edit_window_minutes`. الكود في `Support/MessageEdit` والجروب والقناة بيستخدموه برضه.
- تثبيت المحادثة (`POST Chat-room/{id}/pin`، عمود `chat_room_members.pinned_at`) ومسحها من عندي (`POST Chat-room/{id}/clear`، `cleared_seq`)، وحالة المستخدم (`GET user-status/{id}`).
- اكتشاف جهات الاتصال (`contacts/match`) بالرقم.
- شاشة اللوحة: بلاغات الدردشة (`chat-reports`). المجموعات وإحصائياتها وشاشاتها في إضافة `chat_groups`.

## إضافاتها
- **المجموعات (`chat_groups`)**: مجموعات بالدعوة فقط، أدوار (مالك / أدمن / عضو)، كتم، طرد، نقل الملكية، سجل أحداث، رسايل نظام، وشاشاتها وإحصائياتها في اللوحة. موديول لوحدها `Modules/ChatGroups` (شرحها في `Modules/ChatGroups/FEATURE.md`). الدردشة بتكلّمها من باب واحد: `RoomKind` (تحت). في التطبيق هي برضه إضافة (`chat_groups`، `of: chat`).
- **القنوات (`chat_channels`)**: قنوات أي مستخدم مسجّل يتابعها بنفسه، المتابعين بيقروا ويتفاعلوا والمالك والمشرفين بس ينشروا. موديول لوحدها `Modules/ChatChannels` (جداولها `f_chat_channels__*`، شرحها في `Modules/ChatChannels/FEATURE.md`)، مستقلة عن المجموعات تمامًا ومن غير `requires` بينهم، وبتكلّم الدردشة من نفس الباب `RoomKind`. في التطبيق إضافة (`chat_channels`، `of: chat`).

## بتعتمد على إيه
**Pusher Channels إجباري.** الدردشة مالهاش وضع من غير ريل تايم ولا polling: من غير مفاتيح Pusher كل نداء دردشة بيرد 503 بكود `chat_needs_pusher`، والتطبيق بيعرض «الدردشة غير متاحة حاليًا»، واللوحة بتعرض تنبيه «ميزة الدردشة تحتاج Pusher» بلينك لإعدادات Pusher. محتاج مفتاح تشفير للقنوات المشفّرة (`encryption_master_key_base64`) وتفعيل Client events من لوحة Pusher.

مستخدمين البيس (الموديل، الحظر `bans`، `generalBan`)، القناة اللحظية (Pusher، الـbroadcasting العام)، رفع الميديا (`MediaFileService`)، الإشعارات (`CustomNotification`)، المتابعة (`UserFollowed`). ومفيش فيها اسم أي ميزة تانية: اللي يتضاف حواليها بتسجّله الميزة نفسها من الـProvider بتاعها. وحد رسايل الغريب بيرفعه الصداقة بس (`social.is_friend`)، مفيش إعفاء تاني.

**امتيازات (اختياري):** لما حد يسجّل نوعي امتياز الدردشة (آخر ظهور 20، إخفاء القراءة 29) في `vip.privileges` بـ`user_switch`، الدردشة بتسأل `FeatureCalls::call('vip.privilege_has', false, $user, <النوع>)` وتصدّق الرد (مالك + مفتاحه مفتوح)؛ من غير مجيب الرد `false` ومحدش بيتخفّى.

## الربط بالبيس
- **واجهات في البيس:** port `Modules\Chat\Contracts\ChatInbox` (غير المقروء، التسليم، الاشتراك في قناة مجموعة، كروت `sendCard`/`card`/`updateCard`) وفيتشر كولز الكروت (`chat.send_card`/`chat.card`/`chat.update_card`). الدردشة بتربط التنفيذ من `ChatServiceProvider`. من غير الدردشة: صفر غير مقروء، مفيش كروت، كل اشتراك مجموعة مرفوض. وفي الدردشة نفسها باب تالت للإضافات: `Modules\Chat\Contracts\RoomKind` (انظر تحت).
- **راوتات:** 20 راوت API في `Routes/api.php` وشاشتين في اللوحة (`chat-reports` و`chat-limits`).
- **علاقات `User`:** `chatMessages` و`chatRoomsAsUser` و`chatRoomsAsUser2` بتتسجّل من الـprovider (`resolveRelationUsing`) بنفس الأسماء.
- **الحذف الجماعي في اللوحة:** `HandleActionRegistry::register('chat', ...)`.
- **رفع فيديو الشات:** راوت `POST /api/chatVideo` (`StorageUploadController@chatVideo`، نفس المسار والرد والـmiddleware) ونطاق الرفع `chat_video` (بادئة `pre-sign` القديمة) بيسجّلهم الـprovider؛ من غير الميزة مفيش `chatVideo` في الأساس.
- **ميدلوير:** الاسم `idempotency` (يمنع تكرار الإرسال) من الـprovider.
- **قنوات Pusher** (`Routes/channels.php`، توثيق Pusher الرسمي): `private-encrypted-chat.dm.{a}_{b}` لمحتوى المحادثة (مشفّرة end-to-end، الطرفين بس)، و`presence-chat.dm.{a}_{b}` لـ«بيكتب» (`client-typing`) و«متصل» (عضوين، id بس)، و`private-user.{id}` لإشارة `chat-updated` (ids وعدّاد من غير نص). مفيش `chat.room`. الرسالة الواحدة = حدثين في طلب batch واحد، ومرسلها مستثنى بالـ`X-Socket-ID`.
- **اللوحة (feature.json):** `panel_screens` (`chat-reports` وشاشة `chat-limits` («Chat Settings»: تعديل `max_message`، عدد رسايل الغريب قبل ما الطرف التاني يرد، والدردشة هي اللي بتقراه؛ بنفس صلاحية `updates_group_chat` وبتحفظ على `update-configs` بتاع البيس)؛ بنفس الاسم `admin.chat-reports.index`، وبقت على `admin.access` و`admin.rbac` زي باقي شاشات البوابات) و`panel_permissions` (`browse-chat-report` legacy). `panel_menu`: قسم «Chat» **ملك الدردشة** (بعد Reports) وفيه صفحتي «Chat Reports» و«Chat Settings»؛ إضافة المجموعات بتحط صفوفها جواه. ميجريشن `2026_10_20_100000` بتسجّل الصف والصلاحية الموجودين أصلًا على السيرفرات كصفوف الميزة (تسجيل بس).
- **المفتاح:** صف `app_features` بـslug `chat` (`app_switch`). ميجريشن `2026_10_20_110000` بتفتحه على السيرفرات اللي الدردشة شغالة عليها (insert-if-missing)، والتركيب الجديد بيعمله مقفول.
- **عمود في `users`:** `current_room_chat` (المحادثة المفتوحة دلوقتي، FK على `chat_rooms`). بتضيفه ميجريشن الموديول ومعلن في `slots.data.alters`.
- **الترجمة:** نصوصها في `Resources/lang/<لغة>.json` (الـ`ChatServiceProvider` بيحمّلها بـ`loadJsonTranslationsFrom`)؛ مفاتيح الدردشة اتشالت من `resources/lang` بتاع البيس (اللي بيستخدمها الشات بس).
- **ميجريشن قديمة:** `2026_09_05_240000` و`2026_09_15_120000` (من الموديول) ماتزرعش أي صف لوحة من غير جدول `chat_groups` (حارس `hasTable` بس). والشات العالمي اتحذف خالص (قرار المالك 2026-11-02)، والمجموعات بتنوب عنه؛ الميجريشن `2026_11_02_110000` بتشيل صفوفه من لوحة أي سيرفر.

## للمطورين
**الخلاصة بصراحة:** الدردشة بتقدّم لميزتك **port واحد للرسايل (`ChatInbox`)** وفيتشر كولز الكروت والدعوة، وقراية جداولها، وفي التطبيق نقاط ربط (`ChatOpeners`, `UserPresences`, `ShareTargets`, slots الصفوف). مفيش حدث لارافيل بتطلّعه الدردشة لميزة تانية. اللي مش موجود مكتوب إنه مش موجود.

### التثبيت والإزالة
```bash
php artisan feature:install chat --apply      # 7 جداول، صلاحية، مفتاح تشغيل مقفول، 20 راوت
php artisan feature:open chat                 # يفتح المفتاح
php artisan feature:remove chat --apply       # الراوتات تختفي والقايمة تتخبى؛ الجداول والصفوف بتفضل
```
- بيترفض `feature:remove chat` والمجموعات متركّبة.

### الـports (سيرفر)
- **`Modules\Chat\Contracts\RoomKind`** + **`Modules\Chat\Support\RoomKinds`** (بين الدردشة والإضافات اللي بتملك نوع غرفة مشتركة: المجموعات والقنوات؛ مش للميزات التانية): الإضافة اللي بتملك `chat_rooms.type` بتسجّل `RoomKind` واحد من الـProvider بتاعها (`RoomKinds::add`) وبتجاوب عن غرفها بس: `assertCanPost(sender, room)` (بوابة النشر، بترمي `GroupException`)، `fanOut` و`fanOutReaction` (توزيع الرسالة والتفاعل على الأعضاء)، و`contentChannel(room)` (القناة المشفّرة اللي محتوى الغرفة بيمشي عليها: الكلام وكارت الرابط؛ قناة العضو `private-user.{id}` مش مشفّرة فبتشيل إشارات بس، و`RoomKinds::contentChannelOf` بيجاوب لأي غرفة)، `liveRoomIds()` (الغرف الحيّة للمزامنة)، `syncPayload(entity)` (بلوك الغرفة في المزامنة تحت اسم `relation()`)، و`ownerOfReportable` و`memberMaySeeRoom` للبلاغات (`reportTarget()` هو `chat_reports.target_type`). الدردشة مابتعرفش اسم أي نوع. غرفة نوعها مالوش `RoomKind` مسجّل (الإضافة مش متركّبة) **مقفولة**: مفيش نشر، ومش بتظهر في المزامنة، ومش بتتقرا، ومش بتتبلّغ. الغرفة اللي ليها طرف تاني (`user_id2`) أو نوعها من أنواع الدردشة نفسها (`friends` و`guest`) محادثة تنين، ومش نوع. ماتربطش نوع بنفس الـ`type` اتنين: النوع ليه صاحب واحد.
- **`Modules\Chat\Contracts\ChatInbox`** (بتنادي عليه من ميزتك لو عايز رسالة أو كارت لمستخدم):
  - `sendCard(fromUserId, toUserId, cardType, payload[])`: كارت (رسالة نوعها `cardType` وجسمها JSON). بيشتغل **جوه transaction بتاعتك** (مابيفتحش واحدة)، فلو اتعمل rollback مفيش كارت ولا بث. بيرجّع id الرسالة، أو `0` لو مفيش دردشة.
  - `findCard(messageId, cardType)` و`updateCard(messageId, payload[])`: اقرا الكارت وغيّر جسمه (رد على طلب)؛ بعد الحفظ والـcommit بيبث حدث `message` بالجسم الجديد على قناة المحادثة للطرفين (بدون إشارة تحديث القايمة).
  - `unreadCount(userId)` و`unreadCountMany(ids)` و`receivedCount(userId)` و`markDelivered(userId)`.
- **ماتربطش تنفيذ تاني** على الـports دي: الدردشة هي صاحبتها.

### الأحداث اللي الميزة بتطلّعها
- **لارافيل للميزات التانية: مفيش.** ده مكتوب بوضوح: مفيش حدث `MessageSent` لارافيل لميزة تانية تسمعه. لو محتاج واحد اطلبه كارت.
- **لحظي (للتطبيق، على Pusher):** الرسالة الواحدة = حدثين في طلب `triggerBatch` واحد (`Support/ChatRealtime`): `message` على `private-encrypted-chat.dm.{a}_{b}` (المحتوى، مشفّرة، الطرفين بس، والجهاز المرسل مستثنى بهيدر `X-Socket-ID`) و`chat-updated` (الغرفة وآخر seq والعدّاد، من غير نص) على `private-user.{id}` للمستلم. الحذف والتفاعل واتقرت (`message-deleted`/`message-reacted`/`seen`) على القناة المشفّرة نفسها. «بيكتب…» بـ`client-typing` على `presence-chat.dm.{a}_{b}` (الـid بس). المجموعات: `BroadcastGroupMessage`/`BroadcastGroupUpdated`/`BroadcastGroupDeleted`. مفيش نشر لمحظور (`RealtimeGate::banned`). ماتبعتش على قنواتها من ميزتك.
- **اللي بتسمعه:** `Modules\Profile\Social\Events\UserFollowed` (بيحوّل المحادثة لصحاب).

### الداتا اللي تقدر تقراها
- جداول: `chat_rooms`، `chat_messages` (الجدول اللي بيكبر من غير حد؛ مفيش index على `created_at` لوحده، ماتعملش مسح عليه)، `chat_room_members`، `reacts`، `message_albums`، `message_replays`، `chat_reports`.
- علاقات على `User` (بتتسجّل من الـprovider، يعني **موجودة بس والدردشة شغّالة**): `chatMessages` و`chatRoomsAsUser` و`chatRoomsAsUser2`.
- **اقرا بس. ماتكتبش** في الجداول دي: الكتابة بس من خدمات الدردشة (`ChatService`/`GroupService`/`NextServerSeqService`). `server_seq` بيتحجز من `chat_rooms.last_seq` ذريًا، وأي صف `chat_messages` من غير `server_seq` مش بيوصل لأي جهاز (المزامنة بتفلتر عليه).

### Slots وpoints الربط (التطبيق)
- **اللي الدردشة بتقدّمه في التطبيق:**
  - `chatRowRendererSlot` (`features/chats/api.dart`): إضافة ترسم نوع صف في قايمة المحادثات (المجموعات بتستخدمه).
  - `chatNewActionSlot`: زرار في شيت «محادثة جديدة».
  - `ChatOpeners` (`core/base/chat_opener.dart`): فتح الدردشة من أي ميزة (زرار الرسالة في البروفايل). من غير الدردشة `ChatOpeners.available == false` والأزرار مش بتترسم.
  - `UserPresences` (`core/base/user_presence.dart`): أونلاين وآخر ظهور.
  - `ShareTargets` (`core/base/share_target.dart`): إرسال عنصر (ريل أو غيره من الميزات اللي سجّلت نوع مشاركة) لأصحاب. من غير الدردشة مدخل «ابعت لأصحابك» بيختفي.
  - `sharedItemOpeners`: ميزتك تسجّل إزاي بيتفتح الكارت اللي اتشارك منها (`Room`/`Reel`).
  - كارت المشاركة في السيرفر: ميزتك تسجّل نوعها في `chat.message_types` بـ`MessageTypes::register(key, feature, rules, ['prefix' => 'share_x:', 'end' => 'X', 'label' => 'Translated label'])`؛ الشات بيكتب معاينة الكارت في الإشعارات والقوائم من التسجيل ده، وبيطلق الحدث `SharedToChats(type, targetId, count, sharerId)` لكل مشاركة (ميزتك تسمعه وتفلتر على `type` بتاعها). كارت محدش سجّله بيتعامل كنص عادي.
- **اللي بتسجّله في slots البيس:** تاب «الدردشة» (`NavTab` id `chat`، ترتيب 30، بعدّاد غير مقروء)، وراوتات الإشعار `chat-message` (الخاص) و`chat-group-message` (المجموعة) و`chat-channel-message` (القناة) (`NotificationRoute`، الأسماء في `Support/PushTypes.php`). إشعار الجروب والقناة بيشيل `group_id` أو `channel_id` (رقم الجروب أو القناة، مش رقم الغرفة `chat_room_id`).
- المفتاح في التطبيق: `AppFeatures.isEnabled('chat')`.

### مثال سيرفر: ميزتك تبعت كارت طلب لمستخدم
```php
use Modules\Chat\Contracts\ChatInbox;

DB::transaction(function () use ($from, $to, $request) {
    $messageId = app(ChatInbox::class)->sendCard($from->id, $to->id, 'my_request', ['request_id' => $request->id, 'state' => 'pending']);
    // 0 = مفيش دردشة متركّبة: كمّل من غير كارت (لا ترمي استثناء)
    if ($messageId > 0) {
        $request->update(['chat_message_id' => $messageId]);
    }
});
// الرد: updateCard($messageId, [...'state' => 'accepted']) — بيبث حدث message للطرفين بعد الـcommit
```
**ماتسميش** `Modules\Chat\...` مباشرة من ميزتك: لو الدردشة اتشالت هتقع.

### مثال تطبيق: زرار «ابعتله رسالة» في ميزتك
```dart
if (ChatOpeners.available) {
  ChatOpeners.current.openWith(context, userId: user.id);   // اقرا chat_opener.dart للتوقيع الحالي
}
```

### كارت بنوع مسجّل بدل نص خام (مثال: الريل)
المشاركة بنص `share_reel:...` على رسالة صورة بروتوكول قديم. الكارت الصح: ميزتك تبعت `sendCard` (أو `FeatureCalls::call('chat.send_card', null, $from, $to, 'reel', $payload)`) بنوعها وجسم JSON بتاعها، والشات بيخزّنه ويديه `server_seq` ويبثّه من غير ما يعرف اسم الميزة ولا شكل الجسم. مفيش تسجيل في الشات للنوع ده.
- التطبيق: الميزة بتسجّل `PlaceEntry(id: '<النوع>', data: {builder, contentType: {dbId, sendWire, listWire, inboundWires, previewGlyph, bodyIsPayload: true}})` في `chat.message_renderers` وبترسم الكارت بـ`AppMessageShell(bare: true)` + `AppMediaShareCard` من `core/ui`، والـ`onTap` بتاعها.
- الرسايل القديمة اللي لسه جاية بنص المشاركة (`share_reel:...` على رسالة صورة أو نص): الشات الخاص بيرسمها كارت لو الميزة مسجّلة `PlaceEntry` في `chat.shared_item` فيه `prefix` و`label` و`open(context, id)` و`card(title, cover, onTap)`؛ من غيرها بيرسمها زي ما كانت.
- أرقام `dbId` المحجوزة (سجل الشات): 0-3 و-1 للشات نفسه، 4 للـCP، 20 لردود الستوري، 21 للهدية، **22 للريل**. رقم جديد = اسأل صاحب الشات، وماتغيّرش رقم اتحجز.
- جسم الريل المتفق عليه مع صاحبة الريلز: `{"id": <reel id>, "title": "..", "thumb": "url", "owner_name": "..", "owner_image": "url"}` (الاسم والصورة اختياريين).

### لو الميزة مش متركّبة (أو مقفولة)
- **السيرفر:** الـ20 راوت بتختفي (404)، علاقات `User` التلاتة مش موجودة (استدعاؤها = `Error`)، الـports بتجاوب Null. مفتاح `app_features.chat` المقفول من اللوحة بيمنع الراوتات (403) وبيوصل للتطبيق (app-check). الجداول بتفضل بداتاها.
- **التطبيق:** `AppFeatures.isEnabled('chat') == false` ⇒ التاب والصفوف وأزرار الرسالة والمشاركة بتختفي (لا ترمي استثناء، `ChatOpeners.available == false`).
- ميزتك لازم تشتغل كاملة من غيرها: افحص `ChatOpeners.available` و`sendCard() > 0` ومتفترضش وجود محادثة.

### اعمل إضافة جوّه الدردشة
الإضافة بتوسّع الدردشة نفسها (رسالة أو غرفة أو شاشة محادثة)، مش ميزة بتتعامل معاها. الموجود حاليًا: `chat_groups` (`Modules/ChatGroups`)، وأي إضافة جديدة بتتبني على نفس الشكل.

**السيرفر (`Modules/<X>/feature.json`):**
- الشكل المعتمد في الـvalidator (`app/Features/FeatureValidator.php`) هو `"kind": "addon"` و`"parent": "chat"`، و`requires` فيه `"base:users@1"` و`"chat@^1"`. **تنبيه:** `chat_groups` النهارده مسجّلة `"kind": "feature"` ومعاها `chat@^1` في `requires`؛ التركيب والإزالة بيشتغلوا بنفس الطريقة، لكن الإضافة الجديدة اكتبها `addon` + `parent`.
- لما الإضافة تكون `addon` بـ`parent`، التركيب بيجيب `chat` معاها تلقائي (`FeatureInstaller`)، و`feature:remove chat` بيترفض والإضافة متركّبة.
- `app_switch` باسم الإضافة (صف `app_features` بيتعمل مقفول عند التركيب).
- الجداول بتتعلن في `slots.data.tables` وميجريشنها `Database/Migrations`: الـinstaller بيرفض `create` من غير `hasTable`، و`->change()`/`renameColumn`/`MODIFY`، وأي FK أو تعديل على جدول بيس (إلا اللي معلن في `slots.data.alters`).
- الراوتات في `Routes/api.php` بنفس الـmiddleware (`auth:sanctum`, `verified`, `generalBan`)، والشاشات والصلاحيات والمنيو في `slots.panel_screens` و`slots.panel_permissions` و`slots.panel_menu`.
- **بتربط نفسها بالدردشة من الـProvider بتاعها** (مفيش تعديل في `Modules/Chat`): مثال `ChatGroups` و`ChatChannels` بيسجّلوا `RoomKind` كل واحدة لنوعها (`RoomKinds::add`: النشر والتوزيع والمزامنة والبلاغات). غيابها = غرف نوعها مقفولة. **ماتسجّلش نوع موجود**: النوع ليه صاحب واحد.
- قسم الدردشة في اللوحة اسمه `Chat`: ضيف صفوفك **جوّه نفس القسم** (`"title": "Chat"` في `panel_menu` بصف في `children`) زي ما بتعمل `chat_groups` («Groups» و«Group Messages» و«Chat Statistics»).

**التطبيق:**
- سطر في `tools/features.yaml` تحت `features:` بالشكل `<slug>: {enabled: true, paths: [features/<dir>], components: [...], of: chat}` (مثال: `groups: {..., of: chats}` النهارده؛ وبيتغيّر لـ`of: chat` مع إعادة تسمية معرّف الميزة)، وسطر في `modules:` لموديول الإضافة بـ`feature: <slug>`.
- الإضافة بتسجّل نفسها في slots الدردشة من `registerDependencies` بتاع موديولها (والتسجيل مرتين no-op). مثال حقيقي: `lib/src/features/groups/groups_chat_slots.dart`:
```dart
chatRowRendererSlot.register(groupChatRowSlot);       // نوع صف في قايمة المحادثات
chatNewActionSlot.register(newGroupChatAction);       // زرار في شيت «محادثة جديدة»
```
  كل `InternalSlot` لازم يبقى `final` top-level بـ`feature:` باسم الإضافة (مش `const` جديد جوه الـregister).
- الاستيراد من الدردشة بيبقى من `features/chats/api.dart` بس.

**تركيب وشيل:**
```bash
php artisan feature:install chat_groups --apply     # dry-run من غير --apply؛ في الإنتاج لازم --backup-done
php artisan feature:remove  chat_groups --apply     # --cascade لو في اللي بيعتمد عليها
php artisan feature:validate chat_groups              # بيفحص feature.json
tools/feature.sh install groups                     # التطبيق: بيقلب enabled ويولّد app_modules.dart والبكجات
tools/feature.sh remove  groups                     # بيرجّع كل حاجة لو analyze وقع
python3 tools/apply_features.py --set groups off    # الأمر اللي تحته (--dry-run متاح)
```

**كمّل بالمثال الصغير:** إضافة «ستيكرات الرسايل» (مثال بس): `Modules/ChatStickers/feature.json` فيه `kind: addon`، `parent: chat`، `requires: [base:users@1, chat@^1]`، `slots.data.tables: [chat_stickers]`، وراوت `POST chat/stickers/send` بيكتب الرسالة عن طريق خدمة الدردشة (`ChatService`) مش بـINSERT مباشر (عشان `server_seq` يتحجز)، وفي التطبيق سطر `chat_stickers: {..., of: chat}`.

### الإعدادات والصلاحيات والمنيو
- **إعدادات (جدول `configs`، بتتقرا بـ`Common::getConf`/`Config::where('name', ...)`):**
  - `max_message`: عدد الرسايل المسموح للغريب (محادثة `guest`) قبل ما يرد عليه الطرف التاني (الافتراضي 3، متخزّن بـ`Cache::rememberForever`). **بيتغيّر من شاشة «Chat Settings» (`chat-limits`) بتاعة الدردشة نفسها.**
  - `CHAT_ROOMS_QUEUE` (env، الافتراضي فاضي = طابور الشات الخاص `REALTIME_QUEUE`، و`realtime` لو ما اتغيّرش): اسم طابور البث اللحظي للمجموعات والقنوات (رسالة الغرفة = job رأس ينشر المحتوى + job إشارة وjob إشعار لكل 100 عضو). لعزلها عن الشات الخاص اضبطيه `realtime-rooms` **بعد** ما الـjobs-container يشتغل ببرامج `rt-rooms-worker-1/2` (`deploy/supervisor/jobs/`)؛ قبل كده سيبيه الافتراضي وإلا الـjobs تقف على طابور مفيش عليه worker.
  - مفتاح التشغيل: صف `app_features` بـslug `chat` (من اللوحة)، مقفول عند التركيب.
- **صلاحيات اللوحة:** `browse-chat-report` فقط (legacy، `category: Group chat`، الافتراضي لـ`admin`) على شاشة `chat-reports`. إضافة المجموعات: `browse-chat-group` و`edit-chat-group` و`delete-chat-group` و`browse-chat-stats` و`browse-chat-message-content`.
- **المنيو:** قسم «Chat» (أيقونة `fa-comments`، بعد Reports) ملك الدردشة، فيه صف «Chat Reports» (`chat-reports`)، وإضافة المجموعات بتحط صفوفها جواه («Groups» و«Group Messages» و«Chat Statistics»).
- **التطبيق:** صلاحيات أندرويد (`RECORD_AUDIO` و`READ_CONTACTS`) في `lib/src/features/chats/native.yaml`، بتتنسخ لـ`AndroidManifest.xml` عن طريق `tools/apply_features.py`.

## الملفات
- باك: `Modules/Chat/**` كله: `Http/Controllers` (`ChatRoomController` و`ChatMessagesController` و`SyncController` وغيرهم)، `Contracts/RoomKind` و`Support/{RoomKinds,UsersByMessages}`، `Http/Services` (`ChatService` و`ChatRoomService` و`NextServerSeqService` و`ChatInboxService` و`ChatCardService`...)، `Jobs` (`BroadcastChatMessage` و`SendMessageToAllUsers`...)، `Events` و`Listeners`، `Entities`، شاشتا `Http/Controllers/web/{ChatReportAdminController,ChatSettingController}`، `Console/BackfillChatSequenceAndMembers` (`chat:backfill-sequence-members`)، `Routes/{api,channels}.php`، `Resources/lang/*.json`.
- جداول (7): `chat_rooms` و`chat_messages` و`reacts` و`message_albums` و`message_replays` و`chat_room_members` و`chat_reports`.
- تطبيق: `lib/src/features/chats/**` و`lib/src/features/messages/**` (والمجموعات والقنوات إضافتين: `lib/src/features/groups/**` و`lib/src/features/channels/**`).
- تستات: `tests/Feature/Chat/*` و`Modules/Chat/Tests/**` و`tests/Feature/Regression/AdminChat*`.

## إزاي تتشال
1. `php artisan feature:remove chat --apply` (بعد ما تشيل `chat_groups` لو متركّبة): الموديول بيقفل، الراوتات بتختفي، القايمة بتتخبى، والـports بترجع Null.
2. الجداول والصفوف والصلاحيات بتفضل (مفيش حذف). التركيب تاني بيرجّع كل حاجة من غير ميجريشن جديدة.

## اتشال في 1.2.0 (2026-10-21، قرار المالك: اللي مالوش قارئ ولا كاتب بيتمسح)
> **رجع بعد كده:** تثبيت المحادثة ومسحها من عندي رجعوا بميجريشن `2026_11_11_000100_add_pin_and_clear_to_chat_room_members` (`pinned_at` و`cleared_seq`، وراوتات `Chat-room/{id}/pin` و`clear` الجديدة، مش القديمة)، وتعديل الرسالة رجع بميجريشن `2026_11_17_000100_add_edited_at_to_chat_messages` (`edited_at`، و`PUT Chat-Message/{id}`). الباقي اللي تحت لسه محذوف.

- **جداول:** `block_users` (الحظر في قايمة البيس) و`pin_to_tops` (تثبيت محادثة: مفيش شاشة ولا نداء) و`chat_settings` (مفتاح «مين يكلمني» ماحدش بيطبّقه ولا بيغيّره، وحمولة `chat_setting` في المستخدم). ميجريشن `2026_10_21_100000_drop_the_dead_chat_tables_and_columns` بتاخد نسخة `*_backup_20261021` لأي جدول فيه صفوف قبل الحذف.
- **أعمدة:** `chat_messages.reply_to_id` و`edited_at` و`delivered_at` و`read_at` (الرد في `message_replays` والحالة في `status`)، و`chat_room_members.last_delivered_seq` و`cleared_seq` و`invited_by`. القيم اللي فيها حاجة بتتحفظ في `*_dead_columns_backup_20261021`.
- **راوتات (صفر نداء من التطبيق، `git log -S` = 0):** `users/list` و`find-user` و`Chat-room/accept-request` و`Chat-room/cursor` و`Chat-PinToTop` (×3).
- **كود:** خدمة تثبيت المحادثة وكل ما يخصها، نسخة `sendMessages`/`createNewChatRooms` المكررة في `ChatRoomService` (الشغالة في `SendMessageToAllUsers`)، `updateRoomMessagesStatus`/`deleteOldMessagesInBatch`/`updateMessageStatus` في `ChatMessageBatchService`، `UpdateConversationUser`، سكوبات وعلاقات مالهاش مستدعي، `package.json` و`webpack.mix.js` و`composer.json` والسيدر الفاضي، `HasFactory` على كيانات مالهاش factories.
- **اتفصل:** مفيش في الدردشة اسم ميزة تانية. دعوة الدخول لمكان تبع ميزة تانية (نوع الرسالة الخاص بيها وحقل حالة الطرف التاني في الغرفة) اتشالت؛ أي ميزة عايزة كارت في المحادثة بتبعته بنوع كارت من عندها عن طريق `chat.send_card`. تست حارس (`ChatNamesNoClosedFeatureTest`) بيمنع رجوع أي اسم.

## ملاحظات معروفة
- **`status='sent'` و`'sended'`:** قيمة حالة الرسالة الافتراضية في الجدول `'sended'` (والتطبيق والمزامنة بيستخدموها)، بينما كروت الدردشة (`ChatCardService`) بتكتب `'sent'`، وفلتر اللوحة «مرسلين اليوم/الشهر» في شاشة المستخدمين (`UserController`) بيعدّ `'sent'` بس. اتساب زي ما هو (قرار 10-20)؛ مش بتتغير من غير قرار منتج.
- **قسم «Chat» في اللوحة** ملك الدردشة (بيتزرع مع صفحة «Chat Reports»). ده صف جديد على السيرفرات اللي الدردشة متركّبة عليها من قبل: بيظهر بعد `feature:install chat --apply` تاني (الميجريشن مابتزرعش صفوف لوحة، بتسجّل الموجود بس). صفحة بلاغات الدردشة كان ليها راوت وصلاحية من غير صف قايمة.

- **معاينة الروابط: شرط تشغيل على السيرفر.** السيرفر بيفتح الصفحة، والـDNS بره ميزانية الـ4 ثواني، فلازم بيئة PHP (php-fpm والـqueue workers) تتضبط بـ`RES_OPTIONS="timeout:2 attempts:1"` (حد أقصى حوالي ثانيتين للـlookup الواحد بدل مهلة النظام الطويلة). من غيرها اسم دومين بخادم أسماء بطيء بيمسك worker لعدة ثواني، ومع pool صغير (10 workers أو أقل) ده بيوقف الشات. ومفيش رابط بيحمل سر (توكن، `reset`، دخول سحري، دعوة، UUID، مفتاح طويل) بيتفتح أبدًا، ولا رابط مختصر بيتحوّل لواحد منهم؛ والشك = من غير كارت.

## محتاج تطوير

## مراجع
- #875 (الفصل)، #877 (المجلس)، #895 و#926 (server_seq)، #927 (الحظر).

### FeatureCalls المسجّلة

أسئلة صغيرة بيسألها غيرها بـ`FeatureCalls::call` (الاسم، ومين بيسأل، وإيه الإجابة؛ الافتراضي عند السائل لو الميزة مش متركّبة):

- `chat.unread_count` (SwitchAccount: عدّاد الرسايل غير المقروءة لحساب؛ افتراضي السائل 0)
- `chat.send_card(int $from, int $to, string $type, array $payload)`: كارت (رسالة نوعها `$type` وجسمها JSON) في محادثة اتنين؛ بيشتغل جوه transaction السائل؛ بيرجّع id الرسالة أو `0`/`null` لو مفيش دردشة (افتراضي السائل 0)
- `chat.card(int $messageId, string $type)`: الكارت كمصفوفة أو `null` (افتراضي السائل null)
- `chat.update_card(int $messageId, array $payload)`: تغيير جسم الكارت (رد على طلب) وبث حدث `message` للطرفين بعد الـcommit. الثلاثة تغليف لـ`ChatInbox::sendCard/card/updateCard` من غير تغيير منطق
- الواجهة العامة: `Modules\Chat\Contracts\ChatInbox` (غير المقروء والتسليم والكروت والدعوة والاشتراك) الميزة اللي لازم تستعملها كلها (المجموعات والقنوات والحالة وغيرها) بتعلن `requires: chat`.

## إعداد Pusher

**خطوات Pusher (بالترتيب):**
1. اعمل حساب على pusher.com وأنشئ تطبيق Channels (الخطة المجانية Sandbox كفاية للبداية: حوالي 200 ألف رسالة في اليوم و100 اتصال في نفس الوقت).
2. خد من التطبيق الـApp Keys (App ID وKey وSecret وCluster) والصقها في لوحة التحكم، تاب Pusher في الإعدادات الخارجية (Third Party Settings).
3. في إعدادات تطبيق Pusher فعّل **Enable client events**: من غيرها «بيكتب...» مش بيظهر.
4. وفعّل **Enable watchlist events**: من غيرها «متصل» مش بيظهر.
5. **Force TLS** متفعّل في التطبيق أصلًا (مفيش حاجة تعملها). **Subscription counting** سيبه مقفول.
اللوحة بتعرض السطرين 3 و4 في تاب Pusher (المكان `third_party.pusher.requirements`)، وتنبيه «الدردشة تحتاج Pusher» بيودّي لنفس التاب.
لو Pusher وقف الاتصالات أو الرسايل (تعدّيت الحد، أو خطأ 4004) الدردشة ماتقفش: الرسالة بتتحفظ على السيرفر وبتوصل بالـREST sync وإشعار Firebase، والتطبيق بيرجّع الاتصال لوحده. ده مختلف عن مفاتيح Pusher الناقصة أو الغلط، اللي بتعرض «الدردشة غير متاحة».
