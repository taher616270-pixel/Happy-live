-- App Go 1.1.8 base foundation for the web track: languages/translations,
-- static pages, general app settings, user preferences (language/theme/
-- notification channels), broadcast notifications inbox, support/feedback
-- tickets, account-deletion requests, ban records and the admin
-- roles/permissions catalog. Deployment gate: apply once before the Worker
-- code in src/appgo_api.ts reads these tables (public language/page reads
-- fall back to built-in defaults until then).

CREATE TABLE IF NOT EXISTS app_languages (
  code TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  native_name TEXT NOT NULL,
  direction TEXT NOT NULL DEFAULT 'ltr' CHECK (direction IN ('ltr', 'rtl')),
  enabled INTEGER NOT NULL DEFAULT 1 CHECK (enabled IN (0, 1)),
  is_default INTEGER NOT NULL DEFAULT 0 CHECK (is_default IN (0, 1)),
  sort_order INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
INSERT OR IGNORE INTO app_languages (code, name, native_name, direction, enabled, is_default, sort_order) VALUES
  ('ar', 'Arabic', 'العربية', 'rtl', 1, 1, 0),
  ('en', 'English', 'English', 'ltr', 1, 0, 1);

CREATE TABLE IF NOT EXISTS app_translations (
  id TEXT PRIMARY KEY,
  lang_code TEXT NOT NULL REFERENCES app_languages(code) ON DELETE CASCADE,
  key TEXT NOT NULL,
  value TEXT NOT NULL DEFAULT '',
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  UNIQUE (lang_code, key)
);
CREATE INDEX IF NOT EXISTS idx_app_translations_lang ON app_translations(lang_code, key);
INSERT OR IGNORE INTO app_translations (id, lang_code, key, value) VALUES
  ('tr-ar-settings', 'ar', 'settings', 'الإعدادات'),
  ('tr-en-settings', 'en', 'settings', 'Settings'),
  ('tr-ar-account_settings', 'ar', 'account_settings', 'إعدادات الحساب'),
  ('tr-en-account_settings', 'en', 'account_settings', 'Account settings'),
  ('tr-ar-appearance', 'ar', 'appearance', 'المظهر'),
  ('tr-en-appearance', 'en', 'appearance', 'Appearance'),
  ('tr-ar-language', 'ar', 'language', 'اللغة'),
  ('tr-en-language', 'en', 'language', 'Language'),
  ('tr-ar-notifications', 'ar', 'notifications', 'الإشعارات'),
  ('tr-en-notifications', 'en', 'notifications', 'Notifications'),
  ('tr-ar-about_us', 'ar', 'about_us', 'من نحن'),
  ('tr-en-about_us', 'en', 'about_us', 'About us'),
  ('tr-ar-privacy_policy', 'ar', 'privacy_policy', 'سياسة الخصوصية'),
  ('tr-en-privacy_policy', 'en', 'privacy_policy', 'Privacy policy'),
  ('tr-ar-delete_account', 'ar', 'delete_account', 'حذف الحساب'),
  ('tr-en-delete_account', 'en', 'delete_account', 'Delete account'),
  ('tr-ar-log_out', 'ar', 'log_out', 'تسجيل الخروج'),
  ('tr-en-log_out', 'en', 'log_out', 'Log out'),
  ('tr-ar-clear_cache', 'ar', 'clear_cache', 'مسح ذاكرة التخزين المؤقت'),
  ('tr-en-clear_cache', 'en', 'clear_cache', 'Clear cache');

CREATE TABLE IF NOT EXISTS app_pages (
  slug TEXT PRIMARY KEY,
  title_ar TEXT NOT NULL DEFAULT '',
  title_en TEXT NOT NULL DEFAULT '',
  body_ar TEXT NOT NULL DEFAULT '',
  body_en TEXT NOT NULL DEFAULT '',
  enabled INTEGER NOT NULL DEFAULT 1 CHECK (enabled IN (0, 1)),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
INSERT OR IGNORE INTO app_pages (slug, title_ar, title_en, body_ar, body_en) VALUES
  ('about', 'من نحن', 'About us', 'Happy Live تطبيق تواصل صوتي واجتماعي: غرف صوتية، شات، مستويات ومتجر.', 'Happy Live is a voice and social app: voice rooms, chat, levels and a store.'),
  ('privacy', 'سياسة الخصوصية', 'Privacy policy', '', ''),
  ('terms', 'الشروط والأحكام', 'Terms and conditions', '', '');

CREATE TABLE IF NOT EXISTS app_settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL DEFAULT '',
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
INSERT OR IGNORE INTO app_settings (key, value) VALUES
  ('app.name', 'Happy Live'),
  ('app.version', '1.1.8'),
  ('app.support_email', ''),
  ('app.maintenance_mode', '0'),
  ('app.maintenance_message', ''),
  ('app.default_language', 'ar'),
  ('app.default_theme', 'system'),
  ('notifications.email_enabled', '0');

CREATE TABLE IF NOT EXISTS user_preferences (
  user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
  language TEXT NOT NULL DEFAULT 'ar',
  theme TEXT NOT NULL DEFAULT 'system' CHECK (theme IN ('system', 'light', 'dark')),
  notif_messages_app INTEGER NOT NULL DEFAULT 1 CHECK (notif_messages_app IN (0, 1)),
  notif_messages_email INTEGER NOT NULL DEFAULT 0 CHECK (notif_messages_email IN (0, 1)),
  notif_gifts_app INTEGER NOT NULL DEFAULT 1 CHECK (notif_gifts_app IN (0, 1)),
  notif_gifts_email INTEGER NOT NULL DEFAULT 0 CHECK (notif_gifts_email IN (0, 1)),
  notif_follows_app INTEGER NOT NULL DEFAULT 1 CHECK (notif_follows_app IN (0, 1)),
  notif_follows_email INTEGER NOT NULL DEFAULT 0 CHECK (notif_follows_email IN (0, 1)),
  notif_system_app INTEGER NOT NULL DEFAULT 1 CHECK (notif_system_app IN (0, 1)),
  notif_system_email INTEGER NOT NULL DEFAULT 0 CHECK (notif_system_email IN (0, 1)),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE TABLE IF NOT EXISTS app_notifications (
  id TEXT PRIMARY KEY,
  title TEXT NOT NULL,
  body TEXT NOT NULL DEFAULT '',
  audience TEXT NOT NULL DEFAULT 'all' CHECK (audience IN ('all', 'user')),
  target_user_id TEXT REFERENCES users(id) ON DELETE CASCADE,
  created_by TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
CREATE INDEX IF NOT EXISTS idx_app_notifications_created ON app_notifications(created_at DESC);
CREATE INDEX IF NOT EXISTS idx_app_notifications_target ON app_notifications(target_user_id, created_at DESC);

CREATE TABLE IF NOT EXISTS notification_reads (
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  notification_id TEXT NOT NULL REFERENCES app_notifications(id) ON DELETE CASCADE,
  read_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  PRIMARY KEY (user_id, notification_id)
);

CREATE TABLE IF NOT EXISTS support_tickets (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  kind TEXT NOT NULL DEFAULT 'support' CHECK (kind IN ('support', 'feedback')),
  subject TEXT NOT NULL DEFAULT '',
  message TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'answered', 'closed')),
  reply TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
CREATE INDEX IF NOT EXISTS idx_support_tickets_status ON support_tickets(status, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_support_tickets_user ON support_tickets(user_id, created_at DESC);

CREATE TABLE IF NOT EXISTS account_deletion_requests (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  reason TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected')),
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  handled_by TEXT,
  handled_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_deletion_requests_status ON account_deletion_requests(status, created_at DESC);

CREATE TABLE IF NOT EXISTS user_ban_records (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  reason TEXT NOT NULL DEFAULT '',
  expires_at TEXT,
  created_by TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  lifted_at TEXT,
  lifted_by TEXT
);
CREATE INDEX IF NOT EXISTS idx_user_ban_records_user ON user_ban_records(user_id, created_at DESC);

CREATE TABLE IF NOT EXISTS app_roles (
  name TEXT PRIMARY KEY,
  label TEXT NOT NULL DEFAULT '',
  permissions_json TEXT NOT NULL DEFAULT '[]',
  is_system INTEGER NOT NULL DEFAULT 0 CHECK (is_system IN (0, 1)),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
INSERT OR IGNORE INTO app_roles (name, label, permissions_json, is_system) VALUES
  ('owner', 'المالك', '["*"]', 1),
  ('admin', 'مدير التطبيق', '["dashboard.read","reports.read","reports.manage","users.read","users.manage","users.kick","rooms.read","rooms.manage","rooms.moderate","audit.read","agora.read","agora.manage"]', 1),
  ('moderator', 'مشرف', '["dashboard.read","reports.read","reports.manage","users.read","rooms.read","audit.read"]', 1);
