# Authentication, Tenancy, Academic, Student, Employee, Attendance, Finance, Library, Transport, and Certificate APIs

This contract documents the implemented identity/onboarding, academic structure, student-management, student progression/academic-record, teacher/employee, attendance, fee/payment, account-ledger, library, transport, and student-certificate APIs. Payroll and other EMS modules are not described as implemented.

## Setup

Apply the migrations and seed the global permission catalog and platform role:

```powershell
docker compose exec -T api php artisan migrate --force
docker compose exec -T api php artisan db:seed --force
```

Institution registration creates its tenant-local built-in roles and permissions. The initial institution is `pending` until an authorized platform Super Admin approves it.

## Request language

The API accepts `Accept-Language: en` or `Accept-Language: bn`. The Next.js authentication and authenticated API proxies forward only these supported values from the `ems_locale` cookie. Unsupported or missing values use the configured application locale when it is supported, otherwise English. The API applies the locale only for the current request and restores the previous locale afterward. Laravel validation responses use Bengali translations for common validation rules and the framework's English messages as the fallback; localization does not change response fields or business data.

## Authentication

All endpoints are under `/api/v1`. Login uses an email/password and returns a Sanctum bearer token with a 60-minute expiry. Login is limited to five attempts per minute per source; registration is limited to three. Passwords are hashed, and login attempts are recorded.

### `POST /auth/login`

Request:

```json
{
  "email": "admin@example.test",
  "password": "a-strong-password",
  "device_name": "web"
}
```

Success returns `data.access_token`, `data.token_type`, `data.expires_at`, and a minimal user summary. Invalid credentials return `401` with a generic message.

### `GET /auth/me`

Requires `Authorization: Bearer <token>`. Returns the account and its institution memberships, statuses, and role slugs. Pending institutions are included so their administrators can check onboarding.

### `POST /auth/logout`

Requires a bearer token. Revokes the current token and returns `204 No Content`; other device tokens are not revoked.

## Institution registration and onboarding

### `POST /institutions/register`

Creates an account, a pending institution, an active owner membership, default institution roles, and an audit event in one transaction. It does not issue a token. Required fields:

- `institution_name`
- `institution_type`: `school`, `college`, or `madrasa`
- `admin_name`
- `admin_email`
- `admin_password` and `admin_password_confirmation` (minimum 12 characters with letters, mixed case, and numbers)

`institution_email` and `institution_phone` are optional. The endpoint returns `201 Created` with public ULIDs and `status: pending`.

### `GET /onboarding/status`

Requires a bearer token. Returns the authenticated user's institution memberships and onboarding status.

## Browser application session

The Next.js browser app does not expose Sanctum tokens to client-side JavaScript:

- `POST /api/auth/login` forwards credentials to Laravel and stores the returned token in an `HttpOnly`, `SameSite=Lax` cookie. The browser receives the user summary and expiry, not the token.
- `POST /api/auth/logout` revokes the current Laravel token before clearing the cookie.
- `/api/ems/*` is a same-origin, no-store proxy for allowlisted authentication, academic, student, employee, attendance, classroom, finance, library, transport, and certificate API paths. It supplies the bearer token server-side and forwards `X-Institution-ID` for tenant operations.
- Browser UI requests use this proxy. The Laravel API remains the authorization boundary; the proxy does not replace tenant or permission checks.

The cookie is marked `Secure` in production. HTTPS deployment, explicit CSRF defenses, and authenticated browser end-to-end testing are still required before production.

## Tenant-scoped institution API

These endpoints require a bearer token and `X-Institution-ID: <institution-public-ulid>`. The API resolves the institution only if it is active and the authenticated user has an active membership. A missing header returns `400`; a nonexistent, inactive, or non-member institution returns `404`.

| Method | Path | Required permission |
|---|---|---|
| `GET` | `/institution` | `institution.read` |
| `PATCH` | `/institution` | `institution.update` |
| `GET` | `/institution/members` | `members.read` |

Profile updates accept `name`, `email`, `phone`, and `address`. Tenant membership and role relationships are protected by database constraints. Permission checks run server-side; a denied action returns `403`.

## Academic setup and student management

All routes below require a bearer token, an active institution membership, `X-Institution-ID`, and the listed tenant permission. Student and academic public IDs are ULIDs. The server scopes reads, validation, writes, downloads, and exports to the resolved institution.

