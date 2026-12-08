# `api2android.md` — OpenAPI 3.1 Interface Sharing Plan (Laravel ↔ Android)

**Live / Local Reference URLs:**
- **Web App:** `http://127.0.0.1:8000` *(Prod: `https://webapp.wasmer.app`)*
- **Interactive OpenAPI Docs (Scramble Elements UI):** `http://127.0.0.1:8000/docs/api`
- **OpenAPI 3.1 JSON Spec (for Android / Apple codegen):** `http://127.0.0.1:8000/docs/api.json`
- **Existing Companion Docs:** [`api.md`](api.md) · [`docs/ANDROID_API_CONTRACT.md`](docs/ANDROID_API_CONTRACT.md)

---

## 1. Agreed Architecture & Scope

| Decision | Selected Approach |
|---|---|
| **Interface Sharing Mechanism** | Automated Android Gradle codegen via **OpenAPI Generator** (`kotlin` + `jvm-retrofit2` + `kotlinx_serialization` + coroutines) consuming `api.json`. |
| **API Surface Scope** | **Full `/docs/api.json` surface** (Citizen SOS, Offline P2P Sync, `/v1/*`, `/volunteer/*`, `/assignments/*`, `/camp-admin/*`, `/admin/*`, `/organization/*`, `/login`, and resource endpoints). |
| **Spec Distribution** | Export static `api.json` using `php artisan scramble:export` inside CI/PRs (versioned release artifact / synced snapshot) so the separate Android repo builds offline without needing a running PHP server. |
| **Response Envelope Standard** | **Unify all `/api/*` endpoints** (including `/login`, `/admin/*`, `/camp-admin/*`, `/organization/*`, and legacy CRUD) under `{ success, message, data, errors }` **before** running Android codegen. |
| **Repo & Execution Scope** | Planning document only (`d:\Larvel\api2android.md`). No backend, frontend, or Android code modifications are applied in this step. |

---

## 2. Current Baseline & Gaps to Resolve

1. **Dual Response Envelope Today:**
   - Mobile routes (`/api/v1/*`, `/api/volunteer/*`, `/api/assignments/*`, `/api/emergency-alerts*`, `/api/offline-alerts/sync`) use [`App\Traits\ApiResponse`](app/Traits/ApiResponse.php) (`{ success, message, data, errors }`) and unified error rendering in [`bootstrap/app.php`](bootstrap/app.php).
   - Web/Portal routes (`/api/login`, `/api/admin/*`, `/api/camp-admin/*`, `/api/organization/*`, `/api/shelters`, `/api/disaster-events`, `/api/emergency-requests*`, etc.) currently return raw arrays/objects and Laravel's default error format.
2. **Untyped Controller Arrays in Scramble:**
   - Many portal controllers return inline `response()->json([...])` arrays instead of `JsonResource` / typed DTOs, causing Dedoc Scramble to emit generic `object` schemas that generate weak `JsonObject`/`Any` types in Kotlin.
3. **Cross-Repo Sync:**
   - The Android Kotlin project lives in a separate repository and needs deterministic, versioned `api.json` drops rather than ad-hoc manual copying.

---

## 3. Phased Implementation Plan

### Phase 1 — Unify All API Endpoints Under `{ success, message, data, errors }`

1. **Global Exception & Error Envelope ([`bootstrap/app.php`](bootstrap/app.php)):**
   - Expand the exception renderers (`ValidationException`, `AuthenticationException`, `AccessDeniedHttpException`, `NotFoundHttpException`, `ThrottleRequestsException`) from `$isAndroidApi` to **all** `$request->is('api/*')` routes so every 401/403/404/413/422/429 error across `/admin/*`, `/camp-admin/*`, `/organization/*`, and `/login` returns:
     ```json
     {
       "success": false,
       "message": "...",
       "data": null,
       "errors": {}
     }
     ```
2. **Controller Envelope Rollout (`App\Traits\ApiResponse`):**
   - Adopt `ApiResponse` (`successResponse()` / `errorResponse()`) across:
     - `AuthController` (`/login`, `/logout`, `/me`)
     - `AdminController` (`/admin/*`)
     - `CampAdminController` (`/camp-admin/*`)
     - `OrganizationController` (`/organization/*`, `/my-shelters`, `/my-resources`)
     - Legacy CRUD controllers (`DisasterEventController`, `EmergencyRequestController`, `IncidentReportController`, `ReliefRequestController`, `ResourceController`, `ShelterController`, `VolunteerController`, `DistributionController`)
