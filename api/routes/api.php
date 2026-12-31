<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Middleware\ApplyViewAsRole;
use App\Http\Middleware\ApplyViewAsUser;
use App\Http\Middleware\CheckInactivity;
use App\Http\Middleware\EnsureUserEnabled;
use App\Http\Middleware\LogAllRequests;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\ViewAsController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\NavigationController;
use App\Http\Controllers\Api\Efsc\AcademicController;
use App\Http\Controllers\Api\Efsc\AimsImportController;
use App\Http\Controllers\Api\Efsc\AssessmentController;
use App\Http\Controllers\Api\Efsc\AttendanceController;
use App\Http\Controllers\Api\Efsc\DashboardController;
use App\Http\Controllers\Api\Efsc\DeviceTokenController;
use App\Http\Controllers\Api\Efsc\FeeDepositController;
use App\Http\Controllers\Api\Efsc\FeeVoucherController;
use App\Http\Controllers\Api\Efsc\HomeworkController;
use App\Http\Controllers\Api\Efsc\LearnerDashboardController;
use App\Http\Controllers\Api\Efsc\LeaveRequestController;
use App\Http\Controllers\Api\Efsc\MarkSheetController;
use App\Http\Controllers\Api\Efsc\ModuleAppsController;
use App\Http\Controllers\Api\Efsc\ModuleCatalogController;
use App\Http\Controllers\Api\Efsc\PermissionsMatrixController;
use App\Http\Controllers\Api\Efsc\AuditLogController;
use App\Http\Controllers\Api\Efsc\NotificationDispatchController;
use App\Http\Controllers\Api\Efsc\ParentStudentLinkController;
use App\Http\Controllers\Api\Efsc\ReportCardController;
use App\Http\Controllers\Api\Efsc\NotificationFeatureController;
use App\Http\Controllers\Api\Efsc\OnlineClassController;
use App\Http\Controllers\Api\Efsc\ReportController;
use App\Http\Controllers\Api\Efsc\SchoolSettingsController;
use App\Http\Controllers\Api\Efsc\StaffAssignmentController;
use App\Http\Controllers\Api\Efsc\StudentController;
use App\Http\Controllers\Api\Efsc\StudentPromotionController;
use App\Http\Controllers\Api\Efsc\TimetableController;
use App\Http\Controllers\Api\Efsc\UserBroadcastController;
use App\Http\Controllers\Api\Efsc\UserNotificationController;
use App\Http\Controllers\Api\MobileVersionController;

Route::get('/mobile/version', [MobileVersionController::class, 'show']);

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:change-password');

