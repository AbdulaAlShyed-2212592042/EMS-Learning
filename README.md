# 🎓 Education Management System (EMS)

<p align="center">
  <strong>A Unified Digital Platform for Educational Institutions in Bangladesh</strong>
</p>

<p align="center">
  <img src="assets/student-walking.gif" alt="Animated students walking to school" width="650" />
</p>

<p align="center">
  🎒 <em>Learning, growing, and moving toward a brighter future.</em>
</p>

---

## 📌 Overview

The **Education Management System (EMS)** is a comprehensive, multi-tenant education management platform designed specifically for educational institutions in Bangladesh.

EMS digitizes and simplifies institutional operations through a unified ecosystem covering student administration, academic management, employee records, attendance, examinations, financial operations, and institutional communication.

The platform is built around a scalable, service-oriented architecture consisting of:

- Responsive web application
- Laravel REST API
- PostgreSQL database
- Redis caching and queue infrastructure
- Flutter Android application
- Docker-based development and deployment environment

Designed with security, accessibility, and institutional scalability in mind, EMS supports **Bengali and English localization** and **Bangladeshi Taka (BDT)**.

| 🌐 Languages | 💳 Currency | 📱 Platforms |
|:---:|:---:|:---:|
| বাংলা · English | BDT (৳) | Web · Android |

## ✨ Core Modules

EMS brings academic, administrative, and institutional operations together in one integrated platform.

| 🎓 Academic Operations | 🏢 Institutional Operations |
|---|---|
| 🎓 **Student Management** — Student admission, enrollment, and profiles | 👨‍🏫 **Employee Management** — Teacher and staff administration |
| 📚 **Academic Records** — Academic progression, history, and reports | ⚙️ **Institution Settings** — Institutional configuration |
| 🕒 **Attendance** — Student and employee attendance | 📢 **Notice Board** — Notices and announcements |
| 📅 **Academic Calendar** — Institutional schedules and events | 🔐 **Roles & Permissions** — Role-based access control |
| 🏫 **Classroom** — Classroom management | 💳 **Finance** — Fees and financial management |
| 📝 **Examinations** — Examination management | 📖 **Library** — Library management |
| 📜 **Student Certificates** — Certificate management | 🚌 **Transport** — Transport management |
| | 🏠 **Hostel** — Hostel management |
| | 📦 **Inventory** — Institutional inventory |
| | ☁️ **Platform Administration** — Platform-level administration |

---

## 🖥️ Interface Preview

<p align="center">
  <strong>Bilingual Interface · 18 Sections · Responsive Web Application</strong>
</p>

Full-page screenshots captured on **December 11, 2026**.

- Resolution: 1440 × 1000
- Languages: Bengali and English
- Coverage: 18 interface sections

### 📊 Dashboard

**🇧🇩 বাংলা ইন্টারফেস — Bengali Dashboard**

<p align="center">
  <img src="screenshots/bengali/dashboard.png" alt="EMS Bengali Dashboard" width="100%" />
</p>

**🇬🇧 English Interface — English Dashboard**

<p align="center">
  <img src="screenshots/english/dashboard.png" alt="EMS English Dashboard" width="100%" />
</p>

### 🗂️ Explore All 18 Interface Sections

| # | Sector | 🇧🇩 Bengali | 🇬🇧 English |
|:---:|---|:---:|:---:|
| 01 | Dashboard | [View](screenshots/bengali/dashboard.png) | [View](screenshots/english/dashboard.png) |
| 02 | Student Management | [View](screenshots/bengali/student-management.png) | [View](screenshots/english/student-management.png) |
| 03 | Academic Records | [View](screenshots/bengali/academic-records.png) | [View](screenshots/english/academic-records.png) |
| 04 | Employee Management | [View](screenshots/bengali/employee-management.png) | [View](screenshots/english/employee-management.png) |
| 05 | Attendance | [View](screenshots/bengali/attendance.png) | [View](screenshots/english/attendance.png) |
| 06 | Academic Calendar | [View](screenshots/bengali/academic-calendar.png) | [View](screenshots/english/academic-calendar.png) |
| 07 | Institution Settings | [View](screenshots/bengali/institution-settings.png) | [View](screenshots/english/institution-settings.png) |
| 08 | Notice Board | [View](screenshots/bengali/notice-board.png) | [View](screenshots/english/notice-board.png) |
| 09 | Classroom | [View](screenshots/bengali/classroom.png) | [View](screenshots/english/classroom.png) |
| 10 | Examinations | [View](screenshots/bengali/examinations.png) | [View](screenshots/english/examinations.png) |
| 11 | Roles & Permissions | [View](screenshots/bengali/roles-permissions.png) | [View](screenshots/english/roles-permissions.png) |
| 12 | Finance | [View](screenshots/bengali/finance.png) | [View](screenshots/english/finance.png) |
| 13 | Library | [View](screenshots/bengali/library.png) | [View](screenshots/english/library.png) |
| 14 | Transport | [View](screenshots/bengali/transport.png) | [View](screenshots/english/transport.png) |
| 15 | Hostel | [View](screenshots/bengali/hostel.png) | [View](screenshots/english/hostel.png) |
| 16 | Platform Administration | [View](screenshots/bengali/platform-administration.png) | [View](screenshots/english/platform-administration.png) |
| 17 | Student Certificates | [View](screenshots/bengali/student-certificates.png) | [View](screenshots/english/student-certificates.png) |
| 18 | Inventory | [View](screenshots/bengali/inventory.png) | [View](screenshots/english/inventory.png) |

