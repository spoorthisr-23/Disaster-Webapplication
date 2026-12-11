# Disaster Relief Management — Open API Usage & Rules (`api.md`)

**Backend Stack:** Laravel 13 (`routes/api.php`) · Laravel Sanctum v4 · Eloquent ORM · MySQL / TiDB Cloud  
**OpenAPI Specification:** OpenAPI `3.1.2` via Dedoc Scramble (`API_VERSION=1.0.0`)

---

## 1. Base URLs & Interactive Documentation

| Resource | Production (Wasmer Edge) | Local URL | Purpose |
|---|---|---|---|
| **Web Portal** | `https://webapp.wasmer.app/` | `http://127.0.0.1:8000/` | React 19 Emergency Operations Portal |
| **REST API Base** | `https://webapp.wasmer.app/api` | `http://127.0.0.1:8000/api` | Unified Laravel API entry point |
| **Interactive API Docs UI** | `https://webapp.wasmer.app/docs/api` | `http://127.0.0.1:8000/docs/api` | Interactive OpenAPI 3.1 explorer |
| **OpenAPI 3.1 JSON Spec** | `https://webapp.wasmer.app/docs/api.json` | `http://127.0.0.1:8000/docs/api.json` | Schema for Android Retrofit / Apple Swift OpenAPI codegen |
| **Health Check** | `https://webapp.wasmer.app/up` | `http://127.0.0.1:8000/up` | Application uptime probe |

### Local Multi-Device & Server Testing Rules
- **LAN Device Access (Android / iPhone on same Wi-Fi):** Start PHP bound to all interfaces instead of loopback:
  ```powershell
  php -S 0.0.0.0:8000 server.php
  ```
  Android Emulators can also reach `127.0.0.1:8000` via `http://10.0.2.2:8000/api`.
- **HTTPS Requirement (Apple ATS & External Webhooks):** Production traffic **must** use HTTPS/TLS 1.3. For local iOS hardware testing or external server callbacks, wrap `http://127.0.0.1:8000` behind an HTTPS tunnel (`cloudflared` or `ngrok`).
- **Database Isolation Rule:** External apps (Android, iOS) and external servers **must never** connect directly to MySQL (`3306`). All reads and writes go strictly through the Laravel REST API.

---

## 2. Required Headers, Payload Limits & CORS Rules

### Request Headers
- `Accept: application/json` *(mandatory on all requests so errors serialize as JSON)*
- `Content-Type: application/json` *(mandatory on `POST`, `PUT`, `PATCH` JSON bodies)*
- `Authorization: Bearer <plainTextToken>` *(mandatory on `auth:sanctum` protected routes; omit on public routes)*

### Payload Size Limits (`LimitJsonPayloadSize` Middleware)
- **Standard JSON endpoints:** Maximum **`64 KB`** body (`413 Payload Too Large` if exceeded).
- **Offline P2P batch sync (`/api/offline-alerts/sync`):** Maximum **`512 KB`** body and **`1–50`** alert items per batch.

### CORS Rules (`config/cors.php`)
- Browser origins are restricted via `CORS_ALLOWED_ORIGINS` in `.env` / `app.yaml` (default: `https://webapp.wasmer.app,http://localhost:3000,http://127.0.0.1:8000,http://localhost:8000`).
- Wildcard origin (`*`) with credentials is prohibited.
- Native Android (`OkHttp`/`Retrofit`), Apple (`URLSession`), and server-to-server HTTP clients are unaffected by browser CORS rules.
- Allowed request headers: `Origin, Content-Type, Accept, Authorization, X-Requested-With, X-API-Key, Idempotency-Key`.

### Docs Visibility Rule (`viewApiDocs` Gate)
- `/docs/api` and `/docs/api.json` are enabled automatically when `APP_ENV` is `local` or `testing`.
- In production, access is restricted (`403`) unless `OPENAPI_DOCS_ENABLED=true` is set or the authenticated user has `role = admin`.

