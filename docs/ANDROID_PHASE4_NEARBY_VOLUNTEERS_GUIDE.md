# Android Studio Integration Guide — Phase 4: Nearby Volunteer Identification & Duty Dispatch

**Base API URL:** `https://webapp.wasmer.app/api` *(Local LAN: `http://<HOST_IP>:8000/api`, Emulator: `http://10.0.2.2:8000/api`)*  
**Interactive OpenAPI UI:** `https://webapp.wasmer.app/docs/api`  
**OpenAPI 3.1 JSON Spec:** `https://webapp.wasmer.app/docs/api.json`

---

## End-to-End Phase 4 Workflow

1. **Affected Person / Citizen Submits SOS (`POST /api/v1/sos-requests`):** Captures GPS coordinates (`latitude`, `longitude`), `location_name`, and `required_resources`, and automatically resolves the best associated relief camp (`shelter_id`).
2. **Volunteer Shares Availability & Live GPS:**
   - `PATCH /api/volunteer/availability` (`is_available: true`)
   - `PATCH /api/volunteer/location` (`latitude`, `longitude`) — records `location_shared_at`
3. **Identify Nearby Eligible Volunteers & Road Travel Time (Phase 4 & Phase 5) (`GET /api/v1/volunteers/nearby`, `GET /api/v1/emergency-alerts/{id}/nearby-volunteers`, `GET /api/camp-admin/sos-requests/{id}/nearby-volunteers`):**
   - Excludes unavailable volunteers (`is_available = false`), busy volunteers (`assignment_status` or active emergency assignment), and deactivated users (`is_active = false`).
   - Uses **live GPS** (`location_source: "live_gps"`, `gps_status: "fresh"`) when `location_shared_at` is within the freshness threshold (`VOLUNTEER_LOCATION_FRESHNESS_MINUTES`, default `30` minutes).
   - Falls back automatically to the volunteer's **registered camp location** (`location_source: "camp_fallback"`, `gps_status: "outdated" | "missing"`) when live GPS is stale or unavailable.
   - Excludes volunteers missing both fresh GPS and valid camp coordinates, returning explicit exclusion counters in `criteria`.
   - Calls the configurable routing provider (**OSRM** `GET /route/v1/driving/{lon},{lat};{lon},{lat}?overview=false`) for actual `road_distance_km` and `estimated_travel_time_minutes` / `estimated_travel_time_seconds` (never substituting Haversine when routing fails — failures return `route_status: "route_unavailable"` with `null` road metrics).
   - Ranks routable volunteers by `skill_match` suitability tier (against SOS `required_resources` / `emergency_type`), then shortest `estimated_travel_time_seconds`, then `road_distance_km` tie-breaker, assigning `recommendation_rank` (`1, 2, ...`).
4. **Camp Admin Approves Assignment (`POST /api/camp-admin/sos-requests/{id}/assign-volunteer`):**
   - Strictly validates camp SOS ownership and camp volunteer authorization (`403` otherwise, `409` on active-assignment conflict).
   - Creates the `VolunteerAssignment` (`status: "assigned"`), updates SOS status to `assigned`, and dispatches a `VolunteerDutyAssignedNotification` to the volunteer.
5. **Volunteer Receives Duty Notification with Affected Person's Location (`GET /api/volunteer/notifications`):**
   - Returns unread/read notifications containing `tracking_code`, `priority`, `people_affected`, `required_resources`, `latitude`, `longitude`, `location_name`, `navigation_url` (`https://www.google.com/maps/dir/?api=1&destination=...`), and `camp_name`.
6. **Volunteer Navigates to Location & Starts Duty:**
   - Open Google Maps / navigation intent using `navigation_url` or `(latitude, longitude)`.
   - Call `POST /api/volunteer/assignments/{assignmentId}/start-duty` (or `PATCH /api/assignments/{id}/accept` followed by `PATCH /api/assignments/{id}/status` with `{"status": "in_progress"}`) to transition both the assignment and the SOS request to `in_progress`.

