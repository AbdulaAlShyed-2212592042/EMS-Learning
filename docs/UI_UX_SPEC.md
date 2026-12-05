# EMS Web Application: Proposed UI/UX Specification

**Status:** Text-based design draft for review; not a final visual design  
**Scope:** Responsive web application and Flutter Android client

## 1. Experience principles

- Make the current institution, academic session, and signed-in role clear wherever they affect the data shown.
- Show only navigation and actions allowed by the user's permissions.
- Prefer plain language, predictable page layouts, and visible success, empty, loading, and error states.
- Support Bengali and English throughout the interface; language selection must not change or lose entered data.
- Keep high-priority actions, emergency notices, payment access, receipt history, and essential academic information reachable on mobile and when optional overdue restrictions apply.
- Require confirmation and a reason for consequential actions such as withdrawal, fee waiver, receipt cancellation, result correction, and permission changes.
- Do not use real student information in design prototypes or screenshots.

## 2. Roles and primary tasks

| Role | Main tasks |
|---|---|
| Super Admin / Support | Approve institutions, manage plans and subscriptions, investigate support requests, review system health, and perform logged support actions |
| Institution Owner / Chairman / Principal | Review institution dashboard, approve sensitive actions, inspect academic and financial summaries |
| Institution Admin | Configure the institution, academic structures, users, roles, student/staff records, calendars, and reports |
| Accountant | Assign fees, review invoices, record or verify payments, issue receipts, manage adjustments, and review financial reports |
| Admission Officer | Review applications, register students, maintain documents, and manage enrollment workflows |
| Teacher / Class Teacher | View assigned classes, record attendance, manage assignments, enter marks, and communicate notices |
| Librarian | Manage books, stock, issues, returns, and fines |
| Student | View permitted personal attendance, routine, homework, results, notices, and payment/receipt history |
| Parent / Guardian | View linked children's permitted attendance, results, fees, receipts, notices, and payment options |

Roles are starting personas, not fixed permission bundles. Institution administrators may assign approved custom permissions; the UI must not imply that hiding a control alone secures an action.

## 3. Shared application shell

### Desktop

```text
+------------------------------------------------------------------+
| Institution logo/name | Academic session | Language | Profile   |
+------------------+-----------------------------------------------+
| Role-aware       | Breadcrumb / page title          Help / action|
| primary nav      |------------------------------------------------|
|                  | Main page content and contextual actions      |
|                  |                                               |
+------------------+-----------------------------------------------+
| Status / support / privacy links                                  |
+------------------------------------------------------------------+
```

### Mobile

- Compact top bar with institution identity, current page, language, and profile access.
- Collapsible navigation that preserves the active institution and page context.
- Forms use a single-column layout and touch-sized controls.
- Tables provide a useful narrow-screen representation rather than forcing page-wide horizontal scrolling.
- Important payment, receipt, attendance, and emergency actions remain easy to reach.

## 4. Proposed navigation and screen inventory

### Platform administration

- Platform overview: institution counts, subscription state, support queue, and operational alerts.
- Institutions: search, review application, approve/suspend, inspect institution profile, and logged support access.
- Plans and subscriptions: plan details, trial, renewal, upgrade/downgrade, grace-period configuration, and payment history.
- Support tickets, system reports, and global settings.

### Institution administration

- Overview dashboard: student/staff counts, today's attendance, income/expenses, outstanding fees, results, recent payments, and notices.
- Institution profile, branch, academic calendar, holiday, and settings.
- Academic setup: sessions, classes, sections, groups, departments, subjects, shifts, semesters, Jamats, and Marhalas.
- Users, memberships, role templates, custom permissions, and access history.
- Students: applications, registration, profile, guardians, documents, enrollment history, promotion, transfer, withdrawal, scholarship, and status.
- Teachers and employees: profiles, assignments, attendance, leave, documents, salary, allowances, and performance records.
- Attendance: class/section entry, staff attendance, history, absent lists, filters, and exports.
- Fees and receipts: fee categories, assignments, invoices, payment entry/verification, due dates, overdue accounts, adjustments, receipts, refunds, and reports.
- Teaching and examinations: routines, syllabus, homework, study materials, assessments, marks, grading, results, publication, and correction approval.
- Notices, communication settings, and delivery history.
- Accounts, income, expenses, cash/bank accounts, budgets, salaries, audit history, and reports.
- Library, transport, hostel, inventory, and certificates.

