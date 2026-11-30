# Darsgah

School and College ERP and LMS (Laravel 12 modular monolith, MySQL 8.4 LTS, Redis 7, Gotenberg 8).

## Local Development Setup (Docker)

1. **Add local hostnames** to your system hosts file (`C:\Windows\System32\drivers\etc\hosts` on Windows or `/etc/hosts` on Linux/macOS):

   ```text
   127.0.0.1 darsgah.test demo.darsgah.test platform.darsgah.test adms.darsgah.test hooks.darsgah.test api.darsgah.test
   ```

2. **Prepare environment file**:

   ```bash
   cp .env.example .env
   ```

   Update `DB_PASSWORD=local_dev_password` to match `deploy/docker/compose.yaml` (local development only) and set `SESSION_SECURE_COOKIE=false` if serving over plain HTTP locally.

3. **Start the Docker stack** (PHP 8.4, Nginx, MySQL 8.4, Redis Cache, Redis Queue, Gotenberg 8, Mailpit):

   ```bash
   docker compose -f deploy/docker/compose.yaml up -d
   ```

4. **Install dependencies and initialize the application inside `app`**:

   ```bash
   docker compose -f deploy/docker/compose.yaml exec app composer install
   npm install
   npm run build
   docker compose -f deploy/docker/compose.yaml exec app php artisan key:generate
   docker compose -f deploy/docker/compose.yaml exec app php artisan migrate
   ```

5. **Run quality checks and tests**:

   ```bash
   docker compose -f deploy/docker/compose.yaml exec app composer check
   ```

## Local Setup Without Docker (Laragon / Native Windows)

If running locally on Laragon (MySQL 8.4 + PHP 8.4):

1. Ensure MySQL 8.4 is running on `127.0.0.1:3306` with databases `darsora` and `darsora_test` (`utf8mb4` / `utf8mb4_0900_ai_ci`).
2. Copy `.env.example` to `.env` and configure `DB_HOST=127.0.0.1`, `DB_DATABASE=darsora`, `DB_USERNAME=root`, `DB_PASSWORD=`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=false`.
3. Run `composer install`, `npm install`, `npm run build`, `php artisan key:generate`, `php artisan migrate`, and `composer check`.