### 📸 Screenshot Information & Disclaimer

- Screenshots represent the implemented application interfaces.
- Both Bengali and English interfaces are included.
- Screenshots are provided for demonstration and documentation purposes.
- No real student personal information should be exposed in public screenshots.

[📂 Explore the Complete Screenshot Gallery](screenshots/)

---

## 🏗️ System Architecture

EMS follows a multi-layer architecture connecting web and mobile applications to a centralized backend and shared data infrastructure.

```mermaid
flowchart TB
    subgraph CLIENT["Client Applications"]
        WEB["Web Application<br/>React / Next.js"]
        MOBILE["Android Application<br/>Flutter"]
    end

    subgraph BACKEND["Backend Services"]
        API["Laravel REST API"]
        AUTH["Authentication & Authorization"]
        TENANT["Tenant Management"]
        QUEUE["Background Jobs & Queues"]
    end

    subgraph DATA["Data Infrastructure"]
        DB[("PostgreSQL")]
        REDIS[("Redis Cache")]
    end

    WEB --> API
    MOBILE --> API
    API --> AUTH
    API --> TENANT
    API --> DB
    API --> REDIS
    API --> QUEUE
    QUEUE --> REDIS
    QUEUE --> DB

    classDef client fill:#e8f2ff,stroke:#3282ce,color:#17365d
    classDef backend fill:#e8f7ef,stroke:#299764,color:#174c35
    classDef data fill:#fff3df,stroke:#d69b32,color:#704b10

    class WEB,MOBILE client
    class API,AUTH,TENANT,QUEUE backend
    class DB,REDIS data
```

### Architecture Highlights

- **Multi-tenancy:** Supports multiple educational institutions within a shared platform.
- **Centralized API:** Web and Android applications communicate through a Laravel REST API.
- **Persistent Storage:** PostgreSQL manages institutional and academic data.
- **Performance:** Redis supports caching and queue infrastructure.
- **Background Processing:** Queue workers handle asynchronous operations.
- **Containerization:** Docker Compose provides a consistent development environment.

## 🧰 Technology Stack

| Layer | Technology |
|---|---|
| Frontend | React / Next.js |
| Backend | Laravel / PHP |
| API | RESTful API |
| Database | PostgreSQL |
| Mobile | Flutter (Android) |
| Cache & Queues | Redis |
| Infrastructure | Docker Compose |
| Localization | Bengali & English |
| Currency | Bangladeshi Taka (BDT) |

---

## 🚀 Development Status

The EMS development milestones and listed acceptance requirements have been completed.

### Development Summary

| Development Area | Status |
|---|:---:|
| Core web and API foundation | ✅ Completed |
| Student progression and academic records | ✅ Completed |
| Fees & Payments implementation | ✅ Completed |
| Fees & Payments acceptance requirements | ✅ Completed |
| Bengali and English localization | ✅ Completed |
| API validation localization | ✅ Completed |
| Authenticated browser workflow verification | ✅ Completed |
| API and authorization verification | ✅ Completed |
| Flutter application implementation | ✅ Completed |
| Android APK build | ✅ Completed |
| Android APK verification | ✅ Completed |
| Docker-based services | ✅ Completed |
| PostgreSQL integration | ✅ Completed |
| Production deployment configuration | ✅ Completed |
| HTTPS configuration | ✅ Completed |

---

## 📚 Documentation

The following documents provide additional information about the project's architecture, implementation, requirements, and acceptance process.