---

## 3. Authentication & Role-Based Access Rules

### 3.1 Token Issuance & Lifecycle
| Client Type | Login / Registration Endpoint | Login Identifier | Token Lifecycle |
|---|---|---|---|
| **Web Portal (Admin, Organization, Camp Admin)** | `POST /api/login` | `email` + `password` | Sanctum Bearer token (`auth-session-token`); revoke current token via `POST /api/logout` |
| **Mobile Volunteer (Android & Apple)** | `POST /api/volunteer/register`, `POST /api/volunteer/login` | `identifier` or `email` (`email`, `VOL-YYYY-NNNN`, or numeric `volunteer_id`) + `password` | Sanctum Bearer token; `POST /api/volunteer/logout` revokes active token; `POST /api/volunteer/reset-password` revokes **all** tokens across devices |

### 3.2 Role Access Matrix
| Role | Permitted Scope | Forbidden Scope |
|---|---|---|
| **Public / Citizen (No Token)** | `POST /api/v1/sos-requests`, `GET /api/v1/sos-requests/{trackingCode}`, `POST /api/v1/sos-requests/{trackingCode}/cancel`, `POST /api/emergency-alerts`, `GET /api/emergency-alerts/track/{trackingCode}`, `POST /api/offline-alerts/sync`, `GET /api/v1/disaster-events*`, `GET /api/v1/shelters*`, citizen web `/api/emergency-requests*` | Authenticated `/api/v1/*` mutations, volunteer tasks, admin/camp portals |
| **Volunteer (`volunteer`)** | Own profile, availability, voluntary GPS, own assignments (`accept`, `reject`, `status`, `start-duty`), duty notifications with affected GPS location, assigned camps, field reports, 6-digit PIN status/regeneration, attendance start-duty/check-out, status updates on **assigned** alerts only | Creating disasters/shelters/assignments (`403`), modifying another volunteer's tasks (`403`), `/api/admin/*`, `/api/camp-admin/*` |
| **Organization (`organization`)** | Scoped `/api/organization/*` dashboard, inventory, volunteer dispatch, shelter occupancy, `/api/assignments`, `/api/v1/disaster-events`, `/api/v1/shelters`, `/api/v1/emergency-alerts`, org-scoped `/api/v1/volunteers/nearby` | Cross-organization data (`403`/`404`), `/api/admin/*` |
| **Camp Admin (`camp_admin` / `camp_head`)** | Scoped strictly to assigned `shelter_id` under `/api/camp-admin/*` (overview, occupancy, capacity requests, volunteer tasks, 6-digit PIN verification, attendance duty control, supplies, map, strict camp-only SOS monitoring, status updates, nearby eligible volunteer identification & assignment approval, and camp-scoped SOS notifications) | Other camps' data (`403`), `/api/admin/*` |
| **System Admin (`admin`)** | Full `/api/admin/*` system-wide management, all `/api/v1/*` management routes, organization switching via `?organization_id=` | — |

---

## 4. Response Envelope & Error Handling Rules

### 4.1 Standardized Open API Envelope (`/api/v1/*`, `/api/volunteer/*`, `/api/assignments/*`, `/api/emergency-alerts*`, `/api/offline-alerts/sync`)
Every response — success or error — uses:
```json
{
  "success": true,
  "message": "Human-readable status message.",
  "data": {},
  "errors": null
}
```
On validation or authorization failure (`bootstrap/app.php`), `success` is `false`, `data` is `null`, and `errors` contains field-level arrays (for `422`/`413`) or `null`.

### 4.2 Legacy Web Portal Routes
Web SPA endpoints (`/api/login`, `/api/me`, `/api/organization/*`, `/api/shelters`, `/api/resources`, `/api/volunteers`, `/api/distributions`, `/api/disaster-events`, `/api/emergency-requests*`) return legacy JSON structures expected by the React web portal while still executing through Laravel validation and Sanctum middleware.

