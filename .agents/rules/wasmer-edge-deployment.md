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
