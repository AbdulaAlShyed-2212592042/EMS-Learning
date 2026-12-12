# 🎓 Education Management System (EMS)

<p align="center">
  <strong>A Unified Digital Platform for Educational Institutions in Bangladesh</strong>
</p>

<p align="center">
  <img src="assets/student-walking.gif" alt="Students walking to school" width="650" />
</p>

<p align="center">
  <em>🎒 Learning, growing, and moving toward a brighter future.</em>
</p>

<p align="center">
  <strong>Bilingual · Multi-Tenant · Web & Android · Docker-Based</strong>
</p>

---

## 📌 Overview

The **Education Management System (EMS)** is a comprehensive, multi-tenant education management platform designed specifically for educational institutions in Bangladesh.

The platform digitizes and simplifies institutional operations through a unified ecosystem covering student administration, academic management, employee records, attendance, examinations, financial operations, and institutional communication.

EMS incorporates a scalable architecture consisting of:

- Responsive web application.
- Laravel REST API.
- PostgreSQL database.
- Redis caching and queue infrastructure.
- Flutter Android application.
- Docker-based development and deployment environment.

Designed with security, accessibility, and institutional scalability in mind, EMS supports Bengali and English localization and Bangladeshi Taka (BDT).

### 🌐 Platform Information

| Language Support | Currency | Platforms |
|:---:|:---:|:---:|
| 🇧🇩 Bengali | BDT (৳) | 🌐 Web |
| 🇬🇧 English | Bangladeshi Taka | 📱 Android |

---

## 🏗️ System Overview Diagram

EMS follows a multi-layer architecture connecting users, client applications, backend services, institutional modules, and centralized data infrastructure.

The following diagram illustrates the complete EMS ecosystem and the relationships between its major components.

### 📊 Complete Platform Architecture

```mermaid
flowchart TB
    USERS["👥 PLATFORM USERS<br/>Students · Teachers · Staff · Administrators"]

    subgraph CLIENT["📱 APPLICATION LAYER"]
        direction LR
        WEB["🌐 Web Application<br/>React / Next.js"]
        MOBILE["📱 Android Application<br/>Flutter"]
    end

    subgraph CORE["⚙️ BACKEND & API LAYER"]
        direction TB
        API["Laravel REST API"]
        AUTH["🔐 Authentication & Authorization"]
        TENANT["🏢 Multi-Tenant Management"]
    end

    subgraph MODULES["✨ INSTITUTIONAL MANAGEMENT MODULES"]
        direction TB

        subgraph ACADEMIC["🎓 ACADEMIC OPERATIONS"]
            direction LR
            STUDENT["Student Management"]
            RECORDS["Academic Records"]
            ATTENDANCE["Attendance"]
            CALENDAR["Academic Calendar"]
            CLASSROOM["Classroom"]
            EXAMS["Examinations"]
            CERTIFICATES["Student Certificates"]
        end

        subgraph ADMIN["🏢 INSTITUTIONAL OPERATIONS"]
            direction LR
            EMPLOYEE["Employee Management"]
            SETTINGS["Institution Settings"]
            NOTICE["Notice Board"]
            ROLES["Roles & Permissions"]
            FINANCE["Finance & Payments"]
            LIBRARY["Library"]
            TRANSPORT["Transport"]
            HOSTEL["Hostel"]
            INVENTORY["Inventory"]
            PLATFORM["Platform Administration"]
        end
    end

    subgraph INFRA["🗄️ DATA & INFRASTRUCTURE"]
        direction LR
        DB[("PostgreSQL<br/>Database")]
        REDIS[("Redis<br/>Cache & Queues")]
        DOCKER["🐳 Docker<br/>Infrastructure"]
    end

    USERS --> WEB
    USERS --> MOBILE

    WEB --> API
    MOBILE --> API

    API --> AUTH
    API --> TENANT

    AUTH --> ACADEMIC
    AUTH --> ADMIN
    TENANT --> ACADEMIC
    TENANT --> ADMIN

    ACADEMIC --> DB
    ADMIN --> DB
    API --> REDIS

    API --> DOCKER
    DB --> DOCKER
    REDIS --> DOCKER

    classDef users fill:#e8f2ff,stroke:#3282ce,color:#17365d
    classDef apps fill:#e8f0ff,stroke:#5276bd,color:#233b69
    classDef backend fill:#e1f5e9,stroke:#299764,color:#174c35
    classDef modules fill:#f0ebff,stroke:#8870c9,color:#392b68
    classDef infrastructure fill:#fff2dc,stroke:#d69b32,color:#704b10

    class USERS users
    class WEB,MOBILE apps
    class API,AUTH,TENANT backend
    class STUDENT,RECORDS,ATTENDANCE,CALENDAR,CLASSROOM,EXAMS,CERTIFICATES,EMPLOYEE,SETTINGS,NOTICE,ROLES,FINANCE,LIBRARY,TRANSPORT,HOSTEL,INVENTORY,PLATFORM modules
    class DB,REDIS,DOCKER infrastructure
```

