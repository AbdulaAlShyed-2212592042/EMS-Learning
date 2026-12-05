# EMS Web and Android Application: Architecture Baseline

**Status:** Core identity, tenant boundary, academic structure, student/attendance, and teacher/employee APIs implemented; other detailed business-module schemas remain to be finalized
**Scope:** Responsive web application, Laravel REST API, and Flutter Android client

## 1. Architecture goals

- Keep every institution's data isolated and every action authorized.
- Support school, college, and madrasa academic structures without institution-specific forks.
- Keep financial records auditable; never silently delete or rewrite issued receipts.
- Support Bengali and English, BDT, and configurable date formats.
- Deliver modules incrementally while preserving a buildable, testable system.
- Allow independent source inspection, reproducible builds, deployment, and handover.

## 2. Proposed technology

The requirements document specifies the following stack. It is in use for the development foundation:

| Concern | Proposed technology |
|---|---|
| Web frontend | React / Next.js with TypeScript |
| Backend | Laravel / PHP REST API |
| Mobile | Flutter Android application |
| Primary database | PostgreSQL |
| Cache and background jobs | Redis |
| Local infrastructure | Docker Compose |
| File storage | Private object storage with short-lived authorized downloads |
| Notifications | Provider adapters for email/SMS/push; provider selection remains open |
| Source control | Client-controlled Git repository |

Use supported stable releases and record versions in dependency manifests and lockfiles. Do not add a package, provider, or recurring service without documenting its purpose, license, and cost.

## 3. Logical system

```text
Browser
  -> Next.js web application
       -> Laravel REST API
            -> PostgreSQL
            -> Redis-backed jobs and cache
            -> Private object storage
            -> Approved external providers
Flutter Android application
  -> Laravel REST API
```

The Laravel application should begin as a modular monolith rather than a collection of microservices. Keep module boundaries explicit in code and API contracts so components can evolve later without introducing distributed-system complexity at the start.

Run the API, web application, PostgreSQL, and Redis in the Docker-based local development environment. The Flutter client remains a separate app in the same repository and consumes the versioned REST API.

### Suggested application boundaries

- **Identity and access:** accounts, sessions, role assignments, permissions, and administrative authentication.
- **Institution administration:** tenant profile, branches, academic year/session, configuration, and staff access.
- **Academics:** classes, sections, groups, subjects, departments, shifts, semesters, Jamats, and Marhalas.
- **People and records:** students, guardians, teachers, employees, documents, enrollment history, promotion/repetition decisions, previous-school records, scholarships, and status changes.
- **Attendance and communication:** attendance events, notices, delivery preferences, and notification jobs.
- **Finance:** fee plans, invoices, payments, adjustments, refunds, receipts, expenses, accounts, and payroll workflows.
- **Teaching and assessment:** routines, assignments, examinations, marks, grading rules, results, and publication.
- **Institution services:** library, transport, hostel, inventory, and certificates.
- **Platform operations:** institution approval, subscriptions, support tickets, usage, and global settings.
- **Shared services:** localization, reporting/export, audit events, file access, and background processing.

## 4. Tenant isolation and authorization

Tenant isolation is a release-blocking security property, not merely a UI filter.

- Resolve the active institution from a verified authenticated membership, never from an untrusted request parameter alone.
- Require tenant context on institution-owned records and enforce it in backend authorization and data-access paths.
- Include tenant identity in relevant uniqueness rules and relationships.
- Add negative tests proving that users cannot read, change, export, or infer another institution's records by changing IDs, filters, or request payloads.
- Restrict cross-tenant access to explicitly authorized Super Admin/support workflows; log and review these actions.
- Evaluate PostgreSQL row-level security as defense in depth during detailed design. Do not treat it as a substitute for application authorization and tests.
- Define custom roles as explicit permissions with least privilege. Apply authorization on every API action, including exports and downloads.

