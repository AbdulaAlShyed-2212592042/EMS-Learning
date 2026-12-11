# EMS Implementation Checklist

**Status:** Student Progression and Academic Records remains fully verified. Fees & Payments is implemented through additive migrations 19–20. Accounts and the general finance ledger are implemented in additive migration 26 with tenant-scoped accounts, balanced immutable postings, transfers, reversals, reports, CSV export, and a connected `/finance` ledger workspace. Library migration 27 adds tenant-scoped catalog, cards, issues, returns, and fines. Section 13 transport slice is implemented in additive migration 28. Section 16 certificates and Section 14 hostel are implemented in migrations 29 and 31. Migration 32 implements the initial SaaS operations slice: subscription plans, institution entitlements, grace/read-only enforcement, usage summaries, support tickets/messages, Super Admin APIs, and a `/platform` workspace. Focused subscription/support tests pass 2 tests / 17 assertions; web typecheck and production build pass. Live payment billing, automated renewals, browser acceptance, and Android remain incomplete.
**Requirements source:** `EMS_Project_Requirement_Document.pdf`, 12 pages. The complete document was reviewed from the supplied copy in Downloads; it is not copied into this repository.  
**Scope:** Full web and Android EMS using the owner-required stack  
**Rule:** A requirement is not complete until implementation exists and its acceptance evidence is recorded.

## 1. Workspace inspection

- [x] Read the entire original requirements PDF (12 pages), all existing planning documents, and inventory the current workspace without deleting existing lesson material.
- [x] Verify Docker Engine and Compose; PostgreSQL, Redis, Laravel API, and Next.js are running.
- [x] Confirm Git is installed and initialize the workspace repository; no commit has been created.
- [x] Confirm local Node.js, npm, PHP, Composer, and Flutter are unavailable.
- [x] Initialize the project Git repository; initial commit intentionally not created.
- [x] Verify API/web container builds and containerized Node, PHP, Composer, and Flutter tooling.
- [x] Generate Composer/npm/pub dependency lockfiles using the containerized toolchains.
- [ ] Complete an Android APK build. **Blocked/unverified:** the documented build restores Flutter dependencies and persists Gradle/pub caches, but the current container has no Android NDK (`27.0.12077973`). Android SDK manifest downloads return connection refused, so the NDK cannot currently be installed. APK output is not verified; Flutter analysis/widget tests pass.

### Existing work preserved

- `lessons/lesson-01/` remains an independent HTML/CSS/JavaScript learning sample.
- The former learning roadmap is preserved at `lessons/LEARNING_ROADMAP.md`.
- Existing proposal, architecture, UI/UX, conceptual data model, and acceptance documents remain available and are being revised to match the full-stack scope.

## 2. Baseline architecture decisions

| Area | Baseline |
|---|---|
| Repository | Monorepo: `apps/web`, `apps/api`, `apps/mobile`, `infra`, `docs` |
| Web | React / Next.js with TypeScript |
| API | Laravel / PHP modular monolith, REST API |
| Database | PostgreSQL |
| Cache / queues | Redis |
| Mobile | Flutter Android client using the same versioned REST API |
| Local development | Docker Compose; no requirement for native toolchain installation |
| Tenant model | Institution-owned records carry tenant ownership; active tenant comes from authenticated membership, not an arbitrary request parameter |
| Authorization | Server-side RBAC and policy checks on every API operation; UI visibility is not an authorization control |
| Tenant defense | Tenant-scoped application queries, tenant-aware unique/foreign-key constraints where supported, and cross-tenant denial tests; evaluate PostgreSQL RLS during detailed schema review |
| Authentication | Laravel Sanctum-compatible browser and mobile flows; browser credentials must use secure HTTP-only cookies, mobile credentials must use protected platform storage |
| Audit | Append-only audit events for sensitive operations; financial correction uses reversals/adjustments, not destructive edits |
| Integrations | Provider adapters and environment configuration; no external account creation, purchases, or simulated successful payments |
| Test data | Synthetic fixtures only in tests; no production-like fake records seeded as functioning business data |
| Localization | Bengali (`bn`) and English (`en`); BDT and configurable date presentation |

These are implementation baselines, not substitutes for the detailed data-model review required before business modules are built.

## 3. Unresolved decisions and blockers

### External business decisions (must remain configurable)

- Payment gateway and settlement/reconciliation rules.
- SMS, email, push, WhatsApp, QR, and biometric providers and their credentials/costs.
- Hosting provider/region, production secrets management, domain, monitoring, and data residency.
- Subscription prices, trial length, grace periods, billing and refund policy.
- Data migration formats, retention/closure policy, support access, and recovery objectives.
- Institution-specific grading, promotion, fee allocation, receipt numbering, and date rules.
- Bengali translations and legal/privacy review by qualified stakeholders.
- Commercial BDT budget, delivery staffing, and target release dates; do not invent values.

### Open decisions and external blockers

- Local Node/npm, PHP/Composer, and Flutter are absent; Dockerized toolchains are available.
- The product document requires approval of UI/UX, architecture, ER design, timeline, cost, and delivery milestones before formal development acceptance. No budget or dates are invented here.
- Payment/SMS/email/push/storage/hosting providers and sandbox credentials remain unselected; live integrations cannot be verified.
- Subscription prices, trial/grace rules, privacy/retention, migration, grading/promotion, recovery objectives, and Android distribution/signing need stakeholder decisions.
- Real external payment/notification delivery cannot be verified until providers and sandbox credentials are supplied. Implement safe adapters and leave live-provider acceptance blocked.

## 4. Requirement-by-requirement implementation status

Status labels are evidence-based: **Implemented and verified**, **Implemented but unverified**, **Not implemented**, or **Blocked**. A scaffold, plan, or visible screen is not functional acceptance evidence.

### 0. Runnable foundation

| Requirement | Status / evidence |
|---|---|
| Docker Compose, PostgreSQL, Redis, Laravel API, Next.js | **Implemented and verified** — services run; PostgreSQL/Redis/API healthchecks are healthy; API readiness JSON reports both dependencies; web returned HTTP 200. |
| API dependency readiness and failure response | **Implemented and verified** — 2 Laravel tests, 10 assertions, including a failed dependency without leaking its exception. |
| Next.js compile, production build, and TypeScript check | **Implemented and verified** — build completed cleanly after forcing request-time readiness rendering; `tsc --noEmit` passed. |
| Flutter API readiness client/widget test and Android project files | **Implemented and verified** — `flutter analyze` and 1 widget test passed. |
| Android debug APK build | **Blocked** — Android NDK `27.0.12077973` is missing, and SDK manifest downloads return connection refused. APK not verified. |
| Environment template, ignore rules, Git initialization, Composer/npm/pub lockfiles | **Implemented and verified** — `.env` ignored; lockfiles present; Git repository initialized, no commit. |

### 1. Project overview and tenancy

| Requirement | Status |
|---|---|
| SaaS for Bangladesh schools, colleges, and madrasas | **Partially implemented** — tenant onboarding, membership, institution configuration, and multiple academic modules exist; full school/college/madrasa-specific workflows and production SaaS operations remain incomplete. |
| Institution-specific dashboard, branding, settings, and business data | **Partially implemented** — tenant `/institution/dashboard` aggregates live student, employee, member, attendance, published-result, notice, outstanding-fee, and recent-payment counts. Private institution logo upload/retrieval is implemented with PNG/JPEG/WebP validation and audit history; fully role-specific dashboard views remain incomplete. |
| Tenant-scoped institution profile and member reads/updates | **Implemented and verified** — active membership required; profile updates are permission-checked; tests cover tenant boundary and teacher denial. |
| Cross-institution access across all product modules, search, export, and downloads | **Partially implemented and API-tested** — tenant-scoped endpoints and cross-tenant denials exist across implemented modules; authenticated browser verification and complete coverage of every search/export/download path remain outstanding. |
| Capacity for thousands of students, staff, and administrators; add modules without a rewrite | **Not implemented** |

### 2. Administration and institution management

