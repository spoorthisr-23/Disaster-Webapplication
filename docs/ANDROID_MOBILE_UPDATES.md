# Android Studio Developer Handoff — Affected Member & Mobile Volunteer Only

**Base API URL:** `https://webapp.wasmer.app/api` *(Emulator: `http://10.0.2.2:8000/api` | LAN: `http://<HOST_IP>:8000/api`)*  
**OpenAPI 3.1 Spec:** `https://webapp.wasmer.app/docs/api.json` · Interactive Docs: `https://webapp.wasmer.app/docs/api`

> **Role Separation Rule:**
> - **Android Mobile App (Your Scope):** **Affected Members (Citizens)** and **Volunteers** ONLY.
> - **Web Application Only:** System Admin, Organization Admin, and Camp Admin run strictly on the React web portal (volunteer accounts return `403` on web login and sign in exclusively on Android).

---

## What Changed for Android Across Phases 3–9

- **Affected Member App (Phases 2–3 & 9):** Submit SOS with GPS coordinates, `required_resources[]`, and `people_affected`; retry safely using idempotent `client_message_id` (`200` with `duplicate: true`); poll `GET /api/v1/sos-requests/{trackingCode}` every `10–15s` to observe live status transitions (`pending → assigned → accepted → in_progress → resolved`, plus `status_history[]` & `assigned_volunteer_code`) and stop polling on `resolved`, `cancelled`, or `rejected`.
- **Volunteer App (Phases 4–9):**
  - Keep sending live GPS via `PATCH /api/volunteer/location` and availability via `PATCH /api/volunteer/availability` — the backend uses your GPS (or camp fallback if stale/missing), OSRM road travel time (Phase 5), camp inventory collection time (Phase 6), Smart Total Delivery Time Ranking (Phase 7), and Camp Admin final approval + conflict protection (Phase 8).
  - Both `GET /api/volunteer/dashboard` (`data.assignments[]`) and `GET /api/volunteer/assignments` (`data[]`) now return the **exact same assignment DTO structure** (`emergency_request.tracking_code`, `latitude`, `longitude`, `navigation_url`, `required_resources`, `status`).
  - Completing or cancelling an emergency assignment (`PATCH /api/assignments/{id}/status`) cleanly frees the volunteer (`is_available = true`, `assignment_status = "available"`, `current_activity = null`) and syncs `status = "resolved"` back to the Affected Member's tracking feed.
  - Only **actual SOS emergency dispatches** (when Camp Admin clicks **Approve & Assign Volunteer** on SOS Monitoring) generate `VolunteerDutyAssignedNotification` items in `GET /api/volunteer/notifications`. Internal camp chores (`Assign Camp Task`) do **not** appear in SOS Duty Notifications.
  - All mobile endpoints use the unified response envelope: `{ "success": true|false, "message": "...", "data": ..., "errors": null|object }`.

---

## 1. Affected Member Endpoints (Public — No Bearer Token Required)

| Action | Method & Path | Key Fields / Behavior |
|---|---|---|
| Submit Live SOS | `POST /api/v1/sos-requests` | Required: `client_message_id`, `latitude`, `longitude`, `priority` (`low\|medium\|high\|critical`). Optional: `emergency_type`, `location_name`, `people_affected`, `required_resources[]` (e.g. `["medical","water"]`), `message`, `requester_name`, `requester_phone`. *(Note: legacy `POST /api/emergency-alerts` & offline sync allow nullable `latitude`/`longitude`.)* Returns `201` (or `200` on idempotent retry) with `tracking_code` (`DMS-SOS-YYYY-NNNNNN`) and `associated_camp`. |
| Track Live SOS | `GET /api/v1/sos-requests/{trackingCode}` | Returns `status` (`pending`, `processing`, `assigned`, `accepted`, `in_progress`, `resolved`, `cancelled`), nullable `latitude`/`longitude` (`double?`), `required_resources`, `associated_camp`, `responder_assigned`, `assigned_volunteer_code`, `assigned_volunteer_codes[]`, `assigned_volunteers[]` (`volunteer_code`, `assistance_category`, `status`), `status_history[]`, `cancelled_at`, `cancellation_reason`. Poll every `10–15s`; stop polling on `resolved`, `cancelled`, or `rejected`. |
| Cancel SOS | `POST /api/v1/sos-requests/{trackingCode}/cancel` | Requires `client_message_id` matching the original SOS submission (`403` on mismatch), plus optional `{"reason": "..."}`. Disabled in UI once status reaches `resolved`, `rejected`, or `cancelled`. |
| Offline P2P Sync | `POST /api/offline-alerts/sync` | Batch array of `1–50` queued SOS payloads (`512 KB` max body). |
| Public Reads | `GET /api/v1/disaster-events`<br>`GET /api/v1/shelters`<br>`GET /api/v1/shelters/nearby?lat=&lng=&radius_km=` | Active disasters and nearby open shelters sorted by `distance_km`. |

---

## 2. Volunteer Mobile Auth & Self-Service (`/api/volunteer/*`)

Required headers on all authenticated routes:
- `Accept: application/json`
- `Content-Type: application/json` *(on `POST`/`PUT`/`PATCH`)*
- `Authorization: Bearer <plainTextToken>`

