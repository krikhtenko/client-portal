# Client Portal

MVP client cabinet for RackTables.

## Quick start

1. Copy env template: `cp .env.example .env`
2. Configure Portal DB credentials in `.env`
3. Run DB migration: `bash scripts/migrate.sh`
4. Start local PHP server:
   `php -S 127.0.0.1:8080 -t public`
5. Health check: `curl http://127.0.0.1:8080/health`