| Method | Path | Required permission | Purpose |
|---|---|---|---|
| `GET` | `/academic-structure` | `academics.read` | Aggregate years, class levels, sessions, classes/sections, groups, shifts, departments, subjects, current offerings, and class teachers |
| `GET/POST/PATCH` | `/academic-years[/{year-public-ulid}]` | `academics.read/write` | Search/list, create, or update tenant academic years and lifecycle status |
| `GET/POST/PATCH` | `/academic-class-levels[/{level-public-ulid}]` | `academics.read/write` | Search/list, create, or update configurable bilingual class levels and display order |
| `GET/POST/PATCH` | `/academic-sessions[/{session-public-ulid}]` | `academics.read/write` | Search/list, create, or update sessions linked to an academic year |
| `GET/POST/PATCH` | `/academic-classes[/{class-public-ulid}]` | `academics.read/write` | Search/list, create, or update classes, level, status, and nullable capacity |
| `POST` | `/academic-classes/{class-public-ulid}/sections` | `academics.write` | Create a section belonging to that class |
| `PATCH` | `/academic-classes/{class-public-ulid}/sections/{section-public-ulid}` | `academics.write` | Update section name, status, or nullable capacity |
| `POST/PATCH` | `/academic-groups[/{group-public-ulid}]` | `academics.write` | Create or update a tenant group |
| `POST/PATCH` | `/academic-shifts[/{shift-public-ulid}]` | `academics.write` | Create or update a tenant shift |
| `GET/POST/PATCH` | `/academic-departments[/{department-public-ulid}]` | `academics.read/write` | Search/list, create, or update institution departments |
| `GET/POST/PATCH` | `/academic-subjects[/{subject-public-ulid}]` | `academics.read/write` | Search/list, create, or update subjects with bilingual names, type, optional department, and credit hours |
| `POST` | `/academic-classes/{class-public-ulid}/subjects` | `academics.write` | Replace active class/session/optional-section subject offerings while preserving ended history |
| `POST` | `/academic-classes/{class-public-ulid}/class-teacher` | `academics.write` | Assign an active same-tenant teacher to a class/section/session; prior assignment is ended and retained |
| `GET` | `/academic-reports/enrollment-summary` | `academics.read` | Return active/pending enrollment totals grouped by year/session and class with optional filters |
| `GET` | `/students` | `students.read` | Search/filter and paginate students |
| `POST` | `/students` | `students.create` | Submit a pending admission |
| `GET` | `/students/{student-public-ulid}` | `students.read` | View a profile, guardians, enrollment history, documents, and status history |
| `PATCH` | `/students/{student-public-ulid}` | `students.update` | Update validated profile information |
| `POST` | `/students/{student-public-ulid}/approve` | `students.approve` | Approve a pending admission and activate its enrollment |
| `POST` | `/students/{student-public-ulid}/reject` | `students.approve` | Reject a pending admission with a reason |
| `POST` | `/students/{student-public-ulid}/transfer` | `students.transfer` | Close the active enrollment and create a new one, retaining history |
| `POST` | `/students/{student-public-ulid}/cross-institution-transfers` | `students.transfer` | Request a source-attested transfer to another active institution |
| `GET` | `/student-transfers` | `students.transfer` | List this institution's outgoing and eligible incoming transfer requests |
| `POST` | `/student-transfers/{transfer-public-ulid}/source-approve` | `students.transfer` | Approve an outgoing transfer before its student details are shared with the destination |
| `POST` | `/student-transfers/{transfer-public-ulid}/destination-decision` | `students.transfer` and `students.approve` | Reject a request or accept it and approve the new destination admission |
| `POST` | `/students/{student-public-ulid}/withdraw` | `students.withdraw` | Withdraw a student and close the active enrollment |
| `GET/POST` | `/students/{student-public-ulid}/documents` | `students.documents.read/write` | List/upload private admission documents |
| `GET` | `/students/{student-public-ulid}/documents/{document-public-ulid}/download` | `students.documents.read` | Authorized private download |
| `GET/POST` | `/students/{student-public-ulid}/photo` | `students.documents.read/write` | Authorized private photo read/upload |
| `POST` | `/students/import.csv` | `students.import` | Import up to 1,000 validated CSV rows |
| `GET` | `/students/export.csv` | `students.export` | Export filtered results as formula-safe CSV |

Academic year, class-level, session, class, department, and subject list endpoints support validated search/filter/pagination parameters. The enrollment report accepts academic year, session, and class filters. Existing sessions are migrated to tenant-owned years; older API clients that omit a year when creating a session use a compatibility year matching the session name. Academic names and levels remain institution-configurable rather than hard-coded for schools, colleges, or madrasas.

Student list filters include `q`, `status`, `academic_session_id`, `class_id`, `section_id`, `page`, and `per_page`. Admission and transfer assignments must reference academic records in the same tenant; a section must belong to the selected class. Student numbers and birth registration numbers are institution-unique. Roll numbers are unique within the institution/session/class/section/group/shift context. Closed/inactive years, sessions, classes, sections, groups, and shifts are retained rather than deleted; inactive placements cannot be used for new enrollment.

Admission requires `full_name`, `gender`, `date_of_birth` (before today), `academic_session_id`, `class_id`, and `roll_number`. `student_number` is optional and generated as `STU-<ULID>` when omitted. `section_id`, `group_id`, `shift_id`, personal contact fields, and up to five guardians are optional. A guardian requires a name and relationship.

Example:

```json
{
  "full_name": "Ayesha Rahman",
  "full_name_bn": "আয়েশা রহমান",
  "gender": "female",
  "date_of_birth": "2014-03-12",
  "academic_session_id": "01J...",
  "class_id": "01J...",
  "section_id": "01J...",
  "roll_number": "12",
  "guardians": [
    {
      "full_name": "Karim Rahman",
      "relationship": "father",
      "phone": "+8801700000000",
      "is_primary": true
    }
  ]
}
```

Admissions start in `pending` state. Approval, rejection, transfer, and withdrawal record status/audit history. A transfer preserves the previous enrollment and creates a new active enrollment. Rejected/withdrawn students cannot use the active transfer flow.