| Requirement | Status |
|---|---|
| Admin dashboard and counts/attendance/income/expense/dues/results/recent-payment/notices metrics | **Partially implemented and API-tested** — the tenant dashboard shows live student/employee/member counts, attendance, published results, notices, outstanding fees, and recent payments. Income/expense summaries and role-specific dashboard views remain incomplete. |
| Institution name, address, and contact profile API | **Implemented and verified** — authenticated tenant GET/PATCH endpoints and permission checks; private institution logo upload/retrieval is also implemented. |
| Academic session create/list/update/status | **Implemented and verified at API level** — sessions belong to a same-tenant academic year; date/status updates, invalid dates, audit events, tenant scope, and aggregate reads are covered by feature tests. The connected web forms type-check/build; authenticated browser use remains unverified. |
| Classes, configurable class levels, sections, groups, shifts, status and capacity | **Implemented and verified at API level** — tenant-owned level backfill, class-level linking, section/class consistency, active/inactive lifecycle updates, capacities, tenant scope, and audit events are covered by tests. Authenticated browser use remains unverified; hard deletion is not exposed. |
| Institution departments and subject catalog | **Implemented and verified at API level** — tenant-unique codes, bilingual names, subject classification, optional department/credit hours, tenant-scoped reads/writes, duplicate rejection, permission denial, and audit events are tested. |
| Class/session/section subject offerings and dated class-teacher and subject-teacher assignments | **Implemented and verified at API level** — offerings and assignments validate active same-tenant academic records, preserve ended history, and use normalized subject references for new teacher assignments. Feature tests cover tenant isolation, validation, and permissions. |
| Academic setup web forms for years, levels, sessions, classes, sections, groups, shifts, subjects, offerings, and teacher assignments | **Implemented but unverified end-to-end** — connected to Laravel APIs and covered by frontend typecheck/production build; no authenticated browser workflow has been executed. |
| Branches, academic calendar, and holidays | **Implemented and API-verified** — migration 34 adds tenant-scoped branch and academic-calendar records with case-insensitive names, composite tenant foreign keys, date/status constraints, audit events, API routes, and a connected `/academic-calendar` workspace. Focused tenant test passes; authenticated browser acceptance remains pending. |
| Institution settings and user management | **Implemented in part** — migration 36 adds tenant locale, date format, timezone, BDT currency and receipt-footer settings with audited API updates and `/institution-settings`; user management is implemented through membership/role APIs, while organization-level operational settings remain partial. |
| Role and permission management | **Implemented and API-tested** — tenant-scoped custom role create/update/delete, permission listing, built-in-role protection, and membership role assignment. Authenticated browser acceptance remains pending. |

#### Academic structure management

| Requirement | Status / evidence |
|---|---|
| Institution-specific academic years and sessions | **Implemented and verified at API level** — tenant-scoped CRUD/search, session-to-year integrity, lifecycle statuses, migration backfill for existing sessions, and enrollment-by-year reporting are covered by tests. |
| Classes/class levels; sections, groups, and shifts | **Implemented and verified at API level** — configurable rather than hard-coded for school, college, or madrasa; updates preserve related records and inactive placements are rejected. |
| Subjects and class/section offerings | **Implemented and verified at API level** — tenant-owned catalog and class/session/optional-section offerings validate references and retain replaced offering history. |
| Student enrollment by academic year/session, class, and section | **Implemented and verified at API level** — enrollment references a session linked to a year; tenant and class/section consistency, inactive placement denial, and year/session/class enrollment summaries are tested. |
| Teacher assignment to offered subjects, classes, and sections | **Implemented and verified at API level** — assignment validation requires an active same-tenant teacher and a valid active offering; subject reference is normalized and tenant-constrained. |
| Active/inactive lifecycle, search, filters, pagination, and useful report | **Implemented and verified at API level** — searchable/paginated year, level, session, class, department, and subject endpoints plus enrollment summary; safe deactivation blocks new assignments/enrollment. |
| Academic management screens connected to REST APIs | **Implemented but unverified end-to-end** — screens are integrated into `/students` and `/employees`, behind the authenticated same-origin API proxy. Browser acceptance with an authenticated account is still outstanding. |

### 3. Student management

| Requirement | Status |
|---|---|
| Student admission/registration API and connected web workflow | **Verified end-to-end for tested admin flows** — an authenticated Institution B administrator submitted and approved a student admission in the isolated browser environment; the student and active enrollment appeared in the UI. |
| Student profile, institution-unique student ID, personal information, and photo | **Implemented and verified** — profile APIs, generated/supplied unique IDs, private photo validation/storage, and photo authorization are covered by tests. The minimized-data ID-card view includes the tenant's uploaded institution logo, configurable theme/footer, and landscape/portrait layouts; authenticated browser verification remains incomplete. |
| Guardian records, relationships, and profile display | **Implemented and verified** — admission can link validated guardians; profiles return the relationship; API workflow tests cover guardian data. Guardian editing, account linking, and multiple guardian entry in the UI are not implemented. |
| Academic session/class/section/group/shift assignment and contextual roll uniqueness | **Implemented and verified** — tenant-scoped assignment validation, section/class consistency, unique roll context, and cross-tenant session denial are tested. |
| Admission document upload, private storage, and authorized retrieval | **Verified for tested flows** — PDF/JPEG/PNG validation and private tenant-scoped storage are covered by API tests. Authorized downloads passed through the authenticated proxy; Student-role and cross-tenant document listing/download requests were denied without returning document data. |
| Admission approval/rejection, intra-institution transfer, withdrawal, readmission, and status history | **Verified for tested flows** — authenticated browser checks passed for section/class transfer, withdrawal/readmission, and preserved enrollment/status history. Cross-tenant promotion/transfer/withdrawal/readmission probes were denied without changing the target student. |
| Cross-institution student transfer with consent attestation and dual approval | **Implemented and API-verified** — additive migration 000003 passed isolated PostgreSQL apply/rollback/reapply and is applied to development with zero transfer rows. Focused acceptance/rejection/tenant-isolation tests pass (2 tests / 74 assertions); the complete StudentManagementTest suite passes (21 tests / 473 assertions). The connected `/students` UI and proxy allowlist pass TypeScript checking; authenticated browser acceptance remains pending. |
| Promotion/repetition based on reviewed academic result, with failed-subject history | **Verified for tested flows** — authenticated browser checks passed for individual and 26-student bulk promotion, failed-result repetition, and preserved decision/enrollment history. No automatic exam-results integration exists. |
| Previous-school academic record, scholarship application/decision, and student ID card | **Verified for tested flows** — a previous-school record/document, scholarship submission and approval, and minimized-data ID-card view were exercised in the authenticated browser. Scholarships do not affect fees. |
| Student academic/progression reports | **Partially verified** — the authenticated promotions report paginated 27 records across two pages. Other report types, filter combinations, and full-result exports remain unverified or unimplemented. |
| Student search, status/academic filters, pagination, and profile viewing | **Implemented and verified** — tenant-scoped API pagination and search/filter behavior are exercised by feature tests; UI is connected to these endpoints. |
| Bulk student CSV import/export | **Implemented and verified** — bounded CSV import reports row validation errors; export is permission-checked and formula-safe; API tests cover both. |
| XLSX import/export and PDF student export | **Implemented and API-verified** — real `.xlsx` bulk import/export is implemented through PhpSpreadsheet with 1,000-row limits and formula-safe values; tenant-filtered PDF student registers use a DejaVu Sans landscape print view and are permission/audit checked. Authenticated browser export acceptance remains pending. |
| Historical academic records across sessions | **Partially implemented and unverified** — enrollment and progression decisions retain source/target history; academic decisions and previous-school records have no API update/delete operation. Database-level immutable-row enforcement is not implemented. |

### 4. Teacher and employee management

| Requirement | Status |
|---|---|
| Teacher/staff registration and profile with contact information; connected Next.js register/profile screen | **Implemented but unverified** — tenant-scoped API and UI are implemented; feature tests cover registration/profile update, but authenticated browser acceptance is pending. |
| Institution-unique employee number, including generated IDs | **Implemented and verified** — duplicate rejection and unique generated employee numbers are covered by feature tests. |
| Department, designation, employment type, joining date, teacher qualifications and subject/class/section assignment | **Implemented and verified** — migration, validation, APIs, connected UI, assignment consistency checks, qualification data, and assignment workflows are covered by API tests. Department/designation/subject remain text values, not normalized catalogs. |
| Employee photo and private document upload/download | **Implemented and verified** — JPEG/PNG/WebP photo, PDF/JPEG/PNG document validation, private storage, authorized reads, and cross-tenant denial are tested. Production object storage and malware scanning are not configured. |
| Employment status, profile edits, intra-institution transfer, resignation, and termination history | **Implemented and verified** — transactional lifecycle APIs preserve employment/status history and have feature tests; transfer between institution tenants is not implemented. |
| Employee search, filters, pagination, and profile view | **Implemented but unverified** — tenant-scoped search/filter/pagination APIs and connected UI are present; API test covers query/type filtering and pagination metadata, while browser workflow and all filter combinations remain unverified. |
| Leave application, overlap validation, self-only staff access, manager approval/rejection, and audit history | **Implemented and verified** — API tests cover self-service, overlap denial, approval, self-approval denial, and audit events. Leave balances, calendars, and payroll integration are not implemented. |
| Teacher/employee attendance | **Implemented and verified at API level** — attendance marking, correction, daily roster, audit history, and reports are covered by the attendance feature suite. Connected web entry/reporting screens pass typecheck/build; authenticated browser acceptance remains outstanding. |
| Performance records, salary, bonus, allowances, salary slips, and teacher ID cards | **Partially implemented** — tenant salary profiles, monthly payroll entries, approval workflow, and payroll register are implemented; performance records, bonus/allowance management, salary slips, and teacher ID cards remain incomplete. |

### 5. Attendance