### 🔄 Architecture Components

| Layer | Technologies / Components | Responsibilities |
|---|---|---|
| User Layer | Students, Teachers, Staff, Administrators | Access institutional services |
| Application Layer | React, Next.js, Flutter | Web and Android interfaces |
| Backend Layer | Laravel REST API | Centralized business logic and API services |
| Security Layer | Authentication, Authorization, Multi-Tenancy | Secure access and institutional isolation |
| Academic Layer | Student, Academic Records, Attendance, Examinations | Academic operations |
| Administrative Layer | Employees, Finance, Library, Transport, Hostel, Inventory | Institutional administration |
| Data Layer | PostgreSQL, Redis | Persistent storage, caching, and queues |
| Infrastructure Layer | Docker Compose | Containerized development and deployment |

### 🧩 Architecture Highlights

- **Multi-Tenant Architecture:** Supports multiple educational institutions with institutional data isolation.
- **Centralized Backend:** Web and Android applications communicate through a unified Laravel REST API.
- **Modular Design:** Academic and administrative functions are organized into dedicated modules.
- **Bilingual Experience:** Supports Bengali and English across web interfaces and API validation.
- **Data Management:** PostgreSQL provides persistent storage, while Redis supports caching and queues.
- **Containerized Infrastructure:** Docker Compose provides a consistent development and deployment environment.
- **Security:** Authentication, role-based authorization, and tenant isolation protect institutional operations.

---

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
| 📜 **Student Certificates** — Student certificate management | 🚌 **Transport** — Transport management |
| | 🏠 **Hostel** — Hostel management |
| | 📦 **Inventory** — Institutional inventory |
| | ☁️ **Platform Administration** — Platform-level administration |

---

## 🖥️ Interface Preview

<p align="center">
  <strong>Bilingual Interface · 18 Sections</strong>
</p>

Full-page screenshots captured on **December 11, 2026**.

| Screenshot Information | Details |
|---|---|
| Resolution | 1440 × 1000 |
| Bengali Interface | 🇧🇩 Supported |
| English Interface | 🇬🇧 Supported |
| Total Interface Sections | 18 |
| Capture Type | Full-page screenshots |

### 📊 Dashboard

**🇧🇩 বাংলা ইন্টারফেস — Bengali Dashboard**

<p align="center">
  <img src="screenshots/bengali/dashboard.png" alt="EMS Bengali Dashboard" width="100%" />
</p>

**🇬🇧 English Interface — Dashboard**

<p align="center">
  <img src="screenshots/english/dashboard.png" alt="EMS English Dashboard" width="100%" />
</p>

### 🗂️ Explore All 18 Interface Sections

| # | Sector | Bengali Interface | English Interface |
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

The screenshot gallery provides a visual representation of the EMS web application.

- Screenshots cover all 18 interface sections.
- Both Bengali and English interfaces are included.
- Full-page captures are provided for documentation and demonstration purposes.
- Screenshots should use synthetic or appropriately anonymized data.

**[📂 Explore the Complete Screenshot Gallery](screenshots/)**

---

## 🧰 Technology Stack

EMS combines modern web technologies, backend services, database infrastructure, and mobile development tools.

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

### 📊 Development Summary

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
| Implementation Checklist | Requirements, progress, verification, and work log |
| Project Proposal | Project scope, estimates, and cost inputs |
| Product Roadmap | Development sequence and milestones |
| Architecture | System structure and security boundaries |
| UI/UX Specification | Roles, navigation, screens, and workflows |
| Data Model | Physical schemas and conceptual entities |
| API Documentation | Authentication, tenancy, and API contracts |
| Acceptance Plan | Verification and acceptance criteria |
| Screenshot Gallery | Complete interface gallery |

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

> **Security:** Keep credentials and secrets outside source control.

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

For onboarding, authentication, and authorization details, see the API Documentation.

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
  Empowering educational institutions through technology.
  <br/><br/>
  <sub>Designed and developed by Md Abdula Al Shyed · © 2026</sub>
</p>
