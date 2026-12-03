# موسيقى الغرفة (Music، إضافة الغرف الصوتية)

## بتعمل إيه
- المستخدم بيرفع أغنية (`POST music/create`) وبيشوف مكتبته وبيمسح أغنيته، وصاحب الغرفة والمشرف المسموح له بيشغّلوا الموسيقى للغرفة كلها (مزامنة بالرسايل `musicSync` و`playMusicForOneUser` و`destroyMusic`).
- مراجعة الأدمن: شاشة «User Music» بتعرض اللي اترفع وبتحذفه.

## إضافاتها
مفيش.

## بتعتمد على إيه
الأم `voice_rooms@^1` (الغرفة اللي بتشتغل فيها، وصلاحية `music` بتاعة المشرف)، والمستخدمين.

## الربط بالبيس
- **راوتات (`Routes/api.php`)**: `GET music/all`، `GET music/user`، `DELETE music/{id}/user`، `POST music/create`، تحت `appFeatureEnable:music`. و`Routes/web.php`: `user-music` (index + destroy).
- **اللوحة**: شاشة `user-music` (declared في `panel_screens`)، قسم «Music» بعد «Moments»، صلاحيتا `browse-user-music` و`delete-user-music` (legacy، معلنة في `legacy-panel-keys.json`).
- **داتا**: جدول `music` (8 ميجريشن في `Database/Migrations`). ميجريشن `2026_09_05_230000` (صفحة المراجعة) اتنقلت كمان، و`2026_10_20_100000` بتسجّل صفوف اللوحة الموجودة، و`2026_10_20_110000` بتفتح صف المفتاح `music` على سيرفر شغّال.
- **الرد**: `MusicResource` قايمة بيضاء (مايسرّبش صفوف مستخدمين تانيين).

## الملفات
`Modules/Music/**`؛ التطبيق: `lib/src/features/music/**` (`of: room` في `tools/features.yaml`)؛ تستات: `tests/Feature/Room/MusicListDoesNotLeakUserRowsTest`, `tests/Feature/Regression/AdminUserMusicModerationTest`, `MusicUploadFileTypeGuardTest`.

## إزاي تتشال
`php artisan feature:remove music --apply`: الراوتات والقسم بيختفوا، وجدول `music` بيفضل. في التطبيق: `enabled: false` للسطر `music` في `tools/features.yaml`.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** الموسيقى مابتقدّمش port ولا حدث لحد. هي بتتحط في أماكن الغرفة بس.

### التثبيت والإزالة
- **تثبيت:** `php artisan feature:install music --apply` (الغرف الصوتية لازم تكون متركّبة)، وبعدها `php artisan feature:open music`.
- **إزالة:** `php artisan feature:remove music --apply`.
- **اعتمادها:** `voice_rooms@^1`.

### الـports والأحداث
- **اللي الإضافة بتقدّمه: مفيش.** **اللي بتسمعه: مفيش.**

### الداتا اللي تقدر تقراها
- جدول `music` للقراية بس؛ الكتابة من `MusicService` بس.

### Slots (التطبيق)
- بتسجّل: `roomOverlays` (المشغّل العايم)، `roomTools` (ورقة «Music»)، `roomSessionListeners` (إيقاف عند الخروج)، `roomWireHandlers` (المزامنة). كلهم `feature: 'music'`.

### مثال
```dart
// إضافة تانية تسمع رسايل المزامنة نفسها: سجّل handler على نفس النوع بـfeature خاص بيها
roomWireHandlers.register(const RoomWireHandler(id: 'musicSync', feature: 'my_addon', handle: myHandler));
```

### اعمل إضافة جوّه الإضافة دي
- مفيش: الإضافة دي ورقة، والإضافات بتتعمل جوّه الميزة الأم `voice_rooms` (`kind: addon` و`parent: voice_rooms`، راجع قسم «اعمل إضافة جوّه الغرف» في `Modules/VoiceRooms/FEATURE.md`). لو عايز تتصرّف في مكانها نفسه، سجّل في الـslots المذكورة فوق بـ`feature:` خاص بإضافتك.

### الإعدادات والصلاحيات والمنيو
- **إعدادات:** مفيش مفتاح إعدادات خاص. مفتاح التطبيق `app_features.music` (`app_switch`).
- **صلاحيات اللوحة:** `browse-user-music` و`delete-user-music`.
- **المنيو:** `Music` (بعد `Moments`) وتحتها `User Music` (`user-music`).

## سجل التغييرات
راجع `CHANGELOG.md`.