The `/students/{student}/transfer` route is an intra-institution academic placement change. Cross-institution transfers use a separate two-approval workflow: a source administrator submits the destination institution's public ID, consentor name/date, and reason; that administrator's identity is recorded as the consent attestation. The source institution must approve before the destination can view the request or its data. A destination decision requires both `students.transfer` and `students.approve`; accepting requires a destination academic session, class, roll number, and reason, creates and approves a new destination student admission, and withdraws the source student in the same transaction. Rejection leaves the source admission and enrollment unchanged. The source student record, status history, and prior enrollment remain stored.

Only student identity/contact fields, guardian names/contact/relationship, and a source institution/class/session/year summary are copied. Photos, uploaded documents, attendance, fees, and medical information are excluded. The destination records the source summary as previous-school history. At most one pending cross-institution transfer is allowed per source student; all transfer lookups are scoped to either the source or destination tenant. The authenticated `/students` UI supports consent attestation, source approval, destination acceptance/rejection, and request pagination. Authenticated browser acceptance remains pending.

### Student progression and academic records

The following routes require an active tenant and the listed permission. Student, enrollment, session, scholarship, and document lookups are scoped to that tenant.

| Method | Path | Required permission | Purpose |
|---|---|---|---|
| `POST` | `/students/{student}/promote` | `students.promote` | Record an individual promotion or class repetition, close the former enrollment, create the next enrollment, and retain the academic decision |
| `POST` | `/students/promotions/bulk` | `students.promote` | Process 1–100 individual decisions in one all-or-nothing transaction |
| `POST` | `/students/{student}/readmit` | `students.readmit` | Readmit a withdrawn student with a new active enrollment and status history |
| `GET` | `/students/{student}/academic-history` | `students.read` | Return enrollment, promotion/repetition, failed-subject, previous-school, scholarship, and status history |
| `GET/POST` | `/students/{student}/previous-schools` | `students.read` / `students.academic_records.manage` | List or append previous-institution/class/year/result notes; records are not updated or deleted |
| `GET/POST` | `/students/{student}/scholarships` | `students.read` / `students.scholarships.manage` | List or submit a merit/need-based/other award for a tenant academic session |
| `POST` | `/students/{student}/scholarships/{scholarship}/approve` | `students.scholarships.approve` | Approve a pending scholarship with an audited decision reason |
| `POST` | `/students/{student}/scholarships/{scholarship}/reject` | `students.scholarships.approve` | Reject a pending scholarship with an audited decision reason |
| `GET` | `/students/{student}/id-card` | `students.read` | Return a minimized, tenant-scoped printable-card data set |
| `GET` | `/academic-reports/student-progression` | `students.reports.read` | Paginate promotions, repeated students, transfers, withdrawals, readmissions, or scholarships |

Promotion requests require target session/class/roll number, decision (`promoted` or `repeated`), academic result (`passed`, `failed`, or `not_assessed`), and a reason. `failed` requires at least one subject/examination record and can only be recorded with a repetition in the same class. A passed student cannot be marked as repeating. Configured class-level ordering prevents promotion to a lower level. Target placement must be active, belong to the institution, use a different session, and not duplicate an active enrollment or roll number. The default effective date is the target session start date.

There is no examination/results module yet. Academic result and failed-subject details are therefore an explicit administrator-reviewed decision, not an automatically calculated grade. `not_assessed` is allowed only as a documented manual decision. The `students.promote` permission gates the decision; promotion does not create an additional pending-approval queue.

Bulk promotion accepts an `items` array; every student has their own target placement and decision. The transaction is rolled back if any student is ineligible, a placement is invalid, or a duplicate constraint fails. The maximum batch size is 100. Readmission is limited to withdrawn students, requires a valid active/planned session and class, and retains the withdrawal record and former enrollment.

Previous-school documents use the existing private student-document upload endpoint with category `previous_academic_record`. A previous-school row may reference only a document belonging to the same student and institution; downloads still require `students.documents.read`. Previous-school and academic history rows are append-only through the API.

Scholarship values are either a positive BDT amount in minor units or a percentage from 0 to 100. Effective and expiry dates must fit the linked academic session. Scholarships require a separate approval permission and decision reason. Approved scholarships are applied automatically to eligible invoices within the approved cap; applications and invoice allocations remain auditable.

The ID-card endpoint returns student name/ID/photo URL, active class/section/session, institution name/contact and uploaded institution-logo availability/URL, the configured emerald/blue/maroon theme, optional footer, landscape/portrait layout, and one primary contact. It intentionally omits date of birth and address. Institution administrators configure the branding in institution settings; the web print view uses those settings. Authenticated browser verification remains incomplete. Progression reports support `type`, search, and pagination; academic-session filtering applies to promotions, repetitions, transfers, and scholarships, while status filtering applies to scholarships. Withdrawal/readmission events do not currently have a direct enrollment/session link and therefore have no session filter. The web UI offers both current-page and all-filtered-result formula-safe CSV exports; full export retrieves the report pages using the same authorized tenant-scoped filters.

### Upload and CSV limits

- Student photo: JPEG, PNG, or WebP; maximum 5 MB.
- Admission document: PDF, JPEG, or PNG; maximum 10 MB.
- Files are stored on the private local disk, not a public web directory. Reads require tenant and document-read authorization and return private/no-store caching.
- CSV import is limited to 5 MB and 1,000 data rows; invalid or duplicate rows are reported without suppressing valid rows. Export neutralizes spreadsheet formula prefixes.
- XLSX import/export and PDF export are not implemented.

