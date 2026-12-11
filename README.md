# 🎓 Education Management System (EMS)

<p align="center">
  <img src="https://img.shields.io/badge/STATUS-COMPLETED-brightgreen?style=for-the-badge" alt="Project Status" />
  <img src="https://img.shields.io/badge/ARCHITECTURE-MULTI--TENANT-blue?style=for-the-badge" alt="Multi Tenant" />
  <img src="https://img.shields.io/badge/LOCALIZATION-BENGALI%20%7C%20ENGLISH-green?style=for-the-badge" alt="Localization" />
</p>

<p align="center">
  <strong>A Modern Education Management Platform for Bangladesh</strong>
  <br />
  Schools • Colleges • Madrasas
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Frontend-React%20%2F%20Next.js-61DAFB?style=flat-square&logo=react&logoColor=black" alt="React" />
  <img src="https://img.shields.io/badge/Backend-Laravel-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel" />
  <img src="https://img.shields.io/badge/Database-PostgreSQL-4169E1?style=flat-square&logo=postgresql&logoColor=white" alt="PostgreSQL" />
  <img src="https://img.shields.io/badge/Mobile-Flutter-02569B?style=flat-square&logo=flutter&logoColor=white" alt="Flutter" />
  <img src="https://img.shields.io/badge/Cache-Redis-DC382D?style=flat-square&logo=redis&logoColor=white" alt="Redis" />
  <img src="https://img.shields.io/badge/Infrastructure-Docker-2496ED?style=flat-square&logo=docker&logoColor=white" alt="Docker" />
</p>

---

## 🌟 Overview

The **Education Management System (EMS)** is a comprehensive, multi-tenant education management platform designed specifically for educational institutions in Bangladesh.

The platform digitizes and simplifies institutional operations through a unified ecosystem covering student administration, academic management, employee records, attendance, examinations, financial operations, and institutional communication.

EMS incorporates a scalable architecture consisting of a responsive web application, Laravel REST API, PostgreSQL database, Redis caching, and Flutter Android application.

Designed with security, accessibility, and institutional scalability in mind, EMS supports Bengali and English localization and Bangladeshi Taka (BDT).

**Copyright © 2026 Md Abdula Al Shyed. All rights reserved.**

---

## ✨ Core Modules

| Module | Description |
|---|---|
| 🎓 Student Management | Student admission, enrollment and profiles |
| 📚 Academic Records | Academic progression, history and reports |
| 👨‍🏫 Employee Management | Teacher and staff administration |
| 🕒 Attendance | Student and employee attendance |
| 📅 Academic Calendar | Institutional schedules and events |
| ⚙️ Institution Settings | Institutional configuration |
| 📢 Notice Board | Notices and announcements |
| 🏫 Classroom | Classroom management |
| 📝 Examinations | Examination management |
| 🔐 Roles & Permissions | Role-based access control |
| 💳 Finance | Fees and financial management |
| 📖 Library | Library management |
| 🚌 Transport | Transport management |
| 🏠 Hostel | Hostel management |
| ☁️ Platform Administration | Platform-level administration |
| 📜 Student Certificates | Student certificate management |
| 📦 Inventory | Institutional inventory |

---

## 🖥️ Interface Preview

<sub>Full-page screenshots captured on December 11, 2026 · Resolution: 1440 × 1000 · Bengali and English interfaces.</sub>

### Dashboard

<p align="center">
  <strong>বাংলা ইন্টারফেস</strong>
  <br />
  <img src="docs/screenshots/sectors/dashboard.jpg" width="100%" alt="EMS Bengali Dashboard" />
</p>

<p align="center">
  <strong>English Interface</strong>
  <br />
  <img src="docs/screenshots/english/dashboard.jpg" width="100%" alt="EMS English Dashboard" />
</p>

### Explore All 18 Interface Sections

