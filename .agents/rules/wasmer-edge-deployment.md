# Wasmer Edge Deployment & Fullstack Sync Rules

## 1. Wasmer Package & `server.php` Routing Invariant
- **Immutable Package Versions**: Wasmer package registry rejects re-publishing existing versions. Increment the patch version in `wasmer.toml` when releasing.
- **Headless Deployments**: Run `wasmer deploy --non-interactive --no-wait` in non-interactive scripts.
- **Root Manifest Binding**: Bind the exact registered `app_id` and `name` in root `app.yaml` (`wasmer.toml`, `composer.json`, `app.yaml` live at repo root).
- **`server.php` Entrypoint Sync**: Because `wasmer.toml` boots `/app/server.php` (not `public/index.php` directly), every new route prefix added to `routes/api.php` (e.g., `emergency-alerts`, `offline-alerts`, `volunteer`, `assignments`, `v1`, `admin`) MUST also be included in `server.php`'s Laravel delegation regex (`require $publicDir . '/index.php'`).
- **Verify Deployment Before Probing Hosted URLs**: If `https://webapp.wasmer.app` (or any running PHP server) returns `404 {"message": "API endpoint not found."}` for a route present in `routes/api.php`, check that `server.php` delegates/handles it AND run `npm run build` + `wasmer deploy` (or restart the local PHP server) so live traffic hits the updated `server.php`.

## 2. Fullstack Frontend Build & Sync
- **React Source vs Public Assets**: React source lives in `resources/` (`resources/index.html`, `resources/js/`, `resources/css/`); Laravel and Wasmer serve compiled assets from `public/`.
- **Build Trigger**: After editing files under `resources/js/`, run `npm run lint` and `npm run build` from the repository root.

## 3. Cloud Database (TiDB) Safety Rules
- **Never Wipe Live Data**: Never run `migrate:fresh` or destructive drops against TiDB Cloud. Write guarded (`Schema::hasTable`, `Schema::hasColumn`), incremental migrations and run `php artisan test` against isolated SQLite (`phpunit.xml`) **before** applying `php artisan migrate --force` to TiDB.
- **Verify Foreign Key Signedness First**: Inspect existing TiDB columns before writing migrations—`volunteers.volunteer_id` and `shelters.shelter_id` are `int unsigned` (`unsignedInteger`), while `users.id` and `emergency_requests.id` are `bigint unsigned` (`unsignedBigInteger`).

## 4. Multi-Tenant Role Boundaries
- **Citizens**: Anonymous SOS submission (`POST /api/emergency-alerts`), tracking (`GET /api/emergency-alerts/track/{code}`), and offline relay batch sync (`POST /api/offline-alerts/sync`) without registration.
- **Volunteers**: Field responders via Android Kotlin app (`auth:sanctum`, login by email, `volunteer_code`, or `volunteer_id`).
- **Organizations & Camp Heads**: Scoped coordinators (`/api/organization/*`, `/api/my-shelters`, `/api/my-resources`).
- **Admins**: System-wide oversight via `/api/admin/*` and `AdminDashboardView`, without duplicating Organization/Camp inventory workflows.

## 5. Runtime Caching, Concurrency & Mail Invariants
- **Never Ship Cached Config (`config:clear`)**: CI/deploy builds MUST run `php artisan config:clear` and never commit or bundle `bootstrap/cache/config.php`, because Wasmer injects runtime environment variables and secrets via `app.yaml`. Keep `routes/web.php` and `routes/api.php` closure-free so `php artisan route:cache` succeeds safely.
- **Single-Threaded Edge Request Budget**: `wasmer.toml` runs single-threaded `php -S 0.0.0.0:8080 /app/server.php` in `fr-roub1` querying TiDB Cloud in `ap-northeast-1`. Avoid firing parallel polling/refresh requests from React dashboards; use in-flight request guards, pause background polling on `document.hidden`, and add opt-in query flags (e.g., `?include_notifications=1`) instead of breaking default JSON schemas or existing tests.
- **Custom Mail Transport Config Keys**: In `config/mail.php`, never use Laravel's reserved `'url'` key inside a custom Symfony transport mailer array (use `'endpoint'` instead), or `MailManager` will parse it as a DSN scheme (`Unsupported mail transport [https]`). Keep `SENDMAIL_API_SENDER` on the active Wasmer owner domain (`@<owner>.mail.wasmer.app`), and note that Wasmer Free plan queues mail (`HTTP 200`) without delivering externally.
- **Production 500 Triage Without `APP_DEBUG`**: To separate boot/routing issues from database failures on `https://webapp.wasmer.app`, probe `GET /up` (`200`), then send `{}` to a validated route like `POST /api/login` (`422` proves routing and validation work; `500` on credential/data endpoints isolates the failure to DB/runtime).
- **Strict CI Owner, `app_id` & Secret Hygiene**: Never rewrite `owner:` / `name =` or strip `app_id: da_KAmI3tXUmJPa` in `.github/workflows/ci-cd.yml`; fail fast if `wasmer whoami` does not match `spoorthi-23` or if `TIDB_PASSWORD` is empty (no hardcoded DB fallback passwords). Pass `env: WASMER_TOKEN: ${{ secrets.WASMER_TOKEN }}` directly to `wasmer deploy` and run `wasmer app info da_KAmI3tXUmJPa` beforehand to catch scoped/expired tokens early.
- **Wasmer Runtime Secrets Override `app.yaml`**: Dashboard Runtime secrets (`DB_HOST`, `DB_NAME`, `DB_USERNAME`, `DB_PORT`, `DB_PASSWORD`) take precedence over `app.yaml` `env:`. Always verify or update both Dashboard Runtime secrets and `app.yaml`/GitHub `TIDB_PASSWORD` when rotating DB credentials or changing TiDB regions (`eu-central-1` Frankfurt sits next to Wasmer `fr-roub1`).
- **Wasmer `php -S` Log Filtering**: Built-in `php -S` floods `STDERR` with `Accepted`/`Closing` lines; filter Dashboard Logs by `ERROR` / `SQLSTATE` to isolate Laravel exceptions, and note `wasmer app logs` only returns the last 10 minutes by default (use `--max` / `--from` for older events).
- **Remote SOS (`> 50 km`) Organization Fallback**: When `EmergencyAlertService::resolveBestCamp()` finds no non-closed shelter within `50 km`, keep `shelter_id = null` (so `associated_camp` stays `null` and far-away Camp Admins are not alerted) and route `organization_id` via `resolveFallbackOrganization()` to the nearest active organization so SOS alerts are never orphaned.