Academic session, class, and section records support validated updates; class/section capacity is optional. Department and subject codes are unique within an institution. Composite foreign keys and tenant-scoped lookup prevent linking an offering, section, teacher, or subject from another institution. Replacing a class's subject offerings ends current rows rather than deleting the offering history. Class-teacher assignment validation requires an active teacher and a section belonging to the selected class. Important academic changes are audit logged.

Branches and academic calendars/holidays are implemented in additive migration 34. Cross-institution student transfer is implemented in additive migration `2026_12_11_000003_create_student_institution_transfers.php` and API-tested. Student progression, previous-school records, scholarships, and print-card support have separate verification evidence below.

Built-in institution roles are `institution_admin`, `accountant`, `teacher`, `student`, `parent`, and `librarian`. The registration flow assigns `institution_admin`; role/member invitation and self-service assignment workflows are not implemented yet.

## Teacher and employee management

All employee routes require a bearer token, active institution membership, `X-Institution-ID`, and the listed tenant permission. Employee public IDs are ULIDs. Employee profile, employment-history, assignment, leave, photo, and document queries are scoped to the resolved institution; composite foreign keys additionally constrain employee and academic references.

| Method | Path | Required permission | Purpose |
|---|---|---|---|
| `GET` | `/employees` | `employees.read` | Search/filter and paginate employees |
| `POST` | `/employees` | `employees.create` | Register a teacher or staff member |
| `GET` | `/employees/{employee-public-ulid}` | `employees.read` | Read profile, qualifications, assignments, history, documents and leave |
| `PATCH` | `/employees/{employee-public-ulid}` | `employees.update` | Update validated personal/contact fields, linked account and qualifications |
| `PATCH` | `/employees/{employee-public-ulid}/teaching-assignments` | `employees.assignments.manage` | Replace a teacher's active subject/class/section assignment list |
| `POST` | `/employees/{employee-public-ulid}/transfer` | `employees.transfer` | Record an intra-institution department/designation/employment-type change |
| `POST` | `/employees/{employee-public-ulid}/resign` | `employees.resign` | Record resignation and close active employment/teaching history |
| `POST` | `/employees/{employee-public-ulid}/terminate` | `employees.terminate` | Record termination and close active employment/teaching history |
| `GET/POST` | `/employees/{employee-public-ulid}/documents` | `employees.documents.read/write` | List or upload private employee documents |
| `GET` | `/employees/{employee-public-ulid}/documents/{document-public-ulid}/download` | `employees.documents.read` | Authorized private document download |
| `GET/POST` | `/employees/{employee-public-ulid}/photo` | `employees.documents.read/write` | Authorized private photo read/upload |
| `GET` | `/employees/me` | `employees.leave.read` | Read the signed-in user's linked employee profile |
| `GET` | `/employees/leave-applications` | `employees.leave.read` | List own requests, or institution requests for leave managers |
| `POST` | `/employees/{employee-public-ulid}/leave-applications` | `employees.leave.apply` | Apply for own leave or submit on behalf of staff with manager permission |
| `POST` | `/employees/leave-applications/{leave-public-ulid}/approve` | `employees.leave.approve` | Approve a pending leave request |
| `POST` | `/employees/leave-applications/{leave-public-ulid}/reject` | `employees.leave.approve` | Reject a pending leave request with a reason |

Employee registration requires `full_name`, `employee_type` (`teacher` or `staff`), `designation`, `employment_type` (`permanent`, `contract`, `part_time`, or `temporary`), and `joined_on`. `employee_number` is unique per institution and is generated as `EMP-<ULID>` when omitted. Personal details, department, qualifications, an active institution-member account link, and teacher assignments are optional. Teacher assignment references must belong to this institution, and any section must belong to the selected class. Profile edits do not rewrite employment history; use the transfer workflow for employment changes.

Employee list filters: `q`, `status` (`active`, `resigned`, `terminated`), `employee_type`, `employment_type`, `department`, `page`, and `per_page` (maximum 100). A linked user account must be an active member of the same institution; account linking does not create credentials or change roles. New normalized teacher-subject assignments reference a subject actively offered for that institution's selected session/class/section; existing legacy free-text assignment rows remain readable.

Photo uploads accept JPEG, PNG, or WebP up to 5 MB. Documents accept PDF, JPEG, or PNG up to 10 MB and require a category (`identity`, `qualification`, `contract`, `other`). Files use the private local disk and authorized tenant-scoped reads with private/no-store caching. Production object storage, malware scanning, retention rules, and authenticated browser verification remain outstanding.

Leave types are `annual`, `sick`, `parental`, `unpaid`, and `other`; states are `pending`, `approved`, and `rejected`. Pending/approved date overlaps for the same employee are rejected. Employees can only apply for themselves unless their role has `employees.leave.manage`; self-approval is denied. These overlap and self-approval policies, the leave categories, employment types, and textual department/designation/subject fields are initial configurable product assumptions; leave balances, calendars, payroll, performance management, and cross-institution staff transfer are not implemented.

## Attendance management

Attendance routes require an active tenant membership and use institution-scoped public IDs. Institution administrators and teachers receive `attendance.manage` for institution-wide rosters/reports and `attendance.write` for recording; students and parents retain `attendance.read` but are intentionally denied access to whole-class rosters until secure student/guardian account linking and self-only attendance endpoints exist.

