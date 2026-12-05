# EMS Web Application: Conceptual Data Model

**Status:** Identity/tenant, academic, attendance, employee, student progression (migration 18), and initial fees/payments schemas (migration 19) are implemented in Laravel migrations. Further business entities remain conceptual and are not yet implemented.
**Scope:** Shared web/API/Android platform; tenant-owned institution data

## 1. Modeling rules

- An institution is the tenant boundary. Every institution-owned record belongs to exactly one institution, directly or through a parent record.
- A user account may be associated with multiple institutions, but each membership and role assignment is institution-scoped.
- Historical enrollment is retained by academic year/session; promotion creates a new enrollment rather than overwriting old class history.
- Financial records are preserved. Corrections are represented by linked adjustments, reversals, refunds, or cancellations with audit history.
- Store monetary amounts as integer minor units with an explicit currency; the initial currency is BDT.
- Treat the diagram as a logical overview, not the physical schema. Core identity, academic, student, employee, and attendance entities are implemented in migrations; remaining modules require detailed schema review before implementation.

## 2. Conceptual entity relationship diagram

```mermaid
erDiagram
    INSTITUTION ||--o{ BRANCH : has
    INSTITUTION ||--o{ MEMBERSHIP : grants
    USER_ACCOUNT ||--o{ MEMBERSHIP : holds
    INSTITUTION ||--o{ ROLE : defines
    ROLE ||--o{ ROLE_PERMISSION : includes
    PERMISSION ||--o{ ROLE_PERMISSION : assigned
    MEMBERSHIP ||--o{ MEMBERSHIP_ROLE : receives
    ROLE ||--o{ MEMBERSHIP_ROLE : assigned

    INSTITUTION ||--o{ ACADEMIC_YEAR : defines
    ACADEMIC_YEAR ||--o{ ACADEMIC_SESSION : contains
    INSTITUTION ||--o{ ACADEMIC_CLASS_LEVEL : defines
    INSTITUTION ||--o{ ACADEMIC_CLASS : defines
    ACADEMIC_CLASS_LEVEL o|--o{ ACADEMIC_CLASS : categorizes
    ACADEMIC_CLASS ||--o{ ACADEMIC_SECTION : contains
    INSTITUTION ||--o{ ACADEMIC_GROUP : defines
    INSTITUTION ||--o{ ACADEMIC_SHIFT : defines
    INSTITUTION ||--o{ ACADEMIC_DEPARTMENT : defines
    INSTITUTION ||--o{ ACADEMIC_SUBJECT : defines
    ACADEMIC_DEPARTMENT o|--o{ ACADEMIC_SUBJECT : groups
    ACADEMIC_CLASS ||--o{ CLASS_SUBJECT_OFFERING : offers
    ACADEMIC_SESSION ||--o{ CLASS_SUBJECT_OFFERING : schedules
    ACADEMIC_SECTION o|--o{ CLASS_SUBJECT_OFFERING : scopes
    ACADEMIC_SUBJECT ||--o{ CLASS_SUBJECT_OFFERING : offered_as
    ACADEMIC_CLASS ||--o{ CLASS_TEACHER_ASSIGNMENT : assigns
    ACADEMIC_SECTION o|--o{ CLASS_TEACHER_ASSIGNMENT : scopes
    ACADEMIC_SESSION ||--o{ CLASS_TEACHER_ASSIGNMENT : schedules
    EMPLOYEE ||--o{ CLASS_TEACHER_ASSIGNMENT : teaches

    INSTITUTION ||--o{ STUDENT : enrolls
    INSTITUTION ||--o{ GUARDIAN : owns
    STUDENT ||--o{ STUDENT_GUARDIAN : linked
    GUARDIAN ||--o{ STUDENT_GUARDIAN : linked
    STUDENT ||--o{ ENROLLMENT : has_history
    ACADEMIC_SESSION ||--o{ ENROLLMENT : records
    ACADEMIC_CLASS ||--o{ ENROLLMENT : places
    ACADEMIC_SECTION ||--o{ ENROLLMENT : places
    STUDENT ||--o{ STUDENT_DOCUMENT : has
    STUDENT ||--o{ STUDENT_STATUS_HISTORY : records
    STUDENT ||--o{ ACADEMIC_DECISION : receives
    ENROLLMENT ||--o{ ACADEMIC_DECISION : source_or_target
    ACADEMIC_DECISION ||--o{ FAILED_SUBJECT : records
    STUDENT ||--o{ PREVIOUS_SCHOOL_RECORD : attended
    STUDENT ||--o{ STUDENT_SCHOLARSHIP : receives
    ACADEMIC_SESSION ||--o{ STUDENT_SCHOLARSHIP : applies_to
    STUDENT ||--o{ STUDENT_ATTENDANCE_RECORD : receives
    ENROLLMENT ||--o{ STUDENT_ATTENDANCE_RECORD : scoped_to
    INSTITUTION ||--o{ EMPLOYEE : employs
    EMPLOYEE ||--o{ EMPLOYMENT_HISTORY : records
    EMPLOYEE ||--o{ EMPLOYEE_STATUS_HISTORY : records
    EMPLOYEE ||--o{ EMPLOYEE_QUALIFICATION : holds
    EMPLOYEE ||--o{ TEACHING_ASSIGNMENT : receives
    ACADEMIC_SUBJECT o|--o{ TEACHING_ASSIGNMENT : teaches
    ACADEMIC_CLASS ||--o{ TEACHING_ASSIGNMENT : assigns
    ACADEMIC_SECTION o|--o{ TEACHING_ASSIGNMENT : scopes
    ACADEMIC_SESSION ||--o{ TEACHING_ASSIGNMENT : schedules
    EMPLOYEE ||--o{ EMPLOYEE_DOCUMENT : has
    EMPLOYEE ||--o{ LEAVE_APPLICATION : submits
    EMPLOYEE ||--o{ EMPLOYEE_ATTENDANCE_RECORD : receives
    USER_ACCOUNT o|--o| STUDENT : may_access
    USER_ACCOUNT o|--o| GUARDIAN : may_access
    USER_ACCOUNT o|--o| EMPLOYEE : may_access

    ENROLLMENT ||--o{ ATTENDANCE_RECORD : receives
    ACADEMIC_SESSION ||--o{ EXAMINATION : schedules
    EXAMINATION ||--o{ EXAM_SUBJECT : assesses
    SUBJECT ||--o{ EXAM_SUBJECT : assessed_in
    ENROLLMENT ||--o{ MARKS_ENTRY : earns
    EXAM_SUBJECT ||--o{ MARKS_ENTRY : records

    INSTITUTION ||--o{ FEE_CATEGORY : defines
    STUDENT ||--o{ INVOICE : billed
    INVOICE ||--|{ INVOICE_LINE : contains
    FEE_CATEGORY ||--o{ INVOICE_LINE : categorizes
    INVOICE ||--o{ PAYMENT_ALLOCATION : settled_by
    PAYMENT ||--o{ PAYMENT_ALLOCATION : allocated
    PAYMENT ||--o| MONEY_RECEIPT : evidenced_by
    PAYMENT ||--o{ FINANCIAL_ADJUSTMENT : corrected_by
    INSTITUTION ||--o{ AUDIT_EVENT : records

    INSTITUTION ||--o{ NOTICE : publishes
    NOTICE ||--o{ NOTICE_DELIVERY : tracks
    MEMBERSHIP ||--o{ NOTICE_DELIVERY : receives
    INSTITUTION ||--o{ SUBSCRIPTION : subscribes
    SUBSCRIPTION_PLAN ||--o{ SUBSCRIPTION : selected_for
```