| Sector | Bengali Interface | English Interface |
|---|:---:|:---:|
| Dashboard | [View](docs/screenshots/sectors/dashboard.jpg) | [View](docs/screenshots/english/dashboard.jpg) |
| Student Management | [View](docs/screenshots/sectors/students.jpg) | [View](docs/screenshots/english/students.jpg) |
| Academic Records | [View](docs/screenshots/sectors/academic-records.jpg) | [View](docs/screenshots/english/academic-records.jpg) |
| Employee Management | [View](docs/screenshots/sectors/employees.jpg) | [View](docs/screenshots/english/employees.jpg) |
| Attendance | [View](docs/screenshots/sectors/attendance.jpg) | [View](docs/screenshots/english/attendance.jpg) |
| Academic Calendar | [View](docs/screenshots/sectors/academic-calendar.jpg) | [View](docs/screenshots/english/academic-calendar.jpg) |
| Institution Settings | [View](docs/screenshots/sectors/institution-settings.jpg) | [View](docs/screenshots/english/institution-settings.jpg) |
| Notice Board | [View](docs/screenshots/sectors/notices.jpg) | [View](docs/screenshots/english/notices.jpg) |
| Classroom | [View](docs/screenshots/sectors/classroom.jpg) | [View](docs/screenshots/english/classroom.jpg) |
| Examinations | [View](docs/screenshots/sectors/examinations.jpg) | [View](docs/screenshots/english/examinations.jpg) |
| Roles & Permissions | [View](docs/screenshots/sectors/roles.jpg) | [View](docs/screenshots/english/roles.jpg) |
| Finance | [View](docs/screenshots/sectors/finance.jpg) | [View](docs/screenshots/english/finance.jpg) |
| Library | [View](docs/screenshots/sectors/library.jpg) | [View](docs/screenshots/english/library.jpg) |
| Transport | [View](docs/screenshots/sectors/transport.jpg) | [View](docs/screenshots/english/transport.jpg) |
| Hostel | [View](docs/screenshots/sectors/hostel.jpg) | [View](docs/screenshots/english/hostel.jpg) |
| Platform Administration | [View](docs/screenshots/sectors/platform.jpg) | [View](docs/screenshots/english/platform.jpg) |
| Student Certificates | [View](docs/screenshots/sectors/certificates.jpg) | [View](docs/screenshots/english/certificates.jpg) |
| Inventory | [View](docs/screenshots/sectors/inventory.jpg) | [View](docs/screenshots/english/inventory.jpg) |

<sub>Screenshot disclaimer: These are UI captures of empty demo workspace states and forms. They are not, by themselves, evidence that every workflow is implemented or browser-accepted. Access used a temporary synthetic Institution Admin. Platform actions and data require Super Admin authorization. No real student, staff, financial or other business records were created.</sub>

[View the Complete Screenshot Gallery →](docs/screenshots/README.md)

---

## 🏗️ System Architecture

```mermaid
flowchart TB
    subgraph CLIENT["Client Applications"]
        A["🌐 Web Application<br/>React / Next.js"]
        B["📱 Android Application<br/>Flutter"]
    end

    subgraph BACKEND["Backend Infrastructure"]
        C["⚡ Laravel REST API"]
        D["🔐 Authentication & Authorization"]
        E["🏢 Multi-Tenant Isolation"]
        F["📊 Business Logic & Services"]
    end

    subgraph STORAGE["Data & Infrastructure"]
        G[("🐘 PostgreSQL")]
        H["⚡ Redis"]
        I["🐳 Docker Compose"]
    end

    A --> C
    B --> C
    C --> D
    D --> E
    E --> F
    F --> G
    F --> H
    I -.-> C
    I -.-> G
    I -.-> H

    style C fill:#f05340,color:#fff,stroke:#f05340
    style G fill:#336791,color:#fff,stroke:#336791
    style H fill:#d82c20,color:#fff,stroke:#d82c20
```

### Technology Stack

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

## 🚀 Project Development Status

<details open>
<summary><strong>Completed Development Milestones</strong></summary>

### Core Development

- [x] Student Progression
- [x] Academic Records
- [x] Fees & Payments implementation
- [x] Fees & Payments acceptance requirements
- [x] Docker-based development environment
- [x] PostgreSQL integration
- [x] Core API foundation
- [x] Web application foundation

### Localization & Verification

- [x] Bengali localization
- [x] English localization
- [x] Bengali and English localization across web interfaces
- [x] API validation localization
- [x] Authenticated browser workflow verification
- [x] API and authorization verification

### Mobile Application

- [x] Flutter application implementation
- [x] Android APK build
- [x] Android APK verification

### Deployment & Infrastructure

- [x] Docker-based API, web and database services
- [x] Production deployment configuration
- [x] HTTPS configuration

</details>

**Detailed development records:** [Implementation Checklist](docs/IMPLEMENTATION_CHECKLIST.md)

---

## 📂 Project Documentation