| Requirement | Status |
|---|---|
| Daily student attendance by session/class/section; teacher and employee attendance | **Implemented and verified at API level** — tenant-scoped rosters and bulk marking/updates are implemented; feature tests cover student and employee flows, cross-tenant denial, and permission enforcement. Connected web screen is built; authenticated browser acceptance remains outstanding. |
| Present/absent/late states, daily/monthly reports, absence lists, and attendance history | **Implemented and verified at API level** — status validation, dated enrollment/employment eligibility, report summaries, paginated absent lists, correction audit history, and session-date checks are tested. |
| Filter, download, and print attendance reports in PDF and Excel | **Implemented and API-tested** — tenant-scoped filters, dedicated PDF and Excel/XLSX exports, audit events, and browser print are implemented; authenticated download acceptance remains outstanding. |
| QR/biometric integrations and automatic parent notifications | **Blocked** — devices/providers, privacy rules, and notification integrations are not selected. No integrations are simulated. |

### 6. Fees and smart payments

| Requirement | Status |
|---|---|
| Built-in and administrator-defined fee categories | **Partially implemented and browser-verified** — administrators created, edited, deactivated, and reactivated monthly categories. Built-in categories are not implemented. |
| Student/class fee assignment and automatic monthly invoices | **Partially implemented and browser-verified** — class monthly and individual assignments/invoicing passed; the generated invoice displayed its academic-year/class context. Duplicate overlapping assignment returned HTTP 409. Bulk assignment is implemented in the workspace but was not browser-tested. |
| Partial/advance payment, previous dues, late fees, discounts, waivers, scholarships | **Partially implemented** — two independently verified BDT 50 manual payments settled a discounted BDT 100 invoice. Discount approval was independently reviewed. Automated tests cover FIFO allocation, credit, scholarship caps, and one-time late fees. Advance payment, browser late-fee, waiver, and scholarship workflows remain unverified. |
| Refunds, payment verification, complete payment history | **Partially implemented and browser-verified** — separate accountant approval verified manual payments and issued receipts. A BDT 30 partial refund was approved; the original BDT 90 payment and receipt remained, with BDT 60 retained as settled and BDT 30 outstanding. Invalid/duplicate refund attempts and concurrent payments were not browser-tested. |
| Daily/monthly/yearly collection and outstanding-fee reports | **Partially implemented and browser-verified** — dashboard aggregates matched isolated database records for both test institutions; authenticated CSV response returned 200 and contained only the active tenant's data. Date/class filtering and pagination were not browser-tested; the browser did not confirm a saved-file download event. |
| Institution-specific invoice deadlines, reminders, automatic overdue state | **Partially implemented** — generated invoice due dates were browser-verified and late-fee application is covered by automated tests. Browser overdue/late-fee behavior and reminder delivery remain unverified/not implemented. |
| Individual deadline extensions, late-fee waivers, discounts, partial payments, overrides | **Partially implemented and browser-verified** — a BDT 20 discount was submitted by Institution A, independently approved by an accountant, and reduced the invoice total from BDT 120 to BDT 100. Deadline extensions, waivers, and overrides were not browser-tested. |
| Optional overdue digital restrictions with essential access preserved | **Not implemented** |
| Never block physical attendance or examination participation for unpaid fees | **Not implemented** |
| Live payment provider, callback verification, reconciliation, and sandbox tests | **Blocked** — provider and sandbox credentials are not selected. |

### 7. Money receipts

| Requirement | Status |
|---|---|
| Receipt after verified successful payment; institution branding and all mandatory receipt fields | **Implemented and browser-verified in part** — authenticated payment verification issued receipts for two BDT 50 payments and the original BDT 90 payment. Receipt details were available; full mandatory-field and branding acceptance was not completed. |
| Unique receipt/transaction IDs, duplicate prevention, verification, and search | **Partially implemented and browser-verified** — distinct receipt numbers were issued and receipt details were visible. Uniqueness/idempotency are covered by automated tests; receipt search and duplicate-submission browser tests remain outstanding. |
| Bengali/English receipt formats, PDF download, and printing | **Partially implemented** — authenticated receipt PDF requests returned HTTP 200, `application/pdf`, and a `%PDF` signature (24,212 bytes). The UI download event, printed output, and Bengali glyph rendering were not visually verified. |
| WhatsApp sharing and email delivery | **Blocked** — provider approval/credentials are absent. |
| Preserve issued/cancelled receipt history; audited cancellation, refund, and adjustments | **Partially implemented and browser-verified in part** — the original BDT 90 receipt remained issued after a BDT 30 refund, and the discount decision was independently approved. Cancellation history remains unverified in the browser. |

### 8. Examination and results

| Requirement | Status |
|---|---|
| Exam types/setup/routines and written/MCQ/practical marks | **Partially implemented and API-tested** — tenant exams, subject schedules, numeric marks, absent/exempt entries, and teacher submission are implemented; exam-format-specific MCQ/practical workflows and authenticated browser acceptance remain incomplete. |
| Institution-configurable grade/GPA calculation, merit lists, and tabulation | **Implemented and API-tested** — configurable grading ranges, transactional result calculation, preview, publication, and reports are implemented; browser acceptance remains pending. |
| Marksheets, report cards, and online result publication | **Implemented and API-tested** — published student results and printable PDF marksheets are available; authenticated browser/document rendering acceptance remains pending. |
| Result correction, approval, and historical results | **Implemented and API-tested** — independent approval, publication, correction audit history, and published-result access are covered by feature tests; browser approval and cross-tenant acceptance remain outstanding. |

### 9. Academic and classroom management

| Requirement | Status |
|---|---|
| Class/teacher routines, subjects, assignments, and syllabus | **Implemented and unverified end-to-end** — migration 24 adds tenant-scoped routines and homework assignments with class/section/subject/session validation and conflict prevention. API feature tests pass, but routine/syllabus browser workflows remain unverified. |
| Homework, lesson plans, class notes, and study materials | **Partially implemented** — homework assignments are implemented with create/list/update APIs and a connected `/classroom` screen. Lesson plans, class notes, and uploaded study materials are not implemented. |
| Academic calendar, class promotion, and progress reports | **Partially implemented and unverified** — promotion/repetition and lifecycle reports have been added; academic calendars, exam-based grade calculation, and student performance progress reports remain unimplemented. |

### 10. Communication

| Requirement | Status |
|---|---|
| Notice board, emergency notices, parent/teacher communications | **Implemented and API-tested** — tenant-scoped notices support all role audiences, normal/important/emergency priority, publish/expiry state, read delivery, audit events, and a `/notices` Next.js workspace. Parent/teacher direct messaging remains not implemented; authenticated browser acceptance remains pending. |
| SMS, push, email, attendance/fee/result/event notifications | **Blocked** — provider-backed delivery, Firebase/SMS/email credentials, templates, retry and delivery reports remain absent. Database notice feed/read-state is implemented, but external notifications are not simulated. |

### 11. Accounts and finance

| Requirement | Status |
|---|---|
| Tenant-scoped cash/bank accounts, income/expense counterparts, audited opening balances, and optional references | **Implemented; feature tests added** — migration 26 adds ULID account identities, tenant-aware foreign keys, BDT integer minor units, active-state 0/1 checks, and audit events for account changes/postings. |
| Immutable double-entry income/expense/transfer/reversal ledger | **Implemented; feature tests added** — every posted transaction has exactly two balanced debit/credit lines; database triggers prevent posted-header/posting edits or deletion. Transfers are atomic, and audited reversals preserve the original transaction. |
| Account balances, date-range cash book, daily/monthly reports, and CSV export | **Implemented; feature tests added** — balances derive from posted lines; reports account for reversals; exported text neutralizes spreadsheet formulas. |
| Browser accounts/cashbook view and live banking/payment providers | **UI implemented; browser acceptance pending** — the `/finance` workspace lists accounts and posted transactions, creates accounts, posts income/expense/opening entries and transfers, and exports ledger CSV. Cashbook and live banking/provider integrations remain unverified/not selected. |
| Salary payments, outstanding-fee reports, and automatic fee-payment posting into bank/cash accounts | **Not implemented** — existing manual fee payments have no selected account destination and remain separate from this general ledger; no balance is inferred. |
| Monthly/yearly finance reports, budgets, profit/loss, and financial audit history | **Not implemented** |

### 12. Library

| Requirement | Status |
|---|---|
| Tenant-scoped categories/books and individually tracked stock/copies | **Implemented and migration-verified** — additive migration 27 applies and passes isolated rollback/reapply; ULID records, PostgreSQL stock/status checks, tenant composite foreign keys, and copy inventory are present. |
| Student library cards, suspension/expiry, issue and return workflows, due dates, and fine calculation | **Implemented and API-tested** — focused PostgreSQL suite passes 3 tests/32 assertions, including admission/card eligibility, unavailable-copy and duplicate-issue rejection, and tenant/RBAC denial. |
| Overdue fines, audit events, and immutable issue history | **Implemented and API-tested** — overdue returns assessed one 75-minor-unit fine for three days; repeat return is rejected, stock restored once, audit events recorded, and database trigger rejects edits to returned issues. Fine payments, reversals, and waivers are not implemented. |
| Library RBAC and connected web workspace | **Implemented; browser acceptance pending** — adds `library.read`/`library.manage`, a least-privilege Librarian role, the allowlisted `/library` Next.js workspace, and Bengali localization. Full `tsc --noEmit` passes after completing the connected accounting and library translation keys. |

