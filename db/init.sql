-- PostgreSQL setup script for game key management
-- Matches the configuration in db.php (database: gamekeys, user: dbuser)
--
-- Run it as a PostgreSQL superuser (for example, postgres):
--   sudo -u postgres psql -v ON_ERROR_STOP=1 -f db/init.sql
-- or:
--   psql -h localhost -U postgres -v ON_ERROR_STOP=1 -f db/init.sql
--
-- Note: The default password 'dbpassword' matches db.php and should be
-- changed for production environments.

-- 1. Create the database user (if it does not already exist)
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'dbuser') THEN
        CREATE ROLE dbuser WITH LOGIN PASSWORD 'dbpassword';
    END IF;
END
$$;

-- 2. Create the database (if it does not already exist)
SELECT 'CREATE DATABASE gamekeys OWNER dbuser'
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'gamekeys')\gexec

GRANT ALL PRIVILEGES ON DATABASE gamekeys TO dbuser;

-- 3. Switch to the new database
\connect gamekeys

-- 4. Create the gamekeys table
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

-- 5. Create the table for application users
CREATE TABLE IF NOT EXISTS app_users (
    id SERIAL PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'user' CHECK (role IN ('admin', 'user')),
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 6. Create indexes for frequently used filters
CREATE INDEX IF NOT EXISTS idx_gamekeys_provider ON gamekeys (provider);
CREATE INDEX IF NOT EXISTS idx_gamekeys_system ON gamekeys (system);
CREATE INDEX IF NOT EXISTS idx_gamekeys_used ON gamekeys (used);

-- 7. Set permissions for dbuser
ALTER TABLE gamekeys OWNER TO dbuser;
ALTER TABLE app_users OWNER TO dbuser;
GRANT USAGE ON SCHEMA public TO dbuser;
GRANT ALL PRIVILEGES ON TABLE gamekeys, app_users TO dbuser;
GRANT USAGE, SELECT, UPDATE ON SEQUENCE gamekeys_id_seq TO dbuser;
GRANT USAGE, SELECT, UPDATE ON SEQUENCE app_users_id_seq TO dbuser;
