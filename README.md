# Disaster Relief Management — Emergency Operations Command

[![CI/CD Pipeline](https://github.com/spoorthisr-23/Disaster-Webapplication/actions/workflows/ci-cd.yml/badge.svg)](https://github.com/spoorthisr-23/Disaster-Webapplication/actions)
[![PHP Version](https://img.shields.io/badge/PHP-8.4%20%7C%208.5-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![React](https://img.shields.io/badge/React-19.x-61DAFB?logo=react&logoColor=black)](https://react.dev/)
[![Database](https://img.shields.io/badge/Database-TiDB%20Cloud%20Serverless-0052CC?logo=mysql&logoColor=white)](https://tidbcloud.com)
[![Edge Deployment](https://img.shields.io/badge/Deployed%20on-Wasmer%20Edge-8A2BE2?logo=webassembly&logoColor=white)](https://wasmer.io)

## 1. Introduction & Objectives

**Disaster Relief Management** is a cloud-based disaster relief and resource coordination platform built for rapid emergency response across cyclones, floods, fires, and other critical incidents.

**Core Objectives:**
- Enable citizens to submit SOS alerts (online or via P2P offline relay) and track rescue progress in real time.
- Provide system-wide oversight for **System Admins** across organizations, users, disasters, SOS requests, shelters, and resources.
- Support organization-level logistics for **Organizations** and camp-level coordination for **Camp Admins**.
- Power the **Android Volunteer App** via secure Sanctum REST APIs for assignments, field reports, and 60-second dynamic Camp QR attendance tracking.

---

## 2. Key Features & Functionalities

- **Citizen Portal:** Anonymous SOS submission, tracking code lookup, and offline alert sync.
- **System Admin Command Center:** Multi-organization management, user role/status control, disaster declarations, SOS triage & dispatch, analytics, and audit logs.
- **Organization Hub:** Scoped shelter management, supply inventory tracking, distributions, and volunteer dispatch.
- **Camp Admin Portal:** Scoped exclusively to the admin's assigned relief camp — occupancy monitoring, capacity requests, volunteer task coordination, interactive Leaflet map, view-only nearby SOS monitoring, and supply requests.
- **QR/PIN Volunteer Verification & Attendance:** Dynamic 60-second rotating Camp Gate QR (`CQR-...`, SHA-256 hashed, single-use per volunteer per session), 6-digit one-time PIN backup, live active check-in / on-duty tracking, separate Start Duty / End Duty timestamps, and attendance history.
- **Android Mobile Integration:** Full REST API contract in [`docs/ANDROID_API_CONTRACT.md`](docs/ANDROID_API_CONTRACT.md) for volunteers and mobile citizen workflows (volunteers have no web dashboard).

---

## 3. Technologies Used

- **Backend:** PHP 8.4 / 8.5, Laravel 13, Laravel Sanctum
- **Frontend:** React 19, Vite, Tailwind CSS v4, Leaflet, Lucide React, `qrcode`
- **Database:** TiDB Cloud Serverless (MySQL-compatible over TLS), SQLite (isolated PHPUnit tests)
- **Hosting & CI/CD:** Wasmer Edge (`wasmer.toml`, `app.yaml`), GitHub Actions

---

## 4. System Architecture

```mermaid
flowchart LR
    Web["React 19 Web Portals\n(Admin · Organization · Camp Admin · Citizen)"] --> Router["server.php\n(Static Assets + Router)"]
    Android["Android Mobile App\n(Volunteers · Offline SOS)"] --> Router
    Router --> Laravel["Laravel 13 API Kernel\n(Sanctum Auth · Role Middleware · Services)"]
    Laravel --> TiDB[("TiDB Cloud Serverless\nMySQL over TLS (Port 4000)")]
    Router --> TiDB
```

- **[`server.php`](server.php)** serves compiled React assets from `public/` and routes `/api/admin/*`, `/api/camp-admin/*`, `/api/volunteer/*`, `/api/assignments/*`, `/api/v1/*`, and SOS endpoints directly into Laravel (`public/index.php`).
- Role-based middleware (`EnsureAdminRole`, `EnsureCampAdminRole`) and `VolunteerVerificationService` enforce authorization, camp scoping, QR expiry/single-use rules, and rate limits server-side.

---

## 5. Installation & Setup

### Prerequisites
- PHP 8.4+ (`pdo`, `pdo_mysql`, `mbstring`, `curl`, `openssl`, `pdo_sqlite`)
- Composer 2.x
- Node.js 20+ & npm

### Steps
```bash
git clone https://github.com/spoorthisr-23/Disaster-Webapplication.git
cd Disaster-Webapplication

composer install
npm install
cp .env.example .env
php artisan key:generate
```

---

## 6. Database Configuration

Configure your MySQL / TiDB Cloud connection in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=gateway01.ap-northeast-1.prod.aws.tidbcloud.com
DB_PORT=4000
DB_DATABASE=test
DB_USERNAME=your-username.root
DB_PASSWORD=your-password
MYSQL_ATTR_SSL_CA=/path/to/config/cacert.pem
```

Run incremental migrations (and optional seeders for demo data):

```bash
php artisan migrate --seed
```

---

## 7. Important API Endpoints

Base URL: `https://webapp.wasmer.app/api` (or `http://127.0.0.1:8000/api` locally)

| Group | Method & Endpoint | Purpose |
| :--- | :--- | :--- |
| **Auth** | `POST /login`, `POST /logout`, `GET /me` | Web portal authentication & session profile |
| **Admin** | `GET /admin/overview`, `/admin/organizations*`, `/admin/users*`, `/admin/disasters*`, `/admin/sos-requests*`, `/admin/rescue-coordination*` | System-wide monitoring & dispatch (`auth:sanctum`, `admin`) |
| **Camp Admin** | `GET /camp-admin/overview`, `GET\|PUT /camp-admin/occupancy`, `POST /camp-admin/qr/generate`, `POST /camp-admin/verify`, `GET /camp-admin/attendance`, `POST /camp-admin/attendance/{id}/start-duty`, `POST /camp-admin/attendance/{id}/check-out`, `GET /camp-admin/map` | Assigned camp management, 60s dynamic QR, duty & SOS monitoring (`auth:sanctum`, `camp_admin`) |
| **Android Volunteer** | `POST /volunteer/login`, `POST /volunteer/register`, `POST /volunteer/camp-qr/preview`, `POST /volunteer/camp-qr/check-in`, `POST /volunteer/attendance/start-duty`, `POST /volunteer/attendance/check-out`, `GET /volunteer/attendance`, `POST /volunteer/pin/regenerate` | Mobile responder auth, Camp QR check-in & duty lifecycle (`auth:sanctum`) |
| **Citizen & v1** | `POST /emergency-alerts`, `GET /emergency-alerts/track/{trackingCode}`, `POST /offline-alerts/sync`, `GET /v1/disaster-events`, `GET /v1/shelters/nearby` | Citizen SOS, tracking, offline relay, and nearby shelters |

---

## 8. Running Locally

```powershell
# Build React frontend assets
npm run lint
npm run build

# Run PHPUnit test suite (isolated SQLite via phpunit.xml)
php artisan test

# Start the local server
php -S 127.0.0.1:8000 server.php
```

Open **[http://127.0.0.1:8000/login](http://127.0.0.1:8000/login)** to sign in:
- **System Admin:** `admin@disaster-relief.org` / `Admin@123`
- **Organization Coordinator:** `coordinator@redcross.org` / `Redcross@123`
- **Camp Admin:** `camp.head@disaster-relief.org` / `CampHead@123`

*(On Windows without PHP in PATH, run PHP using `& "C:\Users\Spoorthi S R\.config\herd-lite\bin\php.exe"`.)*

---

## 9. Deployment & CI/CD

Pushes to `main` automatically run [`.github/workflows/ci-cd.yml`](.github/workflows/ci-cd.yml):
1. **CI (`test`):** Sets up PHP 8.4, installs Composer dependencies, runs Laravel Pint checks, and executes `php artisan test`.
2. **CD (`deploy`):** Installs production Composer packages (`--no-dev`), builds Vite assets (`npm run build`), increments `wasmer.toml`, and deploys to Wasmer Edge (`https://webapp.wasmer.app`) using `wasmer deploy --non-interactive --no-wait`.
