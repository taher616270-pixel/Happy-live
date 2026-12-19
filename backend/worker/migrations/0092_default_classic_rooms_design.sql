-- شكل صورة طاهر لرئيسية الغرف هو الكلاسيكي؛ الثيم النشط كان ميكو
-- فلم يظهر. إرجاع النشط للكلاسيكي الافتراضي (active_theme_id = NULL
-- يرسم قالب classic في themes_api) مرة واحدة؛ تغييره لاحقًا من
-- لوحة التحكم يبقى بيد الأدمن ولا تعيد الهجرة فرضه.
UPDATE app_theme_state
SET active_theme_id = NULL,
    version = version + 1,
    updated_at = '2026-12-19T17:30:00.000Z'
WHERE id = 1;
