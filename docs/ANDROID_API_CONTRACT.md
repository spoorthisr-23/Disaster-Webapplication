# Android REST API Contract (`ANDROID_API_CONTRACT.md`)

**Backend Stack:** Laravel 13 (`routes/api.php`) · Laravel Sanctum v4 · Eloquent ORM · TiDB Cloud (MySQL-compatible)  
**Default Envelope:** Every Android endpoint returns JSON in `{ "success": bool, "message": string, "data": object|array|null, "errors": object|null }`.

---

## 1. Base Headers & Authentication Token Requirements

### Required Request Headers
- `Accept: application/json`
- `Content-Type: application/json` *(for `POST`, `PUT`, `PATCH` JSON bodies)*
- `Authorization: Bearer <plainTextToken>` *(required **only** on protected endpoints; omit on public endpoints)*

### Authentication & Role Matrix
| Category | Bearer Token Required? | Accepted Roles / Rules |
|---|---|---|
| **Affected People SOS, Tracking, Offline Sync** | **No** | Fully anonymous; no citizen login, profile, or phone/name required. |
| **Public Reads (`/api/v1/disaster-events*`, `/api/v1/shelters*`)** | **No** | Open public GET access (`throttle:public-read`: 60/min per IP). |
| **Volunteer Auth (`/api/volunteer/register`, `login`, `forgot-password`, `reset-password`)** | **No** | Login accepts `identifier` or `email` matching **email**, **`VOL-YYYY-NNNN` (`volunteer_code`)**, or numeric **`volunteer_id`**. |
| **Volunteer Self-Service & Tasks (`/api/volunteer/*`, `/api/assignments/{id}/*`)** | **Yes (`auth:sanctum`)** | User must have `volunteer` role (or linked volunteer profile). Volunteers can only modify their own profile and assignments. |
| **Emergency Alert Management (`/api/v1/emergency-alerts*`)** | **Yes (`auth:sanctum`)** | Admins/Organizations can manage alerts; Volunteers can update status only on alerts assigned to them. |
| **Dispatch & Camp Admin (`/api/assignments`, `POST/PATCH /api/v1/disaster-events*`, `POST /api/v1/shelters`)** | **Yes (`auth:sanctum`)** | Restricted to `admin` or `organization` roles (`403` for `volunteer`). |
| **Shelter Occupancy (`PATCH /api/v1/shelters/{id}/occupancy`)** | **Yes (`auth:sanctum`)** | Allowed for `admin`, owning `organization`, or a `volunteer` actively assigned to that relief camp. |

### Token Lifecycle & Revocation Rules
- Tokens are issued by `POST /api/volunteer/register` and `POST /api/volunteer/login` (`token_type: "Bearer"`).
- `POST /api/volunteer/logout` revokes only the active token used in `Authorization: Bearer ...`.
- `POST /api/volunteer/reset-password` revokes **all** Sanctum tokens for that user across devices (`$user->tokens()->delete()`), requiring fresh login.

---

## 2. Complete Android API Endpoint Directory

### A. Public Affected-People & Offline Sync Endpoints
| Method | Endpoint URL | Auth | Rate Limit | Body Limit | Controller Action |
|---|---|---|---|---|---|
| `POST` | `/api/emergency-alerts` | None | `10/min`, `60/hr` per IP | `64 KB` | Anonymous one-tap SOS intake (starts at `submitted`) |
| `POST` | `/api/v1/sos-requests` | None | `10/min`, `60/hr` per IP | `64 KB` | Phase 2 GPS-required SOS with resources & auto camp link (`pending`) |
| `GET` | `/api/v1/sos-requests/{trackingCode}` | None | `60/min` per IP | — | Anonymous SOS tracking, associated camp & timeline |
| `POST` | `/api/v1/sos-requests/{trackingCode}/cancel` | None *(client_message_id proof)* | `10/min`, `60/hr` per IP | `64 KB` | Anonymous requester cancellation |
| `GET` | `/api/emergency-alerts/track/{trackingCode}` | None | `60/min` per IP | — | Anonymous SOS tracking & status timeline |
| `POST` | `/api/offline-alerts/sync` | None *(optional token)* | `20/min` per IP | `512 KB` | Batch offline P2P SOS sync (`1–50` messages) |