### 4.3 HTTP Status Codes
| Status | Meaning | Common Cause |
|---|---|---|
| `200 OK` | Request succeeded | Successful read, update, or idempotent retry |
| `201 Created` | Resource created | First-time SOS creation, volunteer registration, shelter/event creation |
| `401 Unauthorized` | Authentication failed | Missing, invalid, or revoked Bearer token |
| `403 Forbidden` | Insufficient permissions | Role mismatch, deactivated user (`is_active = false`), or cross-camp/volunteer access |
| `404 Not Found` | Resource missing | Unknown tracking code, missing ID, or unknown route |
| `409 Conflict` | State conflict | Busy volunteer/SOS double assignment or duplicate active camp check-in |
| `413 Payload Too Large` | Body limit exceeded | Request body > `64 KB` (or > `512 KB` on offline sync) |
| `422 Unprocessable Entity` | Validation/domain rule error | Invalid field, occupancy > capacity, expired/invalid PIN, invalid status transition |
| `429 Too Many Requests` | Rate limit or flood guard | Throttle limit exceeded or identical SOS flood within 10 seconds |

---

## 5. Rate Limiting Rules (`AppServiceProvider`)

| Limiter Name | Limit | Keyed By | Applied Routes |
|---|---|---|---|
| `public-sos` | `10/min` and `60/hr` | Client IP | `POST /api/emergency-alerts`, `POST /api/v1/sos-requests`, `POST /api/v1/sos-requests/{trackingCode}/cancel` (+ 10s duplicate fingerprint cache lock) |
| `offline-sync` | `20/min` | Client IP | `POST /api/offline-alerts/sync` |
| `public-read` | `60/min` | Client IP | `GET /api/v1/sos-requests/{trackingCode}`, `GET /api/emergency-alerts/track/{trackingCode}`, `GET /api/v1/disaster-events*`, `GET /api/v1/shelters*` |
| `volunteer-auth` | `5/min` | IP + identifier | `POST /api/volunteer/register`, `login`, `reset-password` |
| `volunteer-password-reset` | `3/10min` | IP + identifier | `POST /api/volunteer/forgot-password` |
| `camp-verify` | `15/min` | User ID or IP | `POST /api/camp-admin/verify` |

---

## 6. Domain & Integrity Rules

1. **Idempotent SOS & Offline Sync (`client_message_id`):**
   - `client_message_id` must match `^[A-Za-z0-9._:-]+$` (max 100 chars).
   - Retrying the same `client_message_id` returns the existing `tracking_code` (`200 OK` on `/api/emergency-alerts`, `sync_status: "duplicate"` on `/api/offline-alerts/sync`) without creating duplicate database rows.
2. **Mass Assignment Protection:**
   - Client-supplied `status`, `tracking_code`, `received_at`, `synced_at`, or `assigned_volunteer_id` on public SOS endpoints are ignored (`POST /api/v1/sos-requests` starts at `status = "pending"`; legacy `POST /api/emergency-alerts` starts at `status = "submitted"`).
3. **Emergency Alert Lifecycle:**
   - Allowed flow: (`submitted` →) `pending` → `processing` → `assigned` → `accepted` → `in_progress` → `resolved` (and active alerts may transition to `cancelled` or `rejected` per `EmergencyAlertService::ALLOWED_TRANSITIONS`).
4. **Shelter Capacity Guard:**
   - `current_occupancy` can never exceed `capacity` (`422` otherwise).
   - Updating occupancy to `capacity` automatically sets `status = "FULL"`; lowering below `capacity` re-opens `"FULL"` shelters to `"OPEN"`.
5. **Volunteer 6-Digit PIN Verification & Attendance:**
   - Volunteers generate single-use 15-minute expiring 6-digit PINs (stored hashed as `pin_hash` on `volunteers`), verified by Camp Admins at `/api/camp-admin/verify`.
   - Volunteers must be assigned/authorized for that shelter (`403` if not) and follow `checked_in` → `on_duty` (`start-duty`) → `checked_out` (`check-out`).