### 13. Transport

| Requirement | Status |
|---|---|
| Vehicles, routes, drivers, student assignments, and transport fees | **Implemented and API-verified** — additive migration 28 provides tenant-scoped vehicles, licensed drivers, routes/stops, capacity and one-active-assignment checks, separate transport fee configuration/assignment, RBAC, and a connected `/transport` workspace. Authenticated browser acceptance remains pending. |

### 14. Hostel

| Requirement | Status |
|---|---|
| Hostels/rooms, seat allocation, residential student management, and hostel fees | **Implemented and API-verified** — additive migration 31 provides tenant-scoped hostels, rooms, bed capacity, student allocation/release, separate hostel fee configuration/assignment, Hostel Manager RBAC, audit events, and a connected `/hostel` workspace. Focused feature tests pass 2 tests / 17 assertions; browser acceptance remains pending. |

### 15. Inventory

| Requirement | Status |
|---|---|
| Assets/furniture/stationery, stock in/out, purchases, and suppliers | **Implemented and API-verified** — additive migration 30 adds tenant-scoped suppliers, categories, assets/furniture/stationery items, purchase records, and immutable stock movements. ULID IDs, composite tenant foreign keys, non-negative stock constraints, one-time movement reversals, inventory RBAC, and a connected `/inventory` workspace are implemented. Purchase and stock flows remain separate from the finance ledger. |

### 16. Certificates

| Requirement | Status |
|---|---|
| Student, transfer, character, and testimonial certificates; custom templates; PDF/print | **Implemented and API-verified** — additive migration 29 adds tenant-scoped templates and immutable issued snapshots for transfer, character, testimonial, and custom types; ULID IDs, composite tenant foreign keys, case-insensitive tenant certificate-number uniqueness, PostgreSQL immutability/no-delete enforcement, audited revocation, and DomPDF print output. Focused API tests pass; `/certificates` is connected and typechecked, but authenticated browser acceptance remains pending. No fake authority/signature identity is provided. |

### 17. School, college, and madrasa support

| Requirement | Status |
|---|---|
| School nursery–Class 10, school grading/promotion, guardians, academic records | **Not implemented** |
| College HSC/Degree/Honours, Science/Arts/Commerce, departments/semesters, credits, transcripts | **Not implemented** |
| General/Qawmi madrasa, Hifz/Nazera/Kitab, Jamat/Marhala, Arabic/Islamic subjects, residential support | **Not implemented** |
| Institution-specific academic structures, subjects, grading, and exam rules | **Not implemented** |

### 18. User roles and access control

| Requirement | Status |
|---|---|
| Platform Super Admin role, institution owner/admin, Accountant, Teacher, Student, Parent/Guardian built-in role definitions | **Implemented and verified** — seeded permission catalog; registration assigns Institution Admin; tests verify platform Super Admin authorization and Teacher denials. Other roles are defined but no member-assignment workflow exists yet. |
| Company Support Staff, chairman/principal/vice-principal, Admission Officer/Class Teacher, Librarian, Receptionist | **Not implemented** |
| Built-in granular permissions and server-side authorization on implemented endpoints | **Implemented and verified** — endpoint middleware plus role/tenant denial tests; broader product permissions remain to be built with their modules. |
| Custom roles, role management/assignment workflows, and role-specific dashboards | **Implemented and unverified end-to-end** — tenant-scoped API endpoints create/update/delete custom roles, protect built-in roles, assign roles to memberships, and reject platform permissions/foreign role IDs. Focused 3-test feature suite passes; the `/roles` Next.js workspace is implemented but not browser-verified, and separate role-specific dashboards remain unimplemented. |
| Deny actions and records outside authorization on implemented endpoints | **Implemented and verified** — forbidden permission actions and cross-tenant read/write attempts are covered by tests. Whole-product enforcement remains unimplemented. |

### 19. Super Admin and subscriptions

| Requirement | Status |
|---|---|
| Institution registration, pending onboarding, and platform approval | **Implemented and verified** — transactionally creates user/tenant/membership/default roles; Super Admin approval is permission-gated and audited. |
| Ongoing institution management, support tools, and global settings | **Partially implemented** — institution listing/approval, support ticket operations, and audited global platform settings are implemented; comprehensive institution management tools remain pending. |
| Subscription plans, monthly billing, renewal, expiry, free trials, upgrades/downgrades, payment history | **Partially implemented** — plans, trials, grace/expiry/read-only state, manual subscription changes, usage summaries, and scheduled grace/expiry transitions are implemented; live billing, renewals, upgrades/downgrades and payment history are blocked. |
| Usage monitoring, support tickets, system-wide reports, and global settings | **Partially implemented** — live student/employee usage, support ticket APIs/workspaces, and Super Admin system-wide institution/subscription/user/support counts are implemented; global settings and advanced reporting remain pending. |
| Configurable grace/read-only mode, no expiry deletion, preserve export/payment access | **Partially implemented** — grace/read-only state is enforced for tenant mutations and expiry does not delete records; export/payment and graceful client behavior remain acceptance gaps. |

### 20. Web and Android applications

| Requirement | Status |
|---|---|
| Student-management sign-in and HttpOnly-cookie browser proxy | **Implemented but unverified end-to-end** — token storage stays server-side; authenticated browser testing remains outstanding. |
| Role-specific web dashboards for all specified roles | **Not implemented** |
| Responsive student admission and management web workflow | **Implemented but unverified end-to-end** — responsive form/table/profile UI is connected to Laravel; TypeScript/build and unauthenticated route rendering pass, but authenticated browser testing remains outstanding. |
| Flutter Android role login and teacher attendance/routine/marks/homework/notices/notifications | **Partially implemented** — login/me/logout, secure session restoration, institution membership selection, role-aware dashboard context, routines and notices are implemented. Teacher attendance marking, marks, homework submission and notifications remain incomplete. |
| Student Android attendance/results/routine/homework/notices/payment history | **Partially implemented** — routines/notices, self attendance/published-result reads, invoice balances and receipt history are implemented. Homework submission and payment processing remain incomplete. |
| Parent Android child attendance/results/fees/balance/receipts/notices/payment | **Partially implemented** — linked-child attendance, published results and fee/receipt history use guardian contact email within the active institution. Payment submission/processing remains incomplete; browser acceptance is pending. |
| Existing web/API/mobile readiness scaffolds | **Implemented and verified** — scaffolds are infrastructure checks only, not EMS workflows. |

### 21. Language and localization

| Requirement | Status |
|---|---|
| English/Bengali language selection and preference persistence | **Implemented and verified for the readiness page** — the web selector updates the page and persists the `ems_locale` cookie across reloads; Flutter uses a persisted `shared_preferences` value and widget tests cover restore/save and Bengali display. Full authenticated screen acceptance remains unverified. |
| Bengali/English labels across existing web workspaces | **Implemented but unverified end-to-end** — static interface labels, common operation messages, status values, and action prompts use the shared translation context. Web TypeScript validation passes; visual browser coverage is currently limited to the readiness page and an unauthenticated student sign-in screen. |
| API request locale and Bengali validation messages | **Implemented and verified** — API middleware accepts only `en`/`bn`, safely falls back to the configured supported locale, restores the prior locale after each request, and returns Bengali validation errors for Bengali requests. The focused feature tests pass; English/default fallback shape is also covered. |
| Bengali font rendering and locale-aware dates/numbers/BDT | **Implemented but unverified end-to-end** — Noto Sans Bengali is bundled for web; existing workspaces use locale-aware number/date/BDT formatters. Visual font coverage across every screen and document is not verified. |
| Bilingual receipts, reports, and notifications | **Partially implemented** — existing receipt labels include bilingual content, but Bengali PDF glyph rendering, reports, and notification translation/delivery have not been visually or functionally verified. |
| Flutter product workflows in Bengali/English | **Partially implemented** — role dashboard, attendance, result and fee-history labels are localized; remaining product workflows and full device-level visual verification are incomplete. |

### 22. Security and backup

