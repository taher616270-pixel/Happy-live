-- Admin panel collections for the sections that have no dedicated Worker
-- domain yet (agencies, charging, weekly check-in, emojis, events, music,
-- ranking frames, word filter, theme packages, splash banners, device
-- accounts, ...). The web panel (frontend/web/admin) manages these as real
-- records through backend/worker/src/admin_panel_api.ts
-- (/api/v1/admin/panel/:collection). Records start empty: the registry
-- below only names the collections, it seeds no fake business data.
-- Deployment gate: apply once before the panel sections read/write.

CREATE TABLE IF NOT EXISTS panel_collections (
  name TEXT PRIMARY KEY,
  label_ar TEXT NOT NULL,
  label_en TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);

CREATE TABLE IF NOT EXISTS panel_records (
  id TEXT PRIMARY KEY,
  collection TEXT NOT NULL REFERENCES panel_collections(name),
  data_json TEXT NOT NULL DEFAULT '{}',
  status TEXT NOT NULL DEFAULT 'active'
    CHECK (status IN ('active', 'inactive', 'pending', 'approved', 'rejected', 'draft')),
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_by_admin_id TEXT,
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
  updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
CREATE INDEX IF NOT EXISTS idx_panel_records_collection
  ON panel_records(collection, sort_order, created_at);
CREATE INDEX IF NOT EXISTS idx_panel_records_status
  ON panel_records(collection, status);

INSERT OR IGNORE INTO panel_collections (name, label_ar, label_en) VALUES
  ('agencies', 'الوكالات', 'Agencies'),
  ('agency_members', 'أعضاء الوكالات', 'Agency Members'),
  ('agency_hosts', 'مضيفو الوكالات', 'Agency Hosts'),
  ('agency_requests', 'طلبات الوكالات', 'Agency Requests'),
  ('agency_withdrawals', 'سحوبات الوكالات', 'Agency Withdrawals'),
  ('agency_salaries', 'رواتب الوكالات', 'Agency Salaries'),
  ('agency_settings', 'إعدادات الوكالات', 'Agency Settings'),
  ('splash_banners', 'بنرات السبلاش', 'Splash Banners'),
  ('checkin_rewards', 'مكافآت التسجيل الأسبوعي', 'Weekly Check-in Rewards'),
  ('checkin_records', 'سجلات التسجيل الأسبوعي', 'Weekly Check-in Records'),
  ('emojis', 'الرموز التعبيرية', 'Emojis'),
  ('emoji_packs', 'حزم الرموز التعبيرية', 'Emoji Packs'),
  ('events', 'الأحداث', 'Events'),
  ('event_rewards', 'مكافآت الأحداث', 'Event Rewards'),
  ('music_tracks', 'المقاطع الموسيقية', 'Music Tracks'),
  ('music_categories', 'تصنيفات الموسيقى', 'Music Categories'),
  ('charging_packages', 'باقات الشحن', 'Charging Packages'),
  ('charging_orders', 'طلبات الشحن', 'Charging Orders'),
  ('charging_gateways', 'بوابات الدفع', 'Payment Gateways'),
  ('recharge_records', 'سجلات الشحن', 'Recharge Records'),
  ('withdrawals', 'طلبات السحب', 'Withdrawals'),
  ('withdrawal_methods', 'طرق السحب', 'Withdrawal Methods'),
  ('exchange_rates', 'أسعار الصرف', 'Exchange Rates'),
  ('vip_plans', 'خطط VIP', 'VIP Plans'),
  ('vip_subscriptions', 'اشتراكات VIP', 'VIP Subscriptions'),
  ('coin_ledger', 'سجل الكوينز', 'Coin Ledger'),
  ('diamond_ledger', 'سجل الألماس', 'Diamond Ledger'),
  ('charging_settings', 'إعدادات الشحن', 'Charging Settings'),
  ('support_categories', 'تصنيفات الدعم', 'Support Categories'),
  ('ranking_frames', 'إطارات الترتيب', 'Ranking Frames'),
  ('ranking_settings', 'إعدادات الترتيب', 'Ranking Settings'),
  ('theme_packages', 'حزم الثيمات', 'Theme Packages'),
  ('room_categories', 'تصنيفات الغرف', 'Room Categories'),
  ('room_targets', 'تارجت الغرفة', 'Room Targets'),
  ('room_bom', 'روم بوم', 'Room Bom'),
  ('wallet_settings', 'إعدادات المحفظة', 'Wallet Settings'),
  ('device_accounts', 'الحسابات لكل جهاز', 'Accounts per Device'),
  ('device_bans', 'حظر الأجهزة', 'Device Bans'),
  ('word_filter', 'فلتر الكلمات', 'Word Filter'),
  ('moments_comments', 'تعليقات اللحظات', 'Moments Comments'),
  ('app_features', 'ميزات التطبيق', 'App Features'),
  ('developer_keys', 'مفاتيح المطورين', 'Developer Keys');
