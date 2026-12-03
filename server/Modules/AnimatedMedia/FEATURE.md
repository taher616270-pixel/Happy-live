# الوسائط المتحركة (animated_media)

ميزة مشتركة صغيرة (`kind: feature`، الإصدار 1.1.0). خرجت من الأساس لأن الأساس مابيعرضش أنيميشن هدايا ولا إطارات ولا مداخل: دي بتستعملها ميزات (الهدايا، المتجر، الـVIP، الأوسمة...).

## بتعمل إيه
- **كشف بالمحتوى** (مش بالاسم أبدًا): `svga` (2.x، و1.x zip لو النداء سمح بالأرشيف)، فيديو `vap` (صندوق `vapc`)، فيديو `alpha` (RGB|A جنب بعض)، و`pag`.
- **التخزين:** كل نوع بيتخزن بامتداده الحقيقي (`svga` / `mp4` / `pag`) ورد `Uploads::store` بالـmime بتاعه (`application/x-svga`، `application/x-pag`، `video/mp4`).
- **العرض في اللوحة:** صورة المنتج في الجداول والفورمات (`GridImage`) بتشغّل svga لوحدها وهي ظاهرة على الشاشة، وكليك عليها بيفتح معاينة كبيرة؛ `vap` فيديو؛ `pag` بيرسم الصورة المصغّرة.
- **`ImageType`** (svga / alpha / vap / image) و**`LocalizedImageUploads`** (رفع ملف العرض والصورة الثابتة بكل لغة، للأوسمة والإنجازات): اتنقلوا هنا زي ما كانوا.
- **مشغّل الويب:** `public/js/animated-media.js` (و`svga.min.js` بنفس مسار `vendor/svgaplayerweb/` اللي الداتا مخزّنة بيه) وستايل `public/css/animated-media.css`. بيتحمّلوا بعد حزم اللوحة.

## إضافاتها
مفيش.

## بتعتمد على إيه
الأساس بس (`base:users@1`). مفيش جداول ولا routes ولا صلاحيات.

## الربط بالبيس
- **`MediaFormats`** (`App\Services\Media\MediaFormats`): `detector()` (كاشف المحتوى، بعد الصور والـwebp وقبل mp4)، `mp4Refiner()` (بيفرّق vap/alpha عن mp4 عادي)، `type()` (الامتداد والـmime والاسم في رسالة «النوع غير مسموح»).
- **`GridImage::register()`**: الامتدادات ومارك أب كل نوع (`svga`/`zz` ← svga، `vap` ← فيديو، `pag`)، وكمان رسم نفس الملف جوه الفورم (`inline`).
- **صفحة اللوحة:** `Admin::js` و`Admin::css` لملفاتها، و`window.panelAnimPlayer('svga', ...)` عشان `panel-anim.js` يشغّل النوع.
- من غيرها: الأساس بيقبل صور وmp4 وwebp متحرك بس، وملف أنيميشن بيتعرض كصورة عادية.

## الملفات
`Modules/AnimatedMedia/**`. الملفات العامة (`Resources/public`) بتتنسخ لـ`public/` عند التركيب (`feature:install` / `feature:assets`).

## الحذف
`php artisan feature:remove animated_media --apply`: المشغّل والستايل بيتشالوا من `public/`. الميزات اللي بتستعملها (`requires: animated_media@^1`) بتمنع الحذف وهي شغالة.

## الواجهة الوحيدة للأنواع (`Modules\AnimatedMedia\Support\AnimatedMedia`)
- `types()`: svga, vap, alpha, mp4, pag, lottie, image.
- `detect($file)`: نوع الملف من محتواه (مسار أو UploadedFile)، أو null.
- `formOptions($only = null, $imageKey = 'png')`: خيارات قائمة «نوع الملف المتحرك» (القيمة اللي بتتخزّن للصورة الثابتة بيحددها العمود: `png` أو `image`).
- `preview($field, $url = null, $type = null)`: معاينة حقل الرفع بسطر واحد في أي فورم؛ بتعرض الصورة أو بتشغّل الرسم (svga بمشغّله، وvap وalpha وmp4 كفيديو)، وpag وlottie بتقول «المعاينة غير متاحة لهذه الصيغة» (مفيش مشغّل ويب لهم لسه)، وبتتابع الملف اللي الأدمن بيختاره وبتكتب الصيغة المكتشفة.
- **بدون الميزة:** الأساس ليه port (`App\Contracts\AnimatedMediaPort`) وبديله `NullAnimatedMedia`: النوع الوحيد صورة ثابتة، والقوائم بتخفي صيغ الأنيميشن، والمعاينة بتعرض الصورة.
- كل صيغة جديدة تتضاف هنا بتحديث للميزة (مفيش إضافات).

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
- اعلن `"requires": ["animated_media@^1"]` في `feature.json` بتاعك.
- نوع الملف: `Modules\AnimatedMedia\Support\AnimatedTypes::SVGA|VAP|ALPHA|PAG|LOTTIE` (القيم هي اللي في أعمدة `*_type`).
- قايمة الأنواع في فورم الصورة: `AnimatedMedia::formOptions()` (مفيش قايمة يدوية في الفورم). أما `ImageType::options()` فهو لأعمدة الأوسمة والشارات (svga / vap / alpha / image).
- رفع ملف العرض/الصورة الثابتة بكل لغة: `Modules\AnimatedMedia\Support\LocalizedImageUploads::rejection()` (من `saving`)، و`storePresentation()` و`storeStill()`.
- الرفع العام (`MediaUploader`، `MediaTypeForm`، `GridImage::product`) شغال زي ما هو، والنوع بيتكشف لوحده.
