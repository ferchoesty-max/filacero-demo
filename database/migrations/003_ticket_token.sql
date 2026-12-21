ALTER TABLE turnos ADD COLUMN IF NOT EXISTS tracking_token TEXT;

UPDATE turnos
SET tracking_token = substr(md5(random()::text || clock_timestamp()::text || id::text), 1, 24)
WHERE tracking_token IS NULL;

CREATE UNIQUE INDEX IF NOT EXISTS idx_turnos_tracking_token ON turnos (tracking_token);