### B. Volunteer Authentication & Self-Service (`/api/volunteer/*`)
| Method | Endpoint URL | Auth | Rate Limit | Body Limit | Controller Action |
|---|---|---|---|---|---|
| `POST` | `/api/volunteer/register` | None | `5/min` per IP+id | `64 KB` | Volunteer sign-up + Sanctum token |
| `POST` | `/api/volunteer/login` | None | `5/min` per IP+id | `64 KB` | Login via Email / `volunteer_code` / `volunteer_id` |
| `POST` | `/api/volunteer/forgot-password` | None | `3/10min` per IP+id | `64 KB` | Send password reset email link via Password broker |
| `POST` | `/api/volunteer/reset-password` | None | `5/10min` per IP+id | `64 KB` | Verify reset link token + update hashed password |
| `POST` | `/api/volunteer/logout` | `Bearer` (`volunteer`) | Standard | — | Revoke active Sanctum token |
| `GET` | `/api/volunteer/profile` | `Bearer` (`volunteer`) | Standard | — | Get authenticated volunteer profile |
| `PUT` | `/api/volunteer/profile` | `Bearer` (`volunteer`) | Standard | `64 KB` | Update name, phone, skills, experience, area |
| `PATCH` | `/api/volunteer/availability` | `Bearer` (`volunteer`) | Standard | `64 KB` | Toggle `is_available` & `assignment_status` |
| `PATCH` | `/api/volunteer/location` | `Bearer` (`volunteer`) | Standard | `64 KB` | Share or clear voluntary GPS coordinates |
| `GET` | `/api/volunteer/assignments` | `Bearer` (`volunteer`) | Standard | — | List volunteer assignments (`?status=&assignment_type=`) |
| `GET` | `/api/volunteer/camps` | `Bearer` (`volunteer`) | Standard | — | List active assigned relief camps |
| `GET` | `/api/volunteer/dashboard` | `Bearer` (`volunteer`) | Standard | — | Dashboard summary, PIN status, attendance, tasks |
| `GET` | `/api/volunteer/pin` | `Bearer` (`volunteer`) | Standard | — | Get active 6-digit PIN status & expiry metadata |
| `POST` | `/api/volunteer/pin/regenerate` | `Bearer` (`volunteer`) | Standard | — | Issue new single-use 15-min 6-digit PIN |
| `GET` | `/api/volunteer/attendance` | `Bearer` (`volunteer`) | Standard | — | Volunteer's active check-in & attendance history |
| `POST` | `/api/volunteer/attendance/start-duty` | `Bearer` (`volunteer`) | Standard | — | Start duty on active camp check-in |
| `POST` | `/api/volunteer/attendance/check-out` | `Bearer` (`volunteer`) | Standard | — | End duty shift and calculate duration |
| `POST` | `/api/volunteer/reports` | `Bearer` (`volunteer`) | Standard | `64 KB` | Submit field/activity completion report |
| `GET` | `/api/volunteer/notifications` | `Bearer` (`volunteer`) | Standard | — | Phase 4 duty assignment alerts with affected person GPS & navigation URL |
| `POST` | `/api/volunteer/notifications/{notificationId}/read` | `Bearer` (`volunteer`) | Standard | — | Mark single duty notification read |
| `POST` | `/api/volunteer/notifications/read-all` | `Bearer` (`volunteer`) | Standard | — | Mark all unread duty notifications read |
| `POST` | `/api/volunteer/assignments/{id}/start-duty` | `Bearer` (`volunteer`) | Standard | — | Navigate & start emergency duty (`in_progress`) |

### C. Assignment Workflow (`/api/assignments/*`)
| Method | Endpoint URL | Auth | Body Limit | Controller Action |
|---|---|---|---|---|
| `POST` | `/api/assignments` | `Bearer` (`admin`/`organization`) | `64 KB` | Assign volunteer to SOS or relief camp (`409` on conflict) |
| `PATCH` | `/api/assignments/{id}/accept` | `Bearer` (`volunteer` owner) | — | Accept assignment |
| `PATCH` | `/api/assignments/{id}/reject` | `Bearer` (`volunteer` owner) | `64 KB` | Reject assignment with reason |
| `PATCH` | `/api/assignments/{id}/status` | `Bearer` (`volunteer` owner) | `64 KB` | Move assignment to `in_progress`, `completed`, or `cancelled` |