The diagram omits detailed fields and some service-module entities to remain readable. Web and Android are clients of the same API and therefore share this logical data model.

The implemented physical schema covers users, institutions, memberships, roles, permissions, role assignments, Sanctum tokens, login history, audit events, tenant-owned academic years and class levels, sessions/classes/sections/groups/shifts, departments, subjects, class/session/section offerings, class-teacher assignment history, normalized teacher-subject assignments, capacities and lifecycle statuses, students, guardians, enrollment history, student/employee attendance records, status history, student document metadata, employees, employment/status history, qualifications, employee documents, leave applications, examinations, exam subjects/schedules, marks, grading ranges, calculated/published results, and result revisions. Migrations `2026_12_04_000011_create_academic_and_student_tables.php`, `2026_12_04_000012_create_employee_management_tables.php`, and `2026_12_04_000013_extend_academic_structure.php` create the academic/student/employee schemas; migrations `2026_12_04_000014_create_attendance_tables.php` and `2026_12_04_000015_constrain_attendance_statuses.php` add tenant-scoped attendance; migrations `2026_12_04_000016_add_academic_years_levels_and_statuses.php` and `2026_12_04_000017_scope_academic_subject_and_teacher_assignments.php` add years, class levels, lifecycle status, section-specific offerings, and normalized subject references. Migration `2026_12_04_000018_create_student_academic_records.php` adds promotion/repetition decisions and failed-subject notes, previous-school records, and tenant/student-aware scholarship records. Migration `2026_12_05_000019_create_fee_payment_records.php` adds tenant-owned fee categories and assignments, invoices, payment attempts, allocations, student credit, scholarship applications, invoice adjustments, refunds, and receipt snapshots. Migrations `2026_12_05_000021_create_examination_result_tables.php` and `2026_12_05_000022_strengthen_examination_constraints.php` add Examination/Section 08. Migration `2026_12_05_000023_add_public_ids_to_roles.php` adds tenant-safe public identifiers to built-in and custom institution roles. Migration `2026_12_05_000024_create_classroom_routines_and_assignments.php` adds tenant-scoped class routines and homework assignments. Migration `2026_12_05_000025_create_notice_board_tables.php` adds tenant-scoped notices and read delivery records. Migrations 1–25 are applied in the development database. These are initial physical schemas, not coverage of every academic, payroll, attendance, or employee requirement.