| Method | Path | Required permission | Purpose |
|---|---|---|---|
| `GET` | `/attendance/students` | `attendance.manage` | List students enrolled in a session/class/optional section on a date with current marks |
| `PUT` | `/attendance/students` | `attendance.write` | Bulk create/correct `present`, `absent`, or `late` student marks |
| `GET` | `/attendance/employees` | `attendance.manage` | List employees employed on the selected date with current marks |
| `PUT` | `/attendance/employees` | `attendance.write` | Bulk create/correct employee attendance marks |
| `GET` | `/attendance/reports` | `attendance.manage` | Daily/monthly status counts and paginated absence lists |

Student attendance requires `attendance_date`, `academic_session_id`, and `class_id`; `section_id` is optional, and each submitted student must have an effective enrollment in that class/session on the date. Employee attendance requires a date and employee public IDs. Both bulk endpoints accept up to 1,000 records, validate statuses and tenant ownership, and audit changes. Attendance dates must fall within the academic session. Report ranges are capped at 31 calendar days and absent rows are paginated.

The Next.js `/attendance` screen supports marking/editing student and employee attendance, report filtering, and browser printing. Dedicated PDF generation and Excel/XLSX downloads are not implemented. Student/parent self-service attendance, automatic parent messages, QR/biometric integrations, and provider delivery are not implemented or remain blocked pending account-linking and provider/privacy decisions.

## Finance management

Finance endpoints are under `/api/v1/finance`, require an active authenticated institution membership, and resolve records only within that institution. Reads require `finance.ledger.read`; account, transaction, transfer, category, assignment, invoice, and payment submission requires `finance.write`; posted-ledger reversals, invoice adjustments, and receipt cancellation require `finance.adjust`; payment decisions require `finance.payments.verify`; refund requests and decisions use `finance.refunds.request` and `finance.refunds.approve`. Institution Admin has these permissions; Accountant receives the finance-specific permissions. Student and Parent do not receive ledger access because secure self-only guardian/student finance linking is not implemented.

| Method | Path | Permission | Purpose |
|---|---|---|---|
| `GET`, `POST`, `PATCH` | `/finance/accounts[/{account}]` | `finance.ledger.read`, `finance.write` | List/create tenant accounts and update account name/reference/active state; `account_type` is `bank`, `cash`, `income`, `expense`, or `equity` |
| `GET`, `POST` | `/finance/transactions` | `finance.ledger.read`, `finance.write` | List posted ledger lines or post `income`, `expense`, and `opening_balance` entries |
| `POST` | `/finance/transfers` | `finance.write` | Atomically transfer an amount between two active bank/cash accounts; source balance cannot go negative |
| `POST` | `/finance/transactions/{transaction}/reverse` | `finance.adjust` | Post an audited, immutable opposite-side transaction with a required reason; a transaction can be reversed once |
| `GET` | `/finance/cashbook` | `finance.ledger.read` | Read one account's date-filtered postings and running/closing balance |
| `GET` | `/finance/ledger-reports` | `finance.ledger.read` | Report net daily or monthly income and expense for an optional date range |
| `GET` | `/finance/ledger-export.csv` | `finance.ledger.read` | Export date-filtered double-entry lines as formula-safe CSV |
| `GET`, `POST` | `/finance/categories` | `finance.ledger.read`, `finance.write` | List/create monthly or one-off BDT categories and due/grace/late-fee rules |
| `GET`, `POST` | `/finance/assignments` | `finance.ledger.read`, `finance.write` | List/create student- or class-targeted fee assignments |
| `POST` | `/finance/assignments/{assignment}/issue` | `finance.write` | Issue a one-off invoice for an assignment |
| `POST` | `/finance/invoices/generate-monthly` | `finance.write` | Idempotently generate invoices for a `YYYY-MM` period |
| `GET` | `/finance/invoices`, `/finance/invoices/{invoice}` | `finance.ledger.read` | Filter and inspect tenant-scoped invoice balances and history |
| `POST` | `/finance/invoices/{invoice}/adjustments` | `finance.adjust` | Record discounts, waivers, late-fee waivers, or deadline extensions with reasons |
| `GET`, `POST` | `/finance/payments` | `finance.ledger.read`, `finance.write` | List and submit manual payment attempts with institution-scoped idempotency keys |
| `POST` | `/finance/payments/{payment}/verify`, `/reject` | `finance.payments.verify` | Independently decide submitted payments; verification creates a unique receipt |
| `GET` | `/finance/receipts`, `POST /finance/receipts/{receipt}/cancel` | `finance.ledger.read`, `finance.adjust` | List receipts or cancel with an auditable reason |
| `GET` | `/finance/refunds`, `POST /finance/payments/{payment}/refunds` | `finance.ledger.read`, `finance.refunds.request` | Review refunds or submit a refund request |
| `POST` | `/finance/refunds/{refund}/approve`, `/reject` | `finance.refunds.approve` | Independently decide refunds; approved refunds reverse allocations |
| `GET` | `/finance/reports`, `/finance/students`, `/finance/classes` | `finance.ledger.read` | Finance totals and tenant-scoped assignment lookups |

