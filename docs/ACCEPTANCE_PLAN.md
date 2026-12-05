# EMS Web Application: Proposed Acceptance Plan

**Status:** Draft acceptance checklist for review  
**Scope:** Responsive web application, REST API, and Flutter Android application

## 1. General acceptance rules

- Demonstrate each workflow using synthetic data in a test environment.
- Record test steps, expected result, actual result, evidence, and defect status.
- A visible page or button is not proof that a feature works; acceptance tests must verify persisted behavior, authorization, and error handling.
- Do not use production student or payment data in acceptance testing.
- Define severity and response expectations for acceptance-blocking defects before user acceptance testing.

## 2. Foundation and access

- A user can access only institutions where they have an active membership.
- A user cannot read, change, search, export, or download another tenant's records by changing a URL, identifier, or request filter.
- Each role is denied actions outside its explicit permissions, including direct API requests.
- Authorized Super Admin support access is attributable and auditable.
- Account recovery, session expiry, login history, and administrator two-factor behavior match the approved design.

## 3. Academic and student records

- Student IDs remain unique under the approved institution rules.
- Student profiles link to authorized guardians, documents, and academic history.
- Promotion creates a new enrollment record and preserves previous session, class, section, and roll history.
- Transfer, withdrawal, and status changes preserve required history and record authorized actor and reason.
- Search, filtering, bulk import, PDF export, and Excel export respect tenant and role permissions.

## 4. Attendance and academic activity

- Authorized staff can record present, absent, and late statuses only for assigned or permitted classes/staff groups.
- Duplicate or conflicting attendance entries follow documented rules and produce clear feedback.
- Attendance reports filter by institution, class, section, and date range and match stored records.
- Unpaid fees do not automatically block physical attendance or examination participation.
- Marks, grading, approval, publication, and correction follow institution-approved rules and preserve change history.

## 5. Payments, receipts, and overdue rules

- Fee calculations match approved examples for previous balances, partial and advance payments, discounts, waivers, late fees, and remaining dues.
- Repeated payment callbacks or retries cannot create duplicate successful payments or receipts.
- Unverified/failed payment attempts are not displayed as successful or included in settled totals.
- Every successful payment produces one uniquely numbered receipt with the required institution, student, guardian, transaction, date, category, amount, balance, discount/late-fee, payment-method, and authorization information.
- Issued receipts cannot be permanently deleted; cancellation, refund, reversal, and adjustment retain full history and require authorization.
- Configured invoice/reminder/deadline/overdue dates are applied per institution.
- Any configured overdue restriction preserves emergency notices, payment, receipt history, essential academic information, attendance, and examination access.

## 6. Subscription and operations

- Trial, renewal, plan change, expiry, and configurable grace period follow approved dates and access rules.
- Subscription expiry never deletes institutional records.
- Read-only mode, if enabled, still permits agreed data export and payment access.
- Support tickets and privileged platform actions are visible only to authorized users and are auditable.

## 7. Localization, reports, and responsive web

- Users can switch between Bengali and English without losing unsaved form data.
- Bengali font rendering and translated interface text are reviewed by a fluent reviewer.
- Currency amounts display as BDT and date formats follow institution settings.
- Receipts, reports, notices, and exported documents render correctly in both languages.
- Critical workflows work at agreed desktop, tablet, and mobile browser sizes and with keyboard navigation.
- Flutter Android teacher, student, and parent workflows use the same authorized API behavior and meet the agreed minimum Android version/device matrix.
- Mobile credentials are stored using protected platform storage, can be revoked, and are not written to logs or source.
- Empty, loading, validation, permission-denied, integration-failure, and success states clearly represent the actual result.

## 8. Security, backup, and handover

- File uploads are validated and private; downloads require current authorization.
- Audit events exist for agreed sensitive actions and cannot be changed through normal user workflows.
- Backup restoration is demonstrated in a clean test environment and checked against agreed recovery objectives.
- A new developer can follow the repository instructions to install dependencies, configure a test environment, run migrations/tests, build, and deploy.
- Source code, Git history, dependency manifests, lockfiles, environment templates without secrets, API/database documentation, deployment instructions, license disclosures, and user/admin documentation are handed over as agreed.

## 9. Sign-off

For each milestone, the client and delivery lead should record:

- Approved scope and test cases.
- Demonstration date and test environment.
- Defects found, severity, owner, and resolution or accepted exception.
- Data migration and integration test results, when in scope.
- Named approvers and sign-off date.

No final acceptance should be inferred from a demo alone; source handover and independent verification remain required by the project requirements.