## 3. Entity responsibilities

| Entity | Purpose and important invariants |
|---|---|
| Institution | Tenant root, category, identity, locale defaults, and status |
| Branch | Optional institution location, owned by exactly one institution |
| UserAccount | Authentication identity; contains no institution-specific permissions by itself |
| Membership | Connects a user to an institution and defines membership status |
| Role / Permission | Institution-scoped role definitions and individual allowed actions |
| AcademicSession / AcademicClass / Section / Group / Shift | Institution-owned academic assignment structure; create/list and session/class/section updates; class/section capacity is optional |
| AcademicDepartment / AcademicSubject | Tenant-owned departments and coded subjects with optional bilingual names, department link, subject category, and credit hours |
| ClassSubjectOffering / ClassTeacherAssignment | Session/class-specific subject offerings and dated teacher assignment history; tenant-safe academic and employee links |
| StudentAttendanceRecord / EmployeeAttendanceRecord | Dated present/absent/late records linked to tenant-owned enrollment/student or employee; unique per enrollment/person and date, with recorder and update audit |
| Student / Guardian / StudentDocument | Tenant-owned student and guardian profiles, relationship pivots, private document metadata, and photo path |
| Enrollment / StudentStatusHistory | Tenant-scoped historical placement and admission lifecycle; transfer, withdrawal, promotion, repetition, and readmission retain earlier enrollments and status changes |
| StudentAcademicDecision / StudentFailedSubject | Authorized promoted/repeated decision, source and target enrollment, explicit result/reason/date, and manually recorded failed-subject/examination notes |
| StudentPreviousSchoolRecord | Append-only previous institution, class, academic-year label, result, notes, and optional tenant/student-scoped private document |
| StudentScholarship | Merit/need-based award amount or percentage, academic session, effective dates, pending/approved/rejected state, and decision audit context; no fee-calculation coupling |
| Employee / EmploymentHistory / EmployeeStatusHistory | Tenant-owned teacher/staff profiles with institution-unique employee numbers, optional active membership link, employment terms, and audited status/employment history |
| EmployeeQualification / EmployeeTeachingAssignment | Qualification records and dated subject/class/section assignment history; assignments are restricted to the same institution and section/class |
| EmployeeDocument / LeaveApplication | Private employee-document metadata and validated leave workflow with submitter, decision actor, dates, status, and reason |
| AttendanceRecord | Date, subject/person scope as approved, status, recorder, and correction history |
| Examination / ExamSubject / MarksEntry | Exam setup, subject components, marks, approval, and publication history |
| FeeCategory / FeeAssignment / FeeInvoice | Monthly or one-off fee definition, student/class assignment, and student invoice with due date and persisted balance components |
| FeePayment / PaymentAllocation / StudentCredit | Manual payment attempt, allocation history, surplus credit, and reversals |
| FeeReceipt | Institution-scoped immutable receipt snapshot for a verified payment; cancellation is recorded rather than deletion |
| FeeRefund / fee_invoice_adjustments | Independently decided refund or audited invoice discount, waiver, late-fee waiver, or deadline extension |
| fee_scholarship_allocations | Connects an approved student scholarship to invoices and preserves the applied amount |
| AuditEvent | Actor, tenant, action, target, time, reason, and relevant change metadata |
| Notice / NoticeDelivery | Notice content/audience and per-recipient delivery state |
| SubscriptionPlan / Subscription | Platform plan and tenant entitlement period; expiry does not delete tenant data |

