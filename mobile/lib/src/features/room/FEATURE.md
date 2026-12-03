# الغرف الصوتية في التطبيق (features/room)

## بيعمل إيه
الغرفة الصوتية كاملة: الإنشاء، الدخول، المقاعد، الشات، الإدارة، الإعدادات، غرفتي في الرئيسية، ومحرّك الرسايل بتاعها (`engine/`). مفيش حاجة فيها مشتركة مع البث: لو البث محتاج حاجة منها بيعمل نسخته.

## الواجهة العامة (`api.dart` فقط)
إضافات الغرف (موسيقى، خلفيات، PK، إيموجي، الانفجار، السينما، الكاريزما، الرسالة المميزة) بتتعامل مع الغرفة من `package:general/src/features/room/api.dart` بس، ومحدش بيستورد من `engine/` ولا `presentation/`.

أماكن فاضية (slots): `roomOverlaySlot`، `roomChatFrameSlot`، `roomToolSlot`، `roomRtmHandlerSlot`، `roomSessionSlot`، `roomSeatModeSlot`، `roomSeatOverlaySlot`، `roomSeatBadgeSlot`، `roomBarButtonSlot`، `roomActivitySlot`، `roomModeCardSlot`، `roomParticipantJoinedSlot`، `roomGiftScorerSlot`، `roomBackdropSlot`، `roomSeatTopSlot`، `roomForegroundSlot`، `roomEnteredSlot`، `roomEmptySeatFaceSlot`، `roomHeaderSlot`، `roomBackgroundsSlot`.

المحرّك (بيتعرض من `engine/`):
- الرسايل: `RoomMessageProcessor`، `roomWireRoutes` (تسجيل راوت لنوع رسالة)، `CategorizedMessage`، `RoomWireContext`.
- الدخول: `EnterRoomHooks` (بيستلم رد دخول الغرفة)، `RoomSession` (حالة الجلسة الحالية).
- الصلاحيات: `RoomAdminPermissions` (`iCan` / `adminCan`).
- الخلفية: `BackgroundModel`.
- الإدخال: `InRoomMessageInput`، و`EqualityValueNotifier`.
- الرصيد: `roomSetMyCoins(coins)` (فعل: الهدايا بتبلّغ الغرفة برصيد المرسل بعد الخصم).
- المقاعد: `RoomSeatMaps` / `RoomSeatMap` (إحداثيات المقاعد، لهدايا الحظ).

## ملفات الغرف اللي كانت في room_core
اتنقلت كلها لـ`engine/` بنفس الشجرة. نسخة `components/room_core` المتبقية بيستعملها البث والهدايا لحد ما كل واحد ياخد نسخته، وبعدها المكوّن يتشال.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** الغرفة بتقدّم لإضافتك **أماكن في شاشة الغرفة** (الأماكن فوق، وسجلات تحت)، وقناة لإرسال رسالة أو بيانات للغرفة الحالية، ومحرّك استقبال رسايل الغرفة. مفيش محفظة، ومفيش أحداث بتطلّع (الأحداث بتيجي من السيرفر كرسايل غرفة).

### الاعتمادات
`feature.yaml`: `requires: [animated_media, profile]`، والمكوّنات: `board_standing` و`discover` و`id_look` و`list_layout` و`partial_ban` و`payload_flag` و`person_look` و`spend_price` و`user_tiers` و`utd_stream` و`value_format` و`web_view`. الإضافة بتستورد الغرفة من `package:general/src/features/room/api.dart` بس، والغرفة مابتستوردش الإضافة.

### الـslots (الغرفة بتعلنها، والإضافة بتملاها)
- **أماكن بـ`InternalSlotPlace` (في `api.dart`، 20 مكان):** `room.overlay` و`room.chat_frame` و`room.tool` و`room.rtm_handler` و`room.session` و`room.seat_mode` و`room.seat_overlay` و`room.bar_button` و`room.activity` و`room.seat_badge` و`room.mode_card` و`room.participant_joined` و`room.gift_scorer` و`room.backdrop` و`room.seat_top` و`room.foreground` و`room.entered` و`room.empty_seat_face` و`room.header` و`room.backgrounds`.
- **سجلات `SlotRegistry` (في `room_scene.dart`):** `roomOverlays` و`roomTools` و`roomHeaderItems` و`roomMessageHandlers` و`roomWireHandlers` و`roomChatLines` و`roomSessionListeners` و`roomSeatDecorations` و`roomEnterListeners`، وفي `engine/`: `roomWireRoutes` و`roomExtraDataListeners`، وفي `room_slots.dart`: `homeRoomsHeaderCards` و`roomCardBadges` و`roomSettingsSections`.
- **اللي الغرفة بتملاه في ميزات تانية:** مفيش (الإضافات بتملا أماكن الغرفة، مش العكس).

### الأحداث
- **الغرفة بتطلّع:** دورة حياة الجلسة لمستمعيها (`RoomSessionListener`/`RoomSessionHook`: `onEnter(roomId)` و`onExit()` و`cleanup()`)، ورد الدخول (`EnterRoomHooks`). **بتسمع:** رسايل الغرفة من السيرفر عن طريق `roomWireRoutes` (راوت لكل نوع رسالة) و`RoomMessageProcessor`.

### الأفعال (وسايط ورد)
- `RoomChannels.current.sendChat(String message, {Map<String, dynamic>? userData})` (سطر في شات الغرفة)، و`showSystemLine(String text)` (سطر بيشوفه صاحبه بس)، و`sendRoomData(Map<String, dynamic> data)` (بث لكل اللي في الغرفة). برّه الغرفة (`RoomChannels.available` false) مابيبعتش حاجة ومابيرجّعش حاجة.
- `roomSetMyCoins(String coins)` (الهدايا بتبلّغ الغرفة برصيد المرسل بعد الخصم)، و`openRoomFromBanner` (فتح غرفة من بانر).

### المحفظة المطلوبة
- مفيش: الغرفة مابتخصمش ولا بتضيف كوينز في التطبيق (الخصم على السيرفر في `voice_rooms`، راجع `Modules/VoiceRooms/FEATURE.md`).

## إزاي يتشال
`RoomModule` من `app_modules.dart` (`tools/features.yaml`: `room: {enabled: false}`) والإضافات اللي `of: room` بتتشال معاها.