### A. Authentication
- `POST /api/volunteer/register` — Creates Volunteer + active User account and returns Bearer `token`.
- `POST /api/volunteer/login` — Body: `{ "identifier": "<email | VOL-YYYY-NNNN | volunteer_id>", "password": "..." }`. Returns `{ token, user, volunteer }`.
- `POST /api/volunteer/forgot-password` — Body: `{ "identifier": "<email | VOL-YYYY-NNNN | volunteer_id>" }` (optional `email`). Sends a single-use password reset email link (`GET /volunteer/reset-password?token=...&email=...`) valid for 60 minutes; returns generic success without exposing accounts.
- `POST /api/volunteer/reset-password` — Used by the web reset page (`token`, `email`, `password`, `password_confirmation`) to update the hashed password and revoke all existing Sanctum tokens.
- `POST /api/volunteer/logout` — Revokes active token.

### B. Dashboard, Profile, Availability & Live GPS
- `GET /api/volunteer/dashboard` — Returns profile, availability, active attendance, assigned camps, and active/completed assignments.
- `GET /api/volunteer/profile` / `PUT /api/volunteer/profile` — Read or update phone, skills, experience, assigned area.
- `PATCH /api/volunteer/availability` — Body: `{ "is_available": true|false, "assignment_status": "available|offline" }`. *(Used directly by Phase 4–7 dispatch eligibility.)*
- `PATCH /api/volunteer/location` — Body: `{ "latitude": 12.9716, "longitude": 77.5946 }`. Records `location_shared_at` *(used directly by Phase 5 OSRM routing & Phase 7 smart delivery ranking)*.

### C. SOS Duty Notifications & Navigation (Updated!)
- **`GET /api/volunteer/notifications?unread_only=1`**
  Returns `{ "unread_count": int, "notifications": [...] }` where each item contains:
  ```json
  {
    "id": "uuid",
    "type": "App\\Notifications\\VolunteerDutyAssignedNotification",
    "event": "volunteer_duty_assigned",
    "assignment_id": 15,
    "emergency_request_id": 634872,
    "tracking_code": "DMS-SOS-2026-634872",
    "emergency_type": "Medical Emergency",
    "priority": "critical",
    "description": "Urgent medical triage needed",
    "people_affected": 3,
    "required_resources": ["medical", "water"],
    "latitude": 12.9716,
    "longitude": 77.5946,
    "location_name": "MG Road Junction, Bengaluru",
    "navigation_url": "https://www.google.com/maps/dir/?api=1&destination=12.9716,77.5946",
    "shelter_id": 4,
    "camp_name": "Highland Heights Recreation Center",
    "notes": "Proceed immediately with medical kit.",
    "status": "assigned",
    "assignment_status": "assigned",
    "sos_status": "assigned",
    "assigned_by_name": "Camp Admin - Highland Heights",
    "assigned_at": "2026-12-09T17:35:00+00:00",
    "responded_at": null,
    "completed_at": null,
    "read_at": null,
    "is_unread": true,
    "created_at": "2026-12-09T17:35:00+00:00"
  }
  ```
  - `status` & `assignment_status` are synchronized **live** from `volunteer_assignments` (`assigned`, `accepted`, `in_progress`, `completed`, `cancelled`, `rejected`). Show **Start Duty** only when `status` is `assigned` or `accepted`; show `IN PROGRESS` badge + **Complete Duty** action when `status` is `in_progress` or `accepted`.
- `POST /api/volunteer/notifications/{notificationId}/read` — Marks single notification read and returns updated `unread_count` + synced `notification`.
- `POST /api/volunteer/notifications/read-all` — Marks all duty notifications read.

### D. Emergency Duty Execution & History
- `GET /api/volunteer/assignments` — Lists active and completed emergency/camp assignments (includes nullable `emergency_request.latitude`, `longitude`, `navigation_url`, plus `location_name`, `required_resources`, `assistance_category`, `status`). Treat GPS and `navigation_url` as nullable in Android DTOs when an SOS lacks coordinates.
- `GET /api/v1/emergency-alerts` & `GET /api/v1/emergency-alerts/{id}` — Authorized for all active co-assigned volunteers in `volunteer_assignments` (returns `assigned_volunteers[]` and `navigation_url`).
- `POST /api/volunteer/assignments/{id}/start-duty` — Optional JSON `{ "note": "Arrived on scene" }`. Transitions `assigned`/`accepted` -> `in_progress` (and is idempotent `200 OK` if already `in_progress`; returns `422` for `completed`/`cancelled`/`rejected`). Always refresh both assignments and notifications after success.
- `PATCH /api/assignments/{id}/accept` — Accept assignment (`accepted`).
- `PATCH /api/assignments/{id}/reject` — Body `{ "rejection_reason": "..." }` (frees volunteer back to `available` and releases reserved camp inventory).
- `PATCH /api/assignments/{id}/status` — Body `{ "status": "in_progress|completed|cancelled", "note": "..." }`. Use `{"status": "completed"}` for **Complete Duty** (commits reserved inventory deductions) and `cancelled` (releases reserved inventory); always refresh both notifications and assignments afterwards.

### E. Camp PIN Verification, Attendance & Field Reports
- `GET /api/volunteer/pin` & `POST /api/volunteer/pin/regenerate` — Single-use 15-minute 6-digit PIN verified on arrival by Camp Admin.
- `GET /api/volunteer/attendance`, `POST /api/volunteer/attendance/start-duty`, `POST /api/volunteer/attendance/check-out`.
- `GET /api/volunteer/camps` & `POST /api/volunteer/reports`.
