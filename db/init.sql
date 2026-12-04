-- PostgreSQL Setup-Skript für die GameKey-Verwaltung
-- Passend zur Konfiguration in db.php (Datenbank: gamekeys, Benutzer: dbuser)
--
-- Ausführung als PostgreSQL-Superuser (z.B. postgres):
--   sudo -u postgres psql -v ON_ERROR_STOP=1 -f db/init.sql
-- oder:
--   psql -h localhost -U postgres -v ON_ERROR_STOP=1 -f db/init.sql
--
-- Hinweis: Das Standardpasswort 'dbpassword' entspricht db.php und sollte
-- für produktive Umgebungen geändert werden.

-- 1. Datenbankbenutzer anlegen (falls noch nicht vorhanden)
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'dbuser') THEN
        CREATE ROLE dbuser WITH LOGIN PASSWORD 'dbpassword';
    END IF;
END
$$;

-- 2. Datenbank anlegen (falls noch nicht vorhanden)
SELECT 'CREATE DATABASE gamekeys OWNER dbuser'
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'gamekeys')\gexec

GRANT ALL PRIVILEGES ON DATABASE gamekeys TO dbuser;

-- 3. In die neue Datenbank wechseln
\connect gamekeys

-- 4. Tabelle gamekeys anlegen
CREATE TABLE IF NOT EXISTS gamekeys (
    id SERIAL PRIMARY KEY,
    provider TEXT NOT NULL,
    system TEXT NOT NULL,
    bundle TEXT NOT NULL,
    game TEXT NOT NULL,
    code TEXT NOT NULL,
    comment TEXT DEFAULT '',
    used SMALLINT NOT NULL DEFAULT 0 CHECK (used IN (0, 1))
);

-- 5. Tabelle für Benutzerzugang anlegen
CREATE TABLE IF NOT EXISTS app_users (
    id SERIAL PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'user' CHECK (role IN ('admin', 'user')),
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 6. Indizes für häufig genutzte Filter anlegen
CREATE INDEX IF NOT EXISTS idx_gamekeys_provider ON gamekeys (provider);
CREATE INDEX IF NOT EXISTS idx_gamekeys_system ON gamekeys (system);
CREATE INDEX IF NOT EXISTS idx_gamekeys_used ON gamekeys (used);

-- 7. Berechtigungen für dbuser setzen
ALTER TABLE gamekeys OWNER TO dbuser;
ALTER TABLE app_users OWNER TO dbuser;
GRANT USAGE ON SCHEMA public TO dbuser;
GRANT ALL PRIVILEGES ON TABLE gamekeys, app_users TO dbuser;
GRANT USAGE, SELECT, UPDATE ON SEQUENCE gamekeys_id_seq TO dbuser;
GRANT USAGE, SELECT, UPDATE ON SEQUENCE app_users_id_seq TO dbuser;