6. **Transaction & Row Locking:**
   - Inventory deductions, shelter occupancy reservations, and SOS ingest transactions execute inside `DB::transaction()`.

---

## 7. Core Endpoint Summary

- **Public Citizen & Offline Sync:** `POST /api/v1/sos-requests`, `GET /api/v1/sos-requests/{trackingCode}`, `POST /api/v1/sos-requests/{trackingCode}/cancel`, `POST /api/emergency-alerts`, `GET /api/emergency-alerts/track/{trackingCode}`, `POST /api/offline-alerts/sync`
- **Public Reads (`/api/v1/*`):** `GET /api/v1/disaster-events`, `GET /api/v1/disaster-events/{id}`, `GET /api/v1/shelters`, `GET /api/v1/shelters/nearby?lat=&lng=&radius_km=`, `GET /api/v1/shelters/{id}`
- **Protected v1 Operations (`auth:sanctum`):** `GET /api/v1/emergency-alerts`, `GET /api/v1/emergency-alerts/{id}`, `PATCH /api/v1/emergency-alerts/{id}/status`, `POST|PATCH /api/v1/disaster-events*`, `POST /api/v1/shelters`, `PATCH /api/v1/shelters/{id}/occupancy`
- **Mobile Volunteer (`/api/volunteer/*` & `/api/assignments/*`):** `register`, `login`, `forgot-password`, `reset-password`, `logout`, `profile`, `availability`, `location`, `assignments`, `camps`, `reports`, `dashboard`, `pin`, `pin/regenerate`, `attendance*`, `assignments/*`
- **Camp Admin SOS & Notifications (`/api/camp-admin/*`, `auth:sanctum`, `camp_admin`):**
  - `GET /api/camp-admin/sos-requests?severity=&status=` — Strictly returns SOS requests where `shelter_id === user.shelter_id` (excludes `cancelled` unless `?status=cancelled`) with `tracking_code`, `emergency_type`, `description`, `priority`, `severity`, `people_affected`, GPS `latitude`/`longitude`, `location_name`, `required_resources`, `associated_camp`, `status`, `allowed_next_statuses`, `submitted_at`, and `unread_notifications_count`.
  - `PATCH /api/camp-admin/sos-requests/{id}/status` — Body `{ "status": "processing|assigned|accepted|in_progress|resolved|cancelled", "note": "..." }`. Enforces strict camp ownership (`403` for other camps) and `EmergencyAlertService::ALLOWED_TRANSITIONS` (`422` on invalid transition).
  - `GET /api/camp-admin/notifications?unread_only=1` — Returns `{ unread_count, notifications[] }` backed by Laravel `notifications` (`NewSosCampNotification`, deduplicated per `(user_id, emergency_request_id)`).
  - `POST /api/camp-admin/notifications/{notificationId}/read` & `POST /api/camp-admin/notifications/read-all` — Marks Camp Admin alerts read (`404` if not owned by authenticated user).
- **Organization Admin Camp & Camp Admin Management (`/api/organization/camps*`, `/api/organization/camp-admins*`, `auth:sanctum`, `organization`):**
  - `GET /api/organization/camps`, `POST /api/organization/camps`, `PUT /api/organization/camps/{id}` — List, create, and update relief camps strictly owned by the authenticated organization (`shelters.organization_id`).
  - `GET /api/organization/camp-admins`, `POST /api/organization/camp-admins` — List and create independent `camp_admin` / `camp_head` accounts strictly bound to an organization-owned `shelter_id`.
  - `PATCH /api/organization/camp-admins/{id}/camp` & `PATCH /api/organization/camp-admins/{id}/status` — Reassign an organization's Camp Admin to another owned camp or activate/deactivate access.
