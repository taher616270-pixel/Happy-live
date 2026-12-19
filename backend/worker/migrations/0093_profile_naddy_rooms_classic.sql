-- شكل طاهر: غرف كلاسيكي (صورته) وبروفايل Naddy Star (صورته).
-- ثيم نشط واحد يجمعهما بنظام الثيمات نفسه: نقاط البروفايل والباليتة
-- من قالب nuo، ونقاط الغرف والشريط السفلي بلا اختيار فترسم
-- شكلها الكلاسيكي الافتراضي. تغيير الثيم لاحقًا من لوحة التحكم
-- يبقى بيد الأدمن ولا تعيد الهجرة فرضه.
INSERT OR IGNORE INTO app_themes (id, name, template_key, version, created_at, updated_at)
VALUES ('theme-happy-live', 'Happy Live', 'nuo', 1, '2026-12-19T17:40:00.000Z', '2026-12-19T17:40:00.000Z');

INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-happy-live', 'profile.me', 'nuo');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-happy-live', 'themes.palette', 'nuo');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-happy-live', 'themes.mode', 'light');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-happy-live', 'layout.shell', 'party');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-happy-live', 'ranking.board', 'naddy');
INSERT OR IGNORE INTO app_theme_looks (theme_id, point, look_id) VALUES ('theme-happy-live', 'gifts.sheet', 'nuo');

UPDATE app_theme_state
SET active_theme_id = 'theme-happy-live',
    version = version + 1,
    updated_at = '2026-12-19T17:40:00.000Z'
WHERE id = 1;
