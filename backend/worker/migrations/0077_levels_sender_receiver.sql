-- Levels 2.22.1 reinstall: wealth (sender) and charm (receiver) are two
-- separate ladders in the source (sender_level / received_level), so their
-- experience is stored separately. The legacy single exp column becomes the
-- sender (wealth) exp; charm starts from what the database already holds.
-- Apply once, after 0073. Worker code falls back gracefully before this runs.

ALTER TABLE user_levels ADD COLUMN sender_exp INTEGER NOT NULL DEFAULT 0 CHECK (sender_exp >= 0);
ALTER TABLE user_levels ADD COLUMN receiver_exp INTEGER NOT NULL DEFAULT 0 CHECK (receiver_exp >= 0);

UPDATE user_levels SET sender_exp = exp WHERE sender_exp = 0 AND exp > 0;
