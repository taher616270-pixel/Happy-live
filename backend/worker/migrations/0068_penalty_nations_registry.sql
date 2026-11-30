-- Register Penalty Nations in the production admin catalogue without making it playable.
-- The game stays in development until its dedicated API, Postgres, Redis,
-- server key, Worker upstream and wallet reconciliation tests are complete.
INSERT INTO game_registry (
  id, name, game_url, icon_url, description, category, enabled,
  sort_order, created_by_admin_id, created_at, updated_at
) VALUES (
  'd29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21',
  'Penalty Nations Cup',
  'https://happy-live.pages.dev/games/penalty-nations/index.html',
  NULL,
  'لعبة ركلات الترجيح وتحدي حارس المرمى.',
  'ألعاب رياضية',
  0,
  33,
  NULL,
  strftime('%Y-%m-%dT%H:%M:%fZ', 'now'),
  strftime('%Y-%m-%dT%H:%M:%fZ', 'now')
)
ON CONFLICT(id) DO UPDATE SET
  name = excluded.name,
  game_url = excluded.game_url,
  description = excluded.description,
  category = excluded.category,
  enabled = 0,
  sort_order = excluded.sort_order,
  updated_at = excluded.updated_at;

INSERT INTO game_registry_lifecycle (game_id, status, updated_at)
VALUES (
  'd29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21',
  'development',
  strftime('%Y-%m-%dT%H:%M:%fZ', 'now')
)
ON CONFLICT(game_id) DO UPDATE SET
  status = 'development',
  updated_at = excluded.updated_at;
