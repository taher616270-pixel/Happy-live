-- Register Penalty Nations for admin configuration. Keep it unavailable to players
-- until its production game server URL and credentials have been provisioned.
INSERT OR IGNORE INTO game_registry (
  id, name, game_url, icon_url, description, category, enabled,
  sort_order, created_by_admin_id, created_at, updated_at
) VALUES (
  'd29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21',
  'Penalty Nations Cup',
  'https://happy-live.pages.dev/games/penalty-nations/index.html',
  NULL,
  'لعبة ركلات الترجيح وتحدي حارس المرمى',
  'ألعاب رياضية',
  0,
  30,
  NULL,
  datetime('now'),
  datetime('now')
);

INSERT OR IGNORE INTO game_registry_lifecycle (game_id, status, updated_at)
VALUES ('d29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21', 'development', datetime('now'));