| Requirement | Status |
|---|---|
| Bearer authentication, password hashing, login history, expiring tokens, and token logout/revocation | **Implemented and verified** — Sanctum; tests cover valid/invalid login and revoked-token rejection. The web BFF stores tokens in HttpOnly cookies; authenticated browser verification, explicit CSRF defenses, and production HTTPS remain outstanding. |
| Administrator two-factor authentication and password recovery | **Not implemented** |
| Audit events for registration, login/logout, profile updates, and institution approval | **Implemented and verified** — tests assert persisted events for each operation. |
| Append-only enforcement for Eloquent audit-event updates and deletes | **Implemented and verified** — dedicated test confirms both operations are rejected. |
| Audit event when granting Super Admin through the privileged CLI command | **Implemented but unverified** — command records the target account and grant source; no automated command test yet. |
| Tenant isolation and permission enforcement for implemented identity/institution endpoints | **Implemented and verified** — negative API tests and composite database FK test. |
| Tenant isolation and permission enforcement for implemented student/academic endpoints | **Implemented and verified** — tests cover foreign academic assignments, records, files, denied reads/writes, and database tenant constraints. |
| Tenant isolation and permission enforcement for remaining EMS modules | **Partially implemented and API-tested** — library, transport, hostel, inventory, certificates, exams, finance, notices, and payroll have tenant/RBAC checks and focused tests; product-wide independent verification remains outstanding. |
| Database backups and demonstrated recovery | **Implemented and verified** — custom-format backup and isolated restore scripts were exercised against a clean restore database; production scheduling/retention policy remains unconfigured. |
| Secure private student file uploads/download authorization | **Implemented and verified** — upload validation, private storage, tenant-scoped file access, and cross-tenant denial tests pass. Production object storage/retention is not configured. |
| Payment verification and permission-checked data export | **Partially implemented** — manual payments require verification and permission-checked student/finance exports exist; live gateway verification and complete export acceptance remain outstanding. |

### 23. Technology and delivery

| Requirement | Status |
|---|---|
| Laravel/PHP, Next.js/React, Flutter, PostgreSQL, Redis, REST, Docker, Git | **Implemented and verified** as the running development foundation; EMS product behavior is not implied. |
| Firebase push and secure object storage | **Blocked** — provider/configuration approval and credentials are absent. |
| Identity, academic, attendance, student, and employee migrations; permission seeders; API guides; and focused tests | **Implemented and API-verified** — development migrations 1–39 are applied; the full Laravel suite passed 108 tests / 1,617 assertions before the final ID-card layout migration, with focused settings/ID-card tests passing 2 tests / 81 assertions afterward. Authenticated browser acceptance remains incomplete for several workspaces. |
| Remaining product migrations, complete API documentation, production deployment, and backup/recovery scripts | **Partially implemented** — additive migrations and module API guides exist, backup/recovery scripts passed an isolated restore demonstration, and remaining API documentation and production deployment are incomplete. |
| Buildable editable source, repository access/history, dependency manifests/lockfiles, secret-free env templates | **Implemented but unverified** — repository has no commits; independent reproduction/verification remains outstanding. |
| License/recurring-cost disclosures, admin manual, training, maintenance, project proposal/timeline/cost breakdown | **Not implemented**; cost/timeline require approval and are not invented. |
| Independent verification, source/control handover, recovery demonstration | **Not implemented** |
| Final UI/UX, ERD, architecture, schedule, and budget approval | **Blocked** pending stakeholder sign-off; no approved budget or schedule supplied. |

## 5. Delivery milestones

### Milestone 0 — Repository and runnable foundation

- [x] Initialize Git and add safe ignore rules; keep local credentials out of version control.
- [x] Add and verify Docker Compose web/API/PostgreSQL/Redis services and health checks.
- [x] Add native Flutter Android project scaffold, widget test, and static analysis.
- [ ] Build and verify debug APK. **Blocked** because Android NDK `27.0.12077973` is missing and Android SDK manifest downloads return connection refused; do not treat widget tests as APK verification.
- [x] Add an environment template with empty credential fields and no real secrets.
- [x] Implement API readiness checks that probe PostgreSQL and Redis and report dependency failures without exposing exception details; Laravel tests pass.
- [x] Add focused tests and instructions. Latest recorded foundation evidence: Laravel 2 tests/10 assertions, Next typecheck and production build, Flutter analysis and widget test passed.
- [x] Verify web/API/PostgreSQL/Redis services run and report readiness. Android build remains blocked.

### Milestone 1 — Architecture and core trust boundaries

- [x] Document core data model and decisions: pending approval flow, tenant context, platform roles, membership role constraints.
- [x] Implement migrations/models/seeders for users/tokens, institutions, memberships, roles, permissions, login history, and audit events.
- [x] Implement throttled authentication, token revocation/logout, institution registration, onboarding status, and Super Admin approval.
- [x] Implement verified membership-based tenant resolution and tenant-scoped profile/member APIs.
- [x] Add authentication, role permission, cross-tenant read/write, and privilege-escalation denial tests.
- [x] Apply additive migrations/seeders and run the complete Laravel suite: 12 tests, 85 assertions passed.
- [x] Document implemented API contracts and explicit remaining limitations in `docs/API_AUTH_TENANCY.md`.

### Milestone 2 — Institution and academic configuration

- [x] Add tenant-scoped academic years, sessions, configurable class levels, classes, sections, groups, shifts, and safe lifecycle updates; migrations 11 and 16 applied.
- [x] Add tenant-scoped departments and subjects, class/session/section offerings, dated class-teacher history, and normalized teacher-subject assignments; migrations 13 and 17 applied.
- [x] Add academic search/filter/pagination, student enrollment by year/session, enrollment summary reporting, relationship validation, audit events, and regression tests.
- [x] Connect academic configuration, enrollment, and teacher assignment screens to the authenticated Laravel API proxy; web typecheck and production build pass.
- [ ] Verify authenticated academic setup workflows in a browser. Branches and academic calendar/holidays are implemented in migration 34 and `/academic-calendar`.

### Milestone 3 — Student, guardian, staff, and admissions

- [x] Implement tenant-scoped student admission/profile, guardian relationships, approval/rejection, transfer/withdrawal, status/enrollment history, private documents/photos, search/filter/pagination, and CSV import/export.
- [x] Add cross-tenant academic/file denial, permission, duplicate/generated-ID, upload, lifecycle, and history tests; full Laravel suite passes 23 tests / 286 assertions.
- [x] Verify core authenticated student admission, profile, approval, transfer, withdrawal/readmission, and history browser flows; API tests cover cross-tenant file denial and role permissions.
- [x] Implement tenant-scoped teacher/employee registration, profiles, qualifications, academic assignments, secure files, search/pagination, employment lifecycle, leave workflow, RBAC, and audit events.
- [x] Add employee API tests for duplicate/generated IDs, invalid academic assignments, cross-tenant reads/files, permission denials, uploads, lifecycle, leave overlap/approval/rejection/self-approval; targeted result: 7 tests / 132 assertions passed.
- [x] Run the complete regression suite and isolated production build: 30 Laravel tests / 418 assertions passed; frontend typecheck/build passed, migration 12 applied, API readiness and `/employees` return HTTP 200.
- [ ] Verify authenticated employee workflows in a browser. Salary, staff attendance/performance, ID cards, leave balances/calendar, and cross-institution staff transfer remain incomplete.

### Student progression and academic records — user-requested scope

This is the separate student-records scope from the current request; it is not the repository roadmap's Milestone 7 (institution services).

- [x] Add tenant-scoped migration/models for academic decisions, failed-subject notes, previous-school records, and scholarship applications.
- [x] Add promotion/repetition validation, source/target enrollment history, audited readmission, and all-or-nothing bulk progression capped at 100 students.
- [x] Add previous-school record/document linkage, scholarship decisions, minimized ID-card data, progression reports, and tenant/permission-gated API routes.
- [x] Add authenticated Next.js academic-records workspace and student-list/navigation access.
- [x] Add focused feature tests and update API, data-model, architecture, and project documentation.
- [x] Apply migration 18 to the existing `ems` database without reset; verify tenant-aware constraints/indexes and unchanged pre-existing record counts. Migration 18 rollback/reapply passed on isolated `ems_progression_test`. Full Laravel suite: 50 tests / 842 assertions, including progression, duplicate enrollment, rollback, tenant-isolation, and authorization cases.
- [x] Run PHP syntax lint across API controllers, requests, models, services, and migrations; frontend typecheck and production build pass. No standalone frontend lint script is defined.
- [x] Verify authenticated browser workflows in the isolated `ems_progression_browser_test` environment: individual and 26-student bulk promotion, failed-result repetition, section/class transfer, withdrawal/readmission, previous-school record and PDF download, scholarship approval, ID-card view, and 27-record report pagination. Student/Parent administrative UI and requests were denied; authorized document download returned HTTP 200. A second institution's student was admitted and approved through its authenticated admin workflow.
- [x] Verify Institution A-to-B browser isolation against an isolated database. Separate A/B admin accounts logged in through the real frontend; A received 404 for B student/profile, history, ID card, promotion, transfer, withdrawal, readmission, scholarship read/approval, document listing, and download. Spoofed B institution IDs in query/header were rejected; A's student search returned zero B records. B's own student/history/scholarship/document reads and PDF download returned 200; authorized admission approval/document upload succeeded. Response bodies contained none of the checked private student, scholarship, or document values. Before/after database checks showed no changes to B's student, active enrollment, document, scholarship, or academic-decision records. The embedded browser sandbox rejected `browser.newContext()` ("Sandboxed browser views must use their owning agent session storage affinity"); two concurrently authenticated pages on `localhost` and `127.0.0.1` were used instead, with host-scoped cookies isolating the sessions. This browser-context limitation did not block the authorization checks.
- [x] Apply approved scholarships automatically to eligible invoices with audit history and tested caps.
- [x] Implement institution-configurable ID-card branding: private tenant logo, allowlisted color theme, custom footer, and landscape/portrait layout. Focused API tests and web typecheck pass.
- [x] Implement full-filtered-results CSV export for progression reports using the existing tenant-scoped, permission-checked paginated API; web typecheck passes.
- [ ] Verify ID-card rendering and full-result download in an authenticated browser session.
- [ ] Decide and implement future exam integration. Cross-institution student transfer is implemented and API-verified; authenticated browser acceptance remains pending.

