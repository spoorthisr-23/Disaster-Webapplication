# Disaster Relief Management — Emergency Operations Command

[![CI/CD Pipeline](https://github.com/spoorthisr-23/Disaster-Webapplication/actions/workflows/ci-cd.yml/badge.svg)](https://github.com/spoorthisr-23/Disaster-Webapplication/actions)
[![PHP Version](https://img.shields.io/badge/PHP-8.4%20%7C%208.5-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![React](https://img.shields.io/badge/React-19.x-61DAFB?logo=react&logoColor=black)](https://react.dev/)
[![Database](https://img.shields.io/badge/Database-TiDB%20Cloud%20Serverless-0052CC?logo=mysql&logoColor=white)](https://tidbcloud.com)
[![Edge Deployment](https://img.shields.io/badge/Deployed%20on-Wasmer%20Edge-8A2BE2?logo=webassembly&logoColor=white)](https://wasmer.io)

A cloud-based disaster relief and resource coordination platform built with **Laravel 13**, **React 19 + Tailwind CSS v4**, **Laravel Sanctum**, **Leaflet**, and **TiDB Cloud Serverless**.

The system coordinates **Main Admins**, **Relief Organizations (NGOs / Hospitals)**, **Camp Admins**, **Citizens**, and **Field Volunteers** *(via the Android Kotlin mobile application backed by Sanctum REST APIs — volunteers have no web dashboard)*.

---

## 🌐 Live Deployments & Portals

| Resource | URL / Entry | Description |
| :--- | :--- | :--- |
| **Command Portal Login** | [https://webapp.wasmer.app/login](https://webapp.wasmer.app/login) | Role-based sign-in for System Admin, Organization Coordinator, and Camp Admin |
| **Operations Dashboard** | [https://webapp.wasmer.app/](https://webapp.wasmer.app/) | Public situational overview, Citizen SOS portal, and authenticated portals |
| **REST API Base URL** | `https://webapp.wasmer.app/api` | Central REST API for React SPA and Android Kotlin volunteer/citizen clients |
| **Android API Contract** | [`docs/ANDROID_API_CONTRACT.md`](docs/ANDROID_API_CONTRACT.md) | Complete Retrofit endpoint & JSON envelope specification |
| **Cloud Database** | TiDB Cloud Serverless | Distributed MySQL-compatible database (Port 4000, TLS encrypted) |

---

## 🏛️ System Architecture

```mermaid
flowchart TD
    subgraph Clients["Clients"]
        Web["React 19 Web Portals\n(Admin · Organization · Camp Admin · Citizen)"]
        Android["Android Kotlin Mobile App\n(Field Volunteers · Citizen Offline SOS)"]
    end

    subgraph Routing["Edge & Request Router"]
        ServerPhp["server.php\n(Static assets + PDO legacy routes + Laravel delegation)"]
        Laravel["Laravel 13 Kernel (public/index.php)\nSanctum Auth · Role Middleware · Rate Limiters"]
    end

    subgraph Data["Distributed Cloud Database"]
        TiDB[("TiDB Cloud Serverless\nMySQL over TLS (Port 4000)")]
    end

    Web -->|HTTPS REST| ServerPhp
    Android -->|Bearer Sanctum Token| ServerPhp
    ServerPhp -->|"/api/admin/*, /api/camp-admin/*, /api/volunteer/*, /api/assignments/*, /api/v1/*, SOS"| Laravel
    Laravel <-->|Eloquent / PDO SSL| TiDB
    ServerPhp <-->|PDO SSL| TiDB
```

---

## 🧩 Frontend & Backend Components

### React Web Portals (`resources/js/components/`)

#### 1. Main Admin Command Center (`resources/js/components/admin/`)
Guarded by Sanctum + `EnsureAdminRole` (`/api/admin/*`):
- `AdminDashboardView.jsx` — Main system-wide command shell
- `AdminOverviewSection.jsx` — Cross-organization, camp, SOS, disaster, and low-stock telemetry
- `AdminOrganizationsSection.jsx` — Organization verification & status management
- `AdminUsersSection.jsx` — Account activation, deactivation, and role management
- `AdminDisastersSection.jsx` — Disaster event creation and lifecycle control
- `AdminSosSection.jsx` — Incoming SOS triage, filtering, and status updates
- `AdminRescueSection.jsx` — Rescue coordination and volunteer dispatch
- `AdminCampsSection.jsx` — System-wide relief camp monitoring
- `AdminResourcesSection.jsx` — Global supply & low-stock visibility
- `AdminReportsSection.jsx` — Operational reports & analytics
- `AdminActivityLogsSection.jsx` — Administrative audit trail (`admin_activity_logs`)
- `AdminUi.jsx` — Shared banner, empty, and loading primitives

#### 2. Camp Admin Portal (`resources/js/components/camp/`)
Guarded by Sanctum + `EnsureCampAdminRole` (`/api/camp-admin/*`), strictly scoped to the logged-in Camp Admin's assigned `shelter_id`:
- `CampAdminDashboardView.jsx` — Camp overview, camp details, occupancy monitoring, capacity requests, volunteer coordination & tasking, inventory & supply requests, view-only nearby SOS monitoring + camp recommendations, and recent activities
- `CampMapView.jsx` — Interactive Leaflet map showing the assigned camp, nearby SOS pins, and location-shared volunteers
- `CampQrPinVerificationSection.jsx` —
  - **Dynamic Camp Gate QR (60s Validity)** with countdown and automatic regeneration (`POST /api/camp-admin/qr/generate`)
  - Manual **Volunteer QR (`VQR-...`)** and **6-digit PIN** verification backup (`POST /api/camp-admin/verify`)
  - Live auto-refreshing **Active Camp Check-Ins** (`On Duty` / `Checked In` breakdown, elapsed duty time, separate **Start Duty** and **End Duty (Check-Out)** controls)
  - **Camp Attendance History** with verification method, check-in, duty start, check-out, and total duty duration

#### 3. Organization, Citizen & Operations Views (`resources/js/components/`)
- `OrganizationDashboardView.jsx` & `OrganizationMapView.jsx` — Organization-scoped shelters, inventory, distributions, and volunteer dispatch
- `CitizenPortalView.jsx` — Anonymous Citizen SOS submission and live tracking
- `DashboardView.jsx`, `DisasterEventsView.jsx`, `EmergencyRequestsView.jsx`, `IncidentReportsView.jsx`, `ResourcesView.jsx`, `DistributionsView.jsx`, `SheltersView.jsx`, `VolunteersView.jsx` — Core operational views
- `LoginView.jsx`, `Sidebar.jsx`, `TopHeader.jsx`, `Navbar.jsx`, `StatusBadge.jsx`, `auth/custom-login.jsx`, and `ui/` primitives (`badge.jsx`, `button.jsx`, `card.jsx`, `dialog.jsx`, `input.jsx`, `label.jsx`, `table.jsx`)

---

### Laravel Backend Controllers, Services & Middleware (`app/`)

- **Controllers (`app/Http/Controllers/`):**
  - `AuthController.php`, `AdminController.php`, `CampAdminController.php`, `OrganizationController.php`, `DisasterEventController.php`, `DistributionController.php`, `EmergencyRequestController.php`, `IncidentReportController.php`, `ReliefRequestController.php`, `ResourceController.php`, `ShelterController.php`, `VolunteerController.php`
  - **Mobile / API Controllers (`app/Http/Controllers/Api/`):**
    - `VolunteerAuthController.php` — Volunteer mobile auth, OTP password reset, QR/PIN identity, Dynamic Camp QR preview & check-in, self-service **Start Duty** & **End Duty (Check-Out)**, attendance history
    - `VolunteerAssignmentController.php` — Assignment accept/reject/status transitions, assigned relief camps, and field activity reports
    - `EmergencyAlertController.php` & `OfflineAlertSyncController.php` — Citizen anonymous SOS alerts, tracking, and P2P offline relay sync
    - `V1/DisasterEventV1Controller.php` & `V1/ShelterV1Controller.php` — Versioned mobile read/write APIs with Haversine nearby camp lookup
- **Services & Middleware:**
  - `app/Services/VolunteerVerificationService.php` — 60s Dynamic Camp QR token generation (`CQR-`), SHA-256 hashing (`camp_qr_sessions`), hashed single-use 6-digit PINs, camp authorization checks, atomic duplicate/reuse prevention, and duty duration computation
  - `app/Http/Middleware/EnsureAdminRole.php`, `EnsureCampAdminRole.php`, `LimitJsonPayloadSize.php`

---

## 🔒 Dynamic 60-Second Camp QR & Attendance Security

1. **Zero Plaintext Storage:** Camp Gate QR tokens (`CQR-...`, generated via `random_bytes(32)`) are stored **only as SHA-256 hashes** in `camp_qr_sessions.token_hash` (`$hidden` on `CampQrSession`).
2. **60-Second Expiry & Auto-Rotation:** Generating a new Camp QR expires after 60 seconds and revokes any prior active session for that camp.
3. **Multi-Volunteer, Single-Use Per Volunteer:** Multiple authorized volunteers for the camp can check in using the same 60-second QR, while composite unique index `uniq_camp_qr_session_volunteer` + `lockForUpdate()` prevents any volunteer from reusing the same QR session.
4. **No Duplicate Active Shifts:** Volunteers with an active `checked_in` or `on_duty` row receive `409 Conflict` until they end duty (`checked_out`).
5. **Server Timestamps & Rate Limiting:** `check_in_at`, `duty_started_at`, and `check_out_at` are recorded server-side (`now()`), protected by Sanctum rate limiters (`camp-qr-generate`, `camp-verify`, `volunteer-camp-qr`).

---

## 🗄️ Database Schema (`database/migrations/`)

Managed on **TiDB Cloud Serverless** via incremental, guarded Laravel migrations:

- **Core & Auth:** `users`, `personal_access_tokens`, `password_reset_tokens`, `sessions`, `organizations`, `admin_activity_logs`
- **Disaster & Relief:** `disaster_events`, `shelters`, `emergency_requests`, `emergency_request_status_histories`, `requests`, `resources`, `distributions`, `incident_reports`, `offline_sync_records`
- **Camp Operations & Volunteers:** `volunteers`, `volunteer_assignments`, `volunteer_activity_reports`, `volunteer_tasks`, `volunteer_attendances`, `camp_qr_sessions`, `camp_inventories`, `camp_inventory_movements`, `supply_requests`, `supply_request_items`, `camp_daily_reports`, `camp_recommendations`
- **Infrastructure:** `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`

---

## 📡 Key REST API Endpoints

Base URL: `https://webapp.wasmer.app/api`

- **Auth:** `POST /login`, `POST /logout`, `GET /me`
- **System Admin (`auth:sanctum`, `admin`):** `GET /admin/overview`, `/admin/organizations*`, `/admin/users*`, `/admin/disasters*`, `/admin/sos-requests*`, `/admin/rescue-coordination*`, `/admin/camps`, `/admin/resources`, `/admin/reports`, `/admin/activity-logs`
- **Camp Admin (`auth:sanctum`, `camp_admin`):** `GET /camp-admin/overview`, `GET|PUT /camp-admin/camp`, `GET|PUT /camp-admin/occupancy`, `POST /camp-admin/occupancy/request-capacity`, `GET /camp-admin/volunteers`, `POST /camp-admin/volunteers/{id}/tasks`, `POST /camp-admin/qr/generate`, `POST /camp-admin/verify`, `GET /camp-admin/attendance`, `POST /camp-admin/attendance/check-in`, `POST /camp-admin/attendance/{id}/start-duty`, `POST /camp-admin/attendance/{id}/check-out`, `GET /camp-admin/resources`, `GET|POST /camp-admin/supply-requests`, `GET /camp-admin/sos-requests`, `GET /camp-admin/map`, `POST /camp-admin/recommendations`, `GET /camp-admin/activities`
- **Android Volunteer (`auth:sanctum`):** `POST /volunteer/register`, `POST /volunteer/login`, `POST /volunteer/forgot-password`, `POST /volunteer/reset-password`, `GET|PUT /volunteer/profile`, `PATCH /volunteer/availability`, `PATCH /volunteer/location`, `GET /volunteer/assignments`, `GET /volunteer/camps`, `POST /volunteer/reports`, `GET /volunteer/qr-pin`, `POST /volunteer/pin/regenerate`, `POST /volunteer/camp-qr/preview`, `POST /volunteer/camp-qr/check-in`, `POST /volunteer/attendance/start-duty`, `POST /volunteer/attendance/check-out`, `GET /volunteer/attendance`
- **Citizen SOS & Mobile v1:** `POST /emergency-alerts`, `GET /emergency-alerts/track/{trackingCode}`, `POST /offline-alerts/sync`, `GET /v1/disaster-events`, `GET /v1/shelters/nearby`

---

## 🔑 Web Portal Demo Accounts

Sign in at **[https://webapp.wasmer.app/login](https://webapp.wasmer.app/login)** (or `http://127.0.0.1:8000/login` locally):

| Role | Email | Password | Portal Scope |
| :--- | :--- | :--- | :--- |
| **System Admin** | `admin@disaster-relief.org` | `Admin@123` | System-wide Admin Command Center |
| **Organization** | `coordinator@redcross.org` | `Redcross@123` | Organization Command Hub (Red Cross) |
| **Camp Admin** | `camp.head@disaster-relief.org` | `CampHead@123` | Assigned Relief Camp Portal (North District Hall) |
| **Lead Admin** | `spoorhisr@gmail.com` | `Admin@123` | System-wide Admin Command Center |

---

## 💻 Local Development & Testing

```powershell
# 1. Install dependencies & configure environment
composer install
npm install
cp .env.example .env
php artisan key:generate

# 2. Run database migrations & seeders (optional against your configured DB)
php artisan migrate --seed

# 3. Lint and build React production assets
npm run lint
npm run build

# 4. Run full PHPUnit feature & unit test suite (isolated SQLite via phpunit.xml)
php artisan test

# 5. Start fullstack router server locally
php -S 127.0.0.1:8000 server.php
```

*(On Windows setups using Herd-lite PHP 8.5 outside PATH, invoke PHP with `& "C:\Users\Spoorthi S R\.config\herd-lite\bin\php.exe"`.)*

---

## 🔄 CI/CD & Wasmer Edge Deployment

Pushes to `main` trigger [`.github/workflows/ci-cd.yml`](.github/workflows/ci-cd.yml):
1. **CI (`test`):** Runs PHPUnit tests on PHP 8.4.
2. **CD (`deploy`):** Installs production Composer packages (`--no-dev`), builds Vite assets (`npm run build`), increments `wasmer.toml`, and deploys to Wasmer Edge (`wasmer deploy --non-interactive --no-wait`).