3. **Synchronized React SPA Compatibility (`resources/js/`):**
   - Update [`resources/js/api.js`](resources/js/api.js) `request()` to detect and unwrap the unified envelope cleanly (`if (data && typeof data === 'object' && 'success' in data && 'data' in data) return data.data;`), while surfacing `data.message` / `data.errors` on failures.
   - Update [`resources/js/components/LoginView.jsx`](resources/js/components/LoginView.jsx) (`fetch('/api/login')`) to read `const payload = data?.data ?? data;` for `payload.token` and `payload.user`.
   - Rebuild assets (`npm run lint && npm run build`) and update PHPUnit assertions (`AdminDashboardTest`, `CampAdminAndVolunteerAttendanceTest`, `OrganizationMapTest`, `OpenApiAndUnifiedRoutesTest`) to verify both the unified envelope and React compatibility.

---

### Phase 2 — Harden Scramble OpenAPI 3.1 Schemas (`dedoc/scramble`)

1. **Concrete Request & Response Types:**
   - Ensure every `POST`/`PUT`/`PATCH` endpoint uses a `FormRequest` (`app/Http/Requests/*`) or explicit inline `$request->validate(...)` so Scramble generates typed `*Request` schemas.
   - Replace complex inline `response()->json([...])` structures with `JsonResource` / `ResourceCollection` classes (or explicit `@response` / `@return` PHPDoc annotations recognized by Scramble `^0.13.55`) for key entities (`UserResource`, `OrganizationResource`, `ShelterResource`, `DisasterEventResource`, `EmergencyAlertResource`, `VolunteerResource`, `AssignmentResource`, `CampAttendanceResource`, `ApiErrorResource`).
   - Standardize OpenAPI tags per domain (`Auth`, `Admin`, `CampAdmin`, `Organization`, `Volunteer`, `Assignments`, `EmergencyAlerts`, `OfflineSync`, `DisasterEvents`, `Shelters`) so OpenAPI Generator splits generated Retrofit interfaces cleanly (`AdminApi.kt`, `CampAdminApi.kt`, `VolunteerApi.kt`, etc.) instead of one giant interface.