The implemented identity boundary uses `X-Institution-ID` containing an institution public ULID, and resolves it only through the authenticated user's active membership and an active institution. Tenant role assignment is protected by composite foreign keys matching both membership and role to the same institution. Automated tests cover denied cross-tenant profile reads/writes, permission denials, and database rejection of cross-tenant role assignment. These guarantees currently apply to the implemented core endpoints; they are not a claim that future modules are isolated.

The academic module uses tenant-owned academic years and configurable class levels; sessions belong to a year, and classes, sections, groups, shifts, subjects, class/section offerings, and teacher assignments are tenant-scoped. Lifecycle updates preserve history and block inactive academic placements. New employee subject assignments reference normalized subject rows and require active subject offerings for the selected class/section/session. Enrollment reporting supports year/session/class filters. Academic search/list APIs are paginated where applicable, and year/class-level backfills preserve existing session and class data.

The initial student module applies the same boundary to academic assignments, student queries, lifecycle actions, CSV import/export, and private photo/document reads. The teacher/employee module uses institution-scoped employee numbers, employee/account membership constraints, employment/status history, qualifications, class/section teaching assignments, private file metadata, and leave workflows. Server-side permission middleware protects every employee endpoint; composite tenant foreign keys constrain employee and academic relations; lifecycle, uploads, and leave decisions emit audit events. Employee API tests cover duplicate IDs, tenant denial, permissions, uploads, assignment validation, lifecycle, overlap rules, and leave approval. Student and employee uploads use the private local disk; production object storage, malware scanning, and retention controls remain unconfigured. The Next.js browser app uses a same-origin proxy that keeps the Laravel bearer token in an HttpOnly cookie and forwards tenant context; it does not replace Laravel authorization. Authenticated browser end-to-end and CSRF verification are outstanding.

Student progression is transactional: it closes the active enrollment, creates the target enrollment, stores the academic decision/failed-subject notes, and writes an audit event. Bulk decisions are capped at 100 and commit or roll back as one transaction. Explicit result review is required because the examination/results module does not yet exist; failed results require repetition, and a configured lower class level is rejected. Readmission starts a new enrollment and retains the withdrawal history. Scholarship approval uses separate permissions and does not change fees. Previous-school documents reuse tenant-scoped private student documents. The Next.js `/academic-records` workspace provides promotion/repetition, bulk promotion, transfer, withdrawal/readmission, previous-school, scholarship, print-card, and paginated-report flows; its authenticated workflows and migration 18 are not yet runtime-verified.

The detailed design must document tenant creation, membership changes, support access, data export, deletion/retention, and incident response before production data is used.

## 5. Financial integrity

- Record payment attempts and verified provider transactions separately from invoices and receipts.
- Make payment callbacks idempotent and verify them using the selected provider's documented method.
- Generate receipt numbers within the correct institution scope and prevent duplicates under concurrent payments.
- Preserve issued receipts. Corrections should create linked cancellation, reversal, refund, or adjustment records with actor, reason, timestamp, and audit history.
- Keep fee calculations deterministic and covered by tests for partial payments, advance payments, discounts, waivers, late fees, and previous dues.
- Make due-date reminders configurable per institution and execute them through monitored background jobs.
- Never automatically block physical attendance or examination participation because of unpaid fees.

The selected payment provider, settlement/reconciliation approach, refunds, and applicable compliance responsibilities remain open decisions.

## 6. Data and file handling

The [ER diagram](DATA_MODEL.md) is a logical overview. Identity, academic, student, employee, and attendance schemas are represented by migrations 1–17 as previously reported applied; student progression/records migration 18 has been authored but is not yet applied or verified. Finalize detailed migrations and constraints for every remaining module before implementation. The model must cover institution ownership, historical academic enrollment, user memberships, permission assignments, finance ledger/audit history, and references between records.