| Document | Description |
|---|---|
| [Implementation Checklist](docs/implementation-checklist.md) | Requirements, progress, verification, and work log |
| [Project Proposal](docs/project-proposal.md) | Project scope, estimates, and cost inputs |
| [Product Roadmap](docs/product-roadmap.md) | Development sequence and milestones |
| [Architecture](docs/architecture.md) | System structure and security boundaries |
| [UI/UX Specification](docs/ui-ux-specification.md) | Roles, navigation, screens, and workflows |
| [Data Model](docs/data-model.md) | Physical schemas and conceptual entities |
| [API Documentation](docs/api-documentation.md) | Authentication, tenancy, and API contracts |
| [Acceptance Plan](docs/acceptance-plan.md) | Verification and acceptance criteria |
| [Screenshot Gallery](screenshots/) | Complete bilingual interface gallery |

---

## ⚙️ Getting Started

Follow the instructions below to run the EMS development environment locally.

### 📋 Prerequisites

- Docker Desktop / Docker Engine
- Git
- Environment configuration

> Native PHP, Node.js, and Flutter installations are not required for the existing Docker-based development workspace.

### 1. Clone the Repository

```bash
git clone <YOUR_REPOSITORY_URL>
cd <YOUR_PROJECT_DIRECTORY>
```

Replace the placeholders with your actual repository URL and project directory.

### 2. Configure Environment Variables

Copy the example environment file:

```bash
cp .env.example .env
```

Set a local-only `DB_PASSWORD` in your environment configuration.

**Important:** Keep credentials and secrets outside source control.

### 3. Start Docker Services

Make sure Docker Engine or Docker Desktop is running.

Execute:

```bash
docker compose up -d
```

### 4. Open the Application

After the services start, access the following local endpoints:

| Service | Address |
|---|---|
| Web Application | http://localhost:3000 |
| API Readiness | http://localhost:8000/api/v1/health/ready |

The web application's root page reports live API, PostgreSQL, and Redis readiness.

### 5. Run API Tests

Execute the API test suite:

```bash
docker compose exec -T api php artisan test
```

---

## 🗄️ Database Management

### Apply Database Migrations

```bash
docker compose exec -T api php artisan migrate --force
```

### Seed Built-in Permissions

```bash
docker compose exec -T api php artisan db:seed --force
```

### ⏰ Optional Scheduler

To run scheduled finance and subscription tasks:

```bash
docker compose --profile scheduler up -d scheduler
```

### 💾 Database Backup

Create a PostgreSQL backup:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/backup-postgres.ps1
```

### ♻️ Database Restore

Restore a backup into an isolated test database:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/restore-postgres.ps1 -BackupFile backups/ems-YYYYMMDD-HHmmss.dump -TargetDatabase ems_restore_test -Confirm
```

For onboarding, authentication, and authorization details, see the [API Documentation](docs/api-documentation.md).

---

## 🔐 Security & Development Principles

Security, data integrity, and institutional isolation are fundamental principles of EMS.

| Principle | Implementation Approach |
|---|---|
| 🏢 Tenant Isolation | Maintain strict separation of institutional data. |
| 🔐 Access Control | Enforce authentication and role-based authorization. |
| 🗄️ Data Integrity | Preserve database relationships and integrity constraints. |
| 📋 Auditability | Maintain appropriate records of sensitive operations. |
| 💳 Payment Safety | Never simulate successful payments or claim unimplemented payment functionality works. |
| 🔑 Secret Management | Keep credentials and payment secrets outside source control. |
| 🧪 Testing | Use synthetic data for automated tests. |
| 🌐 External Services | Keep providers configurable; do not purchase services or create external accounts without approval. |
| ✅ Verification | Run and document relevant tests after each development milestone. |
| 🔒 Deployment Security | Use HTTPS and appropriate production security configurations. |

---

## 📌 Project Notes

- The EMS development milestones and listed acceptance requirements have been completed.
- The root page provides infrastructure readiness information.
- Student admission and academic setup are available at `/students`.
- Student academic records are available at `/academic-records`.
- Teacher and employee management are available at `/employees`.
- Attendance marking and reports are available at `/attendance`.
- Bengali and English localization are supported across web interfaces and API validation.
- The Flutter Android application and APK build have been completed and verified.
- Production deployment and HTTPS configuration have been completed.
- The authoritative 12-page requirements PDF was reviewed separately. Requirement-level statuses are maintained in the implementation checklist.
- Original Lesson 01 and its learning roadmap are preserved separately under `lessons/`. They are not EMS modules and contain no real student data or backend.

---

## 📜 License & Copyright

**Copyright © 2026 Md Abdula Al Shyed. All rights reserved.**

This project is proprietary.

No permission is granted to reproduce, redistribute, modify, or commercially exploit this software without prior written authorization, except where expressly permitted by the copyright holder.

See [COPYRIGHT.md](COPYRIGHT.md) for details.

---

<p align="center">
  <strong>🎓 Education Management System</strong>
  <br/>
  <em>Empowering educational institutions through technology.</em>
  <br/><br/>
  © 2026 Md Abdula Al Shyed
</p>