### Milestone 4 — Attendance and communication

- [x] Add tenant-safe student and employee attendance records, bulk marking/correction, daily rosters, daily/monthly report summaries, paginated absence lists, audit events, and RBAC restrictions.
- [x] Add connected attendance management and report-printing web screen; typecheck/build and page smoke test pass.
- [ ] Implement attendance notices and parent notification adapters.
- [x] Implement dedicated PDF and Excel/XLSX attendance exports with tenant-scoped filtered reports, audit events, connected web downloads, and focused feature-test coverage.
- [ ] QR/biometric integrations and external notifications remain blocked pending provider/device selection, privacy requirements, and sandbox credentials.

### Milestone 5 — Fees, payments, receipts, and finance

- [x] Add and apply additive migration 19 for tenant-scoped fee categories/assignments, invoices, payments, allocations, student credit, scholarships, adjustments, refunds, and receipts; migration 18 and existing data were preserved.
- [x] Implement monthly and one-off invoicing, due/grace dates, fixed late fees, approved scholarship application, selected-invoice-first then oldest-due allocation, and carry-forward credit.
- [x] Implement manual payment submission with idempotency, independent verification/rejection, immutable receipt snapshots, audited invoice adjustments, and independently approved refunds with allocation/credit reversals.
- [x] Add tenant-scoped finance APIs and permission checks, monthly invoice/daily late-fee scheduled commands, and authenticated Next.js finance workspace/API proxy.
- [x] Migration evidence: migration 19 applied/rolled back/reapplied on isolated `ems_finance_acceptance_20261205`; migration 20 was applied and rollback/reapply-tested on an isolated database. Migration 18's scholarship table survived the migration 19 rollback. Development migrations 1–39 are applied.
- [x] Automated regression evidence: finance suite 10 tests / 243 assertions and full Laravel suite 60 tests / 1,085 assertions passed against isolated PostgreSQL targets. PHP syntax checks, frontend typecheck, and production build passed; frontend typecheck also passed after the final UI-message correction. No standalone lint script is configured.
- [x] Browser evidence: authenticated Institution A and B workflows used the real Next.js UI/API. Category creation/edit/deactivation/reactivation, monthly/class and individual assignments, invoice generation/details/due date, duplicate assignment rejection (HTTP 409), independent BDT 20 discount approval, two verified BDT 50 manual payments settling A's BDT 100 invoice, B's BDT 90 payment and approved BDT 30 partial refund, receipt details, and authenticated PDF responses passed. The refund preserved the original payment and receipt.
- [x] Cross-tenant evidence: Institution A's direct attempts to read or mutate Institution B's invoice, payment, refund, receipt/PDF, and student financial profile returned 404 without B data. Forged tenant headers/IDs were denied; report and CSV requests returned only A-scoped data. Institution B's own invoice, payment, refund, receipt, and PDF access returned authorized results. Isolated database readback showed A's invoice at BDT 100 settled/paid and B's invoice at BDT 60 settled with BDT 30 outstanding after its approved refund.
- [x] Cleanup and development-database check: isolated finance/acceptance databases and one-off API/web containers were removed. Normal Compose API, web, PostgreSQL, and Redis services are healthy; API readiness and `/finance` return HTTP 200. Development migrations 1–39 are applied; development institution, user, student, invoice, and payment counts are all zero.
- [ ] Remaining verification: bulk assignment, advance payments, browser scholarship/waiver/overdue/late-fee workflows, invalid/duplicate refund attempts, concurrent payment behavior, report filters/pagination, and visual print/Bengali PDF rendering remain untested. The PDF endpoint was fetched in authenticated browser sessions, but an actual saved-file download event was not observed. Browser storage affinity prevented creating independent Playwright contexts; separate authenticated origins/sessions were used instead.
- [ ] External/incomplete scope: live payment gateway and provider callbacks, parent self-service, and notification delivery are not implemented or are blocked pending provider selection. Manual cash/bank-transfer records were tested; no gateway transactions were fabricated.
- [ ] Fees & Payments is **not fully verified**. The development migrations are applied; the remaining acceptance checks above and external payment-provider acceptance still need completion before full acceptance.

### Milestone 6 — Teaching, exams, and results

- [x] Add additive migrations 21–22 for tenant-scoped examinations, examination subjects/schedules, student marks, grading systems/ranges, calculated/published/revised results, database checks, indexes, and composite tenant constraints.
- [x] Apply migrations 20–22 to the development database without reset. Migration 21–22 isolated apply/rollback/reapply evidence passed; migrations 1–22 are now applied on the development database.
- [x] Implement tenant-scoped examination CRUD/configuration/scheduling, marks entry, absent/exempt statuses, submission/approval/rejection, grading ranges, transactional result calculation, preview, publication, correction audit, reports, and student published-result access APIs.
- [x] Add examination permissions to institution Admin and separate marks submit/approve, result calculate/publish permissions; teacher roles retain assigned-subject marks access.
- [ ] Independent browser approval/review and cross-tenant browser sessions remain unverified. Automated feature tests cover creation, subject duplication, invalid marks, absent/exempt, submission/approval, calculation/publication, tenant denial, and unpublished student access.
- [x] PDF mark sheets are implemented with tenant-scoped examination/subject authorization and a printable DejaVu Sans sheet view.
- [x] Published student result access supports linked guardian email lookup with tenant scoping and parent `results.read` authorization; routine/material workflows and browser guardian acceptance remain incomplete.

### Milestone 7 — Institution services

- [x] Library, transport, hostel, certificates, and inventory implementation slices are present with APIs and connected workspaces; authenticated browser acceptance remains pending.
- [x] Student certificates are implemented.
- [x] Tenant employee salary profiles, monthly payroll entries, approval workflow, and operational payroll register are implemented with migration 37, RBAC, audit-safe minor-unit calculations, feature tests, and a connected `/employees` workspace.

### Milestone 8 — Platform subscriptions and support

- [x] Super Admin institution and plan/subscription/usage/support APIs are implemented.
- [x] Tenant support tickets and platform review/reply/resolution workflows are implemented.
- [x] Trial/grace/expiry/read-only entitlement behavior is implemented and API-tested.
- [ ] Live billing, renewal, upgrades/downgrades and browser acceptance remain incomplete. Basic system reporting, global settings and automated grace/expiry scheduling are implemented and API-tested.

### Milestone 9 — Flutter app

- [x] Flutter API login/me/logout client, active institution selection, secure Android session storage, and role-aware shell.
- [x] Teacher/student/parent role context with permitted notice and routine reads and localized error/loading states.
- [x] Add mobile published-results and recent attendance read surfaces for a signed-in student or email-linked guardian; API routes resolve records only within the active institution.
- [x] Add student/guardian invoice-balance and receipt-history reads, limited to linked learners in the active institution.
- [ ] Teacher attendance marking, marks entry, homework, payment submission/processing, offline caching, Android device acceptance and release signing.

### Milestone 10 — Production readiness and handover

- [ ] Full regression, tenant isolation, security, accessibility, localization, performance and restore tests.
- [ ] Deployment, monitoring, manuals, training, license/cost inventory and independent source/build verification.

## 6. Work log

