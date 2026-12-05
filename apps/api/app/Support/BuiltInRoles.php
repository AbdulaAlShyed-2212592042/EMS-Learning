<?php

namespace App\Support;

final class BuiltInRoles
{
    public static function permissions(): array
    {
        return [
            'institution.read' => ['Institution: view', 'View the active institution profile.'],
            'institution.update' => ['Institution: update', 'Update the active institution profile.'],
            'members.read' => ['Members: view', 'View members of the active institution.'],
            'members.manage' => ['Members: manage', 'Manage members of the active institution.'],
            'academics.read' => ['Academics: view', 'View academic information.'],
            'academics.write' => ['Academics: manage', 'Manage academic information.'],
            'students.read' => ['Students: view', 'View student profiles and academic history.'],
            'students.create' => ['Students: admit', 'Submit student admission applications.'],
            'students.update' => ['Students: update', 'Update student profile information.'],
            'students.approve' => ['Students: approve admission', 'Approve or reject student admission applications.'],
            'students.transfer' => ['Students: transfer', 'Change a student academic enrollment.'],
            'students.withdraw' => ['Students: withdraw', 'Withdraw a student from the institution.'],
            'students.readmit' => ['Students: readmit', 'Readmit a withdrawn student.'],
            'students.promote' => ['Students: promote', 'Promote or repeat students and record academic decisions.'],
            'students.academic_records.manage' => ['Student academic records: manage', 'Record previous-school history.'],
            'students.scholarships.manage' => ['Scholarships: manage', 'Create and review student scholarship applications.'],
            'students.scholarships.approve' => ['Scholarships: approve', 'Approve or reject student scholarships.'],
            'students.reports.read' => ['Student reports: view', 'View academic progression and lifecycle reports.'],
            'students.documents.read' => ['Student documents: view', 'View and download student documents.'],
            'students.documents.write' => ['Student documents: manage', 'Upload student photographs and documents.'],
            'students.import' => ['Students: import', 'Bulk import student admissions.'],
            'students.export' => ['Students: export', 'Export student register data.'],
            'employees.read' => ['Employees: view', 'View employee profiles and history.'],
            'employees.create' => ['Employees: register', 'Register employees.'],
            'employees.update' => ['Employees: update', 'Update employee profiles and qualifications.'],
            'employees.transfer' => ['Employees: transfer', 'Transfer employees between departments or designations.'],
            'employees.resign' => ['Employees: record resignation', 'Record employee resignation.'],
            'employees.terminate' => ['Employees: terminate', 'Terminate employee employment.'],
            'employees.documents.read' => ['Employee documents: view', 'View and download private employee documents.'],
            'employees.documents.write' => ['Employee documents: manage', 'Upload employee photographs and documents.'],
            'employees.assignments.manage' => ['Teaching assignments: manage', 'Assign teachers to subjects, classes, and sections.'],
            'employees.leave.read' => ['Employee leave: view', 'View own leave applications or institution leave requests.'],
            'employees.leave.apply' => ['Employee leave: apply', 'Submit an employee leave application.'],
            'employees.leave.manage' => ['Employee leave: manage', 'View and submit leave applications for institution employees.'],
            'employees.leave.approve' => ['Employee leave: decide', 'Approve or reject employee leave applications.'],
            'attendance.read' => ['Attendance: view', 'View attendance information.'],
            'attendance.manage' => ['Attendance: manage', 'View institution-wide attendance rosters and reports.'],
            'attendance.write' => ['Attendance: record', 'Record attendance.'],
            'results.read' => ['Results: view', 'View examination results.'],
            'results.write' => ['Results: manage', 'Enter and correct examination results.'],
            'examinations.read' => ['Examinations: view', 'View institution examinations and schedules.'],
            'examinations.manage' => ['Examinations: manage', 'Create, configure, schedule, and approve examinations.'],
            'examinations.marks.submit' => ['Examination marks: submit', 'Enter and submit assigned examination marks.'],
            'examinations.marks.approve' => ['Examination marks: approve', 'Review, approve, or reject examination marks.'],
            'examinations.results.calculate' => ['Examination results: calculate', 'Calculate and preview examination results.'],
            'examinations.results.publish' => ['Examination results: publish', 'Publish or revise examination results.'],
            'classroom.read' => ['Classroom: view', 'View class routines and homework assignments.'],
            'classroom.write' => ['Classroom: manage', 'Manage class routines and homework assignments.'],
            'finance.read' => ['Finance: view', 'View institution financial information.'],
            'finance.ledger.read' => ['Finance ledger: view', 'View institution invoices, payments, receipts, and reports.'],
            'finance.write' => ['Finance: manage', 'Manage institution financial workflows.'],
            'finance.payments.verify' => ['Payments: verify', 'Verify or reject submitted manual payments.'],
            'finance.refunds.request' => ['Refunds: request', 'Request an audited manual payment refund.'],
            'finance.refunds.approve' => ['Refunds: approve', 'Approve or reject a manual payment refund.'],
            'finance.adjust' => ['Finance: adjust', 'Apply audited invoice discounts, waivers, or deadline extensions.'],
            'notices.read' => ['Notices: view', 'View institution notices.'],
            'notices.write' => ['Notices: manage', 'Manage institution notices.'],
            'platform.institutions.read' => ['Institutions: platform view', 'View platform institutions.'],
            'platform.institutions.approve' => ['Institutions: platform approval', 'Approve platform institutions.'],
        ];
    }

    public static function institutionRoles(): array
    {
        $allInstitutionPermissions = array_values(array_filter(
            array_keys(self::permissions()),
            static fn (string $permission): bool => ! str_starts_with($permission, 'platform.'),
        ));

        return [
            'institution_admin' => [
                'name' => 'Institution Admin',
                'permissions' => $allInstitutionPermissions,
            ],
            'accountant' => [
                'name' => 'Accountant',
                'permissions' => [
                    'institution.read',
                    'finance.read',
                    'finance.ledger.read',
                    'finance.write',
                    'finance.payments.verify',
                    'finance.refunds.request',
                    'finance.refunds.approve',
                    'finance.adjust',
                    'notices.read',
                ],
            ],
            'teacher' => [
                'name' => 'Teacher',
                'permissions' => [
                    'institution.read',
                    'academics.read',
                    'employees.leave.read',
                    'employees.leave.apply',
                    'attendance.read',
                    'attendance.manage',
                    'attendance.write',
                    'classroom.read',
                    'classroom.write',
                    'results.read',
                    'results.write',
                    'examinations.read',
                    'examinations.marks.submit',
                    'notices.read',
                ],
            ],
            'student' => [
                'name' => 'Student',
                'permissions' => [
                    'institution.read',
                    'academics.read',
                    'attendance.read',
                    'classroom.read',
                    'results.read',
                    'notices.read',
                ],
            ],
            'parent' => [
                'name' => 'Parent / Guardian',
                'permissions' => [
                    'institution.read',
                    'academics.read',
                    'attendance.read',
                    'classroom.read',
                    'results.read',
                    'finance.read',
                    'notices.read',
                ],
            ],
        ];
    }

    public static function platformRoles(): array
    {
        return [
            'super_admin' => [
                'name' => 'Super Admin',
                'permissions' => [
                    'platform.institutions.read',
                    'platform.institutions.approve',
                ],
            ],
        ];
    }
}