Route::middleware([LogAllRequests::class, 'auth:sanctum', EnsureUserEnabled::class, CheckInactivity::class, ApplyViewAsUser::class, ApplyViewAsRole::class, 'feature.access'])->group(function () {
    Route::get('/view-as/roles', [ViewAsController::class, 'roles']);
    Route::get('/user', function (Request $request) {
        $user = $request->user()->load(['roles:id,name']);
        app(\App\Services\FeatureAccess::class)->attachEffectivePermissions($user);

        return response()->json($user);
    });

    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::get('/users/{user}', [UserController::class, 'show']);
    Route::put('/users/{user}', [UserController::class, 'update']);
    Route::patch('/users/{user}', [UserController::class, 'update']);
    Route::post('/users/{user}/disable', [UserController::class, 'disable']);
    Route::post('/users/{user}/enable', [UserController::class, 'enable']);
    Route::put('/users/{user}/roles', [UserController::class, 'syncRoles']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('roles/{id}/permissions', [RoleController::class, 'getPermissions']);
    Route::post('roles/{id}/permissions', [RoleController::class, 'assignPermissions']);
    Route::post('roles/assign-to-user', [RoleController::class, 'assignRoleToUser']);
    Route::post('roles/remove-from-user', [RoleController::class, 'removeRoleFromUser']);
    Route::get('users/{userId}/roles', [RoleController::class, 'getUserRoles']);
    Route::apiResource('roles', RoleController::class);

    Route::post('permissions/assign-to-user', [PermissionController::class, 'assignPermissionToUser']);
    Route::post('permissions/remove-from-user', [PermissionController::class, 'removePermissionFromUser']);
    Route::get('users/{userId}/permissions', [PermissionController::class, 'getUserPermissions']);
    Route::apiResource('permissions', PermissionController::class);

    Route::get('navigations/active', [NavigationController::class, 'active']);
    Route::apiResource('navigations', NavigationController::class);

    Route::prefix('efsc')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'show']);
        Route::get('learner/dashboard', [LearnerDashboardController::class, 'show']);
        Route::get('modules', [ModuleCatalogController::class, 'index']);
        Route::get('apps', [ModuleAppsController::class, 'index']);
        Route::put('apps', [ModuleAppsController::class, 'update']);
        Route::get('permissions-matrix', [PermissionsMatrixController::class, 'show']);
        Route::put('permissions-matrix', [PermissionsMatrixController::class, 'update']);

        Route::get('academic/years', [AcademicController::class, 'yearsIndex']);
        Route::post('academic/years', [AcademicController::class, 'storeYear']);
        Route::put('academic/years/{academicYear}', [AcademicController::class, 'updateYear']);
        Route::delete('academic/years/{academicYear}', [AcademicController::class, 'destroyYear']);
        Route::get('academic/areas', [AcademicController::class, 'areasIndex']);
        Route::post('academic/areas', [AcademicController::class, 'storeArea']);
        Route::put('academic/areas/{area}', [AcademicController::class, 'updateArea']);
        Route::delete('academic/areas/{area}', [AcademicController::class, 'destroyArea']);
        Route::get('academic/section-heads', [AcademicController::class, 'sectionHeadsIndex']);
        Route::get('academic/classes', [AcademicController::class, 'classesIndex']);
        Route::post('academic/classes', [AcademicController::class, 'storeClass']);
        Route::put('academic/classes/{schoolClass}', [AcademicController::class, 'updateClass']);
        Route::delete('academic/classes/{schoolClass}', [AcademicController::class, 'destroyClass']);
        Route::get('academic/sections', [AcademicController::class, 'sectionsIndex']);
        Route::post('academic/sections', [AcademicController::class, 'storeSection']);
        Route::put('academic/sections/{section}', [AcademicController::class, 'updateSection']);
        Route::delete('academic/sections/{section}', [AcademicController::class, 'destroySection']);
        Route::get('academic/study-groups', [AcademicController::class, 'studyGroupsIndex']);
        Route::post('academic/study-groups', [AcademicController::class, 'storeStudyGroup']);
        Route::put('academic/study-groups/{studyGroup}/subjects', [AcademicController::class, 'syncStudyGroupSubjects']);
        Route::get('academic/subjects', [AcademicController::class, 'subjectsIndex']);
        Route::post('academic/subjects', [AcademicController::class, 'storeSubject']);
        Route::put('academic/subjects/{subject}', [AcademicController::class, 'updateSubject']);
        Route::post('academic/subjects/{subject}/deactivate', [AcademicController::class, 'deactivateSubject']);
        Route::post('academic/subjects/{subject}/reactivate', [AcademicController::class, 'reactivateSubject']);

        Route::get('staff-assignments', [StaffAssignmentController::class, 'index']);
        Route::post('staff-assignments', [StaffAssignmentController::class, 'store']);
        Route::post('staff-assignments/bulk', [StaffAssignmentController::class, 'bulkStore']);
        Route::get('staff-assignments/backfill-suggestions', [StaffAssignmentController::class, 'backfillSuggestions']);
        Route::put('staff-assignments/{staffAssignment}', [StaffAssignmentController::class, 'update']);
        Route::delete('staff-assignments/{staffAssignment}', [StaffAssignmentController::class, 'destroy']);

        Route::get('students', [StudentController::class, 'index']);
        Route::post('students', [StudentController::class, 'store']);
        Route::post('students/{student}/parents', [ParentStudentLinkController::class, 'store']);
        Route::delete('students/{student}/parents/{user}', [ParentStudentLinkController::class, 'destroy']);
        Route::get('students/{student}/report-card', [ReportCardController::class, 'show']);
        Route::put('students/{student}', [StudentController::class, 'update']);
        Route::post('students/{student}/deactivate', [StudentController::class, 'deactivate']);
        Route::post('students/{student}/reactivate', [StudentController::class, 'reactivate']);
        // Year-end history is admin-only. Refresh the AIMS source before promotion day.
        // students.section_id / study_group_id stay the mirror AIMS writes — do not do this in Aims import.
        Route::get('promotions/options', [StudentPromotionController::class, 'options']);
        Route::get('promotions/drift', [StudentPromotionController::class, 'drift']);
        Route::post('promotions/preview', [StudentPromotionController::class, 'preview']);
        Route::post('promotions/rollback', [StudentPromotionController::class, 'rollback']);
        Route::post('promotions', [StudentPromotionController::class, 'promote']);
        Route::post('students/{student}/transfer', [StudentPromotionController::class, 'transfer']);

        Route::get('attendance/batches', [AttendanceController::class, 'index']);
        Route::post('attendance/batches', [AttendanceController::class, 'store']);
        Route::post('attendance/batches/{attendanceBatch}/submit', [AttendanceController::class, 'submit']);
        Route::post('attendance/batches/{attendanceBatch}/verify', [AttendanceController::class, 'verify']);
        Route::get('attendance/batches/{attendanceBatch}', [AttendanceController::class, 'show']);
        Route::get('attendance/summary', [AttendanceController::class, 'summary']);
        Route::get('attendance/reports/monthly', [AttendanceController::class, 'reportMonthly']);
        Route::get('attendance/reports/weekly', [AttendanceController::class, 'reportWeekly']);

        Route::get('import/aims/logs', [AimsImportController::class, 'logs']);
        Route::post('import/aims/students', [AimsImportController::class, 'importStudents']);
        Route::post('import/aims/attendance', [AimsImportController::class, 'importAttendance']);
        Route::post('import/aims/fee-vouchers', [AimsImportController::class, 'importFeeVouchers']);
        Route::post('import/aims/fee-deposits', [AimsImportController::class, 'importFeeDeposits']);
        Route::post('import/aims/test-results', [AimsImportController::class, 'importTestResults']);
        Route::post('import/aims/exam-results', [AimsImportController::class, 'importExamResults']);

        Route::get('assessments', [AssessmentController::class, 'index']);
        Route::post('assessments', [AssessmentController::class, 'store']);
        Route::get('mark-sheets', [MarkSheetController::class, 'index']);
        Route::post('mark-sheets', [MarkSheetController::class, 'store']);
        Route::get('mark-sheets/{markSheet}', [MarkSheetController::class, 'show']);
        Route::post('mark-sheets/{markSheet}/entries', [MarkSheetController::class, 'upsertEntries']);
        Route::post('mark-sheets/{markSheet}/verify', [MarkSheetController::class, 'verify']);
        Route::post('mark-sheets/{markSheet}/notify-parents', [MarkSheetController::class, 'requestParentNotification']);

        Route::get('timetable/slots', [TimetableController::class, 'slotsIndex']);
        Route::post('timetable/slots', [TimetableController::class, 'slotsStore']);
        Route::put('timetable/slots/{timetableSlot}', [TimetableController::class, 'slotsUpdate']);
        Route::delete('timetable/slots/{timetableSlot}', [TimetableController::class, 'slotsDestroy']);
        Route::get('timetable/datesheet', [TimetableController::class, 'datesheetIndex']);
        Route::post('timetable/datesheet', [TimetableController::class, 'datesheetStore']);
        Route::put('timetable/datesheet/{datesheetEntry}', [TimetableController::class, 'datesheetUpdate']);
        Route::delete('timetable/datesheet/{datesheetEntry}', [TimetableController::class, 'datesheetDestroy']);

        Route::get('homework', [HomeworkController::class, 'index']);
        Route::post('homework', [HomeworkController::class, 'store']);
        Route::post('homework/{homeworkPost}/approve', [HomeworkController::class, 'approve']);
        Route::post('homework/{homeworkPost}/reject', [HomeworkController::class, 'reject']);

        Route::get('online-classes', [OnlineClassController::class, 'index']);
        Route::post('online-classes', [OnlineClassController::class, 'store']);
        Route::post('online-classes/{onlineClassLink}/approve', [OnlineClassController::class, 'approve']);
        Route::post('online-classes/{onlineClassLink}/reject', [OnlineClassController::class, 'reject']);

        Route::get('fee-vouchers', [FeeVoucherController::class, 'index']);
        Route::post('fee-vouchers', [FeeVoucherController::class, 'store']);
        Route::patch('fee-vouchers/{feeVoucher}/status', [FeeVoucherController::class, 'updateStatus']);
        Route::get('fee-deposits', [FeeDepositController::class, 'index']);

        Route::get('audit-log', [AuditLogController::class, 'index']);

        Route::get('reports/attendance-below-threshold', [ReportController::class, 'attendanceBelowThreshold']);
        Route::get('reports/class-result', [ReportController::class, 'classResult']);
        Route::get('reports/fee-defaulters', [ReportController::class, 'feeDefaulters']);

        Route::get('school-settings', [SchoolSettingsController::class, 'show']);
        Route::put('school-settings', [SchoolSettingsController::class, 'update']);
        Route::get('notification-features', [NotificationFeatureController::class, 'index']);
        Route::patch('notification-features/{notificationFeature}', [NotificationFeatureController::class, 'update']);

        Route::get('broadcasts', [UserBroadcastController::class, 'index']);
        Route::get('broadcasts/pending', [UserBroadcastController::class, 'pending']);
        Route::post('broadcasts', [UserBroadcastController::class, 'store']);
        Route::post('broadcasts/{userBroadcast}/approve', [UserBroadcastController::class, 'approve']);
        Route::post('broadcasts/{userBroadcast}/reject', [UserBroadcastController::class, 'reject']);

        Route::get('students/search', [StudentController::class, 'search']);

        Route::get('leave-requests', [LeaveRequestController::class, 'index']);
        Route::post('leave-requests', [LeaveRequestController::class, 'store']);
        Route::post('leave-requests/{leaveRequest}/decide', [LeaveRequestController::class, 'decide']);

        Route::get('notification-dispatches/pending', [NotificationDispatchController::class, 'pending']);
        Route::post('notification-dispatches/{notificationDispatchRequest}/approve', [NotificationDispatchController::class, 'approve']);
        Route::post('notification-dispatches/{notificationDispatchRequest}/reject', [NotificationDispatchController::class, 'reject']);

        Route::post('device-tokens', [DeviceTokenController::class, 'store']);
        Route::delete('device-tokens', [DeviceTokenController::class, 'destroy']);

        Route::get('in-app-notifications', [UserNotificationController::class, 'index']);
        Route::post('in-app-notifications/{userNotification}/read', [UserNotificationController::class, 'markRead']);
    });
});