- Store personal and financial data only where required and define retention/export rules.
- Validate uploaded file type and size, store files privately, and authorize every download.
- Bind previous-school document references to the same tenant and student; keep academic-decision and prior-school history append-only through the API.
- Keep secrets out of source control; use managed secret configuration per environment.
- Encrypt transport with HTTPS and use provider-supported encryption at rest.
- Define backup frequency, retention, restore objectives, and routinely demonstrate restoration.

## 7. Web experience and localization

- Use a responsive shared application shell with navigation and dashboard content determined by role and permissions.
- Provide separate workflows for Super Admin, Institution Admin, Teacher, Student, Parent/Guardian, and Accountant.
- Keep emergency information, payment access, receipt history, and essential academic information available when optional digital restrictions apply.
- Use a shared English/Bengali translation context for existing web workspaces; preserve the browser language preference in a validated cookie and initialize the server-rendered document language from it.
- Bundle Noto Sans Bengali for web UI text and format dates, numbers, and BDT amounts for the selected locale without changing stored values or API payloads.
- Forward only supported `en`/`bn` language preferences to the API. Apply locale per request and restore it afterward so long-lived workers cannot leak a prior request's language; unsupported values use the configured supported fallback.
- Persist the Flutter readiness scaffold's language preference locally. Mobile localization does not imply that business workflows exist.
- Examinations and results are database-backed tenant modules. Calculation is performed by a dedicated Laravel service, grading ranges are institution-owned, and publication and correction are audited.
- Examination marks preserve raw decimal values and distinguish present, absent, and exempt. Published results are read-only through ordinary marks endpoints.
- Institution custom roles use the existing membership/role/permission tables. Role public ULIDs, tenant-scoped queries, built-in-role protection, platform-permission exclusion, assignment safeguards, and audit events enforce role management boundaries.
- Classroom routines and homework are tenant-owned records bound to the same-institution academic session, class, optional section, subject, and optional active employee. Routine overlap and homework date integrity are enforced in the database and API.
- Notice board records are tenant-owned and audience-filtered. Published notices expose role-appropriate feeds and per-membership read state; external notification delivery is not claimed until a provider adapter is implemented.
- Review keyboard navigation, focus visibility, labels, contrast, and narrow-screen layouts as part of acceptance.

Detailed screen designs, user journeys, and translated terminology require client review before implementation.

## 8. External integrations

Implement external services behind small provider adapters and choose providers only after approval. Keep credentials and environment configuration separate from source code. Test integrations in provider sandbox environments where available. Record delivery failures and provide controlled retry/reconciliation workflows; do not represent an unverified payment or notification as successful.

Providers still to select include online payment, SMS, email, object storage, and hosting/monitoring. QR/biometric attendance and WhatsApp sharing require separate feasibility, privacy, and provider review.

## 9. Environments and delivery quality

Plan separate development, test/staging, and production environments. The repository should include reproducible dependency installation, configuration templates without secrets, database migrations, automated tests, and deployment documentation.

Required checks before release:

- Unit and integration tests for business rules.
- API authorization and tenant-isolation tests.
- End-to-end tests for critical role workflows and payment/receipt journeys.
- Localization and responsive-browser checks.
- Backup restoration, deployment, and rollback exercises.
- Dependency and security review appropriate to the approved release.

## 10. Open architecture decisions

Resolve these during discovery and record the decisions before implementation:

- Hosting region, data residency expectations, backup location, and operational ownership.
- Authentication approach, two-factor provider, session policy, and account recovery.
- Exact browser and Flutter token/session lifecycle, including account revocation and device logout.
- Payment/SMS/email vendors and their sandbox, transaction, and recurring fees.
- Institution onboarding, tenant support access, export, retention, and closure policy.
- Data migration format and validation responsibility.
- Performance targets, user volume, availability objectives, and support hours.
- Android minimum OS version, target devices, app distribution, and release/signing ownership.
- Whether any custom reporting, document, or integration requirements alter the proposed scope.
