# EMS Product Roadmap

This is the delivery sequence for the complete EMS product. Detailed requirement status, blockers, and test evidence are tracked in [docs/IMPLEMENTATION_CHECKLIST.md](docs/IMPLEMENTATION_CHECKLIST.md).

## Milestone 0: Runnable foundation — in progress

Dockerized Next.js web, Laravel REST API, PostgreSQL, Redis, native Flutter Android project, environment template, dependency health checks, lockfiles, and setup instructions. API tests, web checks, and Flutter tests/analyzer pass. Remaining acceptance work: finish the Android debug build and final end-to-end startup checks.

## Milestone 1: Secure platform core

Finalize core data model, authentication, institution membership, tenant resolution/isolation, role-based authorization, audit logging, and cross-tenant security tests.

## Milestone 2: Institution and academic configuration

Institution administration, branches, settings, academic sessions/calendar, classes, sections, groups, departments, subjects, shifts, semesters, Jamats, and Marhalas.

## Milestone 3: People and academic records

Admissions, students, guardians, teachers, employees, documents, class assignment, enrollment history, promotion, transfer, and withdrawal.

## Milestone 4: Attendance and communication

Student/staff attendance, reports, notices, notification framework, and selected provider integrations.

## Milestone 5: Financial workflows

Fee categories, assignments, invoices, payments, outstanding balances, deadlines, reminders, money receipts, adjustments/refunds, accounts, and payroll.

## Milestone 6: Teaching and assessment

Routines, syllabus, homework, materials, exams, marks, grading, results, approvals, publication, and academic reports.

## Milestone 7: Institution services

Library, transport, hostel, inventory, and certificates.

## Milestone 8: SaaS operations

Super Admin, institution approval, subscriptions, trials, renewals, grace/expiry rules, support tickets, and system reporting.

## Milestone 9: Flutter Android

Secure role-aware teacher, student, and parent workflows connected to the same API. Initial login/session, role, notice, routine, and readiness surfaces are implemented; dedicated attendance, marks, results, fees, receipts, release signing, and device verification remain outstanding.

## Milestone 10: Production readiness

Automated regression and security tests, bilingual outputs, accessibility, performance, deployment, backups/restoration, documentation, training, and source handover.

Milestones are ordered by dependency. Live integrations, production hosting, fixed dates, and BDT costs remain subject to documented decisions; no external accounts or purchases are assumed.