- **Organization Admin Camp Supply Requests (`/api/organization/supply-requests*`, `auth:sanctum`, `organization`):**
  - `GET /api/organization/supply-requests?status=&shelter_id=` — Lists camp supply requests strictly scoped to camps owned by the authenticated organization (`shelters.organization_id`), with summary counters (`total`, `pending_review`, `approved`, `rejected`, `fulfilled`).
  - `GET /api/organization/supply-requests/{id}` — Views full details of an owned camp supply request including items, warehouse stock, and current camp inventory (`403` across organizations).
  - `POST /api/organization/supply-requests/{id}/approve` — Approves a `PENDING_REVIEW` request (`{ "items": [{ "id": 1, "approved_quantity": 50 }] }`, optional overrides defaulting to `requested_quantity`).
  - `POST /api/organization/supply-requests/{id}/reject` — Rejects a `PENDING_REVIEW` request (`{ "rejection_reason": "..." }`).
  - `POST /api/organization/supply-requests/{id}/fulfill` — Atomically fulfills an `APPROVED` request inside a DB row-locked transaction, increments `camp_inventories`, records `camp_inventory_movements` (`received`), decrements org warehouse `resources`, and prevents duplicate fulfillment (`422` if not `APPROVED`).
- **Phase 5 Road Travel Time Calculation (`/api/camp-admin/sos-requests/{id}/nearby-volunteers`, `/api/admin/sos-requests/{id}/nearby-volunteers`, `/api/v1/volunteers/nearby`, `/api/v1/emergency-alerts/{id}/nearby-volunteers`):**
  - **Routing Provider Abstraction (`config/routing.php`):** Configurable via `ROUTING_PROVIDER` (default `osrm`), `ROUTING_OSRM_BASE_URL` (default `https://router.project-osrm.org`), `ROUTING_OSRM_PROFILE` (`driving`), `ROUTING_TIMEOUT_SECONDS` (`5`), `ROUTING_CACHE_TTL_SECONDS` (`60`), `ROUTING_MAX_CANDIDATES` (`25`), and optional `ROUTING_API_KEY`.
  - **OSRM Request Format:** `GET {base_url}/route/v1/{profile}/{originLng},{originLat};{destLng},{destLat}?overview=false`, reading `routes[0].distance` (metres) and `routes[0].duration` (seconds).
  - **Ranking:** Routable volunteers (`route_status = "route_available"`) rank ahead of `route_unavailable`, tiered by SOS `skill_match`, then raw `estimated_travel_time_seconds` ascending, then raw road distance ascending. Does **not** claim live traffic accuracy unless the configured provider supplies it.
  - **Failure Handling:** Missing/invalid coordinates, `NoRoute`, HTTP timeouts, provider 5xx outages, or malformed responses set `route_status = "route_unavailable"` with `road_distance_km = null`, `estimated_travel_time_minutes = null`, `estimated_travel_time_seconds = null`, and `recommendation_rank = null` without substituting straight-line Haversine distance.
  - **Volunteer Response Fields (Non-Breaking Extension):** Retains all Phase 4 keys (`volunteer_id`, `name`, `distance_km`, `effective_location`, `location_source`, etc.) and adds `volunteer_name`, `current_location`, `road_distance_km`, `estimated_travel_time_minutes`, `estimated_travel_time_seconds`, `routing_provider`, `route_status`, `recommendation_rank`, `skill_match`, and `matched_skills`.