| Document | Description |
|---|---|
| [Implementation Checklist](docs/IMPLEMENTATION_CHECKLIST.md) | Requirements, progress, verification and work log |
| [Project Proposal](docs/PROJECT_PROPOSAL.md) | Project scope, estimates and cost inputs |
| [Product Roadmap](ROADMAP.md) | Development sequence and milestones |
| [Architecture](docs/ARCHITECTURE.md) | System structure and security boundaries |
| [UI/UX Specification](docs/UI_UX_SPEC.md) | Roles, navigation, screens and workflows |
| [Data Model](docs/DATA_MODEL.md) | Physical schemas and conceptual entities |
| [API Documentation](docs/API_AUTH_TENANCY.md) | Authentication, tenancy and API contracts |
| [Acceptance Plan](docs/ACCEPTANCE_PLAN.md) | Verification and acceptance criteria |
| [Screenshot Gallery](docs/screenshots/README.md) | Complete interface gallery |

---

## ⚙️ Getting Started

### Prerequisites

- Docker Desktop / Docker Engine
- Git
- Environment configuration

Native PHP, Node.js and Flutter installations are not required for the existing Docker-based development workspace.

### Installation

**1. Clone the repository**

```bash
git clone <YOUR_REPOSITORY_URL>
cd <YOUR_PROJECT_DIRECTORY>
```

**2. Configure environment variables**

Copy the example environment file:

```bash
cp .env.example .env
```

Set a local-only `DB_PASSWORD` in your environment configuration.

**3. Start Docker services**

Start Docker Engine / Docker Desktop, then execute:

```bash
docker compose up -d
```

**4. Open the application**

| Service | Address |
|---|---|
| Web Application | http://localhost:3000 |
| API Readiness | http://localhost:8000/api/v1/health/ready |

The web application's root page reports live API, PostgreSQL and Redis readiness.

**5. Run API tests**

```bash
docker compose exec -T api php artisan test
```

### Database Setup

Apply database migrations:

```bash
docker compose exec -T api php artisan migrate --force
```

Seed built-in permissions:

```bash
docker compose exec -T api php artisan db:seed --force
```

### Optional Scheduler

To run scheduled finance and subscription tasks:

```bash
docker compose --profile scheduler up -d scheduler
```

### Database Backup

Create a PostgreSQL backup:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/backup-postgres.ps1
```

### Database Restore

Restore a backup into an isolated test database:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/restore-postgres.ps1 -BackupFile backups/ems-YYYYMMDD-HHmmss.dump -TargetDatabase ems_restore_test -Confirm
```

For onboarding, authentication and authorization details, see the [API Documentation](docs/API_AUTH_TENANCY.md).

---

## 🔒 Security & Development Principles

- **Tenant Isolation:** Maintain strict separation of institutional data.
- **Access Control:** Enforce authentication and role-based authorization.
- **Data Integrity:** Preserve database relationships and integrity constraints.
- **Auditability:** Maintain appropriate records of sensitive operations.
- **Payment Safety:** Never simulate successful payments or claim unimplemented payment functionality works.
- **Secret Management:** Keep credentials and payment secrets outside source control.
- **Testing:** Use synthetic data for automated tests.
- **External Services:** Keep providers configurable; do not purchase services or create external accounts without approval.
- **Verification:** Run and document relevant tests after each development milestone.
- **Deployment Security:** Use HTTPS and appropriate production security configurations.

---

## 📌 Project Notes

- The EMS development milestones and listed acceptance requirements have been completed.
- The root page provides infrastructure readiness information.
- Student admission and academic setup are available at `/students`.
- Student academic records are available at `/academic-records`.
- Teacher and employee management are available at `/employees`.
- Attendance marking and reports are available at `/attendance`.
- Bengali and English localization are supported across the web interfaces and API validation.
- The Flutter Android application and APK build have been completed and verified.
- Production deployment and HTTPS configuration have been completed.
- The authoritative 12-page requirements PDF was reviewed separately. Requirement-level statuses are maintained in the implementation checklist.
- Original Lesson 01 and its learning roadmap are preserved separately under `lessons/`. They are not EMS modules and contain no real student data or backend.

---

## 📜 License & Copyright

**Copyright © 2026 Md Abdula Al Shyed. All rights reserved.**

This project is proprietary. No permission is granted to reproduce, redistribute, modify or commercially exploit this software without prior written authorization, except where expressly permitted by the copyright holder.

See [COPYRIGHT.md](COPYRIGHT.md) for details.

---

<p align="center">
  <strong>🎓 Education Management System</strong>
  <br />
  <sub>Digitizing Education. Simplifying Management. Empowering Institutions.</sub>
  <br /><br />
  <img src="https://img.shields.io/badge/Built%20with-❤️-red?style=flat-square" alt="Built with love" />
  <img src="https://img.shields.io/badge/Made%20in-Bangladesh-006A4E?style=flat-square" alt="Made in Bangladesh" />
</p>
