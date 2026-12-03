# فلتر الكلمات (word_filter)

## بتعمل إيه
- قايمة كلمات لكل لغة بتتعدّل من اللوحة (Users > Word Filter)، والسيرفر بيرفض أي طلب فيه حقل نصّ معلن (`text.fields`) فيه كلمة من القايمة (422 `word_filter.banned_word`، بلغة المستخدم، قبل ما أي حاجة تتحفظ).
- `GET api/bad-words`: كل الكلمات الفعّالة مرة واحدة (عام، ETag) والتطبيق بيفحص بنفس القايمة.

## إضافاتها
مفيش.

## بتعتمد على إيه
المستخدمين بس (`base:users@1`).

## الربط بالبيس
- **api middleware group**: `RejectBannedWords` بتتضاف لمجموعة `api`.
- **slot `text.fields`** (`PanelSlots`، data: `routes => [pattern => fields]`): أي ميزة تعلن حقول النص بتاعتها (الشات والبث بيعلنوا حقولهم). من غير الميزة دي مفيش حاجة بتتفحص.
- **slot `text.check`** (data: `refuses(string $text): ?string`): فورم في الأساس محتاج يرفض كلمة ممنوعة (اسم المستخدم من اللوحة) بيسأل كل المسجّلين.
- **لوحة (`feature.json`)**: شاشة `sensitive-words`، صف في قسم Users، صلاحيات `*-sensitive-word` الخمس (legacy).
- **داتا**: جدول `sensitive_words` (الميجريشن اتنقلت بنفس الاسم)، و`SensitiveWordsSeeder` بيزرع القوايم الأولية في الجدول الفاضي بس.

## الملفات
`Modules/WordFilter/**`.

## إزاي تتشال
`php artisan feature:remove word_filter --apply`: الراوت والشاشة والفلتر بيختفوا والجدول بيفضل.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
سجّل حقول النص بتاعتك في الـslot من الـprovider بتاعك (من غير `requires`، الميزة اختيارية):

`PanelSlots::register('text.fields', 'my_feature', 'my_feature', ['routes' => ['api/my/route' => ['message']]]);`

الـpattern بيتقارن بـuri الراوت (`*` wildcard)، وممكن يبدأ بميثود (`POST api/x/*`)، ومن غيره بيتفحص POST/PUT/PATCH. الحقل مسار نقطي (`items.*.text`).

### في التطبيق: نص الرفض حسب الحقل
لما نص يتمنع، التطبيق بيعرض سبب بيناسب الحقل (مش نص الشات لكل حاجة). الميزة بتسأل الفلتر من الـplace `word_filter.check`، والمدخل فيه دالتين بنفس التنفيذ:
- `allows(String text)`: النص العام «"{word}" is not allowed here. Please change it and try again.».
- `allowsIn(String text, {String field})` (النوع `bool Function(String, {String field})`): نفس الفحص بنص الحقل.

قيم `field` المسموحة: `message` (رسالة مكتوبة في صندوق الغرفة/البث)، `name` (اسم غرفة أو بث)، `comment` (تعليق)، `reel` (وصف ريل)، `moment` (لحظة)، و`text` (العام، وهو الافتراضي). أي قيمة تانية بترجع للنص العام. النصوص مفاتيح ترجمة عند الميزة (`Resources/i18n/app`) ومفيش حاجة تتكتب عند الميزة اللي بتنده.

`Places.read<bool Function(String, {String field})>('word_filter.check', 'allowsIn')?.call(text, field: 'name')`