### D. Emergency Alerts, Disaster Events & Shelters (`/api/v1/*`)
| Method | Endpoint URL | Auth | Rate Limit | Body Limit | Controller Action |
|---|---|---|---|---|---|
| `GET` | `/api/v1/emergency-alerts` | `Bearer` | Standard | — | List emergency requests/alerts (`?status=&source=&alert_type=`) |
| `GET` | `/api/v1/emergency-alerts/{id}/nearby-volunteers` | `Bearer` (`admin`/`org`/`camp_admin`) | Standard | — | Phase 4 & 5 nearby eligible volunteers (OSRM road travel time, road distance, skill match, live GPS / camp fallback) |
| `GET` | `/api/v1/volunteers/nearby` | `Bearer` (`admin`/`org`/`camp_admin`) | Standard | — | Phase 4 & 5 nearby volunteers by `emergency_request_id` or `lat`/`lng` with OSRM road ETA ranking |
| `GET` | `/api/v1/emergency-alerts/{id}` | `Bearer` | Standard | — | Retrieve alert detail + status history |
| `PATCH` | `/api/v1/emergency-alerts/{id}/status` | `Bearer` | Standard | `64 KB` | Transition status (`submitted`→`pending`→`assigned`→`accepted`→`in_progress`→`resolved`) |
| `GET` | `/api/v1/disaster-events` | None | `60/min` per IP | — | List disaster events (`?status=active&type=&severity=`) |
| `GET` | `/api/v1/disaster-events/{id}` | None | `60/min` per IP | — | Retrieve single disaster event |
| `POST` | `/api/v1/disaster-events` | `Bearer` (`admin`/`org`) | Standard | `64 KB` | Create disaster event |
| `PATCH` | `/api/v1/disaster-events/{id}` | `Bearer` (`admin`/`org`) | Standard | `64 KB` | Update disaster event |
| `GET` | `/api/v1/shelters` | None | `60/min` per IP | — | List shelters/camps (`?status=OPEN&camp_type=&has_medical=1`) |
| `GET` | `/api/v1/shelters/{id}` | None | `60/min` per IP | — | Retrieve single shelter/camp |
| `GET` | `/api/v1/shelters/nearby` | None | `60/min` per IP | — | Nearest open shelters (`?lat=&lng=&radius_km=50&limit=20`) |
| `POST` | `/api/v1/shelters` | `Bearer` (`admin`/`org`) | Standard | `64 KB` | Create shelter/camp |
| `PATCH` | `/api/v1/shelters/{id}/occupancy` | `Bearer` (`admin`/`org`/camp `volunteer`) | Standard | `64 KB` | Update occupancy & food/water/medical flags |

---

## 3. Offline SOS Synchronization Format & Semantics

Android P2P messages (Bluetooth / Wi-Fi Direct / Google Nearby Connections) are relayed locally on Android and uploaded when connectivity returns via `POST /api/offline-alerts/sync`.

### Key Rules
- **Batch size:** `messages` array requires `1` to `50` items (`messages.*`), max `512 KB` JSON body.
- **Deduplication (`client_message_id`):** Each message MUST include a unique client-generated ID (UUID/alphanumeric `^[A-Za-z0-9._:-]+$`, max 100 chars). Submitting the same `client_message_id` inside the same batch or across retries returns the **existing** `tracking_code` with `sync_status: "duplicate"` and creates **zero** duplicate `emergency_requests` rows.
- **Distinct Timestamps:**
  - `captured_at`: Original ISO-8601 UTC timestamp when the affected person pressed **SEND SOS** offline.
  - `received_at`: Server receipt timestamp on first ingestion (preserved permanently on duplicate retries).
  - `synced_at`: Timestamp when this offline batch sync processed the record.
- **`hop_count`:** Optional integer (`0..50`, default `0`) recording how many P2P hops carried the alert before reaching the internet-connected device.
- **Mass Assignment Protection:** Client-supplied `status`, `tracking_code`, `received_at`, `synced_at`, or `assigned_volunteer_id` are ignored; new alerts always start at `status = "submitted"` and `request_type = "SOS"`.

### `POST /api/offline-alerts/sync` Request JSON
```json
{
  "messages": [
    {
      "client_message_id": "offline-550e8400-0001",
      "alert_type": "SOS",
      "message": "Trapped near broken bridge, relayed offline.",
      "latitude": 12.9810,
      "longitude": 77.6010,
      "captured_at": "2026-12-02T08:00:00Z",
      "hop_count": 3
    },
    {
      "client_message_id": "offline-550e8400-0001",
      "alert_type": "SOS",
      "message": "Trapped near broken bridge, relayed offline.",
      "latitude": 12.9810,
      "longitude": 77.6010,
      "captured_at": "2026-12-02T08:00:00Z",
      "hop_count": 3
    }
  ]
}
```

### `POST /api/offline-alerts/sync` Response JSON (`200 OK`)
```json
{
  "success": true,
  "message": "Offline emergency alerts synchronization completed.",
  "data": {
    "synced_count": 1,
    "duplicate_count": 1,
    "failed_count": 0,
    "synced_at": "2026-12-02T10:20:00+00:00",
    "results": [
      {
        "client_message_id": "offline-550e8400-0001",
        "tracking_code": "DMS-SOS-2026-00002",
        "alert_type": "SOS",
        "sync_status": "synced",
        "status": "submitted",
        "hop_count": 3,
        "captured_at": "2026-12-02T08:00:00+00:00",
        "received_at": "2026-12-02T10:20:00+00:00",
        "synced_at": "2026-12-02T10:20:00+00:00"
      },
      {
        "client_message_id": "offline-550e8400-0001",
        "tracking_code": "DMS-SOS-2026-00002",
        "alert_type": "SOS",
        "sync_status": "duplicate",
        "status": "submitted",
        "hop_count": 3,
        "captured_at": "2026-12-02T08:00:00+00:00",
        "received_at": "2026-12-02T10:20:00+00:00",
        "synced_at": "2026-12-02T10:20:00+00:00"
      }
    ]
  },
  "errors": null
}
```