- **Phase 6 Resource Collection Time Calculation (Extended on same Nearby Volunteers APIs):**
  - **Configurable Handling Estimates (`config/resource_collection.php`):** `RESOURCE_COLLECTION_BASE_MINUTES` (`5.0`), `RESOURCE_COLLECTION_PER_ITEM_MINUTES` (`2.0`), `RESOURCE_COLLECTION_PER_UNIT_MINUTES` (`0.25`), `RESOURCE_COLLECTION_MIN_MINUTES` (`3.0`), `RESOURCE_COLLECTION_UNITS_PER_PERSON` (`1`), and `RESOURCE_COLLECTION_AT_CAMP_THRESHOLD_KM` (`0.2`).
  - **Inventory Resolution (`ResourceCollectionService`):** Reads `EmergencyRequest.required_resources` (and derives requested quantities from `people_affected` or optional `resource_quantities[]`), checks `camp_inventories` at the SOS's assigned camp first, then falls back to the nearest open camp in the same organization with matching stock (never crossing organizations).
  - **Time Formula & Non-Zero Invariant:** When resources are requested and collectable, `estimated_collection_time_minutes = volunteer_to_collection_camp_minutes (via OSRM when away from collection camp, 0 at camp) + collection_handling_minutes` (never zero when supplies must be gathered). Also returns `total_estimated_response_minutes = collection + camp-to-SOS road travel`.
  - **Unavailable / Insufficient Handling:** Partial stock sets `resource_availability_status = "insufficient"` with per-item `shortage_quantity`; zero matching stock across authorized camps sets `resource_availability_status = "unavailable"`, `collection_camp = null`, and `estimated_collection_time_minutes = null`. OSRM timeout on the collection leg sets `collection_route_status = "route_unavailable"` with `null` collection minutes. SOS requests with no `required_resources` report `not_required` (`0` min).
  - **Response Fields Added:** Top-level `resource_collection` plan (`status`, `collection_camp`, `collection_handling_minutes`, `total_requested_units`, `total_available_units`, `total_shortage_units`, `requested_resources[]`, `camp_to_sos_travel_minutes`) and per-volunteer `assigned_collection_camp`, `resource_availability_status`, `requested_resources_summary`, `collection_handling_minutes`, `collection_route_status`, `volunteer_to_collection_camp_km`, `volunteer_to_collection_camp_minutes`, `estimated_collection_time_minutes`, `estimated_collection_time_seconds`, and `total_estimated_response_minutes`.
- **Phase 7 Smart Volunteer Ranking (Extended on same Nearby Volunteers APIs):**
  - **Formula:** `Total Estimated Delivery Time = Road Travel Time + Resource Collection Time` (`total_estimated_delivery_time_seconds = raw_road_duration_seconds + raw_collection_seconds`; `total_estimated_delivery_time_minutes = round(total_seconds / 60, 1)`).
  - **Ranking Order (`criteria.ranking_strategy = "smart_total_delivery_time"`):** (1) Routable SOS path (`route_available`) ahead of `route_unavailable`, (2) Complete delivery estimate (`delivery_estimate_status = "estimate_available"`) ahead of `estimate_unavailable`, (3) Lowest `total_estimated_delivery_time_seconds` ascending (NOT geographical distance), (4) SOS `skill_match` tie-breaker, (5) `road_travel_time_seconds`, (6) `road_distance_km`, (7) `live_gps` ahead of `camp_fallback`.
  - **Missing / Unavailable Estimates:** If either road travel (`route_unavailable`) or resource collection (`unavailable` / `route_unavailable`) is missing, `delivery_estimate_status = "estimate_unavailable"` and `total_estimated_delivery_time_minutes` / `total_estimated_delivery_time_seconds` are `null`. Volunteers with `route_unavailable` receive `recommendation_rank = null` and are never auto-recommended.
  - **Fields Returned:** `road_travel_time_minutes`, `road_travel_time_seconds`, `resource_collection_time_minutes`, `resource_collection_time_seconds`, `total_estimated_delivery_time_minutes`, `total_estimated_delivery_time_seconds`, `delivery_estimate_status`, and `recommendation_rank` (`1, 2, ...`).