Ledger monetary amounts are positive integer minor units in BDT. Income debits a bank/cash account and credits an income account; expense debits an expense account and credits bank/cash; opening balances debit bank/cash and credit equity. Each posted transaction must have exactly two equal postings, enforced at post time by PostgreSQL constraints/triggers and service validation. Posted headers and posting lines cannot be updated or deleted; corrections use a linked reversal transaction. An account requires a distinct counterpart account of the matching type. References are optional strings of up to 120 characters. Account balance and cashbook totals are derived from posted debit/credit lines. Ledger filters use `from_date`/`to_date` (`YYYY-MM-DD`); report `group_by` is `daily` (default) or `monthly`. No banking, gateway, or payment-provider integration is implemented.

Payment allocation applies eligible selected invoices first, then oldest due balances; any surplus becomes student credit. Approved scholarships and available credit reduce eligible invoice balances. Late fees are a single fixed charge per invoice. The monthly invoice generator runs on day 1 and the late-fee command runs daily; deployment must run Laravel's scheduler. Unpaid invoices do not block attendance or exams.

Manual payment workflows only are implemented. No gateway/provider callback, settlement/reconciliation, receipt PDF/bilingual rendering, payment notification, or parent self-service is claimed. Provider selection and sandbox credentials are still required for live payment acceptance. Fee-payment verification remains separate from the general ledger: no cash/bank destination is selected on those older payment records, so they are not silently posted or inferred into account balances. The `/finance` Next.js workspace uses the authenticated EMS API proxy and now exposes accounts, posting, transfer, monthly summary, transaction, and CSV export actions through the ledger API.

## Classroom routines and homework

Tenant-scoped classroom endpoints use `classroom.read` and `classroom.write` permissions:

| Method | Path | Required permission |
|---|---|---|
| `GET`, `POST` | `/classroom/routines` | `classroom.read`, `classroom.write` |
| `PATCH` | `/classroom/routines/{routine}` | `classroom.write` |
| `GET`, `POST` | `/classroom/assignments` | `classroom.read`, `classroom.write` |
| `PATCH` | `/classroom/assignments/{assignment}` | `classroom.write` |

Routines validate same-tenant session, class, section, subject, and optional active employee references. Active routine slots prevent overlapping periods. Homework validates same-tenant academic references and assigned/due dates. Teacher and Institution Admin roles can manage classroom records; Student and Parent roles have read-only access.

## Custom institution roles

Institution administrators can manage institution-owned custom roles through:

| Method | Path | Required permission |
|---|---|---|
| `GET` | `/institution/permissions` | `members.manage` |
| `GET`, `POST` | `/institution/roles` | `members.read`, `members.manage` |
| `PATCH`, `DELETE` | `/institution/roles/{role-public-ulid}` | `members.manage` |
| `POST` | `/institution/members/{membership-public-ulid}/roles` | `members.manage` |

Built-in roles cannot be renamed, have permissions changed, or be deleted. Platform permissions cannot be added to institution roles. Custom roles cannot be deleted while assigned. Role assignment and mutations are tenant-scoped and audit logged.

## Notice board

Tenant-scoped notice endpoints provide database-backed institution announcements:

| Method | Path | Required permission |
|---|---|---|
| `GET` | `/notices/feed` | `notices.read` |
| `GET`, `POST` | `/notices` | `notices.read`, `notices.write` |
| `GET`, `PATCH` | `/notices/{notice}` | `notices.read`, `notices.write` |
| `POST` | `/notices/{notice}/read` | `notices.read` |

Notices support all/student/parent/teacher/employee/staff audiences, normal/important/emergency priority, draft/published/archived status, publication and expiry timestamps, and read delivery state. External SMS, push, email and WhatsApp delivery are not implemented and require approved providers and credentials.

## Library management

Library APIs are tenant-scoped under `/api/v1/library`. Reads require `library.read`; catalog, card, issue, return, and card-status changes require `library.manage`. Institution Admin has both permissions. The least-privilege Librarian role is provisioned with these permissions; other built-in roles do not receive library access by default.

| Method | Path | Permission | Purpose |
|---|---|---|---|
| `GET`, `POST` | `/library/categories` | `library.read`, `library.manage` | List or create a tenant-scoped book category |
| `GET`, `POST` | `/library/books` | `library.read`, `library.manage` | List catalog/stock or create a book and its individual copies |
| `GET` | `/library/students` | `library.read` | List admitted students for card issuance |
| `GET`, `POST`, `PATCH` | `/library/cards[/{card-public-ulid}]` | `library.read`, `library.manage` | List/create cards or activate, suspend, or expire a card |
| `GET`, `POST` | `/library/issues` | `library.read`, `library.manage` | List immutable issue history or issue an available copy to a valid card |
| `POST` | `/library/issues/{issue-public-ulid}/return` | `library.manage` | Return an active issue, restore stock, and assess an overdue fine once |

Category/book names, copy numbers, ISBNs, student/card references, issues, and fines are tenant constrained. Composite foreign keys bind each card to its student, each book copy to its book, and each issue's card/student/book/copy to the same institution and correct parent. ULIDs are used for public API identifiers. Each issue records the due date and the per-day fine rate as an immutable snapshot. The database allows only one active issue per copy; service transactions lock the card, copy, and stock row. Cards must be active, not expired, and belong to an admitted student to borrow. Suspended/expired cards cannot issue new loans, but their existing loans can still be returned.