---

## 4. Detailed Request & Response JSON Examples

### 4.1 Public One-Tap SOS (`POST /api/emergency-alerts`)
**Request JSON:**
```json
{
  "client_message_id": "550e8400-e29b-41d4-a716-446655440000",
  "alert_type": "SOS",
  "message": "Need urgent medical evacuation.",
  "latitude": 12.9715987,
  "longitude": 77.5945627,
  "captured_at": "2026-12-02T10:15:30Z"
}
```
*(Optional fields: `alert_type` defaults to `"SOS"`; `message`, `latitude`+`longitude`, `captured_at` may be `null` or omitted.)*

**Response JSON (`201 Created` on first ingest, `200 OK` if `client_message_id` was retried):**
```json
{
  "success": true,
  "message": "Emergency SOS alert submitted successfully.",
  "data": {
    "tracking_code": "DMS-SOS-2026-00001",
    "client_message_id": "550e8400-e29b-41d4-a716-446655440000",
    "alert_type": "SOS",
    "message": "Need urgent medical evacuation.",
    "status": "submitted",
    "latitude": 12.9715987,
    "longitude": 77.5945627,
    "captured_at": "2026-12-02T10:15:30+00:00",
    "received_at": "2026-12-02T10:15:32+00:00",
    "duplicate": false,
    "nearby_shelters": [
      {
        "shelter_id": 1,
        "shelter_name": "MG Road Relief Camp",
        "camp_type": "relief_camp",
        "area": "Central Zone",
        "address": "MG Road Civic Hall",
        "latitude": 12.9756,
        "longitude": 77.6066,
        "distance_km": 1.38,
        "available_capacity": 155,
        "status": "OPEN",
        "has_food": true,
        "has_water": true,
        "has_medical": true
      }
    ]
  },
  "errors": null
}
```

### 4.2 Public Tracking (`GET /api/emergency-alerts/track/{trackingCode}`)
**Response JSON (`200 OK`):** *(Privacy-safe: omits `requester_phone` and `requester_name`.)*
```json
{
  "success": true,
  "message": "Emergency alert tracking details retrieved.",
  "data": {
    "tracking_code": "DMS-SOS-2026-00001",
    "alert_type": "SOS",
    "status": "accepted",
    "source": "android_sos",
    "hop_count": 0,
    "captured_at": "2026-12-02T10:15:30+00:00",
    "received_at": "2026-12-02T10:15:32+00:00",
    "synced_at": null,
    "responder_assigned": true,
    "assigned_volunteer_code": "VOL-2026-0001",
    "assigned_volunteer_codes": ["VOL-2026-0001"],
    "assigned_volunteers": [
      {
        "volunteer_code": "VOL-2026-0001",
        "assistance_category": "medical",
        "status": "accepted"
      }
    ],
    "status_history": [
      {
        "from_status": null,
        "to_status": "submitted",
        "note": "Public SOS alert submitted.",
        "changed_at": "2026-12-02T10:15:32+00:00"
      },
      {
        "from_status": "submitted",
        "to_status": "assigned",
        "note": "Assigned to volunteer VOL-2026-0001",
        "changed_at": "2026-12-02T10:17:00+00:00"
      },
      {
        "from_status": "assigned",
        "to_status": "accepted",
        "note": "Volunteer accepted assignment.",
        "changed_at": "2026-12-02T10:18:10+00:00"
      }
    ]
  },
  "errors": null
}
```

### 4.2a Phase 2 GPS SOS Submit, Track & Cancel (`/api/v1/sos-requests*`)
**Submit Request (`POST /api/v1/sos-requests` — No Login Required):**
*(Requires `latitude` and `longitude`. `client_message_id` is optional; server generates `sos-<uuid>` if omitted. Starts at `status: "pending"`.)*
```json
{
  "client_message_id": "sos-test-001",
  "alert_type": "SOS",
  "emergency_type": "Medical",
  "message": "Need urgent medical assistance",
  "latitude": 12.9715987,
  "longitude": 77.5945627,
  "location_name": "Bengaluru",
  "priority": "critical",
  "people_affected": 2,
  "required_resources": ["medical", "water"],
  "captured_at": "2026-12-08T04:30:00Z"
}
```
**Submit Response (`201 Created`, or `200 OK` on `client_message_id` retry):** Returns `tracking_code` (e.g. `DMS-SOS-2026-634872`), `status: "pending"`, `associated_camp` (`shelter_id`, `shelter_name`, `area`, `status`, `distance_km`), and `nearby_shelters`.