---

## 1. Identify Nearby Volunteers (V1 Standard Envelope)

### `GET /api/v1/volunteers/nearby`
### `GET /api/v1/emergency-alerts/{id}/nearby-volunteers`
**Headers:** `Accept: application/json`, `Authorization: Bearer <token>` *(Admin, Organization, Camp Admin, or Camp Head — `403` for `volunteer`)*

**Query Parameters:**
| Parameter | Type | Default | Description |
|---|---|---|---|
| `emergency_request_id` | int | — | SOS ID (required on `/volunteers/nearby` unless `lat` & `lng` are given) |
| `lat` / `lng` | float | — | Explicit target coordinates (`-90..90`, `-180..180`) |
| `radius_km` | float | `50` (`config/disaster.php`) | Max search distance in km (`1..500`) |
| `freshness_minutes` | int | `30` (`VOLUNTEER_LOCATION_FRESHNESS_MINUTES`) | Live GPS age cutoff before falling back to camp (`1..1440`) |
| `limit` | int | `25` | Max results returned (`1..100`) |
| `skill` | string | — | Optional substring filter on `volunteer.skills` |
| `required_resources[]` | string[] | SOS `required_resources` | Override requested resource items for Phase 6 collection estimation |
| `people_affected` | int | SOS `people_affected` | Scale default requested quantity (`units_per_person * people_affected`) |
| `resource_quantities[key]` | int | — | Optional explicit unit count per resource key |

**Response (`200 OK`):**
```json
{
  "success": true,
  "message": "Nearby eligible volunteers identified.",
  "data": {
    "target": {
      "emergency_request_id": 634872,
      "tracking_code": "DMS-SOS-2026-634872",
      "emergency_type": "SOS",
      "priority": "critical",
      "latitude": 12.9716,
      "longitude": 77.5946,
      "location_name": "MG Road Junction, Bengaluru",
      "shelter_id": 4,
      "camp_name": "Highland Heights Recreation Center"
    },
    "criteria": {
      "radius_km": 50,
      "freshness_minutes": 30,
      "cutoff_at": "2026-12-09T11:00:00+00:00",
      "skill_filter": null,
      "routing_provider": "osrm",
      "total_candidates_checked": 6,
      "excluded_unavailable": 2,
      "excluded_missing_coordinates": 1,
      "excluded_outdated_without_camp": 0,
      "excluded_outside_radius": 0,
      "routable_count": 3,
      "route_unavailable_count": 0,
      "returned_count": 3
    },
    "resource_collection": {
      "status": "available",
      "has_requested_resources": true,
      "collection_camp": {
        "shelter_id": 4,
        "shelter_name": "Highland Heights Recreation Center",
        "is_sos_assigned_camp": true
      },
      "collection_handling_minutes": 9.5,
      "total_requested_units": 2,
      "total_available_units": 2,
      "total_shortage_units": 0,
      "camp_to_sos_travel_minutes": 4.5,
      "camp_to_sos_distance_km": 2.1
    },
    "recommended_volunteer": {
      "volunteer_id": 4001,
      "volunteer_code": "VOL-2026-4001",
      "name": "Field Medic Ravi",
      "volunteer_name": "Field Medic Ravi",
      "phone": "+919876543210",
      "skills": "First Aid, Medical Rescue",
      "skill_match": true,
      "matched_skills": ["medical"],
      "distance_km": 0.36,
      "road_distance_km": 0.65,
      "estimated_travel_time_minutes": 1.8,
      "estimated_travel_time_seconds": 108,
      "road_travel_time_minutes": 1.8,
      "road_travel_time_seconds": 108,
      "routing_provider": "osrm",
      "route_status": "route_available",
      "recommendation_rank": 1,
      "resource_availability_status": "available",
      "collection_route_status": "route_available",
      "volunteer_to_collection_camp_minutes": 3.2,
      "collection_handling_minutes": 9.5,
      "estimated_collection_time_minutes": 12.7,
      "estimated_collection_time_seconds": 762,
      "resource_collection_time_minutes": 12.7,
      "resource_collection_time_seconds": 762,
      "total_estimated_delivery_time_minutes": 14.5,
      "total_estimated_delivery_time_seconds": 870,
      "delivery_estimate_status": "estimate_available",
      "total_estimated_response_minutes": 17.2,
      "location_source": "live_gps",
      "gps_status": "fresh",
      "is_recommended": true,
      "recommendation_reason": "Lowest total delivery time (14.5 min = 1.8 min road + 12.7 min collection via Live GPS; Skill Match: medical).",
      "current_location": {
        "latitude": 12.974,
        "longitude": 77.5968,
        "label": "Live GPS (10 min ago)"
      },
      "effective_location": {
        "latitude": 12.974,
        "longitude": 77.5968,
        "label": "Live GPS (10 min ago)"
      }
    },
    "volunteers": []
  },
  "errors": null
}
```
> **Routing Failure Note (`route_unavailable`):** If OSRM returns `NoRoute`, times out, fails, or coordinates are invalid for a volunteer, `route_status` is `"route_unavailable"`, while `road_distance_km`, `estimated_travel_time_minutes`, `estimated_travel_time_seconds`, and `recommendation_rank` are `null`. Straight-line Haversine distance is never substituted as road distance or ETA.

