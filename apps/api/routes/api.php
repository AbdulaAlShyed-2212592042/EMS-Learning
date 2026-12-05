<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AcademicStructureController;
use App\Http\Controllers\AcademicCatalogController;
use App\Http\Controllers\InstitutionController;
use App\Http\Controllers\InstitutionRegistrationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PlatformInstitutionController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\ExaminationController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentAcademicRecordController;
use App\Http\Controllers\StudentDocumentController;
use App\Http\Controllers\StudentImportExportController;
use App\Http\Controllers\StudentProgressionController;
use App\Http\Controllers\StudentProgressionReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health/ready', HealthController::class);

    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/institutions/register', [InstitutionRegistrationController::class, 'store'])
        ->middleware('throttle:3,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::get('/onboarding/status', [OnboardingController::class, 'status']);

        Route::middleware('tenant')->group(function (): void {
            Route::get('/academic-structure', [AcademicStructureController::class, 'index'])
                ->middleware('permission:academics.read');
            Route::get('/academic-years', [AcademicStructureController::class, 'years'])
                ->middleware('permission:academics.read');
            Route::post('/academic-years', [AcademicStructureController::class, 'storeYear'])
                ->middleware('permission:academics.write');
            Route::patch('/academic-years/{year}', [AcademicStructureController::class, 'updateYear'])
                ->middleware('permission:academics.write');
            Route::get('/academic-class-levels', [AcademicStructureController::class, 'classLevels'])
                ->middleware('permission:academics.read');
            Route::post('/academic-class-levels', [AcademicStructureController::class, 'storeClassLevel'])
                ->middleware('permission:academics.write');
            Route::patch('/academic-class-levels/{level}', [AcademicStructureController::class, 'updateClassLevel'])
                ->middleware('permission:academics.write');
            Route::get('/academic-sessions', [AcademicStructureController::class, 'sessions'])
                ->middleware('permission:academics.read');
            Route::post('/academic-sessions', [AcademicStructureController::class, 'storeSession'])
                ->middleware('permission:academics.write');
            Route::patch('/academic-sessions/{session}', [AcademicStructureController::class, 'updateSession'])
                ->middleware('permission:academics.write');
            Route::get('/academic-classes', [AcademicStructureController::class, 'classes'])
                ->middleware('permission:academics.read');
            Route::get('/academic-reports/enrollment-summary', [AcademicStructureController::class, 'enrollmentReport'])
                ->middleware('permission:academics.read');
            Route::get('/academic-reports/student-progression', StudentProgressionReportController::class)
                ->middleware('permission:students.reports.read');
            Route::post('/academic-classes', [AcademicStructureController::class, 'storeClass'])
                ->middleware('permission:academics.write');
            Route::patch('/academic-classes/{class}', [AcademicStructureController::class, 'updateClass'])
                ->middleware('permission:academics.write');
            Route::post('/academic-classes/{class}/sections', [AcademicStructureController::class, 'storeSection'])
                ->middleware('permission:academics.write');
            Route::patch('/academic-classes/{class}/sections/{section}', [AcademicStructureController::class, 'updateSection'])
                ->middleware('permission:academics.write');
            Route::post('/academic-classes/{class}/subjects', [AcademicCatalogController::class, 'replaceClassSubjects'])
                ->middleware('permission:academics.write');
            Route::post('/academic-classes/{class}/class-teacher', [AcademicCatalogController::class, 'assignClassTeacher'])
                ->middleware('permission:academics.write');
            Route::post('/academic-groups', [AcademicStructureController::class, 'storeGroup'])
                ->middleware('permission:academics.write');
            Route::patch('/academic-groups/{group}', [AcademicStructureController::class, 'updateGroup'])
                ->middleware('permission:academics.write');
            Route::post('/academic-shifts', [AcademicStructureController::class, 'storeShift'])
                ->middleware('permission:academics.write');
            Route::patch('/academic-shifts/{shift}', [AcademicStructureController::class, 'updateShift'])
                ->middleware('permission:academics.write');
            Route::get('/academic-departments', [AcademicCatalogController::class, 'departments'])
                ->middleware('permission:academics.read');
            Route::post('/academic-departments', [AcademicCatalogController::class, 'storeDepartment'])
                ->middleware('permission:academics.write');
            Route::patch('/academic-departments/{department}', [AcademicCatalogController::class, 'updateDepartment'])
                ->middleware('permission:academics.write');
            Route::get('/academic-subjects', [AcademicCatalogController::class, 'subjects'])
                ->middleware('permission:academics.read');
            Route::post('/academic-subjects', [AcademicCatalogController::class, 'storeSubject'])
                ->middleware('permission:academics.write');
            Route::patch('/academic-subjects/{subject}', [AcademicCatalogController::class, 'updateSubject'])
                ->middleware('permission:academics.write');

            Route::get('/attendance/students', [AttendanceController::class, 'students'])
                ->middleware('permission:attendance.manage');
            Route::put('/attendance/students', [AttendanceController::class, 'storeStudents'])
                ->middleware('permission:attendance.write');
            Route::get('/attendance/employees', [AttendanceController::class, 'employees'])
                ->middleware('permission:attendance.manage');
            Route::put('/attendance/employees', [AttendanceController::class, 'storeEmployees'])
                ->middleware('permission:attendance.write');
            Route::get('/attendance/reports', [AttendanceController::class, 'reports'])
                ->middleware('permission:attendance.manage');

            Route::get('/students/export.csv', [StudentImportExportController::class, 'export'])
                ->middleware('permission:students.export');
            Route::post('/students/import.csv', [StudentImportExportController::class, 'import'])
                ->middleware('permission:students.import');
            Route::get('/students', [StudentController::class, 'index'])
                ->middleware('permission:students.read');
            Route::post('/students', [StudentController::class, 'store'])
                ->middleware('permission:students.create');
            Route::post('/students/promotions/bulk', [StudentProgressionController::class, 'bulkPromote'])
                ->middleware('permission:students.promote');
            Route::post('/students/{student}/promote', [StudentProgressionController::class, 'promote'])
                ->middleware('permission:students.promote');
            Route::post('/students/{student}/readmit', [StudentProgressionController::class, 'readmit'])
                ->middleware('permission:students.readmit');
            Route::get('/students/{student}/academic-history', [StudentAcademicRecordController::class, 'history'])
                ->middleware('permission:students.read');
            Route::get('/students/{student}/previous-schools', [StudentAcademicRecordController::class, 'previousSchools'])
                ->middleware('permission:students.read');
            Route::post('/students/{student}/previous-schools', [StudentAcademicRecordController::class, 'storePreviousSchool'])
                ->middleware('permission:students.academic_records.manage');
            Route::get('/students/{student}/scholarships', [StudentAcademicRecordController::class, 'scholarships'])
                ->middleware('permission:students.read');
            Route::post('/students/{student}/scholarships', [StudentAcademicRecordController::class, 'storeScholarship'])
                ->middleware('permission:students.scholarships.manage');
            Route::post('/students/{student}/scholarships/{scholarship}/approve', [StudentAcademicRecordController::class, 'approveScholarship'])
                ->middleware('permission:students.scholarships.approve');
            Route::post('/students/{student}/scholarships/{scholarship}/reject', [StudentAcademicRecordController::class, 'rejectScholarship'])
                ->middleware('permission:students.scholarships.approve');
            Route::get('/students/{student}/id-card', [StudentAcademicRecordController::class, 'idCard'])
                ->middleware('permission:students.read');
            Route::get('/students/{student}/documents', [StudentDocumentController::class, 'index'])
                ->middleware('permission:students.documents.read');
            Route::post('/students/{student}/documents', [StudentDocumentController::class, 'storeDocument'])
                ->middleware('permission:students.documents.write');
            Route::get('/students/{student}/documents/{document}/download', [StudentDocumentController::class, 'download'])
                ->middleware('permission:students.documents.read');
            Route::post('/students/{student}/photo', [StudentDocumentController::class, 'storePhoto'])
                ->middleware('permission:students.documents.write');
            Route::get('/students/{student}/photo', [StudentDocumentController::class, 'photo'])
                ->middleware('permission:students.documents.read');
            Route::post('/students/{student}/approve', [StudentController::class, 'approve'])
                ->middleware('permission:students.approve');
            Route::post('/students/{student}/reject', [StudentController::class, 'reject'])
                ->middleware('permission:students.approve');
            Route::post('/students/{student}/transfer', [StudentController::class, 'transfer'])
                ->middleware('permission:students.transfer');
            Route::post('/students/{student}/withdraw', [StudentController::class, 'withdraw'])
                ->middleware('permission:students.withdraw');
            Route::get('/students/{student}', [StudentController::class, 'show'])
                ->middleware('permission:students.read');
            Route::patch('/students/{student}', [StudentController::class, 'update'])
                ->middleware('permission:students.update');

            Route::get('/employees/me', [EmployeeController::class, 'me'])
                ->middleware('permission:employees.leave.read');
            Route::get('/employees', [EmployeeController::class, 'index'])
                ->middleware('permission:employees.read');
            Route::post('/employees', [EmployeeController::class, 'store'])
                ->middleware('permission:employees.create');
            Route::get('/employees/leave-applications', [EmployeeController::class, 'leaveIndex'])
                ->middleware('permission:employees.leave.read');
            Route::get('/employees/{employee}/documents', [EmployeeDocumentController::class, 'index'])
                ->middleware('permission:employees.documents.read');
            Route::post('/employees/{employee}/documents', [EmployeeDocumentController::class, 'storeDocument'])
                ->middleware('permission:employees.documents.write');
            Route::get('/employees/{employee}/documents/{document}/download', [EmployeeDocumentController::class, 'download'])
                ->middleware('permission:employees.documents.read');
            Route::post('/employees/{employee}/photo', [EmployeeDocumentController::class, 'storePhoto'])
                ->middleware('permission:employees.documents.write');
            Route::get('/employees/{employee}/photo', [EmployeeDocumentController::class, 'photo'])
                ->middleware('permission:employees.documents.read');
            Route::post('/employees/{employee}/leave-applications', [EmployeeController::class, 'applyLeave'])
                ->middleware('permission:employees.leave.apply');
            Route::post('/employees/leave-applications/{leave}/approve', [EmployeeController::class, 'approveLeave'])
                ->middleware('permission:employees.leave.approve');
            Route::post('/employees/leave-applications/{leave}/reject', [EmployeeController::class, 'rejectLeave'])
                ->middleware('permission:employees.leave.approve');
            Route::patch('/employees/{employee}/teaching-assignments', [EmployeeController::class, 'updateTeachingAssignments'])
                ->middleware('permission:employees.assignments.manage');
            Route::post('/employees/{employee}/transfer', [EmployeeController::class, 'transfer'])
                ->middleware('permission:employees.transfer');
            Route::post('/employees/{employee}/resign', [EmployeeController::class, 'resign'])
                ->middleware('permission:employees.resign');
            Route::post('/employees/{employee}/terminate', [EmployeeController::class, 'terminate'])
                ->middleware('permission:employees.terminate');
            Route::get('/employees/{employee}', [EmployeeController::class, 'show'])
                ->middleware('permission:employees.read');
            Route::patch('/employees/{employee}', [EmployeeController::class, 'update'])
                ->middleware('permission:employees.update');

            Route::get('/institution', [InstitutionController::class, 'show'])
                ->middleware('permission:institution.read');
            Route::patch('/institution', [InstitutionController::class, 'update'])
                ->middleware('permission:institution.update');
            Route::get('/institution/members', [InstitutionController::class, 'members'])
                ->middleware('permission:members.read');
            Route::get('/institution/permissions', [InstitutionController::class, 'permissions'])
                ->middleware('permission:members.manage');
            Route::get('/institution/roles', [InstitutionController::class, 'roles'])
                ->middleware('permission:members.read');
            Route::post('/institution/roles', [InstitutionController::class, 'storeRole'])
                ->middleware('permission:members.manage');
            Route::match(['PATCH', 'PUT'], '/institution/roles/{role}', [InstitutionController::class, 'updateRole'])
                ->middleware('permission:members.manage');
            Route::delete('/institution/roles/{role}', [InstitutionController::class, 'deleteRole'])
                ->middleware('permission:members.manage');
            Route::post('/institution/members/{membership}/roles', [InstitutionController::class, 'assignRole'])
                ->middleware('permission:members.manage');

            Route::get('/classroom/routines', [ClassroomController::class, 'routines'])
                ->middleware('permission:classroom.read');
            Route::post('/classroom/routines', [ClassroomController::class, 'storeRoutine'])
                ->middleware('permission:classroom.write');
            Route::patch('/classroom/routines/{routine}', [ClassroomController::class, 'updateRoutine'])
                ->middleware('permission:classroom.write');
            Route::get('/classroom/assignments', [ClassroomController::class, 'assignments'])
                ->middleware('permission:classroom.read');
            Route::post('/classroom/assignments', [ClassroomController::class, 'storeAssignment'])
                ->middleware('permission:classroom.write');
            Route::patch('/classroom/assignments/{assignment}', [ClassroomController::class, 'updateAssignment'])
                ->middleware('permission:classroom.write');

            Route::get('/notices/feed', [NoticeController::class, 'feed'])
                ->middleware('permission:notices.read');
            Route::get('/notices', [NoticeController::class, 'index'])
                ->middleware('permission:notices.read');
            Route::post('/notices', [NoticeController::class, 'store'])
                ->middleware('permission:notices.write');
            Route::get('/notices/{notice}', [NoticeController::class, 'show'])
                ->middleware('permission:notices.read');
            Route::patch('/notices/{notice}', [NoticeController::class, 'update'])
                ->middleware('permission:notices.write');
            Route::post('/notices/{notice}/read', [NoticeController::class, 'markRead'])
                ->middleware('permission:notices.read');
            Route::post('/institution/finance-approvers', [InstitutionController::class, 'assignFinanceApprover'])
                ->middleware('permission:members.manage');

            Route::get('/examinations', [ExaminationController::class, 'index'])
                ->middleware('permission:examinations.read');
            Route::post('/examinations', [ExaminationController::class, 'store'])
                ->middleware('permission:examinations.manage');
            Route::get('/examinations/grading', [ExaminationController::class, 'grading'])
                ->middleware('permission:examinations.manage');
            Route::post('/examinations/grading', [ExaminationController::class, 'storeGrading'])
                ->middleware('permission:examinations.manage');
            Route::get('/examinations/{examination}', [ExaminationController::class, 'show'])
                ->middleware('permission:examinations.read');
            Route::patch('/examinations/{examination}', [ExaminationController::class, 'update'])
                ->middleware('permission:examinations.manage');
            Route::post('/examinations/{examination}/subjects', [ExaminationController::class, 'configureSubject'])
                ->middleware('permission:examinations.manage');
            Route::post('/examinations/{examination}/schedules', [ExaminationController::class, 'schedule'])
                ->middleware('permission:examinations.manage');
            Route::get('/examinations/{examination}/subjects/{subject}/marks', [ExaminationController::class, 'marks'])
                ->middleware('permission:examinations.marks.submit');
            Route::put('/examinations/{examination}/subjects/{subject}/marks', [ExaminationController::class, 'saveMarks'])
                ->middleware('permission:examinations.marks.submit');
            Route::post('/examinations/{examination}/subjects/{subject}/marks/submit', [ExaminationController::class, 'submitMarks'])
                ->middleware('permission:examinations.marks.submit');
            Route::post('/examinations/{examination}/subjects/{subject}/marks/decide', [ExaminationController::class, 'decideMarks'])
                ->middleware('permission:examinations.marks.approve');
            Route::post('/examinations/{examination}/calculate', [ExaminationController::class, 'calculate'])
                ->middleware('permission:examinations.results.calculate');
            Route::get('/examinations/{examination}/preview', [ExaminationController::class, 'preview'])
                ->middleware('permission:examinations.results.calculate');
            Route::post('/examinations/{examination}/publish', [ExaminationController::class, 'publish'])
                ->middleware('permission:examinations.results.publish');
            Route::post('/examinations/{examination}/results/{student}/revise', [ExaminationController::class, 'revise'])
                ->middleware('permission:examinations.results.publish');
            Route::get('/examinations/{examination}/report', [ExaminationController::class, 'report'])
                ->middleware('permission:examinations.read');
            Route::get('/students/{student}/results', [ExaminationController::class, 'studentResults'])
                ->middleware('permission:results.read');

            Route::get('/finance/categories', [FinanceController::class, 'categories'])
                ->middleware('permission:finance.ledger.read');
            Route::get('/finance/academic-years', [FinanceController::class, 'academicYears'])
                ->middleware('permission:finance.ledger.read');
            Route::get('/finance/students', [FinanceController::class, 'students'])
                ->middleware('permission:finance.ledger.read');
            Route::get('/finance/classes', [FinanceController::class, 'classes'])
                ->middleware('permission:finance.ledger.read');
            Route::post('/finance/categories', [FinanceController::class, 'storeCategory'])
                ->middleware('permission:finance.write');
            Route::patch('/finance/categories/{category}', [FinanceController::class, 'updateCategory'])
                ->middleware('permission:finance.write');
            Route::get('/finance/assignments', [FinanceController::class, 'assignments'])
                ->middleware('permission:finance.ledger.read');
            Route::post('/finance/assignments', [FinanceController::class, 'storeAssignment'])
                ->middleware('permission:finance.write');
            Route::post('/finance/assignments/bulk', [FinanceController::class, 'storeBulkAssignments'])
                ->middleware('permission:finance.write');
            Route::post('/finance/assignments/{assignment}/issue', [FinanceController::class, 'issueOneOff'])
                ->middleware('permission:finance.write');
            Route::post('/finance/invoices/generate-monthly', [FinanceController::class, 'generateMonthly'])
                ->middleware('permission:finance.write');
            Route::get('/finance/invoices', [FinanceController::class, 'invoices'])
                ->middleware('permission:finance.ledger.read');
            Route::get('/finance/invoices/{invoice}', [FinanceController::class, 'showInvoice'])
                ->middleware('permission:finance.ledger.read');
            Route::post('/finance/invoices/{invoice}/adjustments', [FinanceController::class, 'adjustInvoice'])
                ->middleware('permission:finance.adjust');
            Route::post('/finance/adjustments/{adjustment}/approve', [FinanceController::class, 'approveAdjustment'])
                ->middleware('permission:finance.adjust');
            Route::post('/finance/adjustments/{adjustment}/reject', [FinanceController::class, 'rejectAdjustment'])
                ->middleware('permission:finance.adjust');
            Route::get('/finance/reports', [FinanceController::class, 'reports'])
                ->middleware('permission:finance.ledger.read');
            Route::get('/finance/reports/export.csv', [FinanceController::class, 'exportReport'])
                ->middleware('permission:finance.ledger.read');
            Route::get('/finance/payments', [FinanceController::class, 'payments'])
                ->middleware('permission:finance.ledger.read');
            Route::post('/finance/payments', [FinanceController::class, 'storePayment'])
                ->middleware('permission:finance.write');
            Route::post('/finance/payments/{payment}/verify', [FinanceController::class, 'verifyPayment'])
                ->middleware('permission:finance.payments.verify');
            Route::post('/finance/payments/{payment}/reject', [FinanceController::class, 'rejectPayment'])
                ->middleware('permission:finance.payments.verify');
            Route::post('/finance/payments/{payment}/refunds', [FinanceController::class, 'requestRefund'])
                ->middleware('permission:finance.refunds.request');
            Route::get('/finance/refunds', [FinanceController::class, 'refunds'])
                ->middleware('permission:finance.ledger.read');
            Route::post('/finance/refunds/{refund}/approve', [FinanceController::class, 'approveRefund'])
                ->middleware('permission:finance.refunds.approve');
            Route::post('/finance/refunds/{refund}/reject', [FinanceController::class, 'rejectRefund'])
                ->middleware('permission:finance.refunds.approve');
            Route::get('/finance/receipts', [FinanceController::class, 'receipts'])
                ->middleware('permission:finance.ledger.read');
            Route::get('/finance/receipts/{receipt}', [FinanceController::class, 'showReceipt'])
                ->middleware('permission:finance.ledger.read');
            Route::get('/finance/receipts/{receipt}/pdf', [FinanceController::class, 'receiptPdf'])
                ->middleware('permission:finance.ledger.read');
            Route::post('/finance/receipts/{receipt}/cancel', [FinanceController::class, 'cancelReceipt'])
                ->middleware('permission:finance.adjust');
        });

        Route::prefix('platform')
            ->middleware('platform.permission:platform.institutions.read')
            ->group(function (): void {
                Route::get('/institutions', [PlatformInstitutionController::class, 'index']);
                Route::post('/institutions/{institution}/approve', [PlatformInstitutionController::class, 'approve'])
                    ->middleware('platform.permission:platform.institutions.approve');
            });
    });
});