**Track Request (`GET /api/v1/sos-requests/{trackingCode}` — `200 OK`):** Returns `tracking_code`, `emergency_type`, `priority`, `people_affected`, `required_resources`, `status`, `location_name`, nullable `latitude` (`double?`), nullable `longitude` (`double?`), `associated_camp`, `cancelled_at`, `cancellation_reason`, `responder_assigned`, `assigned_volunteer_code`, `assigned_volunteer_codes[]`, `assigned_volunteers[]` (`volunteer_code`, `assistance_category`, `status`), and `status_history` (without `requester_name` / `requester_phone`). *(When the assigned Camp Admin updates the SOS status from the Web Portal via Phase 3, the updated `status` and new `status_history` entry appear here immediately.)*

**Cancel Request (`POST /api/v1/sos-requests/{trackingCode}/cancel` — `200 OK`):**
```json
{
  "client_message_id": "sos-test-001",
  "reason": "Rescued by local responders"
}
```
*(Requires matching `client_message_id` proof — `403` on mismatch, `422` if already `resolved`/`rejected`/`cancelled`.)*

### 4.3 Volunteer Register (`POST /api/volunteer/register`)
**Request JSON:**
```json
{
  "name": "Rohan Kumar",
  "email": "rohan@example.org",
  "password": "SecurePass#2026",
  "password_confirmation": "SecurePass#2026",
  "phone": "9988776655",
  "skills": "Search & Rescue, First Aid",
  "experience_years": 4,
  "assigned_area": "North Zone",
  "organization_id": null
}
```
**Response JSON (`201 Created`):**
```json
{
  "success": true,
  "message": "Volunteer registered successfully.",
  "data": {
    "token": "1|xYzAbCdEfGhIjKlMnOpQrStUvWxYz...",
    "token_type": "Bearer",
    "volunteer": {
      "user_id": 12,
      "volunteer_id": 7,
      "volunteer_code": "VOL-2026-0007",
      "name": "Rohan Kumar",
      "email": "rohan@example.org",
      "role": "volunteer",
      "phone": "9988776655",
      "skills": "Search & Rescue, First Aid",
      "experience_years": 4,
      "assigned_area": "North Zone",
      "is_available": true,
      "assignment_status": "available",
      "current_activity": null,
      "current_latitude": null,
      "current_longitude": null,
      "location_shared_at": null,
      "organization_id": null,
      "shelter_id": null,
      "organization": null,
      "shelter": null
    }
  },
  "errors": null
}
```

### 4.4 Volunteer Login (`POST /api/volunteer/login`)
**Request JSON:** *(Pass `identifier` OR `email` matching email, `VOL-YYYY-NNNN`, or numeric `volunteer_id`.)*
```json
{
  "identifier": "VOL-2026-0007",
  "password": "SecurePass#2026"
}
```
**Response JSON (`200 OK`):** Same `{ token, token_type, volunteer }` structure as registration.

### 4.5 Forgot & Reset Password (`POST /api/volunteer/forgot-password`, `GET /volunteer/reset-password`, & `POST /api/volunteer/reset-password`)
**Forgot Password Request JSON:**
```json
{
  "identifier": "VOL-2026-0007",
  "email": null
}
```
**Forgot Password Response JSON (`200 OK`, always generic):**
```json
{
  "success": true,
  "message": "If a matching volunteer account exists, a password reset link has been sent to your registered email address.",
  "data": {
    "expires_in_minutes": 60
  },
  "errors": null
}
```
- When a matching active volunteer exists, Laravel sends a single-use `GET /volunteer/reset-password?token=...&email=...` email link valid for **60 minutes** (tokens are stored hashed in `password_reset_tokens` and never exposed in API responses).

**Reset Password Request JSON (`POST /api/volunteer/reset-password`):**
```json
{
  "token": "64-char-reset-token",
  "email": "volunteer@example.org",
  "password": "NewSecurePass#2026",
  "password_confirmation": "NewSecurePass#2026"
}
```
- Enforces `min:8` with letters and numbers (`max:128`, `confirmed`), invalidates the single-use token, and revokes all active Sanctum tokens (`401` on old tokens).
**Reset Password Response JSON (`200 OK`):**
```json
{
  "success": true,
  "message": "Password has been reset successfully. Please log in again.",
  "data": null,
  "errors": null
}
```

### 4.6 Volunteer Profile, Availability, Location & Logout (`Bearer` Required)
- **`GET /api/volunteer/profile`** -> `200 OK` with `data` = `volunteer` object above.
- **`PUT /api/volunteer/profile`** Request: `{ "name": "Rohan K.", "phone": "9988776600", "skills": "Trauma Care", "experience_years": 5, "assigned_area": "Central Zone" }` -> `200 OK` with updated `volunteer` object.
- **`PATCH /api/volunteer/availability`** Request: `{ "is_available": false, "assignment_status": "offline", "current_activity": "Off duty" }` -> `200 OK` with updated `volunteer` object.
- **`PATCH /api/volunteer/location`** Request: `{ "latitude": 12.9716, "longitude": 77.5946 }` (or `{ "clear": true }`) -> `200 OK` with updated `current_latitude`, `current_longitude`, `location_shared_at`.
- **`POST /api/volunteer/logout`** -> `200 OK`: `{ "success": true, "message": "Logged out successfully.", "data": null, "errors": null }`.