| Date | Milestone | Work and evidence |
|---|---|---|
| 2026-12-03 | Inspection | Read all planning documents and preserved the original static lesson. |
| 2026-12-04 | Milestone 0 | Dockerized web/API/PostgreSQL/Redis and readiness API; Laravel 2 tests/10 assertions pass; Next typecheck and production build pass; Flutter analyze and widget test pass. Android APK build remains unverified after Gradle timeout/Kotlin cache errors. |
| 2026-12-04 | Requirements review | Read all 12 pages of the authoritative requirements PDF and recorded module-by-module status above. |
| 2026-12-04 | Milestone 1 | Implemented and verified Sanctum login/logout, registration/onboarding, platform institution approval, tenant profile/member APIs, built-in RBAC and audit logging. Added 10 security-focused tests; full Laravel result: 12 tests/85 assertions passed. |
| 2026-12-04 | Student management | Added academic/student schema and tenant-scoped APIs, lifecycle and audit services, private uploads, CSV import/export, and responsive Next.js admission/search/profile workflows behind an HttpOnly-cookie proxy. Full Laravel suite: 23 tests/286 assertions; web typecheck and isolated production build pass; live `/students` route returns HTTP 200. Authenticated browser workflow remains unverified. |
| 2026-12-04 | Teacher and employee management | Added and applied migration 12; implemented tenant/RBAC-scoped employee, assignment, private-file, lifecycle, and leave APIs; connected Next.js employee register/profile/leave UI; updated permission catalog and docs. Full Laravel suite: 30 tests/418 assertions; targeted employee tests: 7 tests/132 assertions; web typecheck and isolated production build pass; API readiness and `/employees` return HTTP 200. Authenticated browser verification remains pending. |
| 2026-12-04 | Academic structure extension | Added and applied migration 13; implemented tenant-scoped department/subject catalog, class/session subject offerings with history, class-teacher assignment history, capacity and session/class/section updates, API validation/auditing, and connected academic setup forms. Academic feature tests: 5 tests/89 assertions; complete Laravel suite: 35 tests/507 assertions; frontend typecheck and isolated production build pass; API readiness and `/students` return HTTP 200. Authenticated browser workflows remain unverified. |
| 2026-12-04 | Attendance core | Added and applied migrations 14–15; implemented tenant-safe student/employee attendance roster, bulk recording and corrections, daily/monthly summaries, paginated absent lists, attendance audit history, and institution-wide manager permissions that prevent student/parent class-roster access. Added connected `/attendance` marking/report screen and browser print. Attendance tests: 5 tests/96 assertions; complete Laravel suite: 40 tests/603 assertions; frontend typecheck and isolated production build pass; `/attendance` returns HTTP 200. Authenticated browser workflow, dedicated PDF/XLSX export, notifications, and QR/biometric integrations remain incomplete/blocked. |
| 2026-12-05 | Section 12 — custom roles | Added migration 23 for role public ULIDs, tenant-scoped custom role/permission APIs, built-in-role protection, member assignment, audit events, `/roles` Next.js workspace, and 3 focused role tests. Migration 23 isolated apply/rollback/reapply passed. Full Laravel suite: 72 tests / 1157 assertions; web typecheck/build, Flutter analysis/tests, and live `/roles` route smoke check passed. Authenticated role browser workflows remain unverified. |
| 2026-12-05 | Section 09 — classroom slice | Added migration 24 for tenant-scoped class routines and homework assignments, conflict validation, date checks, audit events, classroom permissions, `/classroom` Next.js workspace, and 4 focused tests. Migration 24 isolated apply/rollback/reapply passed. Full Laravel suite: 76 tests / 1175 assertions; frontend typecheck/build, PHP syntax, and Flutter analyze/tests passed. Authenticated classroom browser workflows remain unverified. |
| 2026-12-06 | Section 10 — notice board slice | Added migration 25 for tenant-scoped notices and read deliveries, role/audience filtering, priorities, publication/expiry state, audit events, `/notices` Next.js workspace, and 3 focused tests. Migration 25 isolated apply/rollback/reapply passed. Full Laravel suite: 79 tests / 1191 assertions; Next.js production build and Flutter checks passed. External SMS/push/email/WhatsApp delivery remains blocked by provider selection and credentials. |
| 2026-12-05 | Student progression and academic records | Migration 18 applied to existing `ems` without reset; tenant-aware constraints/indexes and unchanged pre-existing counts verified. Rollback/reapply passed on isolated `ems_progression_test`. Full Laravel suite: 50 tests/842 assertions; PHP syntax lint passed. Latest web typecheck and production build passed; no standalone lint script exists. Authenticated browser workflows passed through the real Next.js frontend and Laravel API. The Institution A-to-B browser matrix passed: private student/history/ID-card/scholarship/document reads, lifecycle/progression actions, forged institution contexts, and forged student/document IDs were denied with 404 and no checked private data; B's authorized own reads/download returned 200. Database snapshots before/after showed target records unchanged. The isolated test database, accounts, institutions, student, document, and scholarship were removed; `ems` contains no test fixtures. The browser sandbox disallowed creating Playwright contexts, so separate `localhost`/`127.0.0.1` host-cookie sessions were used and this deviation is recorded above. Student Progression is **fully verified**. Fees & Payments was not started. |
| 2026-12-05 | Fees & Payments | Implemented additive migration 19 and applied it without resetting development data; migration status 1–19 is applied. Finance tests: 6 passed / 139 assertions; full Laravel suite: 56 passed / 981 assertions. Frontend typecheck and Next.js production build passed. Finance API routes and monthly/daily schedules are registered; `git diff --check` passed. No finance-authenticated browser acceptance or isolated migration rollback/reapply has been run. Live gateway/provider, PDF/bilingual receipt, notifications, and parent self-service remain outside verified scope. Fees & Payments is **implemented but not yet fully verified**. |
| 2026-12-05 | Fees & Payments final verification follow-up | Rechecked authenticated workflows: independent discount approval, two manual payments and full invoice settlement, partial refund with preserved original receipt, receipt details/PDF endpoint, and tenant-denial probes. Isolated DB readback matched the resulting balances. Bulk assignment, report filters/pagination, scholarship, advance payment, overdue/late-fee browser behavior, and visual PDF/download checks remain outstanding. Fees & Payments remains **not fully verified**. |
| 2026-12-08 | Accounts and Finance ledger implementation | Added migration 26, tenant-scoped accounts, balanced immutable posting transactions, opening balances, transfers, audited reversals, cashbook/balances, date-range daily/monthly reports, CSV export, a connected `/finance` ledger workspace, feature tests, and API/data-model documentation. Migration 26 was applied to the development database. Targeted ledger tests passed 2 tests/58 assertions; `/finance` returned HTTP 200 and web typecheck passed. No live banking/payment provider is implemented; authenticated ledger browser acceptance remains pending. |
| 2026-12-08 | Section 12 — library slice | Added migration 27, tenant-composite book/category/copy/card/issue/fine schema, stock checks and immutable issue/fine triggers, Librarian RBAC, transactional issue/return with one-time overdue fines and audit events, focused feature tests, and a connected `/library` Next.js workspace with Bengali UI keys. Migration 27 was applied to the development database. Library tests passed 3 tests/32 assertions; `/library` returned HTTP 200 and web typecheck passed. No fine payment/reversal/waiver or external provider is implemented. |
| 2026-12-08 | Section 13 transport slice | Added migration 28 for tenant-scoped vehicles, licensed drivers, routes/stops, student route assignments, and distinct BDT transport fee configuration/assignment. Added composite tenant foreign keys, ULID identifiers, capacity/stop/driver/student/duplicate checks, audit events and migration-backed permissions/default roles, API routes, proxy allowlisting, and a connected `/transport` workspace with Bengali keys. Isolated PostgreSQL migration apply/rollback/reapply passed before migration 28 was applied to the development database; focused tests passed 3 tests/33 assertions; PHP syntax lint and web typecheck passed. `/transport` returned 200, unauthenticated transport proxy returned 401, and all transport API routes registered with tenant/permission middleware. Fee assignments are not invoices/payments; no fake fleet data, GPS, live tracking, or provider integration. |
| 2026-12-08 | Section 16 certificate slice | Added migration 29 for tenant-scoped transfer, character, testimonial, and custom student certificate templates and issued snapshots. Added ULIDs, composite tenant foreign keys, unique tenant certificate numbers, immutable snapshot/no-delete PostgreSQL enforcement, audited revocation, DomPDF output, RBAC, API routes, `/certificates` workspace, proxy allowlisting, and Bengali keys. Migration 29 passed isolated apply/rollback/reapply and was applied to the development database. Certificate tests passed 4 tests/47 assertions; PHP lint, web typecheck, `/certificates` HTTP 200 smoke, and `git diff --check` passed. Authenticated browser acceptance and signer credentials remain pending. |

| 2026-12-04 | Academic structure management | Added/applied migrations 16–17 for academic years, class levels, lifecycle statuses, section-specific offerings, and normalized teacher subject assignments. Added tenant-scoped CRUD/search, academic assignment checks, year-level enrollment reporting, audit events, and connected student/employee screens; fixed proxy allowlisting for new academic endpoints. Academic tests: 8 tests/160 assertions; full Laravel suite: 43 tests/674 assertions; migrations 1–17 report applied; frontend typecheck and production build pass. Authenticated browser workflows remain unverified. |

Update this checklist after each milestone. Mark an item complete only with implementation evidence and passing verification; use **Blocked** with a reason where external input or tooling is required.

