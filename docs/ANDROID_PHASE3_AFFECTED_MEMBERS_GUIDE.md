# Android Studio Guide — Phase 3 Affected Members Status & Tracking Updates

**Scope Note:** This guide is for the **separate Android Studio project** (no Android Kotlin/XML files were modified in the Laravel repo).

Now that **Phase 3 (Camp Admin Emergency Notification)** is active on the Laravel backend and Web Portal, whenever an affected person submits a Phase 2 SOS (`POST /api/v1/sos-requests`), the assigned Camp Admin receives an immediate notification and can transition the SOS status through the authorized workflow.

---

## 1. Status Values Affected Members Receive

`GET /api/v1/sos-requests/{trackingCode}` (anonymous, no Bearer token required) returns live `status` updates triggered by the Camp Admin Web Portal or Dispatch Admin:

| Status Value | Meaning on Affected Member UI |
|---|---|
| `pending` | SOS received and matched to `associated_camp` |
| `processing` | Assigned Camp Admin has acknowledged/opened the emergency request |
| `assigned` | Responder / camp team assigned |
| `accepted` | Responder accepted dispatch |
| `in_progress` | Rescue / aid delivery underway |
| `resolved` | Emergency resolved |
| `cancelled` | Request cancelled (by requester or Camp Admin; includes `cancelled_at` & `cancellation_reason`) |

---

## 2. Recommended Android UI Behavior (Copy-Paste Prompt for Android Studio Agent)

You can share the prompt below directly with your friend's Android Studio AI agent:

> Update the Affected People SOS Tracking UI (`GET /api/v1/sos-requests/{trackingCode}`) to reflect Phase 3 Camp Admin status updates:
> 1. Poll `GET /api/v1/sos-requests/{trackingCode}` every `10–15 seconds` while the tracking card/screen is visible (stopping automatically once `status` reaches `resolved` or `cancelled`), alongside the manual **Refresh Status** button.
> 2. Map all backend statuses cleanly in UI badges/timeline: `pending`, `processing`, `assigned`, `accepted`, `in_progress`, `resolved`, and `cancelled` (displaying `cancellation_reason` when `cancelled`).
> 3. Display `associated_camp.shelter_name`, `associated_camp.area`, `associated_camp.distance_km`, `required_resources`, and `status_history` entries (`to_status`, `note`, `changed_at`) so the affected person sees Camp Admin progress notes in real time.
> 4. Keep `POST /api/v1/sos-requests/{trackingCode}/cancel` enabled only when `status` is not `resolved`, `rejected`, or `cancelled`.