### 4.7 Volunteer Assignments, Relief Camps & Reports (`Bearer` Required)
- **`POST /api/assignments` (Admin/Org)** Request:
```json
{
  "volunteer_id": 7,
  "assignment_type": "emergency_request",
  "emergency_request_id": 15,
  "notes": "Immediate dispatch required"
}
```
*(For relief camp assignment: `"assignment_type": "relief_camp"`, `"shelter_id": 1`, `"emergency_request_id": null`.)*

- **`GET /api/volunteer/assignments` (`200 OK`):**
```json
{
  "success": true,
  "message": "Volunteer assignments retrieved.",
  "data": [
    {
      "id": 3,
      "volunteer_id": 7,
      "assignment_type": "emergency_request",
      "assistance_category": "medical",
      "status": "assigned",
      "notes": "Immediate dispatch required",
      "rejection_reason": null,
      "assigned_at": "2026-12-02T10:17:00+00:00",
      "responded_at": null,
      "completed_at": null,
      "emergency_request": {
        "id": 15,
        "tracking_code": "DMS-SOS-2026-00001",
        "alert_type": "SOS",
        "description": "Need urgent medical evacuation.",
        "status": "assigned",
        "latitude": 12.9715987,
        "longitude": 77.5945627,
        "navigation_url": "https://www.google.com/maps/dir/?api=1&destination=12.9715987,77.5945627"
      },
      "shelter": null
    }
  ],
  "errors": null
}
```

- **`PATCH /api/assignments/{id}/accept`**: Moves assignment to `accepted` and alert to `accepted`.
- **`PATCH /api/assignments/{id}/reject`**: Request `{ "rejection_reason": "Vehicle breakdown en route" }` -> moves assignment to `rejected`, restores volunteer availability, returns alert to `pending`.
- **`PATCH /api/assignments/{id}/status`**: Request `{ "status": "in_progress", "note": "Reached site" }` (or `"completed"` / `"cancelled"`).
- **`GET /api/volunteer/camps` (`200 OK`)**: Returns active relief camp assignments with capacity, occupancy, and `has_food` / `has_water` / `has_medical`.
- **`POST /api/volunteer/reports`** Request:
```json
{
  "assignment_id": 3,
  "emergency_request_id": 15,
  "summary": "Victim safely evacuated to MG Road Relief Camp.",
  "people_assisted": 2,
  "resources_used": "Stretcher, First Aid Kit"
}
```
**Response (`201 Created`):** `{ id, volunteer_id, assignment_id, emergency_request_id, shelter_id, summary, people_assisted, resources_used, reported_at }`.

### 4.8 Disaster Events & Nearby Shelters (`/api/v1/*`)
- **`GET /api/v1/disaster-events?status=active` (`200 OK`)**: Returns array of events (`id, title, slug, type, severity, status, description, location_name, latitude, longitude, radius_km, affected_population, started_at, ended_at, created_at`).
- **`POST /api/v1/disaster-events` (Admin/Org)** Request: `{ "title": "River Flood 2026", "type": "flood", "severity": "critical", "location_name": "South Basin", "latitude": 12.90, "longitude": 77.50, "radius_km": 15 }`.
- **`GET /api/v1/shelters/nearby?lat=12.9716&lng=77.5946&radius_km=50` (`200 OK`)**: Returns open shelters sorted by `distance_km` ascending (`shelter_id, shelter_name, camp_type, area, address, latitude, longitude, distance_km, capacity, current_occupancy, available_capacity, status, has_food, has_water, has_medical, organization_id, contact_person, contact_phone`).
- **`PATCH /api/v1/shelters/{id}/occupancy` (`Bearer`)** Request: `{ "current_occupancy": 85, "has_food": true, "has_water": true, "has_medical": true }`.

### 4.9 Volunteer PIN Verification & Attendance Lifecycle (`Bearer` Required)
Volunteers use a one-time 6-digit PIN (valid for 15 minutes) verified by the Camp Admin on arrival, and can manage their active duty lifecycle from Android:
- **`GET /api/volunteer/pin`** -> `200 OK` with `{ "volunteer_id", "volunteer_code", "has_active_pin", "pin_expires_at" }`.
- **`POST /api/volunteer/pin/regenerate`** -> `200 OK` with `{ "pin": "123456", "expires_at": "..." }`.
- **`POST /api/volunteer/attendance/start-duty`** -> `200 OK`: Transitions the volunteer's active `checked_in` shift to `on_duty` with server `duty_started_at`.
- **`POST /api/volunteer/attendance/check-out`** -> `200 OK`: Ends the volunteer's active shift (`checked_out`), records `check_out_at`, and calculates `duty_duration_minutes`.
- **`GET /api/volunteer/attendance`** -> `200 OK`: Returns `active_attendance` and complete `records` history (`check_in_at`, `duty_started_at`, `check_out_at`, `duty_duration_formatted`).

