-- Rename the existing application-users table while preserving account rows.
DO $$
BEGIN
    IF to_regclass('public.app_users') IS NOT NULL
       AND to_regclass('public.users') IS NULL THEN
        ALTER TABLE app_users RENAME TO users;
    END IF;
END
$$;

CREATE TABLE IF NOT EXISTS users (
    id SERIAL PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'user' CHECK (role IN ('admin', 'user')),
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE users OWNER TO dbuser;
GRANT USAGE ON SCHEMA public TO dbuser;
GRANT ALL PRIVILEGES ON TABLE users TO dbuser;
GRANT USAGE, SELECT, UPDATE ON SEQUENCE users_id_seq TO dbuser;