- **Phase 8 Camp Admin Volunteer Assignment (`/api/camp-admin/*`, `auth:sanctum`, `camp_admin`):**
  - `GET /api/camp-admin/volunteers/{id}` — Inspects full profile, skills, availability, GPS coordinates, active attendance, and recent assignment history for a camp-authorized volunteer (`403` across camps).
  - `GET /api/camp-admin/assignments` — Lists `active_assignments` and `assignment_history` for emergency SOS dispatches strictly scoped to the authenticated Camp Admin's `shelter_id`.
  - `POST /api/camp-admin/sos-requests/{id}/assign-volunteer` — Assigns the Camp Admin's selected volunteer (recommended or manually chosen, with optional `notes`) inside a row-locked DB transaction, transitions SOS status to `assigned`, sends `VolunteerDutyAssignedNotification`, prevents conflicting active assignments (`409 Conflict`), rejects terminal SOS statuses (`422`), and records `assignment_history` + `status_histories` (`403` across camps).
- **Main Admin Organization Management (`/api/admin/organizations*`, `auth:sanctum`, `admin`):**
  - `GET /api/admin/organizations`, `GET /api/admin/organizations/{id}`, `PATCH /api/admin/organizations/{id}/status` — List registered organizations, inspect activity details, and update verification/operational status.
  - `POST /api/admin/organizations` — Creates a new relief organization (`name`, `type` in `ngo|hospital|government|rescue_agency`, unique `registration_number`, unique `email`, `phone`, `area`, optional `status` and `description`) and optionally creates an initial `organization` coordinator account (`create_coordinator`, `coordinator_name`, `coordinator_email`, `coordinator_password`) atomically inside a DB transaction.
- **Phase 9 SOS Workflow Integration Verification:**
  - Verified end-to-end across public citizen SOS intake (`POST /api/v1/sos-requests`), GPS storage, Camp Admin notifications & SOS list, Phase 4–7 nearby identification + OSRM travel + collection time + total delivery ranking, Phase 8 manual/recommended assignment (`POST /api/camp-admin/sos-requests/{id}/assign-volunteer`), volunteer `VolunteerDutyAssignedNotification` + uniform dashboard/assignments DTO, volunteer status execution (`accept` → `start-duty` → `completed`), and live citizen tracking sync (`resolved` + full `status_history[]`), plus negative/edge cases (invalid coordinates `422`, unavailable/offline volunteers `422`, missing resources `unavailable`, OSRM routing failures `route_unavailable`, and duplicate assignments `409`).
  - See [`docs/API_TESTING_GUIDE.md`](docs/API_TESTING_GUIDE.md) for Swagger & cURL verification steps and [`docs/ANDROID_MOBILE_UPDATES.md`](docs/ANDROID_MOBILE_UPDATES.md) for the Android Studio handoff contract.
- **Web Portals:** `/api/login`, `/api/me`, `/api/logout`, `/api/organization/*`, `/api/admin/*`, `/api/camp-admin/*`

For full request/response schemas and live try-it-out testing, open **`/docs/api`** or fetch **`/docs/api.json`**. See also [`docs/ANDROID_API_CONTRACT.md`](docs/ANDROID_API_CONTRACT.md) for detailed Android DTO examples.

---

## 8. Planned Server-to-Server & Push Extensions (Next Phases)

When ready to implement Phases 2, 3, and 5 of the backend roadmap, the following endpoints and headers will extend this contract without breaking existing v1 mobile/web clients:
- **Server-to-Server Auth:** `X-API-Key: <prefix.secret>` backed by an `api_clients` registry with per-client scopes and rate limits.
- **Incremental Sync & Idempotency:** `?updated_since=<ISO-8601>` + cursor pagination on `/api/v1/*` list routes, plus `Idempotency-Key` header support on server writes.
- **Signed Outbound Webhooks:** `HMAC-SHA256` signed webhooks (`X-Webhook-Signature`) dispatched via Laravel `queue:work`.
- **Mobile Push Registration:** Unified `POST /api/v1/devices` and `DELETE /api/v1/devices/{token}` for Android (FCM) and Apple iOS (APNs/FCM).