### 4.10 Nearby Volunteers Road Travel Time Fields (Phase 5 Extension)
`GET /api/v1/volunteers/nearby` and `GET /api/v1/emergency-alerts/{id}/nearby-volunteers` preserve all Phase 4 response keys and add non-breaking Phase 5 routing fields per volunteer item:
- `volunteer_name` (`string`), `current_location` (`{ latitude, longitude, label }`), `location_source` (`"live_gps" | "camp_fallback"`)
- `road_distance_km` (`double?`), `estimated_travel_time_minutes` (`double?`), `estimated_travel_time_seconds` (`int?`)
- `routing_provider` (`"osrm"`), `route_status` (`"route_available" | "route_unavailable"`), `recommendation_rank` (`int?`), `skill_match` (`bool`), `matched_skills` (`string[]`)
- When OSRM fails or no driving route exists, `route_status` is `"route_unavailable"` and road metrics + `recommendation_rank` are `null`. See [`ANDROID_PHASE4_NEARBY_VOLUNTEERS_GUIDE.md`](ANDROID_PHASE4_NEARBY_VOLUNTEERS_GUIDE.md) for the full payload sample.

### 4.11 Resource Collection Time Fields (Phase 6 Extension)
When an SOS specifies `required_resources` (or `?required_resources[]=` & `?people_affected=` are passed), nearby-volunteer endpoints return top-level `resource_collection` plus non-breaking per-volunteer fields:
- `assigned_collection_camp` (`{ shelter_id, shelter_name, area, latitude, longitude, is_sos_assigned_camp } | null`)
- `resource_availability_status` (`"available" | "insufficient" | "unavailable" | "not_required"`), `requested_resources_summary` (with `requested_quantity`, `available_quantity`, `shortage_quantity`, `unit`, `status`)
- `collection_route_status` (`"at_camp" | "route_available" | "route_unavailable" | "not_required"`), `volunteer_to_collection_camp_minutes` (`double?`), `collection_handling_minutes` (`double?`), `estimated_collection_time_minutes` (`double?`), `estimated_collection_time_seconds` (`int?`), `total_estimated_response_minutes` (`double?`)
- When no authorized camp holds matching stock, `resource_availability_status` is `"unavailable"` and collection time fields are `null`.

### 4.12 Smart Volunteer Ranking Fields (Phase 7 Extension)
Ranks eligible volunteers from lowest to highest `Total Estimated Delivery Time = Road Travel Time + Resource Collection Time` (not by geographical distance), returning:
- `road_travel_time_minutes` (`double?`), `road_travel_time_seconds` (`int?`)
- `resource_collection_time_minutes` (`double?`), `resource_collection_time_seconds` (`int?`)
- `total_estimated_delivery_time_minutes` (`double?`), `total_estimated_delivery_time_seconds` (`int?`)
- `total_estimated_response_minutes` (`double?` — sequential `Volunteer -> Collection Camp + Handling + Collection Camp -> SOS` estimate without duplicate travel legs)
- `delivery_estimate_status` (`"estimate_available" | "estimate_unavailable"`), `recommendation_rank` (`int?`)
- `criteria.live_traffic_supported` is `false` (OSRM computes static OpenStreetMap road travel estimates), and `criteria.delivery_time_formula` / `criteria.sequential_response_formula` document the exact equations used.
- Volunteers with missing/unavailable road or collection estimates report `delivery_estimate_status: "estimate_unavailable"` (`total_estimated_delivery_time_* = null`) and sort strictly after volunteers with complete delivery estimates.

