# EMS Web and Android Application: Draft Project Proposal

**Status:** Planning baseline; implementation status is tracked in `IMPLEMENTATION_CHECKLIST.md`  
**Scope:** Full responsive web application, REST API, and Flutter Android application  
**Source:** EMS Project Requirement Document supplied for this project

## 1. Executive summary

Build a multi-tenant Education Management System for schools, colleges, and madrasas in Bangladesh. The web application and Android app will use a shared Laravel REST API and support institution administration, academic operations, finance, communication, and platform administration, with Bengali and English localization.

This document proposes a delivery sequence and an estimation method. It does not claim that any EMS feature has been implemented. Commercial budget, provider choices, production hosting, and delivery dates remain unresolved; no external accounts or purchases are assumed.

## 2. Scope proposed for this plan

### Included: web, API, and Android

- Responsive browser-based application with distinct role-based experiences.
- Flutter Android application with role-based login and the specified teacher, student, and parent workflows.
- Laravel REST API shared by the web and mobile clients.
- Super Admin, Institution Admin, Teacher, Student, Parent/Guardian, and Accountant workflows.
- Institution profiles, academic structure, settings, users, roles, and permissions.
- Student, teacher, and employee records and lifecycle management.
- Attendance and reporting.
- Fee assignment, invoices, payments, receipts, outstanding balances, and finance.
- Examination setup, marks, grades, results, and academic records.
- Notices, communication, and operational modules for library, transport, hostel, inventory, and certificates.
- Subscription and institution administration for platform staff.
- Bengali and English interface and outputs, BDT amounts, and configurable date formats.
- Security controls, audit history, backups, deployment, documentation, testing, and source handover.

### External decisions still required

- Live payment, SMS, email, push, biometric, QR, or messaging integrations until providers, credentials, fees, and test environments are selected.
- Production hosting or service costs until the hosting region, provider, capacity, retention, and support requirements are agreed.
- Importing real student or financial data before migration rules, permissions, and privacy controls are approved.

## 3. Proposed delivery milestones

These are preliminary calendar ranges for a cross-functional delivery team of roughly four to six people. They are planning ranges, not contractual dates. Some work can overlap after shared foundations are accepted.

| Milestone | Main deliverables | Preliminary duration | Effort range |
|---|---|---:|---:|
| 0. Discovery and approval | Confirm workflows, user roles, institution types, integrations, UI/UX, architecture, data model, acceptance tests, and delivery agreement | 3–5 weeks | 2–3 person-months |
| 1. Platform foundation | Environments, authentication, tenant boundaries, authorization, institution setup, audit foundation, build and deployment pipeline | 5–8 weeks | 4–6 person-months |
| 2. Academic records | Academic structures, student admission and profiles, guardian details, staff records, documents, search, and lifecycle history | 7–10 weeks | 6–9 person-months |
| 3. Attendance and communication | Student/staff attendance, reports, notices, notification framework, and selected provider integrations | 5–8 weeks | 3–5 person-months |
| 4. Fees and finance | Fee categories, assignments, invoices, payments, partial payments, discounts, overdue rules, receipts, accounts, salary workflows, and audit history | 9–14 weeks | 7–11 person-months |
| 5. Teaching and results | Routines, assignments, study materials, examinations, marks, grading, results, and report cards | 6–10 weeks | 5–8 person-months |
| 6. Institution services | Library, transport, hostel, inventory, and certificates | 6–10 weeks | 5–8 person-months |
| 7. Platform operations | Subscription plans, trials, billing workflows, renewal, expiry/grace behavior, support, and usage reporting | 4–7 weeks | 3–5 person-months |
| 8. Flutter Android client | Role-aware login and teacher, student, and parent workflows connected to the shared API | 6–10 weeks | 5–8 person-months |
| 9. Localization, assurance, and launch | Bengali/English review, accessibility, security and isolation testing, backup restoration, performance, UAT, deployment, manuals, and training | 6–10 weeks | 5–7 person-months |

The work is dependency-heavy: tenant isolation, permissions, and financial invariants must be established before relying on later modules. A working release should be delivered at each agreed milestone rather than treating every feature as complete at once.

## 4. Preliminary effort and cost basis

The requirements document does not identify a delivery team, hourly or monthly rates, payment/SMS providers, hosting provider, or launch capacity. A defensible fixed BDT price cannot be calculated from the requirements alone.

For budgeting discussion only, the phase ranges suggest approximately **45–70 person-months** of product, design, engineering, quality assurance, and release work, including Android. This is a rough planning range and must be refined after discovery. Calendar duration is not the same as person-month effort.

Calculate the labor budget as the approved effort for each role and milestone multiplied by the agreed BDT rate for that role. Add provider, hosting, license, transaction, and recurring service costs separately; do not treat them as included in the person-month estimate.

| Cost area | Estimate basis | BDT amount |
|---|---|---:|
| Discovery, product analysis, UI/UX, and architecture | Agreed design and technical-analysis effort | TBD |
| Web, API, and Android delivery | Person-months by role × agreed BDT rate | TBD |
| Quality assurance and security review | Test scope, environments, and review depth | TBD |
| Integrations | Provider setup, development, transaction fees, and recurring charges | TBD |
| Cloud hosting, storage, email, SMS, and backups | Selected provider and expected usage | TBD |
| Deployment, documentation, training, and handover | Agreed environments and training/support scope | TBD |
| Maintenance and support | Service levels and duration after launch | TBD |

Before a priced proposal is approved, agree on the team composition and rates, exact module scope, integration providers, data migration, hosting assumptions, support period, and acceptance process. Third-party licenses and recurring costs must be disclosed separately.

## 5. Acceptance gates

Each milestone should have written acceptance criteria and a demonstration against test data. Before final web acceptance, verify at minimum:

- Institution-to-institution isolation and permission enforcement for every role.
- Student and academic history across promotion, transfer, and withdrawal.
- Fee calculations, partial and advance payments, discounts, overdue handling, receipt uniqueness, cancellation, refund, and audit history.
- Overdue restrictions preserve emergency notices, payment access, receipt history, essential academic information, physical attendance, and examination participation.
- Subscription expiry and grace behavior never deletes institutional data and preserves export and payment access.
- Bengali and English interface and generated outputs, including BDT/date formatting.
- Backup restoration, deployment reproducibility, and source-code build instructions.
- Agreed responsive web workflows on desktop and mobile browsers.

## 6. Required decisions before development

1. Approve roles, institution types, workflows, and module priorities.
2. Approve web and Android UI/UX designs and Bengali language review.
3. Approve the architecture and detailed database/ER design.
4. Select payment, SMS, email, storage, and hosting providers.
5. Confirm data migration, data retention, privacy, and support responsibilities.
6. Agree on budget, milestone dates, payment terms, and acceptance sign-off owners.
7. Agree on repository ownership, intellectual-property terms, source access, and handover.

## 7. Delivery and handover

The delivery agreement should require readable and buildable source code, full Git history and client repository control, dependency manifests and lockfiles, environment templates without secrets, API and database documentation, automated tests, deployment and backup/restore instructions, third-party license/cost disclosures, administrator materials, and agreed training.