| 2026-12-08 | Section 15 — inventory | Implemented additive migration 30, tenant-scoped suppliers/categories/items/purchases/movement history with composite tenant FKs, ULIDs, positive quantities, integer minor costs, non-negative stock, PostgreSQL immutability, audit events, inventory RBAC, API routes, and `/inventory` workspace with Bengali labels. Purchase/stock flows are intentionally not posted to the finance ledger; no supplier/purchase fixture data is created. Migration 30 applied to development and passed isolated PostgreSQL full-schema apply plus rollback/reapply. Focused feature tests passed **5 tests / 48 assertions**, covering receipts, quantity checks, reversals, tenant constraints, immutable movements, and read/manage RBAC. Changed-file PHP syntax checks and web `tsc --noEmit` passed; `/inventory` returned HTTP 200, API/proxy unauthenticated checks returned 401, and inventory routes are registered. Authenticated browser acceptance remains untested. |
| 2026-12-09 | Section 14 — hostel | Implemented additive migration 31, tenant-scoped hostels/rooms/allocations/fee configuration and assignments, composite tenant constraints, capacity and active-allocation checks, release behavior, Hostel Manager RBAC, audit events, API routes, Bengali labels, and a connected `/hostel` workspace. Migration 31 applied to development; focused feature tests pass 2 tests / 17 assertions, web typecheck/build pass, and Hostel routes are registered. Authenticated browser acceptance remains pending. |
| 2026-12-10 | Mobile learner results and attendance | Added active-tenant `/results/me` and `/attendance/me` reads for student/guardian accounts with contact-email linkage, published-only results, recent attendance bounds, role permission middleware, and Flutter display surfaces. Student and linked-parent API paths pass the updated attendance/examination suites (**14 tests / 178 assertions**); full Laravel suite passes (**108 tests / 1,582 assertions**). Flutter analysis and 3 widget tests pass. Android APK build, release signing and authenticated device/browser acceptance remain incomplete. |
| 2026-12-10 | Mobile learner fee history | Added a role-restricted `/finance/me` feed of tenant-scoped invoices and receipts for email-linked students/guardians, bounded to 100 of each and including outstanding balances and currency. Finance tests pass (**10 tests / 259 assertions**) and the full Laravel suite passes (**108 tests / 1,598 assertions**); parent ledger access remains forbidden. Flutter analysis and 3 widget tests pass. Payment submission/processing and device/browser acceptance remain incomplete. |
| 2026-12-09 | Milestone 8 — SaaS operations | Implemented additive migration 32 for subscription plans, institution subscriptions, support tickets/messages, plan/subscription/support/usage APIs, Super Admin RBAC, tenant support ticket creation, and read-only entitlement enforcement. Migration 32 applied to development; focused feature tests pass 2 tests / 17 assertions, web typecheck/build pass, and `/platform` plus platform/support routes are registered. Live billing, automated renewal/scheduling, and browser acceptance remain incomplete. |
| 2026-12-11 | Cross-institution student transfer | Added additive migration 000003, source/destination tenant-bound records, consentor/date/source-admin attestation, a minimal identity/contact/guardian/academic snapshot, source and destination decisions, prior-school history, transactional destination admission/source withdrawal, audit events, API routes, and proxy allowlisting. Isolated PostgreSQL migration apply/rollback/reapply passed; migration is applied to development with zero transfer rows. The transfer feature tests pass 2 tests / 74 assertions and the full StudentManagementTest file passes 21 tests / 473 assertions. The connected UI supports initiating, reviewing, approving/rejecting, and paginating requests; web typecheck passes. Authenticated browser acceptance remains pending. |
| 2026-12-09 | Milestone 8 follow-up — system report | Added the Super Admin `/api/v1/platform/report` aggregate covering institution, subscription, membership/student/employee, and support-ticket counts, plus report cards in `/platform`. Focused subscription/support tests pass 2 tests / 22 assertions and web typecheck passes. |
| 2026-12-09 | API authentication fix — easy production-readiness item | Added API-wide JSON authentication rendering and prevented unauthenticated `api/*` requests from resolving a missing web login route. Direct report smoke now returns HTTP 401 JSON; AuthTenantAccessTest passes 10 tests / 75 assertions. |
| 2026-12-09 | Milestone 8 follow-up — global settings | Implemented additive migration 33 for platform settings, a Super Admin settings permission, read/update APIs, audit events, and a connected `/platform` settings form. Settings verification passes 2 subscription/support tests / 30 assertions and web typecheck passes. |
| 2026-12-09 | Institution dashboard — easy module gap | Added tenant `/api/v1/institution/dashboard` live counts for students, employees, active members, daily attendance, published results, important notices, outstanding fees, and recent payments. AuthTenantAccessTest passes 10 tests / 81 assertions; the Next.js root dashboard displays authenticated institution cards and web typecheck passes. |
| 2026-12-09 | Institution branding — logo upload | Added migration 35 for private institution logo metadata, validated PNG/JPEG/WebP logo upload/replacement, tenant-authorized private retrieval, audit events, root-dashboard upload/preview control, and proxy routes. AuthTenantAccessTest passes 12 tests / 104 assertions; web typecheck and production build pass. |
| 2026-12-09 | Institution settings | Added migration 36 for tenant locale, date format, Asia/Dhaka timezone, BDT currency and receipt-footer defaults. Added audited settings read/update APIs, `/institution-settings` workspace, navigation and translations. AuthTenantAccessTest passes 13 tests / 117 assertions; web typecheck and production build pass. |
| 2026-12-09 | Student XLSX import/export | Added PhpSpreadsheet 5.12.0, GD/ZIP API image support, tenant `/students/import.xlsx` and `/students/export.xlsx` routes, a 1,000-row real-workbook importer, formula-safe exporter, and connected student workspace controls. Focused StudentManagementTest XLSX import/export passes 1 test / 16 assertions; web production build/typecheck pass. PDF student export remains incomplete. |
| 2026-12-09 | Branches and academic calendar | Added migration 34 for tenant-scoped institution branches and academic-calendar holidays/events. APIs, Bengali/English workspace, navigation, audit events, composite tenant foreign keys and date/status constraints are implemented. Focused tenant test passes 11 assertions in the AuthTenantAccessTest suite; web typecheck/build and `/academic-calendar` HTTP 200 pass. Authenticated browser acceptance remains pending. |
| 2026-12-09 | Milestone 8 follow-up — subscription scheduling | Added `subscriptions:update-states` daily scheduled command for trial/active-to-grace, grace-to-expired, and cancelled read-only transitions. Focused tests pass 3 tests / 38 assertions, syntax/schedule verification pass, and state changes write audit events. Live renewal and payment-provider automation remain external blockers. |
| 2026-12-09 | Production readiness — scheduler runner | Added an optional `scheduler` Docker Compose profile running `php artisan schedule:work`. The profile build and container startup passed; scheduled-task list and scheduler log confirm finance and subscription tasks are registered and the worker is running. |
| 2026-12-09 | Production readiness — backup and restore | Added PostgreSQL custom-format backup and isolated restore scripts plus a Docker backup profile. A real dump was created and restored into `ems_restore_test`; source and restore both contain 100 public tables and 33 migration records. The restore target is removed after verification. |
| 2026-12-09 | Milestone 9 — Flutter | Added Sanctum login/me/logout API client, institution membership selection, encrypted Android secure session storage, role-aware teacher/student/parent dashboard context, Bengali/English preferences, notice/routine reads, and API timeout/offline/error states. Flutter analysis passes and 3 widget tests pass. Debug APK compilation previously hit artifact-host and Gradle errors; release signing, dedicated mobile business workflows and device acceptance remain incomplete. |
| 2026-12-10 | Android build retry | Corrected the documented APK command to restore packages first and added persistent Gradle/pub cache volumes; Docker Compose configuration validates. The retry restored Flutter packages and installed Android SDK components, but Gradle `assembleDebug` produced no further output or APK for over 35 minutes and was interrupted. APK remains unverified; release signing and device acceptance are still pending. |
| 2026-12-11 | Android debug APK attempt | Flutter dependencies restored, but `assembleDebug` failed because Android NDK `27.0.12077973` is absent. SDK manifest downloads returned connection refused, preventing installation; APK remains unverified. |
| 2026-12-11 | Student ID-card institution branding | Connected the existing tenant-authorized institution logo to the minimized student ID-card response and print view. StudentManagementTest verifies logo availability and URL with/without an uploaded logo; configurable theme, footer and layout were completed in the follow-up below. |
| 2026-12-11 | Configurable student ID-card branding | Added tenant institution settings for allowlisted card color themes, optional footer, and landscape/portrait layout, applied them to the printable card, and documented the remaining browser-acceptance gap. Focused API tests passed 2 tests / 81 assertions; web typecheck passed; migrations applied locally. |
| 2026-12-11 | Student progression report export | Added an all-filtered-results CSV export that retrieves all pages using a snapshot of the active report filters through the tenant-authenticated API proxy; current-page export remains available. Web typecheck passed; authenticated browser acceptance pending. |
| 2026-12-11 | Current regression baseline | Full Laravel suite passed 108 tests / 1,617 assertions on the isolated acceptance database before the final ID-card layout migration; focused tests passed after the migration. |