---

## 2. Camp Admin Nearby Lookup & Assignment Approval

- **List Closest Camp Volunteers:** `GET /api/camp-admin/sos-requests/{id}/nearby-volunteers`
- **Approve & Assign Volunteer:** `POST /api/camp-admin/sos-requests/{id}/assign-volunteer`
  ```json
  {
    "volunteer_id": 4001,
    "notes": "Proceed with medical kit."
  }
  ```
  - `201 Created`: Assigns volunteer, updates SOS to `assigned`, notifies volunteer.
  - `403 Forbidden`: SOS or volunteer does not belong to Camp Admin's assigned `shelter_id`.
  - `409 Conflict`: SOS or volunteer already has an active assignment.

---

## 3. Volunteer Duty Notifications & Starting Duty

### Fetch Duty Notifications
`GET /api/volunteer/notifications?unread_only=1` (`Bearer <volunteerToken>`)
```json
{
  "success": true,
  "message": "Volunteer duty notifications retrieved.",
  "data": {
    "unread_count": 1,
    "notifications": [
      {
        "id": "b1f9...",
        "event": "volunteer_duty_assigned",
        "assignment_id": 15,
        "emergency_request_id": 634872,
        "tracking_code": "DMS-SOS-2026-634872",
        "emergency_type": "Medical Emergency",
        "priority": "critical",
        "people_affected": 3,
        "required_resources": ["medical", "water"],
        "latitude": 12.9716,
        "longitude": 77.5946,
        "location_name": "MG Road Junction, Bengaluru",
        "navigation_url": "https://www.google.com/maps/dir/?api=1&destination=12.9716,77.5946",
        "shelter_id": 4,
        "camp_name": "Highland Heights Recreation Center",
        "status": "assigned",
        "is_unread": true
      }
    ]
  },
  "errors": null
}
```

### Mark Notification Read
- `POST /api/volunteer/notifications/{notificationId}/read`
- `POST /api/volunteer/notifications/read-all`

### Navigate & Start Duty
- `POST /api/volunteer/assignments/{assignmentId}/start-duty` *(optional JSON body: `{"note": "Arrived at location"}`)*
  - Transitions assignment and SOS request directly to `in_progress` and updates volunteer `assignment_status` to `in_progress`.
  - Public tracking (`GET /api/v1/sos-requests/{trackingCode}`) immediately reports `in_progress`.