2. **Security & Server Configuration ([`config/scramble.php`](config/scramble.php)):**
   - Keep `openapi_version` at `OpenApiVersion::V3_1`, `MiddlewareAuthSecurityStrategy` (`http` `bearer` `Sanctum`), and explicit `servers`:
     - Local Emulator / Host (`http://127.0.0.1:8000/api`, Android emulator alias `http://10.0.2.2:8000/api`)
     - Production (`https://webapp.wasmer.app/api`)
   - Verify [`server.php`](server.php#L43) continues delegating `/api/*` and `/docs/*`, and `viewApiDocs` Gate in [`AppServiceProvider`](app/Providers/AppServiceProvider.php#L72-L82) permits local/testing access and admin/flag-gated production access.
3. **OpenAPI 3.1 Generator Compatibility Checks:**
   - Validate nullable fields, `int64`/`double`/`date-time` formats, and array item schemas in the exported `api.json` against OpenAPI Generator (`kotlin` + `jvm-retrofit2`), adding Scramble type extensions or `openapi-generator` `typeMappings`/`schemaMappings` only where OpenAPI 3.1 `type: ["T", "null"]` needs explicit mapping.

---

### Phase 3 — CI/CD Export & Cross-Repo Distribution (`api.json`)

1. **Export Command in CI ([`.github/workflows/ci-cd.yml`](.github/workflows/ci-cd.yml)):**
   - In the CI `test` job (or dedicated contract job), run:
     ```bash
     php artisan scramble:export --path=storage/app/openapi/api.json
     ```
     followed by OpenAPI spec validation (`openapi-generator-cli validate -i storage/app/openapi/api.json`) so broken controller return types or malformed specs fail CI immediately.
2. **Publishing / Sharing `api.json` to the Android Repository:**
   - Upload `api.json` as a GitHub Actions workflow artifact on every `main` build (and optionally commit/publish to a release tag or shared `contracts/` artifact URL).
   - Version API changes via `API_VERSION` in `config/scramble.php` (`.env` / `app.yaml`) and track breaking changes before merging backend PRs.
   - Maintain **zero** direct MySQL (`3306`/`4000`) access from Android; all mobile traffic flows strictly through `/api/*`.

---

### Phase 4 — Android Gradle OpenAPI Codegen Setup (Separate Android Repo)

1. **Gradle Plugin Configuration (`build.gradle.kts`):**
   - Configure `org.openapi.generator` (`id("org.openapi.generator")`) consuming `app/src/main/openapi/api.json` (pulled from the CI artifact or `http://127.0.0.1:8000/docs/api.json` during local dev):
     - `generatorName.set("kotlin")`
     - `library.set("jvm-retrofit2")`
     - `useCoroutines.set(true)`
     - `serializationLibrary.set("kotlinx_serialization")` *(or `moshi` if already in use)*
     - `packageName.set("com.disasterrelief.network")`
     - `apiPackage.set("com.disasterrelief.network.api")`
     - `modelPackage.set("com.disasterrelief.network.model")`
     - `generateApiTests.set(false)` / `generateModelTests.set(false)` *(generated code stays in `build/generated/openapi/` and is excluded from hand edits)*
2. **OkHttp & Sanctum Auth Layer (Hand-Written Thin Wrapper Around Generated APIs):**
   - **Header Interceptor:** Always attach `Accept: application/json` and `Content-Type: application/json`.
   - **Sanctum Bearer Interceptor:** Attach `Authorization: Bearer <token>` from `EncryptedSharedPreferences` / DataStore on protected endpoints; skip on public routes (`/emergency-alerts*`, `/offline-alerts/sync`, `/volunteer/login`, `/volunteer/register`, `/volunteer/forgot-password`, `/volunteer/reset-password`, public `GET /v1/*`).
   - **Global Error & Session Handling:** Decode 401/403/409/413/422/429 payloads using the unified `ApiError` DTO (`success`, `message`, `errors`); clear local token and trigger re-authentication on `401 Unauthorized`.
3. **Environment Base URLs (`BuildConfig.API_BASE_URL`):**
   - **Android Emulator → Local Laravel:** `http://10.0.2.2:8000/api/` *(start backend with `php -S 127.0.0.1:8000 server.php`)*
   - **Physical Android Phone on Same Wi-Fi → Local Laravel:** `http://<HOST_LAN_IP>:8000/api/` *(start backend with `php -S 0.0.0.0:8000 server.php`)*
   - **Production / Wasmer Edge:** `https://webapp.wasmer.app/api/`
   - *(Note: Apple/iOS Swift OpenAPI Generator can consume the exact same `/docs/api.json` URL over HTTPS/tunnel.)*

---

### Phase 5 — Verification & Acceptance Checklist

- [ ] **Envelope Parity:** Every `/api/*` endpoint returns `{ success, message, data, errors }` for both 2xx and 4xx/5xx responses.
- [ ] **Web Regression Check:** `npm run lint`, `npm run build`, and full browser/API checks pass for Admin, Organization, Camp Admin, and Citizen portals after React `api.js` unwrapping.
- [ ] **Laravel Tests:** `php artisan test` passes 100%, including `OpenApiAndUnifiedRoutesTest` asserting OpenAPI `3.1` spec validity, Bearer security schemes, and presence of all portal/mobile paths.
- [ ] **Spec Export & Validation:** `php artisan scramble:export` runs cleanly with zero warnings, and `openapi-generator-cli validate` passes on the exported `api.json`.
- [ ] **Android Codegen & Smoke Test:** `./gradlew openApiGenerate compileDebugKotlin` succeeds cleanly in the Android repo, and Retrofit integration smoke tests verify:
  1. Anonymous SOS (`POST /api/v1/sos-requests`, `GET /api/v1/sos-requests/{trackingCode}`, `POST .../cancel`, `POST /api/emergency-alerts`, `GET /api/emergency-alerts/track/{code}`)
  2. Offline batch sync deduplication (`POST /api/offline-alerts/sync`)
  3. Volunteer login (`POST /api/volunteer/login`), assignment accept/status, and 6-digit PIN verification → check-in → start-duty → check-out
  4. Admin & Camp Admin endpoints generated in the same client package (`AdminApi`, `CampAdminApi` including `/camp-admin/sos-requests*` and `/camp-admin/notifications*`) work with role-scoped Bearer tokens.