Return is one-time: the issue history row can only receive its first `returned_at`; other issue fields and deletes are blocked by a PostgreSQL trigger. On overdue return, the service calculates calendar days late, stores one outstanding fine in integer minor units, and appends fine/return audit events in the same transaction. A unique fine-per-issue constraint plus the one-time return prevents duplicate charging. Fine payment, reversal, and waiver workflows are not implemented; no external provider is fabricated. The `/library` Next.js workspace is connected through the authenticated proxy and supports catalog, card, issue, return, stock, and fine history workflows.

## Transport management

Transport APIs are tenant-scoped under `/api/v1/transport`. Reads require `transport.read`; configuration and assignments require `transport.manage`. Institution Admin has both permissions. The Transport Coordinator built-in role is provisioned with only institution-read and transport permissions; the Accountant role can read transport data but cannot change it.

| Method | Path | Permission | Purpose |
|---|---|---|---|
| `GET`, `POST` | `/transport/vehicles` | `transport.read`, `transport.manage` | List or register vehicles with positive seating capacity and tenant-unique registration |
| `GET`, `POST` | `/transport/drivers` | `transport.read`, `transport.manage` | List or register drivers with tenant-unique license numbers and a future expiry date |
| `GET`, `POST` | `/transport/routes` | `transport.read`, `transport.manage` | List or create routes with an active vehicle, currently licensed driver, and ordered unique stops |
| `GET` | `/transport/students` | `transport.read` | List admitted students eligible for assignment |
| `GET`, `POST` | `/transport/assignments` | `transport.read`, `transport.manage` | List or assign an admitted student to a route stop |
| `GET`, `POST` | `/transport/fees` | `transport.read`, `transport.manage` | List or configure a BDT transport fee in integer poisha |
| `GET`, `POST` | `/transport/fee-assignments` | `transport.read`, `transport.manage` | List or record a one-time fee configuration assignment for a routed student |

Vehicle, driver, route, stop, student assignment, and fee configuration records use public ULIDs and tenant-aware composite foreign keys. A route is bound to a vehicle and driver from the same institution; route creation and student assignment require active vehicle/route/driver status and a currently valid driver license. Capacity is enforced transactionally when students are assigned. Stop order and case-insensitive route-local stop names are unique. A student's active route assignment is unique per institution, and the selected stop must belong to the selected route. Student and fee records are hidden across tenant boundaries.

Transport fee configuration and assignment are explicitly separate from the finance module: these endpoints do not create an invoice, payment, receipt, ledger transaction, or payment-provider request. No live GPS, tracking, or external transport provider is integrated. The `/transport` Next.js workspace uses the authenticated proxy and Bengali UI translations; it does not seed or display fabricated vehicle or driver data.

## Student certificates

Certificate routes require an active tenant membership and use the `certificates.read` or `certificates.manage` permission. Institution Admin is provisioned with both. Every read and lookup is scoped to the resolved institution; public record IDs are ULIDs. Templates support `transfer`, `character`, `testimonial`, and `custom` types. Template text is plain text and may use `{{student_name}}`, `{{student_name_bn}}`, `{{student_number}}`, `{{certificate_number}}`, `{{issue_date}}`, and `{{custom_text}}` placeholders.

| Method | Path | Permission | Purpose |
|---|---|---|---|
| `GET` | `/certificates/students` | `certificates.read` | List same-tenant admitted or withdrawn students available for certificate issuance |
| `GET`, `POST` | `/certificates/templates` | `certificates.read`, `certificates.manage` | List or create a certificate template |
| `PATCH` | `/certificates/templates/{template-public-ulid}` | `certificates.manage` | Update template content or deactivate/reactivate it; no delete operation exists |
| `GET` | `/certificates` | `certificates.read` | List tenant-issued certificates and their stored snapshots |
| `POST` | `/certificates/issue` | `certificates.manage` | Issue a certificate for a same-tenant student and active same-tenant template |
| `POST` | `/certificates/{certificate-public-ulid}/revoke` | `certificates.manage` | Record a required reason and revoke an issued certificate without deleting or rewriting its snapshot |
| `GET` | `/certificates/{certificate-public-ulid}/pdf` | `certificates.read` | Download a print-ready server-generated PDF using DomPDF |

Issuance requires a unique tenant certificate number and a non-future issue date. The database enforces tenant-matched student/template foreign keys, case-insensitive tenant uniqueness for certificate numbers and template names, type/status constraints, immutable issued fields and snapshots, and no deletion of issued certificates. Revocation is the only post-issue state transition; revocation metadata cannot be changed after it is recorded. Issue, revoke, template-change, and PDF-print operations create audit events. The printable snapshot contains the institution/student/template details and resolved text as they existed at issuance. It has no signer identity, signature credential, or invented official authority. PDF support is present in the API dependency; authenticated browser acceptance and environment execution remain subject to the verification record below.

The connected `/certificates` Next.js workspace uses the authenticated proxy and Bengali translations. It provides template creation/activation, issuance, history, revocation, and PDF links; the browser currently exposes management controls only to the built-in Institution Admin role, while Laravel permissions remain authoritative.

## Platform institution approval

Platform endpoints require a global role permission and do not accept a tenant header:

| Method | Path | Required permission |
|---|---|---|
| `GET` | `/platform/institutions` | `platform.institutions.read` |
| `POST` | `/platform/institutions/{institution-public-ulid}/approve` | `platform.institutions.read` and `platform.institutions.approve` |

