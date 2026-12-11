# Disaster Relief API — Phase 9 SOS Workflow Integration Testing Guide

**Interactive OpenAPI UI:** `/docs/api` · **OpenAPI 3.1 Spec:** `/docs/api.json`  
**Automated Suite:** `tests/Feature/Phase9SosWorkflowIntegrationTest.php` (`php artisan test --filter=Phase9SosWorkflowIntegrationTest`)

---

## 1. Prerequisites for Live / Swagger (`/docs/api`) Testing

1. **Camp & Inventory:** Ensure an open camp (`shelter_id`) has valid GPS coordinates (`latitude`, `longitude`) and matching `camp_inventories` items (e.g., Drinking Water, Medical Kit).
2. **Camp Admin Account:** Authenticate via `POST /api/login` using the Camp Admin assigned to that `shelter_id` and authorize Swagger with `Bearer <campAdminToken>`.
3. **Available Volunteer(s):** At least two active volunteers linked to that camp (`is_available = true`, `assignment_status = "available"`). Update GPS via `PATCH /api/volunteer/location` (`Bearer <volunteerToken>`).

---

## 2. End-to-End 10-Step SOS Workflow Verification

| Step | Actor | Endpoint | Expected Verification |
|---|---|---|---|
| **1–2** | Affected Person | `POST /api/v1/sos-requests` *(no auth)* | Returns `201` with server-generated `data.tracking_code` (`DMS-SOS-YYYY-NNNNN`), exact GPS `latitude`/`longitude`, `required_resources`, and nearest `associated_camp.shelter_id`. |
| **3** | Camp Admin | `GET /api/camp-admin/sos-requests` & `GET /api/camp-admin/notifications?unread_only=1` | Shows the new SOS with numeric `id`, victim GPS, `required_resources`, and `unread_count >= 1`. |
| **4–7** | Camp Admin | `GET /api/camp-admin/sos-requests/{id}/nearby-volunteers` | Returns eligible volunteers with OSRM `road_distance_km` & `road_travel_time_minutes`, `resource_collection` time (`resource_collection_time_minutes`), and ranked order (`total_estimated_delivery_time_minutes` ascending). |
| **8–9** | Camp Admin | `POST /api/camp-admin/sos-requests/{id}/assign-volunteer` | Body `{"volunteer_id": <id>, "notes": "..."}`. Returns `201`, sets `sos_request.status = "assigned"`, marks volunteer unavailable, appends `assignment_history`, and triggers `VolunteerDutyAssignedNotification`. |
| **10a** | Volunteer | `GET /api/volunteer/notifications?unread_only=1` | Returns `unread_count >= 1` with `tracking_code`, victim `latitude`/`longitude`, `navigation_url`, and `required_resources`. |
| **10b** | Volunteer | `GET /api/volunteer/dashboard` & `GET /api/volunteer/assignments` | Both return the identical formatted assignment object with `emergency_request.tracking_code` and `emergency_request.navigation_url`. |
| **10c** | Volunteer | `PATCH /api/assignments/{assignmentId}/accept` → `POST /api/volunteer/assignments/{assignmentId}/start-duty` → `PATCH /api/assignments/{assignmentId}/status` (`{"status":"completed"}`) | Moves SOS cleanly through `assigned → accepted → in_progress → resolved`, clears `volunteer.current_activity`, and frees volunteer back to `is_available = true`, `assignment_status = "available"`. |
| **10d** | Affected Person | `GET /api/v1/sos-requests/{trackingCode}` *(no auth)* | Returns `status = "resolved"`, `responder_assigned = true`, `assigned_volunteer_code`, and complete `status_history[]` (`pending → assigned → accepted → in_progress → resolved`). |

---

## 3. Sample PowerShell Requests (Localhost `http://127.0.0.1:8000/api`)

### Submit SOS (`POST /api/v1/sos-requests`)
```powershell
Invoke-RestMethod -Method Post -Uri "http://127.0.0.1:8000/api/v1/sos-requests" -ContentType "application/json" -Body (@{
  client_message_id = "manual-test-sos-001"
  emergency_type = "Medical & Water"
  message = "Road flooded, medical triage required."
  latitude = 12.9716
  longitude = 77.5946
  location_name = "MG Road Junction"
  priority = "critical"
  people_affected = 4
  required_resources = @("water", "medical")
} | ConvertTo-Json)
```

### Find Smart Ranked Volunteers (`GET /api/camp-admin/sos-requests/{id}/nearby-volunteers`)
```powershell
$headers = @{ Authorization = "Bearer $campAdminToken"; Accept = "application/json" }
Invoke-RestMethod -Method Get -Uri "http://127.0.0.1:8000/api/camp-admin/sos-requests/1/nearby-volunteers" -Headers $headers
```

### Assign Selected Volunteer (`POST /api/camp-admin/sos-requests/{id}/assign-volunteer`)
```powershell
Invoke-RestMethod -Method Post -Uri "http://127.0.0.1:8000/api/camp-admin/sos-requests/1/assign-volunteer" -Headers $headers -ContentType "application/json" -Body (@{
  volunteer_id = 1
  notes = "Dispatch immediately with trauma kit and drinking water."
} | ConvertTo-Json)
```

---

## 4. Negative & Edge-Case Verification Checklist

| Case | Endpoint & Input | Expected Result |
|---|---|---|
| **Invalid Coordinates** | `POST /api/v1/sos-requests` with `latitude: 95, longitude: -200` or `PATCH /api/volunteer/location` with `latitude: -91` | `422 Unprocessable Entity` with `latitude`/`longitude` validation errors. Nearby lookup on an SOS lacking GPS also returns `422`. |
| **Unavailable / Offline / Inactive Volunteers** | `is_available = false`, `assignment_status = "offline"`, or `user.is_active = false` | Excluded from `nearby-volunteers` (`criteria.excluded_unavailable` increments) and rejected with `422` if targeted via `assign-volunteer`. |
| **Missing / Insufficient Resources** | SOS `required_resources: ["medical", "food"]` when no authorized camp holds stock | Returns `resource_collection.status = "unavailable"` and `delivery_estimate_status = "estimate_unavailable"` without crashing; Camp Admin can still manually assign an eligible volunteer. |
| **Routing Failure (OSRM Down / NoRoute)** | OSRM timeout, HTTP 5xx, or `NoRoute` | Returns `route_status = "route_unavailable"`, `road_distance_km = null`, `estimated_travel_time_minutes = null`, `recommended_volunteer = null` (never fabricates Haversine ETA); manual assignment remains allowed. |
| **Duplicate Assignment & SOS Retry** | Assigning a 2nd volunteer to an already-assigned SOS, assigning an already-busy volunteer to a 2nd SOS, or retrying identical `client_message_id` | First two return `409 Conflict`; identical SOS retry returns `200 OK` with `data.duplicate = true` and original `tracking_code`. |