### Teacher, student, parent, and accountant workspaces

Each workspace shows a role-specific dashboard and only authorized tasks. For example:

- Teacher: assigned classes, today's attendance, routine, homework, marks entry, notices.
- Student: attendance, routine, assignments, results, notices, payment history.
- Parent: child selector for linked children, attendance, results, fees, receipts, notices, payment access.
- Accountant: payment queue, overdue invoices, reconciliation tasks, receipt search, and collection reports.

## 5. Key workflows

### Institution onboarding

1. Institution submits profile and selects its institution category.
2. Platform staff review the application and approve or return it with a reason.
3. Institution administrator configures the academic calendar and structure.
4. Administrator invites staff, assigns least-privilege roles, and verifies contact details.
5. Student and guardian records are added through the approved registration/import workflow.

### Payment and receipt

1. Authorized staff or a permitted payer opens the correct invoice and sees fee lines, prior balance, discount/waiver, and deadline.
2. The payer chooses an enabled payment method, or staff record an approved manual payment.
3. The system records the payment result only after verification; repeat callbacks must not create duplicate payments.
4. On success, the system allocates the amount, updates the balance, and issues a uniquely numbered receipt.
5. Corrections use cancellation, reversal, refund, or adjustment with a reason and audit trail; the issued receipt is not erased.

### Overdue fee access

1. Invoice status changes according to the institution's configured due date and approved reminder schedule.
2. The responsible user sees the amount, due date, and available payment or support action.
3. Any optional digital restriction is applied only to explicitly selected features and can be overridden by authorized staff.
4. Emergency notices, payment, receipt history, essential academic information, physical attendance, and examination participation remain accessible.

### Attendance and result

- Attendance entry is scoped to the authorized class, section, date, and assigned role; changes after submission are attributable and auditable.
- Marks entry is scoped to an approved examination and subject; publication follows the configured review/approval workflow.
- Corrected results preserve the prior value, reason, approver, and timestamp in history.

## 6. Forms, tables, and feedback

- Every form identifies required fields, validation errors, and the institution context.
- Destructive or financial actions show a review step with the affected records, amounts, and reason.
- Search results support pagination and filters without leaking records across institutions.
- Exports are permission-checked and record the actor and institution.
- Loading, no-results, permission-denied, offline/provider-error, and successful states must be designed explicitly.
- Avoid silent success: payment, notification, import, and export workflows display their actual status and next action.

## 7. Visual and localization direction

- Use a calm, high-contrast interface with consistent spacing, typography, and status indicators.
- Use semantic headings, visible keyboard focus, labeled controls, and text labels in addition to color.
- Test Bengali and English text expansion, appropriate font fallback, digits, dates, currency, print layouts, and PDF output.
- Institution identity may supply logo and brand colors, but must not reduce contrast or obscure platform-wide safety cues.
- Do not finalize colors, fonts, or branded artwork until the client approves visual references and accessibility checks.

## 8. Flutter Android workflows

The Android app is one role-aware application that calls the same authorized REST API as the web app.

- **Teacher:** sign in, see assigned classes and routine, record permitted attendance, enter marks when authorized, manage homework, read notices, and receive notifications.
- **Student:** see personal attendance, results, routine, homework, notices, and payment history.
- **Parent/Guardian:** select a linked child and see that child's attendance, results, fees, balances, receipts, notices, and enabled payment options.
- Display clear loading, empty, offline, permission, and provider-failure states. Do not display stale cached financial or student data as current without indicating its status.
- Store tokens using platform-protected storage, support revocation/logout, and avoid logging credentials or sensitive student details.
- Confirm supported Android versions, device sizes, app signing, distribution, and offline behavior before release design.

## 9. Review required

This specification lists page families and workflows; it is not a set of finished screens or Figma files. Before UI implementation, review role names, workflow ownership, mobile priorities, translated terminology, dashboard metrics, supported devices, and high-fidelity designs with institution representatives.
