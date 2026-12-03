# إيموجي الغرفة (Emoji، إضافة الغرف الصوتية)

## بتعمل إيه
- كتالوج إيموجي بتصنيفاته، المستخدم بيختار منه ويبعته جوه الغرفة، والأدمن بيرتّب الإيموجي ويحرّكه بين التصنيفات (حركة فردية أو جماعية).

## إضافاتها
مفيش.

## بتعتمد على إيه
الأم `voice_rooms@^1` (التطبيق بيبعت الإيموجي كرسالة غرفة)، والمستخدمين.

## الربط بالبيس
- **راوتات (`Routes/api.php`)**: `emojis/categories`، `emojis`، `emojis/v2`، `emojis/{id}`، `v2/emojis`، `v2/emojis/categories` تحت `appFeatureEnable:emoji`. و`Routes/web.php`: `emojis` و`emoji-categories` للأدمن.
- **اللوحة (`feature.json`)**: شاشتا `emojis` و`emoji-categories` (+ preview لـ`emojis`)، قسم «Emojis» بعد «Gifts»، صلاحيات `*-emoji` الخمسة و`move-switch-emoji` و`*-emoji-categories` الخمسة (legacy).
- **داتا**: جدولا `emojis` و`emoji_categories` (9 ميجريشن في `Database/Migrations`: 6 للجداول والأعمدة، واتنين لصفوف اللوحة ومفتاح التطبيق، وواحدة لجداول نسخة الإيموجي الاحتياطية)، و`2026_10_20_100000` بتسجّل صفوف اللوحة الموجودة، و`2026_10_20_110000` بتفتح صف المفتاح `emoji` على سيرفر شغّال.
- **الوسائط**: `MediaAuditTargets` بتسجّلها الإضافة (`emojis.image`).
- **حذف/نقل**: `HandleActionRegistry` (مجموعة `rooms`) بتسجّل `MoveEmojiCategoryAction` و`MoveGroupEmoji` وصلاحيات الحذف.

## الملفات
`Modules/Emoji/**`؛ التطبيق: `features/room_emoji` (إضافة `of: room`).

## إزاي تتشال
`php artisan feature:remove emoji --apply`: الراوتات والقسم بيختفوا، والجداول بتفضل.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة بصراحة:** الإيموجي مابتقدّمش port ولا حدث للغير. اللي متاح: **قراية** الكتالوج من الـAPI.

### التثبيت والإزالة
- **تثبيت:** `php artisan feature:install emoji --apply` (الغرف لازم تكون متركّبة) وبعدها `php artisan feature:open emoji`.
- **إزالة:** `php artisan feature:remove emoji --apply`.
- **اعتمادها:** `voice_rooms@^1`.

### الـports والأحداث
- **اللي الإضافة بتقدّمه: مفيش.** **اللي بتسمعه: مفيش.**

### مفيش اعتماد على الهدايا
تصنيفات الإيموجي بترجع بـ`EmojiCategoryResource` بتاعها (`id` و`title` بلغة الطلب أو الإنجليزي و`type`). كان الكونترولر مستعير `GiftCategoryResource` بتاع الهدايا عشان الشكل نفسه، فاتشال الاعتماد وبقى للإيموجي مورده.

### الداتا اللي تقدر تقراها
- `GET api/v2/emojis` (كل الإيموجي بتصنيفاتها بالشكل اللي التطبيق بيعرضه) و`GET api/v2/emojis/categories`. جدولا `emojis` و`emoji_categories` للقراية بس.

### Slots (التطبيق)
- `roomSeatOverlaySlot` (الإيموجي فوق المقعد)، `roomBarButtonSlot` (زرار الشريط)، `roomTools`، `roomWireRoutes`، `roomSessionListeners`، وبيتابع تغيير اللغة والإعدادات.

### مثال سيرفر
```php
$emojis = Http::withToken($token)->get(url('api/v2/emojis'))->json('data');
```

### اعمل إضافة جوّه الإضافة دي
- مفيش: الإضافة دي ورقة، والإضافات بتتعمل جوّه الميزة الأم `voice_rooms` (`kind: addon` و`parent: voice_rooms`، راجع قسم «اعمل إضافة جوّه الغرف» في `Modules/VoiceRooms/FEATURE.md`). لو عايز تتصرّف في مكانها نفسه، سجّل في الـslots المذكورة فوق بـ`feature:` خاص بإضافتك.

### الإعدادات والصلاحيات والمنيو
- **إعدادات:** مفيش مفتاح إعدادات خاص. مفتاح التطبيق `app_features.emoji`.
- **صلاحيات اللوحة:** `browse/create/edit/delete/show-emoji` و`move-switch-emoji` (نقل إيموجي بين التصنيفات) و`browse/create/edit/delete/show-emoji-categories`.
- **المنيو:** `Emojis` (بعد `Gifts`): `Emojis` (`emojis`) و`Emoji Categories` (`emoji-categories`).

## سجل التغييرات
راجع `CHANGELOG.md`.