### 4.13 Unified Volunteer Dashboard, Duty Notification Sync & Assignment DTO (Phases 8–9)
- `GET /api/volunteer/dashboard` (`data.assignments[]`) and `GET /api/volunteer/assignments` (`data[]`) share the exact same assignment serializer (`VolunteerDispatchService::formatAssignment()`), guaranteeing `emergency_request.tracking_code`, nullable `latitude` (`double?`), nullable `longitude` (`double?`), `location_name`, nullable `navigation_url` (`String?` — `null` when SOS lacks coordinates), `assistance_category`, and `required_resources` are present in both responses. Android DTOs must treat SOS `latitude`, `longitude`, and `navigation_url` as nullable across notifications, assignments, and tracking responses.
- `GET /api/volunteer/notifications` (and `POST /api/volunteer/notifications/{notificationId}/read`) batch-loads the live `volunteer_assignments` and linked `emergency_requests` records so `status` reflects the real-time assignment lifecycle (`assigned` -> `accepted` -> `in_progress` -> `completed` / `cancelled` / `rejected`) instead of a stale notification snapshot, while also exposing additive `assignment_status`, `sos_status`, `responded_at`, and `completed_at` fields.
- `POST /api/volunteer/assignments/{id}/start-duty` is **idempotent** for assignments already in `in_progress` (`200 OK` with `"Emergency duty already in progress."`), returning `422` only for invalid/terminal states (`completed`, `cancelled`, `rejected`).
- `GET /api/v1/emergency-alerts` and `GET /api/v1/emergency-alerts/{id}` authorize all active co-assigned team volunteers in `volunteer_assignments` (alongside `assigned_volunteer_id`), returning `assigned_volunteers[]` and `navigation_url`.
- Dispatching an SOS assignment atomically reserves matching camp inventory (`reserved_quantity`); rejecting or cancelling via `PATCH /api/assignments/{id}/reject` or `PATCH /api/assignments/{id}/status` releases the reservation and resets `volunteer.is_available = true`, `assignment_status = "available"`, and `current_activity = null`. Transitioning an assignment to `completed` commits the stock deduction (without duplicate deductions) while resetting volunteer availability and syncing linked SOS status (`resolved` only once all active assignments & required categories complete, otherwise `pending`) in `GET /api/v1/sos-requests/{trackingCode}`.

---

## 5. Error Responses & HTTP Status Codes

All Android API errors use `{ "success": false, "message": "...", "data": null, "errors": ... }`:

| HTTP Code | Cause | Example Response JSON |
|---|---|---|
| `401 Unauthorized` | Invalid login or missing/expired/revoked Sanctum token | `{"success":false,"message":"Unauthenticated.","data":null,"errors":null}` |
| `403 Forbidden` | Volunteer calls admin endpoint or modifies another volunteer's task | `{"success":false,"message":"You can only respond to your own assignments.","data":null,"errors":null}` |
| `404 Not Found` | Unknown tracking code, missing ID, or unknown API route | `{"success":false,"message":"Emergency tracking code not found.","data":null,"errors":null}` |
| `409 Conflict` | Volunteer or SOS already has an active assignment | `{"success":false,"message":"Conflict: either the volunteer or emergency request already has an active assignment.","data":null,"errors":null}` |
| `413 Payload Too Large` | Request body exceeds `64 KB` (or `512 KB` for offline sync) | `{"success":false,"message":"Request payload too large.","data":null,"errors":{"payload":["Request size exceeds the 64 KB limit."]}}` |
| `422 Unprocessable Entity` | Validation failure, >50 batch items, over-capacity occupancy, invalid transition | `{"success":false,"message":"The given data was invalid.","data":null,"errors":{"latitude":["The latitude field must be between -90 and 90."]}}` |
| `429 Too Many Requests` | Rate limiter triggered or rapid identical SOS flood lock (`10s`) | `{"success":false,"message":"Too many requests. Please try again later.","data":null,"errors":null}` |

---

## 6. Retrofit Service Differences vs. Existing React Web `/api/*`

1. **Preserve React Web & Legacy Citizen Routes:** Public Citizen Portal SOS intake (`POST /api/emergency-requests`) and tracking (`GET /api/emergency-requests/track/{code}`) plus `/api/login` remain accessible as expected, while legacy admin CRUD endpoints (`/api/volunteers*`, `/api/shelters*`, `/api/resources*`, `/api/organizations*`, `/api/disaster-events*`, `GET/PUT /api/emergency-requests*`) are protected with `auth:sanctum` + `admin`. Android consumes the `/api/v1/*`, `/api/volunteer/*`, `/api/assignments/*`, `/api/emergency-alerts*`, and `/api/offline-alerts/sync` routes returning the `{ success, message, data, errors }` envelope.
2. **Unified `emergency_requests` Field Mapping:** Android SOS payloads use `tracking_code` (stored in `request_number`), `alert_type` (`"SOS"` stored in `request_type`), and `message` (stored in `description`).
3. **Volunteer ID Login:** Retrofit Login DTO should send `identifier` (accepting email, `VOL-YYYY-NNNN`, or integer `volunteer_id`) + `password` to `POST /api/volunteer/login`.
4. **Forgot Password:** Retrofit Forgot Password sends `{"identifier": "<email | VOL-YYYY-NNNN | volunteer_id>"}` to `POST /api/volunteer/forgot-password` and shows a non-enumerating confirmation; the backend emails a single-use `GET /volunteer/reset-password?token=...&email=...` web link (which submits to `POST /api/volunteer/reset-password` and revokes old Sanctum tokens).