Library, transport, hostel, inventory, certificate, payroll, support ticket, and notification-provider details need their own reviewed submodels during module design.

## 4. Implemented integrity constraints and remaining design

- Tenant ownership is constrained across implemented student, guardian, academic, enrollment, and role relationships. API queries and file access also scope to the authenticated active institution.
- Student numbers and birth registration numbers are institution-unique. Roll numbers are unique by institution/session/class/section/group/shift context. Finance enforces tenant-scoped invoice/receipt references and uniqueness for payment idempotency keys and payment receipts.
- A student can have multiple historical enrollments. Admission/transfer/withdrawal/promotion/repetition/readmission transitions are transactional; partial uniqueness prevents multiple active enrollments for the same student/session, and tenant-aware foreign keys bind progression records to matching enrollments. The API has no update/delete operations for academic-decision or previous-school history; database-level immutable-row enforcement remains to be designed.
- A failed academic result requires at least one recorded failed subject/examination and is restricted to repetition in the same class. There is no exam-results module, so outcome review remains an explicit administrator decision rather than automatic grade computation.
- Scholarship records require exactly one positive BDT amount or percentage and an institution-owned session. Approved scholarships are applied automatically under the configured caps to eligible invoices.
- Manual payment retries are idempotent by institution and key; verification is independent of payment submission, and receipt creation is unique per successful payment. External gateway callbacks are not implemented.
- Payment allocations preserve history. Refund approval reverses allocations and restores/reduces student credit as applicable; invoice adjustments record an authorized actor and reason.
- Deleting or deactivating an account must not erase required academic, audit, or financial history.
- Date/time storage, institution time zone, currency precision, and Bengali/English display formatting must be specified.

## 5. Decisions before a physical schema

1. Confirm institution identity and tenant closure/retention policy.
2. Define supported academic structures and promotion rules for school, college, general madrasa, and Qawmi madrasa.
3. Define guardian account access and consent/verification rules.
4. Define invoice generation, fee-month rules, partial allocation order, late fees, discounts, waivers, and refunds.
5. Define receipt numbering, cancellation/reversal rules, and audit retention.
6. Define result grading variants and who may enter, approve, correct, and publish marks.
7. Define remaining import/export formats (including XLSX/PDF), data ownership, and migration requirements. The initial student API currently supports CSV only.
8. Review privacy, backup, access, and retention requirements before real personal data is loaded.