Only pending institutions can be approved. The operation records the approver and timestamp and writes an audit event. Re-approval returns `409 Conflict`.

There is deliberately no public Super Admin grant endpoint. After a trusted operator verifies an account, grant platform access through the CLI:

```powershell
docker compose exec -T api php artisan ems:grant-super-admin admin@example.test --confirm
```

## Examination and result management

Examination endpoints use the active authenticated institution membership and never trust a body/query tenant ID. Existing result permissions separate viewing, marks entry, marks approval, calculation, publication, and examination management.

| Method | Path | Required permission |
|---|---|---|
| `GET`, `POST` | `/examinations` | `examinations.read`, `examinations.manage` |
| `GET`, `PATCH` | `/examinations/{examination}` | `examinations.read`, `examinations.manage` |
| `POST` | `/examinations/{examination}/subjects` | `examinations.manage` |
| `POST` | `/examinations/{examination}/schedules` | `examinations.manage` |
| `GET`, `PUT` | `/examinations/{examination}/subjects/{subject}/marks` | `examinations.marks.submit` |
| `POST` | `/examinations/{examination}/subjects/{subject}/marks/submit` | `examinations.marks.submit` |
| `POST` | `/examinations/{examination}/subjects/{subject}/marks/decide` | `examinations.marks.approve` |
| `POST`, `GET` | `/examinations/{examination}/calculate`, `/preview` | `examinations.results.calculate` |
| `POST` | `/examinations/{examination}/publish` | `examinations.results.publish` |
| `POST` | `/examinations/{examination}/results/{student}/revise` | `examinations.results.publish` |
| `GET` | `/examinations/{examination}/report` | `examinations.read` |
| `GET` | `/students/{student}/results` | `results.read` |

Examination subject marks are decimal values constrained to configured full marks. Marks are stored separately from subject/result grades. Absent and exempt statuses do not silently become numeric zero. Results are calculated in transactions, previewed before publication, and ordinary marks endpoints reject published-result edits. Publication requires approved marks for every eligible student. Student access is limited to the authenticated student's own email-linked profile or verified guardian relationship where implemented. PDF mark sheets and full mobile result workflows remain outside the current implementation.

The command requires the seeded platform role and records the grant in the audit log. Protect console access as privileged infrastructure access.

## Verification and limitations

Prior verification on 2026-12-05 in the development Docker environment: migrations 1–19 reported applied; full Laravel suite **56 tests / 981 assertions passed**; frontend TypeScript check and Next.js production build passed. Finance feature tests passed **6 tests / 139 assertions**, including tenant/RBAC denial, payment idempotency and allocation, refund reversals, duplicate assignment/invoice behavior, and transaction rollback on receipt failure. Finance-authenticated browser acceptance and isolated migration 19 rollback/reapply remained untested. The accounts-ledger feature tests were added on 2026-12-08 but could not be executed because PHP/Composer are unavailable and the Docker engine was not running. `git diff --check` and workspace diagnostics pass. The historical Student Progression browser security verification is recorded in `docs/IMPLEMENTATION_CHECKLIST.md`.

On 2026-12-08, migrations 26 and 27 were applied to the development database. Migration 26 passed 2 focused ledger tests / 58 assertions. Library migration 27 was applied and rolled back/reapplied in an isolated PostgreSQL database and also applied to development. Focused library feature tests passed (**3 tests / 32 assertions**), including tenant isolation, RBAC, copy availability, suspended-card denial, overdue fine calculation, one-time return behavior, stock restoration, audit events, and immutable issue history. The running Compose web/API stack returned HTTP 200 for `/finance` and `/library`, and the full web `tsc --noEmit` check passed. Authenticated browser acceptance remains pending.

On 2026-12-08, certificate migration 29 was applied, rolled back, and reapplied in an isolated PostgreSQL database, then applied to development after focused verification. The certificate feature suite passes (**4 tests / 47 assertions**), including tenant isolation for students/templates/certificates, pending-student denial, permission denial, case-insensitive certificate-number uniqueness, immutable issue snapshots, blocked update/deletion, audited revocation, and generated PDF output. Changed PHP files pass `php -l`; web `tsc --noEmit` passes; API route listing and `/certificates` HTTP 200 smoke checks pass. No authenticated browser workflow was performed.

This is not a production deployment: HTTPS and explicit CSRF defenses, password recovery, two-factor authentication, invitation delivery, member/role administration, authenticated browser end-to-end tests, and authorization for future product modules remain outstanding.

## Inventory API (Section 15)

The authenticated, tenant-resolved `/api/v1/inventory` endpoints list/create suppliers and categories, list/create items, list/record purchases, list stock movements, issue stock, adjust counted stock, and reverse a movement. Reads require `inventory.read`; all writes require `inventory.manage`. Resource references use public ULIDs and are resolved only within the active institution. Composite foreign keys independently enforce tenant-consistent category, supplier, purchase, item, and reversal references.

Purchases require one or more distinct item lines with positive integer quantities and costs in integer minor currency units; a supplier is optional and must be an existing active tenant supplier when supplied. Purchase receipt, stock issuance, signed adjustment, and one-time movement reversal are transactional and audited. Insufficient stock returns a conflict rather than allowing a negative balance. Movement history is immutable in PostgreSQL; corrections append linked reversals. These endpoints do not create finance ledger transactions, invoices, or payments.
