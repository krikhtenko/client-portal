# Client Portal

MVP client cabinet for RackTables.

## Quick start

1. Copy env template: `cp .env.example .env`
2. Configure Portal DB credentials in `.env`
3. Run DB migration: `bash scripts/migrate.sh`
4. Start local PHP server:
   `php -S 127.0.0.1:8080 -t public`
5. Health check: `curl http://127.0.0.1:8080/health`

## Available endpoints

- `GET /health`
- `GET /login`
- `POST /login`
- `POST /logout`
- `GET /servers`
- `GET /servers/{id}`
- `POST /api/client/auth/login`
- `POST /api/client/auth/logout`
- `GET /api/client/me`
- `GET /api/client/servers`
- `GET /api/client/servers/{id}`

## Seed first client account

1. Generate password hash:
   `php scripts/password_hash.php 'StrongPasswordHere'`
2. Insert client:
   `INSERT INTO client_account (name, login, password_hash) VALUES (...)`
3. Bind RackTables tags in `client_account_tag`

## Helper scripts

- List RackTables tags:
  `php scripts/list_racktables_tags.php`
- Filter tags by text:
  `php scripts/list_racktables_tags.php customer`
- Create portal client with tags:
  `php scripts/create_client.php "Acme Ltd" acme "StrongPass123" "12,34,56"`
