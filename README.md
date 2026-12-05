# Education Management System (EMS)

This repository is the source workspace for a multi-tenant Education Management System for schools, colleges, and madrasas in Bangladesh. The target product includes a responsive web application, Laravel REST API, Flutter Android application, PostgreSQL, Redis, Docker-based development, Bengali and English localization, and BDT support.

## Project status

**Implementation is in progress.** The repository contains tenant-scoped authentication, academic structure, student admission/lifecycle, teacher/employee management, and attendance modules. Student progression and academic-record code, migration 18, and an academic-records web workspace have been added but are **not yet verified**. The previously recorded baseline of 43 Laravel tests / 674 assertions and applied migrations 1–17 is historical; it does not cover these changes. At the current inspection, Docker Engine is unavailable and PHP/Node are not installed locally, so the new migration and checks have not been run.

- [Implementation checklist](docs/IMPLEMENTATION_CHECKLIST.md) — requirement-level status, assumptions, blockers, milestones, and work log.
- [Authentication, tenant, academic, student, employee, and attendance API](docs/API_AUTH_TENANCY.md) — implemented endpoint contract, setup, and authorization behavior.
- [Student academic records](http://localhost:3000/academic-records) — progression, enrollment lifecycle, previous-school records, scholarships, ID cards, and reports (authenticated workflow not yet verified).
- [Product roadmap](ROADMAP.md) — implementation sequence.
- [Project proposal](docs/PROJECT_PROPOSAL.md) — scope, effort estimate, and cost inputs.
- [Architecture](docs/ARCHITECTURE.md) — proposed system structure and security boundaries.
- [UI/UX specification](docs/UI_UX_SPEC.md) — roles, navigation, screens, and workflows.
- [Data model](docs/DATA_MODEL.md) — implemented physical schemas, conceptual entities, and integrity requirements.
- [Acceptance plan](docs/ACCEPTANCE_PLAN.md) — proposed verification gates.
- The authoritative 12-page requirements PDF was reviewed from the supplied copy in Downloads; it is not copied into this repository. Requirement statuses are recorded in the implementation checklist.

## Technology baseline

- Web: React / Next.js
- API: Laravel / PHP REST API
- Database: PostgreSQL
- Mobile: Flutter for Android
- Cache and queues: Redis
- Local infrastructure: Docker Compose

The Docker Compose configuration and containerized toolchains are present. Docker Engine was not reachable during the latest verification attempt; Node.js/npm, PHP/Composer, and Flutter are not installed locally. Composer, npm, and Flutter dependency lockfiles are present.

## Start the foundation

1. Copy `.env.example` to `.env` and set a local-only `DB_PASSWORD`.
2. Start Docker Engine / Docker Desktop.
3. Start the existing services with `docker compose up -d`. Build images only when intentionally changing their Dockerfiles or build dependencies.
4. Open `http://localhost:3000`; the page reports live API, PostgreSQL, and Redis readiness. The direct readiness endpoint is `http://localhost:8000/api/v1/health/ready`.
5. Run API tests with `docker compose exec -T api php artisan test`.

The API schema is additive. Apply it with `docker compose exec -T api php artisan migrate --force`, then seed built-in permissions with `docker compose exec -T api php artisan db:seed --force`. See the authentication and tenant API guide for onboarding and access flows.

The root page remains an infrastructure readiness view; student admission and academic setup are at `http://localhost:3000/students`, student academic records at `http://localhost:3000/academic-records`, teacher/employee management at `http://localhost:3000/employees`, and attendance marking/reports at `http://localhost:3000/attendance`. Authenticated browser workflows have not been verified. The Flutter app remains a readiness scaffold, HTTPS deployment is not configured, and the Android APK build is not verified. Do not expose this development configuration to the internet.

## Existing learning material

The original [Lesson 01](lessons/lesson-01/README.md) and its [learning roadmap](lessons/LEARNING_ROADMAP.md) are preserved as separate material. They are not EMS modules and contain no real student data or backend.

## Development rules

- Keep secrets and payment credentials out of source control.
- Do not simulate a successful payment or claim an unimplemented feature works.
- Keep external providers configurable; do not purchase services or create external accounts without approval.
- Use synthetic data in automated tests, not as a substitute for functional product features.
- Run and document relevant tests after each milestone.
- Preserve tenant isolation, authorization, and audit invariants in every module.
