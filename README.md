# gamecodes

A lightweight PHP web application for storing and managing game keys and redeem codes.

## Features

- Add, edit, and delete game keys
- Import multiple keys at once using semicolon-separated values
- Filter by provider, platform, usage status, and text
- Sort and paginate the key list
- Copy a game name and key to the clipboard
- PostgreSQL-backed storage
- Password-protected login with administrator-managed user access

## Data Model

Each key contains:

- Provider
- System/platform
- Bundle
- Game name
- Activation code
- Comment
- Used status

## Requirements

- PHP 7.4 or newer
- PHP PostgreSQL PDO extension
- PostgreSQL 12 or newer
- A web server such as Apache or Nginx

## Installation

1. Clone the repository:

```bash
git clone https://github.com/fcc48/gamecodes.git
cd gamecodes
```

2. Create the database and tables:

```bash
psql -v ON_ERROR_STOP=1 -f db/init.sql
```

For an existing installation, run the authentication migration once instead:

```bash
psql -d gamekeys -v ON_ERROR_STOP=1 -f db/migrate_auth.sql
```

3. Configure the database connection in `db.php` (or update it to load credentials from your protected environment):

```php
$host = 'localhost';
$dbname = 'gamekeys';
$user = 'dbuser';
$pass = 'your-password';
```

4. Serve the project through PHP:

```bash
php -S 0.0.0.0:8080
```

Then open `http://localhost:8080/login.php`. On first use, create the initial administrator account. Use **User settings** to add accounts, assign administrator or user access, disable accounts, reset passwords, or remove accounts. Regular users can manage game keys but cannot access user settings.

## Batch Import

Add several keys in one operation using one key per line:

```text
Provider;System;Bundle;Game;Code;Comment;Used
Humble;STEAM;Humble Bundle;Example Game;XXXXX-XXXXX-XXXXX;Optional comment;0
```

Supported used values include `1`, `yes`, and `ja`. All other values are stored as unused.

## Security Notes

- Change the default database password before deploying
- Do not expose this application to untrusted users without authentication
- Run it over HTTPS; the session cookie is marked secure when served over HTTPS
- Keep backups of the PostgreSQL database
- Consider protecting database credentials with environment variables
- The first administrator must be created during initial setup; protect the login page while setting up a public deployment
