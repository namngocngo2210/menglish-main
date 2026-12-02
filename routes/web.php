<?php

use App\Http\Controllers\AcademicClassOverviewController;
use App\Http\Controllers\AcademicDashboardController;
use App\Http\Controllers\AcademicProjectController;
use App\Http\Controllers\AcademicSystemController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AdminNotificationController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\ClassChecklistController;
use App\Http\Controllers\ClassManagementController;
use App\Http\Controllers\ClassRosterImportController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\CourseLevelController;
use App\Http\Controllers\CoverRequestController;
use App\Http\Controllers\CrmController;
use App\Http\Controllers\CrmImportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\MaterialOrderController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\MediaManagerController;
use App\Http\Controllers\MerchandiseItemController;
use App\Http\Controllers\MerchandiseStockController;
use App\Http\Controllers\MockupHubController;
use App\Http\Controllers\MyAttendanceController;
use App\Http\Controllers\ObservationController;
use App\Http\Controllers\ParentFeedbackController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PenaltyController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PlacementTestController;
use App\Http\Controllers\PracticeBlueprintController;
use App\Http\Controllers\PracticeController;
use App\Http\Controllers\PracticeExamController;
use App\Http\Controllers\PracticeResultsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\QuestionBankController;
use App\Http\Controllers\RecruitmentController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RoleSwitcherController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\RoomTypeController;
use App\Http\Controllers\SepayWebhookController;
use App\Http\Controllers\SessionFeedbackController;
use App\Http\Controllers\StaffImportController;
use App\Http\Controllers\StaffReportController;
use App\Http\Controllers\StudentPortalController;
use App\Http\Controllers\StudentAccountController;
use App\Http\Controllers\StudentProfileController;
use App\Http\Controllers\StaffAttendanceController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\SurveyController;
use App\Http\Controllers\SyllabusClassController;
use App\Http\Controllers\SyllabusController;
use App\Http\Controllers\SyllabusImportController;
use App\Http\Controllers\SyllabusSlideController;
use App\Http\Controllers\SyllabusStageImportController;
use App\Http\Controllers\SystemCategoryController;
use App\Http\Controllers\SystemConfigController;
use App\Http\Controllers\TeacherHomeworkController;
use App\Http\Controllers\TeacherMeetingReportController;
use App\Http\Controllers\TeacherLessonController;
use App\Http\Controllers\TeacherOrderController;
use App\Http\Controllers\TeacherPortalController;
use App\Http\Controllers\TeacherSessionReportController;
use App\Http\Controllers\TeachingShiftController;
use App\Http\Controllers\TrialGuestController;
use App\Http\Controllers\TuitionClassRollupController;
use App\Http\Controllers\TuitionInstallmentController;
use App\Http\Controllers\TuitionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserGuideController;
use App\Http\Controllers\UserPermissionOverrideController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WorkTaskController;
use App\Support\Approvals\AdminOnlyApprovals;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

// Dashboard theo vai trò (BPMN 22): Admin / Quản lý cơ sở / Học thuật có số liệu riêng.
Route::get('/dashboard', DashboardController::class)->middleware(['auth'])->name('dashboard');

// Tìm kiếm chung trên topbar (khách CRM, học viên, lớp) — mỗi nhóm tự kiểm tra quyền + phạm vi dữ liệu.
Route::get('/search', GlobalSearchController::class)->middleware(['auth'])->name('search');

// Trang Cài đặt: chuyển tới mục cấu hình đầu tiên user được xem (menu con do layout hiển thị).
Route::get('/settings', SettingsController::class)->middleware(['auth'])->name('settings.index');

// "Việc cần duyệt" (IX-5): chỉ Admin (ApprovalInboxService::allowsModule, kiểm tra trong controller), từng mục theo quyền module.
Route::middleware('auth')->prefix('approvals')->name('approvals.')->group(function () {
    Route::get('/', [ApprovalController::class, 'index'])->name('index');
    Route::post('/bulk', [ApprovalController::class, 'bulk'])->name('bulk');
    Route::get('/{source}/{id}', [ApprovalController::class, 'show'])->where('source', '[a-z_]+')->whereNumber('id')->name('show');
});

// Interactive Mockup Hub Navigator (Admin / Manager)
Route::get('/mockup-hub', [MockupHubController::class, 'index'])->middleware(['auth', 'can:system_category.manage'])->name('mockup-hub.index');

// ─────────────────────────────────────────────────────────────
// Hệ thống Giao diện & Nghiệp vụ MENGLISH (58 Màn hình - Round Cuối)
// Bộ màn mockup cũ đọc AcademicRecord không lọc theo người dùng (bài tập, phản
// hồi, khảo sát của mọi học viên) nên chỉ Admin được xem bản mockup; vai trò
// khác được chuyển sang màn Laravel thật tương ứng (xem AcademicSystemController::show).
// ─────────────────────────────────────────────────────────────
Route::prefix('academic-system')->name('academic-system.')->middleware(['auth'])->group(function () {
    Route::get('/', [AcademicSystemController::class, 'index'])->name('index');
    Route::get('/web-admin/{screen?}', [AcademicSystemController::class, 'webAdmin'])->name('web-admin');
    Route::get('/operations/{screen?}', [AcademicSystemController::class, 'operations'])->name('operations');
    Route::get('/teacher-portal/{screen?}', [AcademicSystemController::class, 'teacherPortal'])->name('teacher-portal');
    Route::get('/parent-portal/{screen?}', [AcademicSystemController::class, 'parentPortal'])->name('parent-portal');
    Route::get('/{category}/{screen}', [AcademicSystemController::class, 'show'])->name('show');
});

// Shortcuts trực tiếp cho 4 phân hệ
Route::get('/academic-admin/{screen?}', [AcademicSystemController::class, 'webAdmin'])->middleware(['auth'])->name('academic-admin.shortcut');
Route::get('/academic-ops/{screen?}', [AcademicSystemController::class, 'operations'])->middleware(['auth'])->name('academic-ops.shortcut');
Route::get('/teacher-portal/{screen?}', [AcademicSystemController::class, 'teacherPortal'])->middleware(['auth'])->name('teacher-portal.shortcut');
Route::get('/parent-portal/{screen?}', [AcademicSystemController::class, 'parentPortal'])->middleware(['auth'])->name('parent-portal.shortcut');

// Dashboard Báo cáo & Nhật ký sự vụ Admin
Route::get('/academic/class-overview', AcademicClassOverviewController::class)
    ->middleware(['auth', 'can:class.overview'])->name('academic.class-overview');

Route::prefix('academic/dashboards')->name('academic.dashboards.')->middleware(['auth', 'can:class.update'])->group(function () {
    Route::get('/reports', [AcademicDashboardController::class, 'reports'])->name('reports');
    Route::get('/incidents', [AcademicDashboardController::class, 'incidents'])->name('incidents');
});

// API CSDL Thực Tế cho Hệ Thống 58 Màn Hình
Route::prefix('api/academic-system')->name('api.academic-system.')->middleware(['auth'])->group(function () {
    Route::get('/records', [AcademicSystemController::class, 'apiGetRecords'])->middleware('can:system_category.manage')->name('records.index');
    Route::post('/records', [AcademicSystemController::class, 'apiStoreRecord'])->middleware('can:system_category.manage')->name('records.store');
    Route::put('/records/{id}', [AcademicSystemController::class, 'apiUpdateRecord'])->middleware('can:system_category.manage')->name('records.update');
    Route::delete('/records/{id}', [AcademicSystemController::class, 'apiDeleteRecord'])->middleware('can:system_category.manage')->name('records.destroy');
    Route::post('/records/{id}/action', [AcademicSystemController::class, 'apiActionRecord'])->middleware('can:system_category.manage')->name('records.action');
});

// File PPT cho trình xem Office Online của Microsoft (không đăng nhập): link có chữ ký + hạn dùng, tạo ở trang trình chiếu.
Route::get('/slides/{slide}/{expires}/{signature}/{name}', [SyllabusSlideController::class, 'publicFile'])
    ->whereNumber(['slide', 'expires'])->where(['signature' => '[a-f0-9]{64}', 'name' => 'slide\.pptx?'])
    ->middleware('throttle:60,1')->name('slides.public');

// SePay Webhook Endpoints (Public Callback từ SePay)
Route::post('/hook/sepay-gateway/v1/add-payment', [SepayWebhookController::class, 'handleWebhook'])->middleware('throttle:120,1')->name('sepay.webhook.gateway');
Route::post('/api/sepay/webhook', [SepayWebhookController::class, 'handleWebhook'])->middleware('throttle:120,1')->name('sepay.webhook.api');
Route::get('/api/sepay/transactions', [SepayWebhookController::class, 'getRecentTransactions'])->middleware(['auth', 'can:tuition.view'])->name('sepay.transactions.recent');

// Cổng Tuyển dụng Public (Ứng viên xem và nộp hồ sơ không cần đăng nhập)
Route::get('/portal/recruitment', [RecruitmentController::class, 'portal'])->name('portal.recruitment');
Route::post('/portal/recruitment', [RecruitmentController::class, 'portalSubmit'])->middleware('throttle:6,1')->name('portal.recruitment.submit');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Hướng dẫn sử dụng theo vai trò (mọi người dùng đã đăng nhập, kể cả học viên).
    Route::get('/huong-dan', [UserGuideController::class, 'index'])->name('guide.index');
    // Người dùng KHÔNG được tự xóa tài khoản (Phase 4): chỉ người quản lý tài khoản xóa/khóa qua màn Tài khoản.

    // ─────────────────────────────────────────────
    // Chấm công của nhân sự (ảnh khuôn mặt + GPS), lịch sử công, đơn chấm công & nghỉ: trang thường trong khu "Chấm công",
    // máy tính và điện thoại dùng chung. Giao diện điện thoại riêng /m đã bỏ (14/10/2026); link /m cũ (đã lưu, ghim
    // màn hình chính) chuyển hướng sang trang tương ứng, /m/can-duyet sang hộp Việc cần duyệt.
    // ─────────────────────────────────────────────
    Route::controller(MyAttendanceController::class)->prefix('cham-cong')->name('my-attendance.')->middleware('can:portal.staff')->group(function () {
        Route::get('/', 'home')->name('home');
        Route::post('/', 'punch')->middleware('throttle:20,1')->name('punch');
        Route::get('/lich-su', 'history')->name('history');
        Route::get('/bao-cao-thang', 'monthlyReport')->name('monthly-report');
        Route::post('/bao-cao-thang', 'storeMonthlyReport')->name('monthly-report.store');
        Route::get('/don', 'requests')->name('requests');
        Route::post('/don', 'storeRequest')->name('requests.store');
        Route::post('/don/{attendanceRequest}/rut', 'cancelRequest')->whereNumber('attendanceRequest')->name('requests.cancel');
    });
    Route::redirect('/m', '/cham-cong');
    Route::redirect('/m/lich-su', '/cham-cong/lich-su');
    Route::redirect('/m/xin-duyet', '/cham-cong/don');
    Route::redirect('/m/can-duyet', '/approvals');
    Route::get('/staff-attendance', [StaffAttendanceController::class, 'index'])->middleware('can:staff_checkin.view')->name('staff-attendance.index');
    Route::get('/staff-attendance/{attendance}', [StaffAttendanceController::class, 'show'])->whereNumber('attendance')->middleware('can:staff_checkin.view')->name('staff-attendance.show');
    Route::get('/staff-attendance/sua', [StaffAttendanceController::class, 'edit'])->middleware('can:staff_checkin.approve')->name('staff-attendance.edit');
    Route::post('/staff-attendance/sua', [StaffAttendanceController::class, 'adjust'])->middleware('can:staff_checkin.approve')->name('staff-attendance.adjust');
    Route::post('/staff-attendance/don/{attendanceRequest}/thu-hoi', [StaffAttendanceController::class, 'revoke'])->whereNumber('attendanceRequest')->middleware('can:staff_checkin.approve')->name('staff-attendance.requests.revoke');
    Route::get('/staff-attendance/{attendance}/photo/{kind}', [MyAttendanceController::class, 'photo'])->whereNumber('attendance')->whereIn('kind', ['in', 'out'])->name('staff-attendance.photo');

    // ─────────────────────────────────────────────
    // Tuyển dụng & Quản lý Hồ sơ CV Ứng viên
    // ─────────────────────────────────────────────
    Route::prefix('recruitment')->name('recruitment.')->group(function () {
        Route::get('/', [RecruitmentController::class, 'index'])->middleware('can:recruitment.view')->name('index');
        Route::post('/jobs', [RecruitmentController::class, 'storeJob'])->middleware('can:recruitment.manage')->name('jobs.store');
        Route::post('/jobs/{id}/toggle', [RecruitmentController::class, 'toggleJobStatus'])->middleware('can:recruitment.manage')->name('jobs.toggle');
        Route::post('/cv/{id}/status', [RecruitmentController::class, 'updateCvStatus'])->middleware('can:recruitment.manage')->name('cv.update-status');
    });

    // ─────────────────────────────────────────────
    // 1. CRM & Tuyển sinh
    // ─────────────────────────────────────────────
    Route::prefix('crm')->name('crm.')->middleware('can:lead.view')->group(function () {
        Route::get('/pipeline', [CrmController::class, 'pipeline'])->name('pipeline');
        Route::get('/waiting-list', [CrmController::class, 'waitingList'])->name('waiting-list');
        Route::get('/customers', [CrmController::class, 'customers'])->name('customers.index');
        Route::post('/customers', [CrmController::class, 'storeCustomer'])->middleware('can:lead.create')->name('customers.store');
        Route::get('/customers/create', [CrmController::class, 'createCustomer'])->middleware('can:lead.create')->name('customers.create');
        Route::get('/customers/{id}', [CrmController::class, 'showCustomer'])->name('customers.show');
        Route::put('/customers/{id}', [CrmController::class, 'updateCustomer'])->middleware('can:lead.update')->name('customers.update');
        // Chuyển giai đoạn: lead.stage_forward (CM tiến 1 bước) / lead.stage_back (lùi bước) — CrmStageService kiểm tra theo hướng.
        Route::post('/customers/{id}/stage', [CrmController::class, 'updateStage'])->name('customers.stage');
        Route::post('/customers/{id}/next-stage', [CrmController::class, 'nextStage'])->name('customers.next-stage');
        Route::post('/customers/{id}/cancel-closing', [CrmController::class, 'cancelClosing'])->name('customers.cancel-closing');
        // Không có xoá khách (chủ dự án 29/09/2026): bỏ khách = đánh "Thất bại" kèm lý do. Khách đã xoá trước đây vẫn xem / khôi phục được.
        Route::post('/customers/{id}/notes', [CrmController::class, 'addNote'])->middleware('can:lead.update')->name('customers.notes.store');
        Route::post('/customers/{id}/schedule-test', [CrmController::class, 'schedulePlacementTest'])->middleware('can:entrance_test.send')->name('customers.schedule-test');
        Route::post('/customers/{id}/test-no-show', [CrmController::class, 'testNoShow'])->middleware('can:entrance_test.send')->name('customers.test-no-show');
        Route::post('/customers/{id}/test-score', [CrmController::class, 'saveTestScore'])->middleware('can:entrance_test.grade')->name('customers.save-test-score');
        Route::post('/customers/{id}/link-submission', [CrmController::class, 'linkSubmission'])->middleware('can:entrance_test.grade')->name('customers.link-submission');
        Route::post('/customers/{id}/trial-bookings', [CrmController::class, 'storeTrialBooking'])->name('customers.trial-bookings.store');
        Route::post('/customers/{id}/trial-bookings/{booking}/cancel', [CrmController::class, 'cancelTrialBooking'])->name('customers.trial-bookings.cancel');
        Route::post('/customers/{id}/assign-class', [CrmController::class, 'assignClass'])->middleware('can:student.assign_class')->name('customers.assign-class');
        Route::get('/customers/{id}/edit', [CrmController::class, 'editCustomer'])->middleware('can:lead.update')->name('customers.edit');
        Route::get('/customers-won', [CrmController::class, 'wonCustomers'])->name('customers.won');
        Route::get('/closing-wizard', [CrmController::class, 'closingWizard'])->middleware('can:lead.convert')->name('closing-wizard');
        Route::post('/closing-wizard', [CrmController::class, 'processClosingWizard'])->middleware('can:lead.convert')->name('closing-wizard.store');
        Route::post('/promotions/store', [PromotionController::class, 'store'])->middleware('can:promotion.manage')->name('promotions.store');
        // Danh mục ưu đãi học phí: dùng lại khi chốt khách / lập phiếu thu; không xóa, chỉ ngừng áp dụng.
        Route::middleware('can:promotion.manage')->group(function () {
            Route::get('/promotions', [PromotionController::class, 'index'])->name('promotions.index');
            Route::get('/promotions/create', [PromotionController::class, 'create'])->name('promotions.create');
            Route::get('/promotions/{promotion}/edit', [PromotionController::class, 'edit'])->name('promotions.edit');
            Route::put('/promotions/{promotion}', [PromotionController::class, 'update'])->name('promotions.update');
            Route::post('/promotions/{promotion}/toggle', [PromotionController::class, 'toggle'])->name('promotions.toggle');
        });
        Route::get('/lost-deals', [CrmController::class, 'lostDeals'])->name('lost-deals');
        // Phase 1 CRM: khách đã xóa / khôi phục, phân công lại, in hồ sơ, chăm sóc tháng đầu, xác nhận chính thức, nhập Excel.
        Route::get('/customers-deleted', [CrmController::class, 'deletedCustomers'])->middleware('can:lead.delete')->name('customers.deleted');
        Route::post('/customers/{id}/restore', [CrmController::class, 'restoreCustomer'])->middleware('can:lead.delete')->name('customers.restore');
        Route::post('/customers/{id}/reassign', [CrmController::class, 'reassignCustomer'])->middleware('can:lead.assign')->name('customers.reassign');
        Route::post('/customers/bulk-reassign', [CrmController::class, 'bulkReassign'])->middleware('can:lead.assign')->name('customers.bulk-reassign');
        Route::post('/customers/{id}/care-checklist', [CrmController::class, 'updateCareChecklist'])->middleware('can:lead.update')->name('customers.care-checklist');
        Route::get('/customers/{id}/print', [CrmController::class, 'printCustomer'])->name('customers.print');
        Route::get('/confirmations', [CrmController::class, 'confirmations'])->middleware('can:student.assign_class')->name('confirmations');
        Route::post('/enrollments/{enrollment}/confirm', [CrmController::class, 'confirmEnrollment'])->middleware('can:student.assign_class')->name('enrollments.confirm');
        Route::post('/enrollments/{enrollment}/reset-account', [CrmController::class, 'resetStudentAccount'])->middleware('can:student.assign_class')->name('enrollments.reset-account');
        Route::get('/import', [CrmImportController::class, 'create'])->middleware('can:lead.create')->name('import');
        Route::get('/import/template', [CrmImportController::class, 'template'])->middleware('can:lead.create')->name('import.template');
        Route::post('/import/preview', [CrmImportController::class, 'preview'])->middleware('can:lead.create')->name('import.preview');
        Route::get('/import/errors', [CrmImportController::class, 'errors'])->middleware('can:lead.create')->name('import.errors');
        Route::post('/import', [CrmImportController::class, 'store'])->middleware('can:lead.create')->name('import.store');
        Route::get('/reports', [CrmController::class, 'reports'])->middleware('can:report.view')->name('reports');
    });
    Route::get('/crm/tuition-bill/{id}', [CrmController::class, 'tuitionBill'])->name('crm.tuition-bill');

    // ─────────────────────────────────────────────
    // 2. Học phí & Hóa đơn
    // ─────────────────────────────────────────────
    Route::prefix('tuition')->name('tuition.')->middleware('can:tuition.view')->group(function () {
        Route::get('/students', [TuitionController::class, 'students'])->name('students');
        Route::get('/students/{student}/payments', [TuitionController::class, 'studentPayments'])->whereNumber('student')->name('students.payments');
        Route::get('/students/{student}/installments/create', [TuitionInstallmentController::class, 'create'])->middleware('can:tuition.create_installment')->whereNumber('student')->name('installments.create');
        Route::post('/students/{student}/installments', [TuitionInstallmentController::class, 'store'])->middleware('can:tuition.create_installment')->whereNumber('student')->name('installments.store');
        Route::get('/import', [TuitionController::class, 'import'])->name('import');
        Route::post('/import', [TuitionController::class, 'importTuition'])->middleware('can:tuition.create')->name('import.store');
        Route::post('/import/confirm', [TuitionController::class, 'confirmImport'])->middleware('can:tuition.create')->name('import.confirm');
        Route::get('/import/template', [TuitionController::class, 'downloadImportTemplate'])->name('import.template');
        Route::get('/receipts/create', [TuitionController::class, 'createReceipt'])->name('receipts.create');
        Route::post('/receipts', [TuitionController::class, 'storeReceipt'])->middleware('can:tuition.create')->name('receipts.store');
        Route::get('/receipts/{id}/edit', [TuitionController::class, 'editReceipt'])->middleware('can:tuition.create')->whereNumber('id')->name('receipts.edit');
        Route::put('/receipts/{id}', [TuitionController::class, 'updateReceipt'])->middleware('can:tuition.create')->name('receipts.update');
        Route::get('/receipts/approve', [TuitionController::class, 'approveReceipt'])->middleware('can:'.AdminOnlyApprovals::TUITION_VIEW_ABILITY)->name('receipts.approve');
        Route::post('/receipts/{id}/approve', [TuitionController::class, 'approveReceiptAction'])->middleware('can:tuition.approve')->name('receipts.approve.action');
        Route::post('/receipts/{id}/confirm-deposit', [TuitionController::class, 'confirmDeposit'])->middleware('can:tuition.confirm_deposit')->whereNumber('id')->name('receipts.confirm-deposit');
        Route::post('/receipts/{id}/reject', [TuitionController::class, 'rejectReceiptAction'])->middleware('can:tuition.reject')->name('receipts.reject.action');
        Route::get('/class-rollup', [TuitionClassRollupController::class, 'index'])->name('class-rollup');
        Route::get('/history', [TuitionController::class, 'history'])->name('history');
        Route::get('/history/export', [TuitionController::class, 'exportHistory'])->name('history.export');
        Route::get('/invoices/cancellations', [TuitionController::class, 'invoiceCancellations'])->name('invoices.cancellations');
        Route::get('/invoices/cancellations/export', [TuitionController::class, 'exportInvoiceCancellations'])->name('invoices.cancellations.export');
        Route::post('/invoices/cancellations', [TuitionController::class, 'storeInvoiceCancellation'])->middleware('can:invoice.request_cancel')->name('invoices.cancellations.store');
        Route::post('/invoices/cancellations/{id}/approve', [TuitionController::class, 'approveInvoiceCancellation'])->middleware('can:invoice.approve_cancel')->name('invoices.cancellations.approve');
        Route::post('/invoices/cancellations/{id}/reject', [TuitionController::class, 'rejectInvoiceCancellation'])->middleware('can:invoice.approve_cancel')->name('invoices.cancellations.reject');
        Route::get('/refunds', [TuitionController::class, 'refunds'])->name('refunds');
        Route::post('/refunds', [TuitionController::class, 'storeRefundRequest'])->middleware('can:refund_transfer.request')->name('refunds.store');
        // Quyền duyệt theo loại hồ sơ (TuitionRefundRequest::approvePermission) — kiểm tra trong controller.
        Route::post('/refunds/{id}/approve', [TuitionController::class, 'approveRefundRequest'])->name('refunds.approve');
        Route::post('/refunds/{id}/reject', [TuitionController::class, 'rejectRefundRequest'])->middleware('can:refund_transfer.reject')->name('refunds.reject');
        Route::get('/refunds/{id}/proof', [TuitionController::class, 'refundProof'])->whereNumber('id')->name('refunds.proof');
        Route::get('/overdue', [TuitionController::class, 'overdue'])->name('overdue');
        Route::post('/overdue/{id}/remind', [TuitionController::class, 'sendOverdueReminder'])->middleware('can:tuition.mark_contacted')->name('overdue.remind');
        Route::post('/overdue/{id}/upcoming-remind', [TuitionController::class, 'sendUpcomingReminder'])->middleware('can:tuition.mark_contacted')->name('overdue.upcoming-remind');
        Route::post('/overdue/{id}/contacted', [TuitionController::class, 'markContacted'])->middleware('can:tuition.mark_contacted')->name('overdue.contacted');
        Route::post('/overdue/{id}/report-admin', [TuitionController::class, 'reportOverdueToAdmin'])->middleware('can:tuition.report_overdue')->name('overdue.report-admin');
        Route::get('/config', [TuitionController::class, 'config'])->middleware('can:invoice_range.manage')->name('config');
        Route::post('/config', [TuitionController::class, 'updateConfig'])->middleware('can:invoice_range.manage')->name('config.update');
        Route::post('/config/ranges', [TuitionController::class, 'storeInvoiceRange'])->middleware('can:invoice_range.manage')->name('config.ranges.store');
        Route::post('/config/ranges/{id}/toggle', [TuitionController::class, 'toggleInvoiceRange'])->middleware('can:invoice_range.manage')->name('config.ranges.toggle');
    });

    // ─────────────────────────────────────────────
    // 2.1. Tài chính & Báo cáo Thu Chi (Epic 13)
    // ─────────────────────────────────────────────
    Route::prefix('finance')->name('finance.')->group(function () {
        // Sổ khoản chi vận hành (finance.view = xem; finance.manage = thêm / sửa / xóa) và báo cáo doanh thu tạm tính
        // (finance.view_revenue_report) là hai quyền độc lập (TK-2026-0153).
        Route::middleware('can:finance.view')->group(function () {
            Route::get('/expenses', [FinanceController::class, 'expenses'])->name('expenses.index');
            Route::get('/expenses/export', [FinanceController::class, 'exportExpenses'])->name('expenses.export');
        });
        Route::middleware('can:finance.manage')->group(function () {
            Route::post('/expenses', [FinanceController::class, 'storeExpense'])->name('expenses.store');
            Route::put('/expenses/{id}', [FinanceController::class, 'updateExpense'])->name('expenses.update');
            Route::delete('/expenses/{id}', [FinanceController::class, 'destroyExpense'])->name('expenses.destroy');
        });

        Route::middleware('can:finance.view_revenue_report')->group(function () {
            Route::get('/reports/provisional-revenue', [FinanceController::class, 'provisionalRevenue'])->name('reports.revenue');
            Route::get('/reports/provisional-revenue/export', [FinanceController::class, 'exportRevenueReport'])->name('reports.revenue.export');
            Route::get('/reports/official-revenue', [FinanceController::class, 'officialRevenue'])->name('reports.official-revenue');
            Route::get('/reports/official-revenue/export', [FinanceController::class, 'exportOfficialRevenue'])->name('reports.official-revenue.export');
        });
    });

    // ─────────────────────────────────────────────
    // 3. Hồ sơ Học sinh (Epic 6)
    // ─────────────────────────────────────────────
    Route::prefix('students')->name('students.')->middleware('can:student.view')->group(function () {
        Route::get('/', [StudentProfileController::class, 'index'])->name('index');
        // Tài khoản cổng học viên theo lô (docs/tai-khoan-hoc-vien.md) — khai báo trước /{id}.
        Route::controller(StudentAccountController::class)->prefix('accounts')->name('accounts.')->middleware('can:student.manage_account')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/download', 'download')->name('download');
        });
        Route::get('/enrollments', [StudentProfileController::class, 'enrollments'])->name('enrollments');
        Route::post('/enrollments', [StudentProfileController::class, 'storeEnrollment'])->middleware('can:student.assign_class')->name('enrollments.store');
        Route::put('/enrollments/{id}', [StudentProfileController::class, 'updateEnrollmentHandoff'])->middleware('can:student.assign_class')->name('enrollments.update');
        Route::get('/{id}', [StudentProfileController::class, 'show'])->name('show');
        Route::put('/{id}', [StudentProfileController::class, 'updateStudent'])->middleware('can:student.update')->name('update');
        Route::put('/{id}/status', [StudentProfileController::class, 'updateStudentStatus'])->middleware('can:student.change_status')->name('status.update');
        Route::post('/{id}/end-deferral', [StudentProfileController::class, 'endDeferral'])->middleware('can:student.change_status')->name('end-deferral');
        Route::post('/{id}/link-class', [StudentProfileController::class, 'linkClass'])->middleware('can:student.assign_class')->name('link-class');
        Route::post('/{id}/summer-break', [StudentProfileController::class, 'summerBreak'])->middleware('can:student.summer_break')->name('summer-break');
        // Accountants edit from tuition history without access to student profiles.
        Route::post('/{id}/opening-sessions', [StudentProfileController::class, 'openingSessions'])
            ->withoutMiddleware('can:student.view')->middleware('can:student.opening_sessions')->name('opening-sessions');
        Route::post('/{id}/transfer-class', [StudentProfileController::class, 'transferClass'])->middleware('can:student.assign_class')->name('transfer-class');
        Route::delete('/{id}', [StudentProfileController::class, 'destroyStudent'])->middleware('can:student.delete')->name('destroy');
        Route::get('/{id}/scoped', [StudentProfileController::class, 'scoped'])->name('scoped');
    });

    // ─────────────────────────────────────────────
    // Flow 1: Tuyển sinh, Khai giảng & Quản lý Lớp học (6 bước chuẩn BA)
    // ─────────────────────────────────────────────
    Route::prefix('classes')->name('classes.')->middleware('can:class.view')->group(function () {
        Route::get('/trial-booking', [ClassManagementController::class, 'trialBooking'])->name('trial-booking');
        Route::get('/create', [ClassManagementController::class, 'create'])->middleware('can:class.create')->name('create');
        Route::post('/', [ClassManagementController::class, 'store'])->middleware('can:class.create')->name('store');
        Route::get('/import', [ClassRosterImportController::class, 'index'])->middleware('can:class.import')->name('import');
        Route::post('/import', [ClassRosterImportController::class, 'preview'])->middleware('can:class.import')->name('import.store');
        Route::post('/import/confirm', [ClassRosterImportController::class, 'confirm'])->middleware('can:class.import')->name('import.confirm');
        Route::get('/import/template', [ClassRosterImportController::class, 'template'])->middleware('can:class.import')->name('import.template');
        Route::get('/profile/{id?}', [ClassManagementController::class, 'profile'])->name('profile');
        Route::post('/check-availability', [ClassManagementController::class, 'checkAvailability'])->name('check-availability');
        Route::get('/academic-overview', [ClassManagementController::class, 'academicOverview'])->name('academic-overview');
        Route::get('/academic-list', [ClassManagementController::class, 'academicList'])->name('academic-list');
        Route::get('/academic-detail/{id?}', [ClassManagementController::class, 'academicDetail'])->name('academic-detail');
        // Đường dẫn cũ (mockup) → màn thật trong khu "Dự giờ & chất lượng lớp".
        Route::redirect('/qa-observation', '/class-quality/operations')->name('qa-observation');
        Route::redirect('/checklist', '/class-quality/checklist')->name('checklist');
        Route::redirect('/evaluate-observation', '/class-quality/academic')->name('evaluate-observation');
        Route::get('/', [ClassManagementController::class, 'index'])->name('index');
        Route::get('/{id}/edit', [ClassManagementController::class, 'edit'])->middleware('can:class.edit')->name('edit');
        Route::put('/{id}', [ClassManagementController::class, 'update'])->middleware('can:class.edit')->name('update');
        Route::post('/{id}/foreign-teacher', [ClassManagementController::class, 'assignForeignTeacher'])->whereNumber('id')->middleware('can:class.edit')->name('foreign-teacher');
        Route::delete('/{id}', [ClassManagementController::class, 'destroy'])->middleware('can:class.delete')->name('destroy');
        // Syllabus của lớp: Học thuật chỉnh sửa thủ công từng buổi (bản đè, docs/kho-syllabus.md §7.3).
        Route::put('/{class}/syllabus/lessons/{lesson}', [SyllabusClassController::class, 'override'])->whereNumber(['class', 'lesson'])->middleware('can:syllabus.class_edit')->name('syllabus.override');
        Route::delete('/{class}/syllabus/lessons/{lesson}', [SyllabusClassController::class, 'destroyOverride'])->whereNumber(['class', 'lesson'])->middleware('can:syllabus.class_edit')->name('syllabus.override.destroy');
        // Báo cáo buổi học của GV chính (nút trên từng buổi ở tab Điểm danh & báo cáo buổi); người khác xem chỉ đọc.
        Route::get('/{id}/sessions/{session}/report', [TeacherSessionReportController::class, 'show'])->whereNumber(['id', 'session'])->name('session-report');
        Route::post('/{id}/sessions/{session}/report', [TeacherSessionReportController::class, 'store'])->whereNumber(['id', 'session'])->name('session-report.store');
        // Trang lớp (tab con qua ?tab=): đặt cuối nhóm để không nuốt các đường dẫn cố định phía trên.
        Route::get('/{id}', [ClassManagementController::class, 'show'])->whereNumber('id')->name('show');
    });

    // ─────────────────────────────────────────────
    // Flow 4: Cổng Phụ huynh & Học sinh (7 Màn hình) & Cổng Giáo viên chấm bài
    // ─────────────────────────────────────────────
    Route::prefix('portal')->name('portal.')->group(function () {
        Route::middleware('can:portal.student')->group(function () {
            Route::get('/me-practice', [\App\Http\Controllers\StudentPracticeResourceController::class, 'index'])->name('student.me-practice');
            Route::get('/me-practice/{resource}/pdf', [\App\Http\Controllers\StudentPracticeResourceController::class, 'pdf'])->whereNumber('resource')->name('student.me-practice.pdf');
            Route::get('/me-practice/{resource}/audio', [\App\Http\Controllers\StudentPracticeResourceController::class, 'audio'])->whereNumber('resource')->name('student.me-practice.audio');
        });

        // Step 1: Mobile App Shell
        Route::get('/app-shell', [StudentPortalController::class, 'appShell'])->name('app-shell');

        // Step 2: Trang chủ Phụ huynh / Học sinh
        Route::get('/home/{studentId?}', [StudentPortalController::class, 'studentHome'])->name('student.home');
        Route::get('/receipt/{receipt}', [StudentPortalController::class, 'receiptDetail'])->whereNumber('receipt')->name('student.receipt');

        // Step 3: Học tập của tôi — Nộp bài tập
        Route::get('/student-homework/{studentId?}', [StudentPortalController::class, 'studentHomework'])->name('student.homework');
        // Homework 3 giỏ: chỉ nộp vào BTVN GV giao theo buổi & giỏ (đã gỡ nộp tự do 6 hạng mục); file bài nộp lưu riêng tư (docs/kho-syllabus.md §10).
        Route::post('/student-homework/{homework}/basket/{basket}', [StudentPortalController::class, 'submitBasket'])
            ->whereNumber('homework')->whereIn('basket', ['paper', 'quizizz', 'video'])->name('student.homework.basket');
        // Ảnh lộ trình của giáo trình lớp đang học (TK-2026-0044); chỉ trả ảnh của đúng học viên đang xem.
        Route::get('/student-roadmap/{studentId}', [StudentPortalController::class, 'roadmapImage'])->whereNumber('studentId')->name('student.roadmap-image');
        Route::get('/student-homework/file/{submission}', [StudentPortalController::class, 'homeworkFile'])->whereNumber('submission')->name('student.homework-file');
        // Phụ huynh chấm từng buổi học ngay dưới nhận xét của giáo viên
        Route::post('/session-feedback', [StudentPortalController::class, 'submitSessionFeedback'])->name('student.session-feedback.store');

        // Step 4: Luyện phát âm & Thu âm giọng nói AI
        Route::get('/pronunciation/{studentId?}', [StudentPortalController::class, 'studentPronunciation'])->name('student.pronunciation');
        Route::get('/pronunciation/sample/{document}/{studentId?}', [StudentPortalController::class, 'pronunciationSample'])->whereNumber('document')->name('student.pronunciation.sample');
        Route::post('/pronunciation/record', [StudentPortalController::class, 'submitPronunciation'])->name('student.pronunciation.store');
        Route::delete('/pronunciation/{id}/destroy', [StudentPortalController::class, 'deletePronunciation'])->name('student.pronunciation.destroy');

        // Step 5: Danh sách thông báo
        Route::get('/notifications/{studentId?}', [StudentPortalController::class, 'studentNotifications'])->name('student.notifications');
        Route::post('/notifications/mark-read', [StudentPortalController::class, 'markNotificationsRead'])->name('student.notifications.read');
        Route::post('/notifications/{id}/mark-read', [StudentPortalController::class, 'markSingleNotificationRead'])->name('student.notifications.read-single');
        Route::delete('/notifications/{id}/destroy', [StudentPortalController::class, 'deleteNotification'])->name('student.notifications.destroy');

        // Step 6: Khảo sát & Đánh giá chất lượng đào tạo
        Route::get('/survey/{studentId?}', [StudentPortalController::class, 'studentSurvey'])->name('student.survey');
        Route::post('/survey/submit', [StudentPortalController::class, 'submitSurvey'])->name('student.survey.store');
        Route::delete('/survey/{id}/destroy', [StudentPortalController::class, 'deleteSurvey'])->name('student.survey.destroy');

        // Step 7: Phụ huynh gửi Feedback chặng học (MH6)
        Route::get('/feedback/{studentId?}', [StudentPortalController::class, 'studentFeedback'])->name('student.feedback');
        Route::post('/feedback/submit', [StudentPortalController::class, 'submitFeedback'])->name('student.feedback.store');

        // Luyện tập (ngân hàng câu hỏi): quyền theo học viên kiểm tra trong controller. Route lượt làm đặt trước /practice/{studentId?}.
        Route::post('/practice/start', [PracticeController::class, 'start'])->name('student.practice.start');
        Route::get('/practice/attempts/{attempt}', [PracticeController::class, 'show'])->whereNumber('attempt')->name('student.practice.attempt');
        Route::post('/practice/attempts/{attempt}/answer', [PracticeController::class, 'answer'])->whereNumber('attempt')->middleware('throttle:120,1')->name('student.practice.answer');
        Route::post('/practice/attempts/{attempt}/violation', [PracticeController::class, 'violation'])->whereNumber('attempt')->middleware('throttle:30,1')->name('student.practice.violation');
        Route::post('/practice/attempts/{attempt}/submit', [PracticeController::class, 'submit'])->whereNumber('attempt')->name('student.practice.submit');
        Route::get('/practice/{studentId?}', [PracticeController::class, 'index'])->whereNumber('studentId')->name('student.practice');

        // Cổng Giáo viên chấm bài nộp của lớp (homework.grade; lớp kiểm tra trong controller)
        Route::get('/teacher-submissions/{classId?}', [StudentPortalController::class, 'teacherSubmissions'])->middleware('can:homework.grade')->name('teacher.submissions');
        Route::get('/teacher/submissions/{classId?}', [StudentPortalController::class, 'teacherSubmissions'])->middleware('can:homework.grade')->name('teacher.submissions.alias');
        Route::post('/teacher-submissions/{id}/mark', [StudentPortalController::class, 'markSubmission'])->middleware('can:homework.grade')->name('teacher.submissions.mark');
    });

    // ─────────────────────────────────────────────
    // 4. Lương, Chấm công & KPI (Epic 7)
    // ─────────────────────────────────────────────
    Route::prefix('payroll')->name('payroll.')->group(function () {
        Route::get('/periods', [PayrollController::class, 'periods'])->middleware('can:payroll.view')->name('periods.index');
        Route::post('/periods', [PayrollController::class, 'storePeriod'])->middleware('can:payroll.create')->name('periods.store');
        Route::get('/periods/{id}', [PayrollController::class, 'showPeriod'])->middleware('can:payroll.view')->name('periods.show');
        Route::post('/periods/{id}/approve', [PayrollController::class, 'approvePeriod'])->middleware('can:payroll.approve')->name('periods.approve');
        Route::post('/periods/{id}/reopen', [PayrollController::class, 'reopenPeriod'])->middleware('can:payroll.approve')->name('periods.reopen');
        Route::post('/periods/{id}/publish', [PayrollController::class, 'publishPeriod'])->middleware('can:payroll.approve')->name('periods.publish');
        Route::post('/periods/{id}/mark-paid', [PayrollController::class, 'markPaid'])->middleware('can:payroll.mark_paid')->name('periods.mark-paid');
        Route::post('/periods/{id}/calculate', [PayrollController::class, 'calculatePeriod'])->middleware('can:payroll.calculate')->name('periods.calculate');
        Route::get('/periods/{id}/export', [PayrollController::class, 'exportPeriod'])->middleware('can:payroll.view')->name('periods.export');
        Route::get('/periods/{id}/fulltime', [PayrollController::class, 'fulltimePeriod'])->middleware('can:payroll.view')->name('periods.fulltime');
        Route::get('/periods/{id}/academic', [PayrollController::class, 'academicPeriod'])->middleware('can:payroll.view')->name('periods.academic');
        Route::get('/periods/{id}/operations', [PayrollController::class, 'operationsPeriod'])->middleware('can:payroll.view')->name('periods.operations');
        Route::post('/records/{id}/update', [PayrollController::class, 'updateRecord'])->middleware('can:payroll.edit')->name('records.update');
        Route::get('/records/{id}', [PayrollController::class, 'showRecord'])->whereNumber('id')->middleware('can:payroll.view')->name('records.show');
        Route::post('/records/{id}/finalize-kpi', [PayrollController::class, 'finalizeKpi'])->whereNumber('id')->middleware('can:payroll.edit')->name('records.finalize-kpi');
        Route::post('/records/{id}/adjust', [PayrollController::class, 'adjustRecord'])->whereNumber('id')->middleware('can:payroll.edit')->name('records.adjust');
        Route::get('/timesheets/appsheet', [PayrollController::class, 'appsheetTimesheet'])->middleware('can:attendance_staff.view')->name('timesheets.appsheet');
        Route::get('/timesheets/manual', [PayrollController::class, 'manualTimesheet'])->middleware('can:attendance_staff.manual_record')->name('timesheets.manual');
        Route::post('/timesheets/manual', [PayrollController::class, 'storeTimesheet'])->middleware('can:attendance_staff.manual_record')->name('timesheets.manual.store');
        Route::get('/timesheets/teachers', [PayrollController::class, 'teacherTimesheets'])->name('timesheets.teachers');
        Route::post('/timesheets/teachers/{id}/review', [PayrollController::class, 'reviewTimesheet'])->middleware('can:attendance_staff.view')->name('timesheets.review');
        Route::post('/timesheets/teachers/{id}/soft-delete', [PayrollController::class, 'softDeleteTimesheet'])->whereNumber('id')->middleware('can:attendance_staff.manual_record')->name('timesheets.soft-delete');
        Route::post('/timesheets/teachers/{id}/close', [PayrollController::class, 'closeTimesheet'])->whereNumber('id')->middleware('can:attendance_staff.manual_record')->name('timesheets.close');
        Route::post('/timesheets/teachers/{id}/unlock', [PayrollController::class, 'unlockTimesheet'])->whereNumber('id')->name('timesheets.unlock');
        Route::post('/timesheets/teachers/bulk-review', [PayrollController::class, 'bulkReviewTimesheets'])->middleware('can:attendance_staff.view')->name('timesheets.bulk-review');
        Route::post('/timesheets/sessions/{sessionId}/confirm', [PayrollController::class, 'confirmScheduledSession'])->whereNumber('sessionId')->middleware('can:attendance_staff.view')->name('timesheets.sessions.confirm');
        Route::post('/timesheets/sessions/bulk-confirm', [PayrollController::class, 'bulkConfirmSessions'])->middleware('can:attendance_staff.manual_record')->name('timesheets.sessions.bulk-confirm');
        Route::put('/timesheets/teachers/{id}/adjust', [PayrollController::class, 'adjustTimesheet'])->whereNumber('id')->middleware('can:attendance_staff.manual_record')->name('timesheets.adjust');
        Route::get('/timesheets/sync-history', [PayrollController::class, 'syncHistory'])->middleware('can:attendance_staff.sync')->name('timesheets.sync-history');
        Route::get('/timesheets/sync-history/{id}/errors', [PayrollController::class, 'exportSyncErrors'])->whereNumber('id')->middleware('can:attendance_staff.sync')->name('timesheets.sync-history.errors');
        Route::get('/kpi-leaderboard', [PayrollController::class, 'kpiLeaderboard'])->middleware('can:kpi.view')->name('kpi-leaderboard');
        Route::get('/config/kpi-tiers', [PayrollController::class, 'kpiTiers'])->middleware('can:teacher_rate.manage')->name('config.kpi-tiers');
        Route::match(['post', 'put'], '/config/kpi-tiers', [PayrollController::class, 'storeKpiTiers'])->middleware('can:teacher_rate.manage')->name('config.kpi-tiers.store');
        Route::get('/config/settings', [PayrollController::class, 'configSettings'])->middleware('can:teacher_rate.manage')->name('config.settings');
        Route::post('/config/settings', [PayrollController::class, 'storeSettings'])->middleware('can:teacher_rate.manage')->name('config.settings.store');
        Route::get('/config/teacher-rates', [PayrollController::class, 'teacherRates'])->middleware('can:teacher_rate.manage')->name('config.teacher-rates');
        Route::post('/config/teacher-rates', [PayrollController::class, 'storeTeacherRate'])->middleware('can:teacher_rate.manage')->name('config.teacher-rates.store');
        Route::post('/config/teacher-rates/personal', [PayrollController::class, 'storePersonalTeacherRate'])->middleware('can:teacher_rate.manage')->name('config.teacher-rates.personal.store');
        Route::get('/config/commission-tiers', [PayrollController::class, 'commissionTiers'])->middleware('can:commission_config.manage')->name('config.commission-tiers');
        Route::post('/config/commission-tiers', [PayrollController::class, 'storeCommissionTier'])->middleware('can:commission_config.manage')->name('config.commission-tiers.store');
        Route::put('/config/commission-tiers/{commissionTier}', [PayrollController::class, 'updateCommissionTier'])->middleware('can:commission_config.manage')->name('config.commission-tiers.update');
        Route::delete('/config/commission-tiers/{commissionTier}', [PayrollController::class, 'destroyCommissionTier'])->middleware('can:commission_config.manage')->name('config.commission-tiers.destroy');
        Route::post('/config/renewal-bonus', [PayrollController::class, 'storeRenewalTable'])->middleware('can:commission_config.manage')->name('config.renewal.store');
    });

    Route::get('/portal/my-salary', [PayrollController::class, 'mySalary'])->middleware('can:portal.staff')->name('portal.my-salary');

    // ─────────────────────────────────────────────
    // 5. Kỷ luật & Xử phạt (Epic 8)
    // ─────────────────────────────────────────────
    // Người có violation.view xem tất cả; nhân sự khác chỉ xem biên bản của mình để giải trình.
    Route::get('/penalties', [PenaltyController::class, 'index'])->name('penalties.index');
    // File bằng chứng vi phạm (disk riêng tư): người xem biên bản hoặc chính nhân sự vi phạm.
    Route::get('/penalties/{id}/evidence', [PenaltyController::class, 'evidence'])->whereNumber('id')->name('penalties.evidence');
    Route::post('/penalties/{id}/explain', [PenaltyController::class, 'explain'])->name('penalties.explain');
    Route::post('/penalties', [PenaltyController::class, 'storePenalty'])->middleware('can:violation.create')->name('penalties.store');
    Route::post('/penalties/{id}/confirm', [PenaltyController::class, 'confirmPenalty'])->name('penalties.confirm');
    Route::post('/penalties/{id}/defer', [PenaltyController::class, 'deferPenalty'])->whereNumber('id')->middleware('can:payroll.edit')->name('penalties.defer');
    Route::post('/penalties/{id}/mark-paid', [PenaltyController::class, 'markPaidPenalty'])->middleware('can:violation.mark_paid')->name('penalties.mark-paid');
    Route::post('/penalties/{id}/resolve', [PenaltyController::class, 'resolvePenalty'])->middleware('can:violation.mark_resolved')->name('penalties.resolve');
    Route::post('/penalties/{id}/cancel', [PenaltyController::class, 'cancelPenalty'])->middleware('can:violation.cancel')->name('penalties.cancel');
    Route::post('/penalties/{id}/remedy', [PenaltyController::class, 'remedyPenalty'])->middleware('can:violation.mark_resolved')->name('penalties.remedy');

    // ─────────────────────────────────────────────
    // 6. Khóa học, Bảng giá học phí & Trình độ
    // ─────────────────────────────────────────────
    Route::prefix('courses')->name('courses.')->group(function () {
        Route::get('/', [CourseController::class, 'index'])->middleware('can:course.view')->name('index');
        Route::post('/', [CourseController::class, 'store'])->middleware('can:course.create')->name('store');
        Route::put('/{id}', [CourseController::class, 'update'])->middleware('can:course.update')->name('update');
        Route::patch('/{id}/toggle', [CourseController::class, 'toggleStatus'])->middleware('can:course.update')->name('toggle');
        Route::delete('/{id}', [CourseController::class, 'destroy'])->middleware('can:course.delete')->name('destroy');
    });

    Route::get('/course-levels', [CourseLevelController::class, 'index'])->middleware('can:level.view')->name('course-levels.index');
    Route::post('/course-levels', [CourseLevelController::class, 'storeLevel'])->middleware('can:level.create')->name('course-levels.store');
    Route::post('/course-levels/reorder', [CourseLevelController::class, 'reorder'])->middleware('can:level.update')->name('course-levels.reorder');
    Route::put('/course-levels/{id}', [CourseLevelController::class, 'updateLevel'])->middleware('can:level.update')->name('course-levels.update');
    Route::delete('/course-levels/{id}', [CourseLevelController::class, 'destroyLevel'])->middleware('can:level.delete')->name('course-levels.destroy');

    // ─────────────────────────────────────────────
    // 7a. Quản lý Đợt Khảo sát Chất lượng
    // ─────────────────────────────────────────────
    Route::prefix('surveys')->name('surveys.')->middleware('can:survey.manage')->group(function () {
        Route::get('/', [SurveyController::class, 'index'])->name('index');
        Route::post('/', [SurveyController::class, 'store'])->name('store');
        Route::put('/{survey}', [SurveyController::class, 'update'])->name('update');
        Route::delete('/{survey}', [SurveyController::class, 'destroy'])->name('destroy');
    });

    // ─────────────────────────────────────────────
    // 7. Quản lý Đề Test Đầu Vào
    // ─────────────────────────────────────────────
    Route::prefix('placement-tests')->name('placement-tests.')->group(function () {        Route::get('/', [PlacementTestController::class, 'index'])->middleware('can:placement_test.view')->name('index');
        Route::get('/create', [PlacementTestController::class, 'create'])->middleware('can:placement_test.create')->name('create');
        Route::post('/', [PlacementTestController::class, 'storeTest'])->middleware('can:placement_test.create')->name('store');
        Route::post('/media', [PlacementTestController::class, 'uploadMedia'])->name('media.store');
        Route::post('/pdf', [PlacementTestController::class, 'uploadPdf'])->name('pdf.store');
        Route::post('/pdf/answers', [PlacementTestController::class, 'parseAnswers'])->name('pdf.answers');
        Route::get('/rubric-guide', [PlacementTestController::class, 'rubricGuide'])->middleware('can:placement_test.view')->name('rubric-guide');
        Route::get('/results/{id}', [PlacementTestController::class, 'showResult'])->middleware('can:placement_test.grade')->name('results.show');
        Route::post('/results/{id}', [PlacementTestController::class, 'updateResult'])->middleware('can:placement_test.grade')->name('results.update');
        Route::post('/{id}/duplicate', [PlacementTestController::class, 'duplicateTest'])->middleware('can:placement_test.create')->name('duplicate');
        Route::post('/{id}/distribute', [PlacementTestController::class, 'distributeTest'])->middleware('can:placement_test.distribute')->name('distribute');
        Route::post('/{id}/toggle-active', [PlacementTestController::class, 'toggleActive'])->middleware('can:placement_test.update')->name('toggle-active');
        Route::get('/{id}', [PlacementTestController::class, 'showTest'])->middleware('can:placement_test.view')->name('show');
        Route::get('/{id}/edit', [PlacementTestController::class, 'editTest'])->middleware('can:placement_test.update')->name('edit');
        Route::put('/{id}', [PlacementTestController::class, 'updateTest'])->middleware('can:placement_test.update')->name('update');
        Route::delete('/{id}', [PlacementTestController::class, 'destroyTest'])->middleware('can:placement_test.delete')->name('destroy');
    });

    // ─────────────────────────────────────────────
    // 8. Quản lý Syllabus & Big Test
    // ─────────────────────────────────────────────
    Route::prefix('syllabus')->name('syllabus.')->middleware('can:syllabus.view')->group(function () {
        // Màn Tài liệu cũ → Kho syllabus (tài liệu quản lý trong trang chi tiết giáo trình).
        Route::get('/documents', fn () => redirect()->route('syllabus.curriculums.index'))->middleware('can:syllabus.library_view')->name('documents');
        Route::post('/documents', [SyllabusController::class, 'storeDocument'])->middleware('can:syllabus.library')->name('documents.store');
        Route::get('/documents/{id}/file', [SyllabusController::class, 'documentFile'])->whereNumber('id')->name('documents.file');
        Route::post('/documents/{id}/viewed', [SyllabusController::class, 'markDocumentViewed'])->whereNumber('id')->name('documents.viewed');
        Route::delete('/documents/{id}', [SyllabusController::class, 'destroyDocument'])->whereNumber('id')->middleware('can:syllabus.library')->name('documents.destroy');
        // Bài giảng PowerPoint của buổi, trình chiếu bằng iframe Office Online (docs/kho-syllabus.md §7.4).
        Route::post('/lessons/{lesson}/slides', [SyllabusSlideController::class, 'store'])->whereNumber('lesson')->middleware('can:syllabus.library')->name('slides.store');
        Route::get('/slides/{id}', [SyllabusSlideController::class, 'show'])->whereNumber('id')->name('slides.show');
        Route::get('/slides/{id}/download', [SyllabusSlideController::class, 'download'])->whereNumber('id')->middleware('can:syllabus.library_view')->name('slides.download');
        Route::delete('/slides/{id}', [SyllabusSlideController::class, 'destroy'])->whereNumber('id')->middleware('can:syllabus.library')->name('slides.destroy');
        // Kho syllabus (docs/kho-syllabus.md): danh sách → trang chi tiết; /builder cũ chuyển hướng. Xem: library_view (Học vụ
        // xem chỉ đọc để order in ấn); mọi thao tác sửa: library.
        Route::get('/builder', [SyllabusController::class, 'builderRedirect'])->middleware('can:syllabus.library')->name('builder');
        Route::get('/curriculums', [SyllabusController::class, 'curriculums'])->middleware('can:syllabus.library_view')->name('curriculums.index');
        Route::get('/curriculums/{id}', [SyllabusController::class, 'show'])->whereNumber('id')->middleware('can:syllabus.library_view')->name('curriculums.show');
        // Import 1 chặng từ file Sheet 1 (tải lên → xem trước → xác nhận).
        Route::middleware('can:syllabus.library')->group(function () {
            Route::get('/stage-import/template', [SyllabusStageImportController::class, 'template'])->name('stage-import.template');
            Route::post('/curriculums/{curriculum}/stage-import', [SyllabusStageImportController::class, 'preview'])->whereNumber('curriculum')->name('stage-import.preview');
            Route::get('/curriculums/{curriculum}/stage-import', [SyllabusStageImportController::class, 'show'])->whereNumber('curriculum')->name('stage-import.show');
            Route::post('/curriculums/{curriculum}/stage-import/confirm', [SyllabusStageImportController::class, 'confirm'])->whereNumber('curriculum')->name('stage-import.confirm');
        });
        Route::middleware('can:syllabus.library')->prefix('import')->group(function () {
            Route::get('/', [SyllabusImportController::class, 'index'])->name('import');
            Route::get('/template', [SyllabusImportController::class, 'template'])->name('import.template');
            Route::post('/preview', [SyllabusImportController::class, 'preview'])->name('import.preview');
            Route::post('/confirm', [SyllabusImportController::class, 'confirm'])->name('import.confirm');
        });
        Route::post('/curriculums', [SyllabusController::class, 'storeCurriculum'])->middleware('can:syllabus.library')->name('curriculums.store');
        Route::put('/curriculums/{id}', [SyllabusController::class, 'updateCurriculum'])->whereNumber('id')->middleware('can:syllabus.library')->name('curriculums.update');
        Route::post('/curriculums/{id}/roadmap-image', [SyllabusController::class, 'uploadRoadmapImage'])->whereNumber('id')->middleware('can:syllabus.library')->name('curriculums.roadmap-image.store');
        Route::delete('/curriculums/{id}/roadmap-image', [SyllabusController::class, 'destroyRoadmapImage'])->whereNumber('id')->middleware('can:syllabus.library')->name('curriculums.roadmap-image.destroy');
        Route::delete('/curriculums/{id}', [SyllabusController::class, 'destroyCurriculum'])->whereNumber('id')->middleware('can:syllabus.library')->name('curriculums.destroy');
        Route::post('/units', [SyllabusController::class, 'storeUnit'])->middleware('can:syllabus.library')->name('units.store');
        Route::put('/units/{id}', [SyllabusController::class, 'updateUnit'])->whereNumber('id')->middleware('can:syllabus.library')->name('units.update');
        Route::delete('/units/{id}', [SyllabusController::class, 'destroyUnit'])->whereNumber('id')->middleware('can:syllabus.library')->name('units.destroy');
        Route::post('/stages', [SyllabusController::class, 'storeStage'])->middleware('can:syllabus.library')->name('stages.store');
        Route::put('/stages/{id}', [SyllabusController::class, 'updateStage'])->whereNumber('id')->middleware('can:syllabus.library')->name('stages.update');
        Route::delete('/stages/{id}', [SyllabusController::class, 'destroyStage'])->whereNumber('id')->middleware('can:syllabus.library')->name('stages.destroy');
        Route::post('/stages/{id}/move', [SyllabusController::class, 'moveStage'])->whereNumber('id')->middleware('can:syllabus.library')->name('stages.move');
        Route::post('/lessons', [SyllabusController::class, 'storeLesson'])->middleware('can:syllabus.library')->name('lessons.store');
        Route::put('/lessons/{id}', [SyllabusController::class, 'updateLesson'])->whereNumber('id')->middleware('can:syllabus.library')->name('lessons.update');
        Route::delete('/lessons/{id}', [SyllabusController::class, 'destroyLesson'])->whereNumber('id')->middleware('can:syllabus.library')->name('lessons.destroy');
        Route::get('/assignments', [SyllabusController::class, 'assignments'])->name('assignments');
        Route::post('/assignments', [SyllabusController::class, 'storeAssignment'])->middleware('can:syllabus.assign')->name('assignments.store');
        Route::put('/assignments/{id}', [SyllabusController::class, 'updateAssignment'])->whereNumber('id')->middleware('can:syllabus.assign')->name('assignments.update');
        // GV xác nhận nhận syllabus (kiểm tra GV của lớp trong controller) ở trang "Đọc & xác nhận" (ConfirmReading: đọc
        // tổng quan + mở hết tài liệu chặng rồi mới XÁC NHẬN được); Học thuật nhắc lại.
        Route::get('/assignments/{id}/read', [SyllabusController::class, 'readAssignment'])->whereNumber('id')->name('assignments.read');
        Route::post('/assignments/{id}/confirm', [SyllabusController::class, 'confirmAssignment'])->whereNumber('id')->name('assignments.confirm');
        Route::post('/assignments/{id}/remind', [SyllabusController::class, 'remindAssignment'])->whereNumber('id')->middleware('can:syllabus.assign')->name('assignments.remind');
        // Giao / sửa / đóng tay chặng: chỉ Học thuật (syllabus.assign — Bước 3 quy trình). Đóng tự động khi Big Test của chặng
        // được duyệt và gửi PH (không tự mở chặng kế — Học thuật giao tiếp).
        Route::post('/assignments/{id}/close', [SyllabusController::class, 'closeAssignment'])->whereNumber('id')->middleware('can:syllabus.assign')->name('assignments.close');
        Route::get('/versions', [SyllabusController::class, 'versions'])->name('versions');
        Route::post('/proposals', [SyllabusController::class, 'storeProposal'])->middleware('can:syllabus.propose_adjustment')->name('proposals.store');
        Route::post('/proposals/{id}/approve', [SyllabusController::class, 'approveProposal'])->whereNumber('id')->middleware('can:syllabus.approve_adjustment')->middleware('can:'.AdminOnlyApprovals::ABILITY)->name('proposals.approve');
        Route::post('/proposals/{id}/reject', [SyllabusController::class, 'rejectProposal'])->whereNumber('id')->middleware('can:syllabus.approve_adjustment')->middleware('can:'.AdminOnlyApprovals::ABILITY)->name('proposals.reject');
        Route::get('/proposals/{id}/attachment', [SyllabusController::class, 'proposalAttachment'])->whereNumber('id')->name('proposals.attachment');
        Route::get('/teacher-view', [SyllabusController::class, 'teacherView'])->name('teacher-view');
        Route::get('/teacher-propose', [SyllabusController::class, 'teacherPropose'])->name('teacher-propose');
        Route::get('/teacher-adjust', [SyllabusController::class, 'teacherAdjust'])->name('teacher-adjust');
        Route::get('/adjustment-requests', [SyllabusController::class, 'adjustmentRequests'])->name('adjustment-requests');
        Route::post('/adjustment-requests', [SyllabusController::class, 'storeAdjustmentRequest'])->middleware('can:syllabus.propose_adjustment')->name('adjustment-requests.store');
        Route::post('/adjustment-requests/{id}/approve', [SyllabusController::class, 'approveAdjustmentRequest'])->middleware('can:syllabus.approve_adjustment')->middleware('can:'.AdminOnlyApprovals::SYLLABUS_ABILITY)->name('adjustment-requests.approve');
        Route::post('/adjustment-requests/{id}/reject', [SyllabusController::class, 'rejectAdjustmentRequest'])->middleware('can:syllabus.approve_adjustment')->middleware('can:'.AdminOnlyApprovals::SYLLABUS_ABILITY)->name('adjustment-requests.reject');
        Route::get('/teaching-stages', [SyllabusController::class, 'teachingStages'])->name('teaching-stages');
        Route::post('/assignments/{id}/expected-big-test-date', [SyllabusController::class, 'updateExpectedBigTestDate'])->whereNumber('id')->name('assignments.expected-date');
        Route::get('/big-tests/distribution', [SyllabusController::class, 'bigTestDistribution'])->name('big-tests.distribution');
        Route::post('/big-tests/{id}/stage', [SyllabusController::class, 'assignBigTestStage'])->whereNumber('id')->middleware('can:big_test.approve')->name('big-tests.stage');
        Route::post('/big-tests/distribution', [SyllabusController::class, 'storeBigTest'])->middleware('can:syllabus.manage')->name('big-tests.store');
        Route::post('/big-tests/{id}/approve', [SyllabusController::class, 'approveAndDistributeBigTest'])->middleware('can:big_test.approve')->middleware('can:'.AdminOnlyApprovals::SYLLABUS_ABILITY)->name('big-tests.approve');
        Route::post('/big-tests/orders/{id}/approve', [SyllabusController::class, 'approveBigTestOrder'])->whereNumber('id')->middleware('can:big_test.approve')->middleware('can:'.AdminOnlyApprovals::SYLLABUS_ABILITY)->name('big-tests.orders.approve');
        Route::post('/big-tests/orders/{id}/reject', [SyllabusController::class, 'rejectBigTestOrder'])->whereNumber('id')->middleware('can:big_test.approve')->middleware('can:'.AdminOnlyApprovals::SYLLABUS_ABILITY)->name('big-tests.orders.reject');
        Route::get('/big-tests/schedules', [SyllabusController::class, 'bigTestSchedules'])->name('big-tests.schedules');
        Route::post('/big-tests/{id}/remind', [SyllabusController::class, 'sendBigTestReminder'])->middleware('can:syllabus.manage')->name('big-tests.remind');
        Route::get('/big-tests/results/{id?}', [SyllabusController::class, 'bigTestResults'])->name('big-tests.results');
        Route::post('/big-tests/{id}/results', [SyllabusController::class, 'storeBigTestResults'])->middleware('can:syllabus.update')->name('big-tests.results.store');
        Route::post('/big-tests/{id}/results/approve', [SyllabusController::class, 'approveBigTestResults'])->middleware('can:big_test.approve')->middleware('can:'.AdminOnlyApprovals::ABILITY)->name('big-tests.results.approve');
        Route::post('/big-tests/{id}/mark-notified', [SyllabusController::class, 'markResultsNotified'])->middleware('can:big_test.approve')->name('big-tests.mark-notified');
        Route::post('/big-tests/results/{resultId}/mark-notified', [SyllabusController::class, 'markResultNotified'])->middleware('can:big_test.approve')->name('big-tests.mark-single-notified');
        Route::post('/big-tests/results/{resultId}/approve-send', [SyllabusController::class, 'approveAndSendResult'])->whereNumber('resultId')->middleware('can:big_test.approve')->middleware('can:'.AdminOnlyApprovals::ABILITY)->name('big-tests.results.approve-send');
    });

    // ─────────────────────────────────────────────
    // 9. Cấu hình hệ thống nâng cao (Epic 5)
    // ─────────────────────────────────────────────
    Route::prefix('system-config')->name('system-config.')->group(function () {
        Route::get('/bank-accounts', [SystemConfigController::class, 'bankAccounts'])->middleware('can:bank_account.manage')->name('bank-accounts');
        Route::post('/bank-accounts', [SystemConfigController::class, 'storeBankAccount'])->middleware('can:bank_account.manage')->name('bank-accounts.store');
        Route::put('/bank-accounts/{id}', [SystemConfigController::class, 'updateBankAccount'])->middleware('can:bank_account.manage')->name('bank-accounts.update');
        Route::delete('/bank-accounts/{id}', [SystemConfigController::class, 'destroyBankAccount'])->middleware('can:bank_account.manage')->name('bank-accounts.destroy');
        Route::post('/bank-accounts/{id}/default', [SystemConfigController::class, 'setDefaultBankAccount'])->middleware('can:bank_account.manage')->name('bank-accounts.default');
        Route::post('/sepay', [SystemConfigController::class, 'updateSepayConfig'])->middleware('can:bank_account.manage')->name('sepay.update');
        Route::get('/debt-reminders', [SystemConfigController::class, 'debtReminders'])->middleware('can:fee_reminder_config.manage')->name('debt-reminders');
        Route::post('/debt-reminders', [SystemConfigController::class, 'storeDebtReminder'])->middleware('can:fee_reminder_config.manage')->name('debt-reminders.store');
        Route::post('/debt-reminders/settings', [SystemConfigController::class, 'updateDebtReminderSettings'])->middleware('can:fee_reminder_config.manage')->name('debt-reminders.settings');
        // Email nhận thông báo vận hành toàn hệ thống (phiếu thu, công nợ… mọi chi nhánh) + SMTP: chỉ mail_config.manage (mặc định Admin).
        Route::get('/ticket-emails', [SystemConfigController::class, 'ticketEmails'])->middleware('can:mail_config.manage')->name('ticket-emails');
        Route::post('/ticket-emails', [SystemConfigController::class, 'updateTicketEmails'])->middleware('can:mail_config.manage')->name('ticket-emails.update');
        Route::post('/ticket-emails/test', [SystemConfigController::class, 'sendTestTicketEmail'])->middleware('can:mail_config.manage')->name('ticket-emails.test');
        Route::get('/sla', [SystemConfigController::class, 'sla'])->middleware('can:sla.configure')->name('sla');
        Route::post('/sla/settings', [SystemConfigController::class, 'updateSlaSettings'])->middleware('can:sla.configure')->name('sla.settings');
        Route::put('/sla/{key}', [SystemConfigController::class, 'updateSla'])->where('key', '[a-z_.]+')->middleware('can:sla.configure')->name('sla.update');
        Route::get('/hosting', [SystemConfigController::class, 'hostingInfo'])->middleware('can:bank_account.manage')->name('hosting');
    });

    // ─────────────────────────────────────────────
    // 10. Quản lý Tài khoản & Phân quyền gốc
    // ─────────────────────────────────────────────
    Route::controller(UserController::class)->prefix('users')->name('users.')->group(function () {
        Route::get('/', 'index')->middleware('can:user.view')->name('index');
        Route::get('/create', 'create')->middleware('can:user.create')->name('create');
        Route::post('/', 'store')->middleware('can:user.create')->name('store');
        // Nhập nhân sự từ Excel (đặt trước /{user} để không bị hiểu là mã người dùng).
        Route::get('/import', [StaffImportController::class, 'index'])->middleware('can:user.create')->name('import');
        Route::post('/import', [StaffImportController::class, 'preview'])->middleware('can:user.create')->name('import.store');
        Route::post('/import/confirm', [StaffImportController::class, 'confirm'])->middleware('can:user.create')->name('import.confirm');
        Route::get('/import/template', [StaffImportController::class, 'template'])->middleware('can:user.create')->name('import.template');
        Route::get('/{user}', 'show')->middleware('can:user.view')->name('show');
        Route::get('/{user}/edit', 'edit')->middleware('can:user.update')->name('edit');
        Route::put('/{user}', 'update')->middleware('can:user.update')->name('update');
        Route::delete('/{user}', 'destroy')->middleware('can:user.delete')->name('destroy');
        Route::post('/{user}/lock', 'lock')->middleware('can:user.lock')->name('lock');
        Route::post('/{user}/unlock', 'unlock')->middleware('can:user.lock')->name('unlock');
        Route::post('/{user}/reset-password', 'resetPassword')->middleware('can:user.reset_password')->name('reset-password');
        Route::get('/{user}/roles', 'editRoles')->middleware('can:user.assign_role')->name('roles.edit');
        Route::put('/{user}/roles', 'updateRoles')->middleware('can:user.assign_role')->name('roles.update');
        // File hợp đồng lưu riêng tư; quyền kiểm tra trong controller (chính chủ hoặc người quản lý tài khoản).
        Route::get('/{user}/contract', 'downloadContract')->name('contract.download');
    });

    Route::get('/users/{user}/permissions', [UserPermissionOverrideController::class, 'edit'])
        ->middleware('can:permission.override')
        ->name('users.permissions.edit');
    Route::put('/users/{user}/permissions', [UserPermissionOverrideController::class, 'update'])
        ->middleware('can:permission.override')
        ->name('users.permissions.update');

    Route::controller(RoleController::class)->prefix('roles')->name('roles.')->group(function () {
        Route::get('/', 'index')->middleware('can:role.view')->name('index');
        Route::get('/create', 'create')->middleware('can:role.create')->name('create');
        Route::post('/', 'store')->middleware('can:role.create')->name('store');
        Route::get('/{role}/edit', 'edit')->middleware('can:role.update')->name('edit');
        Route::put('/{role}', 'update')->middleware('can:role.update')->name('update');
        Route::post('/{role}/duplicate', 'duplicate')->middleware('can:role.create')->name('duplicate');
        Route::delete('/{role}', 'destroy')->middleware('can:role.delete')->name('destroy');
    });

    Route::controller(PermissionController::class)->prefix('permissions')->name('permissions.')->group(function () {
        Route::get('/', 'index')->middleware('can:permission.view')->name('index');
        Route::get('/create', 'create')->middleware('can:permission.create')->name('create');
        Route::post('/', 'store')->middleware('can:permission.create')->name('store');
        Route::get('/{permission}/edit', 'edit')->middleware('can:permission.update')->name('edit');
        Route::put('/{permission}', 'update')->middleware('can:permission.update')->name('update');
        Route::delete('/{permission}', 'destroy')->middleware('can:permission.delete')->name('destroy');
    });

    // ─────────────────────────────────────────────
    // 10. Báo lỗi & Hỗ trợ (Support Tickets / Helpdesk)
    // ─────────────────────────────────────────────
    Route::prefix('tickets')->name('tickets.')->group(function () {
        Route::get('/', [SupportTicketController::class, 'index'])->middleware('can:support_ticket.view')->name('index');
        Route::get('/create', [SupportTicketController::class, 'create'])->middleware('can:support_ticket.create')->name('create');
        Route::post('/', [SupportTicketController::class, 'store'])->middleware('can:support_ticket.create')->name('store');
        Route::get('/{id}', [SupportTicketController::class, 'show'])->middleware('can:support_ticket.view')->name('show');
        Route::get('/{id}/attachment', [SupportTicketController::class, 'attachment'])->middleware('can:support_ticket.view')->name('attachment');
        Route::post('/{id}/messages', [SupportTicketController::class, 'storeMessage'])->middleware('can:support_ticket.view')->name('messages.store');
        Route::post('/{id}/status', [SupportTicketController::class, 'updateStatus'])->middleware('can:support_ticket.close')->name('status.update');
        Route::post('/{id}/reopen', [SupportTicketController::class, 'reopen'])->middleware('can:support_ticket.view')->name('reopen');
        Route::post('/{id}/assign', [SupportTicketController::class, 'assign'])->middleware('can:support_ticket.assign')->name('assign');
    });

    // Tạo/sửa chi nhánh làm qua modal ở branches.index (POST store / PUT update);
    // 2 route GET create/edit cũ bị xóa vì BranchController không có method tương ứng (gây 500).
    Route::get('branches', [BranchController::class, 'index'])->middleware('can:branch.view')->name('branches.index');
    Route::post('branches', [BranchController::class, 'store'])->middleware('can:branch.create')->name('branches.store');
    Route::put('branches/{branch}', [BranchController::class, 'update'])->middleware('can:branch.update')->name('branches.update');
    Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->middleware('can:branch.delete')->name('branches.destroy');
    Route::put('branches/{branch}/attendance', [BranchController::class, 'updateAttendance'])->middleware('can:branch.update')->name('branches.attendance');
    Route::get('branches/address-search', [BranchController::class, 'addressSearch'])->middleware(['can:branch.update', 'throttle:30,1'])->name('branches.address-search');
    Route::post('branches/{id}/toggle', [BranchController::class, 'toggleStatus'])->middleware('can:branch.manage')->name('branches.toggle');
    Route::resource('system-categories', SystemCategoryController::class)->except('show')->middleware('can:system_category.manage');
    Route::post('system-categories/{system_category}/reactivate', [SystemCategoryController::class, 'reactivate'])
        ->middleware('can:system_category.manage')->name('system-categories.reactivate');

    // Phòng học theo chi nhánh: danh sách + Thêm/Sửa (modal), Tra cứu phòng trống, Danh mục loại phòng.
    Route::prefix('rooms')->name('rooms.')->middleware('can:room.view')->group(function () {
        Route::get('/', [RoomController::class, 'index'])->name('index');
        Route::get('/availability', [RoomController::class, 'availability'])->name('availability');
        Route::get('/create', [RoomController::class, 'create'])->middleware('can:room.manage')->name('create');
        Route::post('/', [RoomController::class, 'store'])->middleware('can:room.manage')->name('store');
        Route::get('/{room}/edit', [RoomController::class, 'edit'])->whereNumber('room')->middleware('can:room.manage')->name('edit');
        Route::put('/{room}', [RoomController::class, 'update'])->whereNumber('room')->middleware('can:room.manage')->name('update');
        Route::delete('/{room}', [RoomController::class, 'destroy'])->whereNumber('room')->middleware('can:room.delete')->name('destroy');
        Route::get('/types', [RoomTypeController::class, 'index'])->name('types.index');
        Route::post('/types', [RoomTypeController::class, 'store'])->middleware('can:room.edit_types')->name('types.store');
        Route::put('/types/{roomType}', [RoomTypeController::class, 'update'])->middleware('can:room.edit_types')->name('types.update');
        Route::post('/types/{roomType}/toggle', [RoomTypeController::class, 'toggle'])->middleware('can:room.manage_types')->name('types.toggle');
        Route::delete('/types/{roomType}', [RoomTypeController::class, 'destroy'])->middleware('can:room.manage_types')->name('types.destroy');
    });

    // Khung giờ ca dạy (Thứ 2–6: Ca 1 / Ca 2; cuối tuần theo giờ lớp; 90 phút): ai xếp lịch lớp được xem, chỉ Admin sửa.
    Route::prefix('teaching-shifts')->name('teaching-shifts.')->middleware('can:class.update')->group(function () {
        Route::get('/', [TeachingShiftController::class, 'index'])->name('index');
        Route::post('/', [TeachingShiftController::class, 'store'])->middleware('can:teaching_shift.manage')->name('store');
        Route::put('/{teachingShift}', [TeachingShiftController::class, 'update'])->whereNumber('teachingShift')->middleware('can:teaching_shift.manage')->name('update');
        Route::post('/{teachingShift}/toggle', [TeachingShiftController::class, 'toggle'])->whereNumber('teachingShift')->middleware('can:teaching_shift.manage')->name('toggle');
        Route::delete('/{teachingShift}', [TeachingShiftController::class, 'destroy'])->whereNumber('teachingShift')->middleware('can:teaching_shift.manage')->name('destroy');
    });

    // ─────────────────────────────────────────────
    // Hàng hóa & tồn kho: danh mục Hàng hóa, Sách & Vật phẩm + tồn theo chi nhánh trên cùng một bảng.
    // ─────────────────────────────────────────────
    // Trang danh sách: Admin (system_category.manage) hoặc người xem tồn kho (merchandise_stock.view) — controller tự kiểm tra.
    Route::get('/merchandise', [MerchandiseItemController::class, 'index'])->name('merchandise.index');
    Route::prefix('merchandise')->name('merchandise.')->middleware('can:system_category.manage')->group(function () {
        Route::get('/create', [MerchandiseItemController::class, 'create'])->name('create');
        Route::post('/', [MerchandiseItemController::class, 'store'])->name('store');
        Route::get('/{merchandise}/edit', [MerchandiseItemController::class, 'edit'])->name('edit');
        Route::put('/{merchandise}', [MerchandiseItemController::class, 'update'])->name('update');
        Route::delete('/{merchandise}', [MerchandiseItemController::class, 'destroy'])->name('destroy');
        Route::post('/{merchandise}/toggle', [MerchandiseItemController::class, 'toggleStatus'])->name('toggle');
        Route::get('/api/items', [MerchandiseItemController::class, 'apiList'])->name('api');
    });

    // Tồn kho hàng hóa theo chi nhánh (Học vụ / Quản lý cơ sở / Kế toán xem & nhập kho chi nhánh mình).
    // Bảng tồn nằm ở trang Hàng hóa & tồn kho; /merchandise-stock chuyển hướng về đó.
    Route::prefix('merchandise-stock')->name('merchandise.stock.')->middleware('can:merchandise_stock.view')->group(function () {
        Route::get('/', [MerchandiseStockController::class, 'index'])->name('index');
        Route::get('/{item}/history', [MerchandiseStockController::class, 'history'])->whereNumber('item')->name('history');
        Route::get('/create', [MerchandiseStockController::class, 'create'])->middleware('can:merchandise_stock.manage')->name('create');
        Route::post('/', [MerchandiseStockController::class, 'store'])->middleware('can:merchandise_stock.manage')->name('store');
    });

    Route::resource('holidays', HolidayController::class)->except('show')->middleware('can:holiday.manage');
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->middleware('can:activity_log.view')->name('activity-logs.index');
    Route::get('/activity-logs/export', [ActivityLogController::class, 'export'])->middleware('can:activity_log.view')->name('activity-logs.export');
    // Hoàn tác: quyền activity_log.undo (mặc định chỉ Admin), bản ghi trong phạm vi nhật ký được xem.
    Route::post('/activity-logs/{id}/undo', [ActivityLogController::class, 'undo'])->middleware(['can:activity_log.view', 'can:activity_log.undo'])->name('activity-logs.undo');

    // ─────────────────────────────────────────────
    // 11. Trung Tâm Thông Báo & Cảnh Báo Lead Sót (Notifications)
    // ─────────────────────────────────────────────
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [AdminNotificationController::class, 'index'])->middleware('can:notification.view')->name('index');
        Route::get('/dropdown', [AdminNotificationController::class, 'dropdown'])->middleware('can:notification.view')->name('dropdown');
        Route::post('/{id}/read', [AdminNotificationController::class, 'markAsRead'])->middleware('can:notification.view')->name('read');
        Route::post('/read-all', [AdminNotificationController::class, 'markAllAsRead'])->middleware('can:notification.view')->name('read-all');
        Route::post('/scan', [AdminNotificationController::class, 'scan'])->middleware('can:notification.manage')->name('scan');
    });

    // ─────────────────────────────────────────────
    // Order học liệu: GV tạo; Học vụ / Trưởng Học thuật xử lý. Quyền kiểm tra trong controller (theo loại order + chi nhánh).
    // ─────────────────────────────────────────────
    Route::prefix('material-orders')->name('material-orders.')->group(function () {
        Route::get('/', [MaterialOrderController::class, 'index'])->name('index');
        Route::get('/create', [MaterialOrderController::class, 'create'])->name('create');
        Route::post('/', [MaterialOrderController::class, 'store'])->name('store');
        Route::get('/{materialOrder}', [MaterialOrderController::class, 'show'])->name('show');
        Route::post('/{materialOrder}/claim', [MaterialOrderController::class, 'claim'])->name('claim');
        Route::post('/{materialOrder}/complete', [MaterialOrderController::class, 'complete'])->name('complete');
        Route::post('/{materialOrder}/reject', [MaterialOrderController::class, 'reject'])->name('reject');
    });

    // ─────────────────────────────────────────────
    // 12. Phân công công việc & Trợ giảng
    // ─────────────────────────────────────────────
    Route::prefix('tasks')->name('tasks.')->middleware('can:work_task.view')->group(function () {
        Route::get('/', [WorkTaskController::class, 'index'])->name('index');
        // Giao việc 2 chiều: work_task.create (giao cho mọi người) hoặc work_task.request (GV/TA giao ngược
        // cho Admin/Học vụ) — kiểm tra trong controller. Đổi trạng thái: người thực hiện/người giao/người duyệt.
        Route::get('/create', [WorkTaskController::class, 'create'])->name('create');
        Route::post('/', [WorkTaskController::class, 'store'])->name('store');
        Route::get('/penalty-series', [WorkTaskController::class, 'penaltySeries'])->middleware('can:work_task.assign')->name('series.index');
        Route::post('/penalty-series/{series}/penalty', [WorkTaskController::class, 'updateSeriesPenalty'])->whereNumber('series')->middleware('can:work_task.assign')->name('series.update');
        Route::post('/{id}/status', [WorkTaskController::class, 'updateStatus'])->name('status.update');
        Route::get('/classes-dashboard', [WorkTaskController::class, 'classesDashboard'])->name('classes-dashboard');
        Route::get('/ta-assign', [WorkTaskController::class, 'taAssignForm'])->middleware('can:work_task.assign')->name('ta-assign');
        Route::post('/ta-assign', [WorkTaskController::class, 'taAssignStore'])->middleware('can:work_task.assign')->name('ta-assign.store');
        Route::post('/{id}/accept', [WorkTaskController::class, 'accept'])->whereNumber('id')->name('accept');
        Route::post('/{id}/complete', [WorkTaskController::class, 'completeTask'])->name('complete');
        Route::get('/class-reports/create', [WorkTaskController::class, 'createClassReport'])->name('class-reports.create');
        Route::post('/class-reports', [WorkTaskController::class, 'storeClassReport'])->name('class-reports.store');
        // Xác nhận / trả lại việc và báo cáo trực lớp: chỉ người xác nhận theo R-13 (GV chính của lớp / người giao việc) — kiểm tra trong controller (403).
        Route::get('/manual-approvals', [WorkTaskController::class, 'manualApprovals'])->name('manual-approvals');
        Route::post('/{id}/approve', [WorkTaskController::class, 'approveTask'])->name('approve');
        Route::post('/{id}/reject', [WorkTaskController::class, 'rejectTask'])->name('reject');
        Route::post('/class-reports/{id}/approve', [WorkTaskController::class, 'approveClassReport'])->name('class-reports.approve');
        Route::post('/class-reports/{id}/reject', [WorkTaskController::class, 'rejectClassReport'])->name('class-reports.reject');
        Route::get('/schedule-config', [WorkTaskController::class, 'scheduleConfig'])->name('schedule-config');
        Route::post('/schedule-config', [WorkTaskController::class, 'updateScheduleConfig'])->middleware(['can:work_task.assign', 'can:class.edit'])->name('schedule-config.update');
        Route::get('/support-sessions', [WorkTaskController::class, 'supportSessions'])->name('support-sessions');
        Route::post('/support-sessions', [WorkTaskController::class, 'storeSupportSession'])->middleware('can:work_task.assign')->name('support-sessions.store');
        Route::post('/support-sessions/{id}/complete', [WorkTaskController::class, 'completeSupportSession'])->name('support-sessions.complete');
        Route::post('/support-sessions/{id}/cancel', [WorkTaskController::class, 'cancelSupportSession'])->middleware('can:work_task.assign')->name('support-sessions.cancel');
        Route::post('/hr-demand', [WorkTaskController::class, 'saveHrDemand'])->middleware('can:work_task.assign')->name('hr-demand.save');
        Route::get('/kpi-dashboard', [WorkTaskController::class, 'kpiDashboard'])->name('kpi-dashboard');
        // Chi tiết công việc: modal xem nhanh từ danh sách (htmx, đẩy URL) hoặc trang đầy đủ khi mở thẳng link.
        Route::get('/{id}', [WorkTaskController::class, 'show'])->whereNumber('id')->name('show');
    });

    Route::get('/portal/ta-tasks', [WorkTaskController::class, 'taPortal'])->middleware('can:work_task.view')->name('portal.ta-tasks');

    // ──────────────────────────────────────
    // Cổng Giáo viên: Check-in nhiều ca & Điểm danh lớp
    // ──────────────────────────────────────
    // Cổng GV — Bài giảng hôm nay + nút Đã dạy (docs/kho-syllabus.md §8.3; kiểm tra GV của lớp trong controller).
    Route::get('/day-thay', [CoverRequestController::class, 'board'])->name('cover.board');
    Route::controller(CoverRequestController::class)->prefix('teacher/cover')->name('teacher.cover.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{coverRequest}/register', 'register')->whereNumber('coverRequest')->name('register');
        Route::delete('/{coverRequest}/register', 'unregister')->whereNumber('coverRequest')->name('unregister');
        Route::post('/{coverRequest}/cancel', 'cancel')->whereNumber('coverRequest')->name('cancel');
    });

    Route::controller(CoverRequestController::class)->prefix('cover-requests')->name('cover-requests.')
        ->middleware('can:cover.approve')->group(function () {
            Route::post('/{coverRequest}/approve', 'approve')->whereNumber('coverRequest')->name('approve');
            Route::post('/{coverRequest}/reopen', 'reopen')->whereNumber('coverRequest')->name('reopen');
        });

    Route::prefix('teacher')->name('teacher.')->group(function () {
        Route::get('/lesson-today', [TeacherLessonController::class, 'show'])->name('lesson-today');
        Route::post('/lesson-today/{class}/taught', [TeacherLessonController::class, 'markTaught'])->whereNumber('class')->name('lesson-today.taught');
        // Homework 3 giỏ: bài nộp + tỉ lệ nộp của lớp (docs/kho-syllabus.md §10.2; homework.grade, lớp kiểm tra trong controller).
        Route::get('/homework-submissions/{class}', [TeacherHomeworkController::class, 'index'])->whereNumber('class')->name('homework-submissions');
        Route::post('/homework-submissions/review/{submission}', [TeacherHomeworkController::class, 'review'])->whereNumber('submission')->name('homework-submissions.review');
        Route::post('/homework-submissions/quiz/confirm', [TeacherHomeworkController::class, 'confirmQuiz'])->name('homework-submissions.quiz-confirm');
        Route::post('/homework-submissions/quiz/cancel', [TeacherHomeworkController::class, 'cancelQuiz'])->name('homework-submissions.quiz-cancel');
        // ORDER theo mốc syllabus (docs/kho-syllabus.md §9.3; lớp GV dạy — kiểm tra trong controller).
        Route::get('/orders', [TeacherOrderController::class, 'index'])->name('orders');
        Route::post('/orders/{class}', [TeacherOrderController::class, 'store'])->whereNumber('class')->name('orders.store');
    });

    Route::controller(TeacherPortalController::class)->prefix('teacher')->name('teacher.')->group(function () {
        Route::get('/home', 'home')->name('home');
        Route::post('/checkin', 'checkin')->name('checkin');
        Route::post('/lesson-done/{session}', 'lessonDone')->whereNumber('session')->name('lesson-done');
        Route::get('/attendance/{classId}', 'attendance')->name('attendance');
        Route::post('/attendance/{classId}', 'attendanceStore')->name('attendance.store');
        Route::get('/homework/{classId}', 'homework')->name('homework');
        Route::post('/homework/{classId}', 'homeworkStore')->name('homework.store');
        Route::put('/homework/{classId}/{homeworkId}', 'homeworkUpdate')->name('homework.update');
        Route::delete('/homework/{classId}/{homeworkId}', 'homeworkDestroy')->name('homework.destroy');
        Route::get('/scores/{classId}', 'scores')->name('scores');
        Route::post('/scores/{classId}', 'scoresStore')->name('scores.store');
        Route::get('/remarks/{classId}', 'remarks')->name('remarks');
        Route::get('/order-test/{classId}', 'orderTest')->name('order-test');
        Route::get('/big-test-report', 'bigTestReport')->name('big-test-report');
        Route::get('/general-report', 'generalReport')->name('general-report');
    });
    // Khách học thử trên buổi dạy của giáo viên + phản hồi gắn với lead
    Route::get('/teacher/trial-guests', [TrialGuestController::class, 'index'])->name('teacher.trial-guests');
    Route::post('/teacher/trial-guests/{booking}/feedback', [TrialGuestController::class, 'feedback'])->name('teacher.trial-guests.feedback');

    // ──────────────────────────────────────
    // Báo cáo & Nhật ký (Học vụ ngày / Học thuật tuần / GV tháng / Admin tổng)
    // ──────────────────────────────────────
    Route::controller(StaffReportController::class)->prefix('reports')->name('reports.')->middleware('can:staff_report.submit')->group(function () {
        Route::get('/journal', 'journal')->name('journal');
        Route::post('/journal', 'journalStore')->name('journal.store');
        Route::post('/journal/{id}/followup', 'journalFollowup')->name('journal.followup');
        Route::post('/journal/{id}/status', 'journalStatus')->name('journal.status');
        Route::post('/journal/{id}/serious', 'journalSerious')->whereNumber('id')->middleware('can:'.AdminOnlyApprovals::ABILITY)->name('journal.serious');
        Route::get('/my', 'myReports')->name('my');
        Route::post('/my', 'reportStore')->name('my.store');
        Route::get('/all', 'allReports')->middleware('can:staff_report.view_all')->name('all');
        Route::get('/{id}/detail', 'reportDetail')->whereNumber('id')->middleware('can:staff_report.view_all')->name('detail');
        // Ghi chú báo cáo tuần Học thuật: người làm hoặc Quản lý (kiểm tra trong controller).
        Route::post('/{id}/notes', 'noteStore')->whereNumber('id')->name('notes.store');
        Route::post('/{id}/review', 'review')->whereNumber('id')->middleware('can:'.AdminOnlyApprovals::ABILITY)->name('review');
        Route::post('/{id}/request-changes', 'requestChanges')->whereNumber('id')->middleware('can:'.AdminOnlyApprovals::ABILITY)->name('request-changes');
        Route::post('/{id}/tasks', 'reportTaskStore')->whereNumber('id')->middleware('can:'.AdminOnlyApprovals::ABILITY)->name('tasks.store');
        Route::post('/review-bulk', 'reviewBulk')->middleware('can:'.AdminOnlyApprovals::ABILITY)->name('review-bulk');
        // Báo cáo có cấu trúc theo vai trò (StaffType::structuredReports — controller kiểm tra).
        Route::get('/daily', 'daily')->name('periodic.daily');
        Route::post('/daily', 'dailyStore')->name('periodic.daily.store');
        Route::post('/daily/sessions/{session}/escalate', 'dailyEscalate')->whereNumber('session')->name('periodic.daily.escalate');
        Route::get('/academic-weekly', 'academicWeekly')->name('periodic.academic-weekly');
        Route::post('/academic-weekly', 'academicWeeklyStore')->name('periodic.academic-weekly.store');
        Route::get('/weekly-kpi', 'weeklyKpi')->name('periodic.weekly-kpi');
        Route::post('/weekly-kpi', 'weeklyKpiStore')->name('periodic.weekly-kpi.store');
        Route::get('/academic-monthly', 'academicMonthly')->name('periodic.academic-monthly');
        Route::post('/academic-monthly', 'academicMonthlyStore')->name('periodic.academic-monthly.store');
        Route::get('/academic-quarterly', 'academicQuarterly')->name('periodic.academic-quarterly');
        Route::post('/academic-quarterly', 'academicQuarterlyStore')->name('periodic.academic-quarterly.store');
        Route::get('/timesheet-monthly', 'timesheetMonthly')->name('periodic.timesheet-monthly');
        Route::get('/teacher-monthly', 'teacherMonthly')->name('periodic.teacher-monthly');
        Route::post('/teacher-monthly', 'teacherMonthlyStore')->name('periodic.teacher-monthly.store');
        Route::post('/teacher-attendance', 'teacherAttendanceStore')->name('periodic.teacher-attendance.store');
    });

    // ──────────────────────────────────────
    // Dự giờ & chất lượng lớp: dự giờ vận hành, đánh giá dự giờ học thuật, checklist học phí & feedback, họp giáo viên
    // ──────────────────────────────────────
    Route::prefix('class-quality')->name('class-quality.')->middleware('can:class_quality.view')->group(function () {
        Route::get('/operations', [ObservationController::class, 'operations'])->name('operations');
        Route::post('/operations', [ObservationController::class, 'storeOperations'])->middleware('can:class_quality.observe_operations')->name('operations.store');
        Route::put('/operations/{id}', [ObservationController::class, 'updateOperations'])->whereNumber('id')->middleware('can:class_quality.observe_operations')->name('operations.update');
        Route::delete('/operations/{id}', [ObservationController::class, 'destroyOperations'])->whereNumber('id')->middleware('can:class_quality.observe_operations')->name('operations.destroy');
        Route::get('/academic', [ObservationController::class, 'academic'])->name('academic');
        Route::put('/academic', [ObservationController::class, 'saveAcademic'])->middleware('can:class_quality.observe_academic')->name('academic.save');
        Route::get('/session-feedback', [SessionFeedbackController::class, 'index'])->name('session-feedback');
        Route::get('/parent-feedback', [ParentFeedbackController::class, 'index'])->name('parent-feedback');
        Route::post('/parent-feedback/manual', [ParentFeedbackController::class, 'storeManual'])->middleware('can:class_quality.parent_feedback')->name('parent-feedback.manual');
        Route::put('/parent-feedback/records/{record}/handled', [ParentFeedbackController::class, 'toggleHandled'])->whereNumber('record')->middleware('can:class_quality.parent_feedback')->name('parent-feedback.handled');
        Route::put('/parent-feedback/stages/{assignment}', [ParentFeedbackController::class, 'toggle'])->whereNumber('assignment')->middleware('can:class_quality.parent_feedback')->name('parent-feedback.toggle');
        Route::get('/checklist', [ClassChecklistController::class, 'index'])->name('checklist');
        Route::put('/checklist', [ClassChecklistController::class, 'save'])->middleware('can:class_quality.checklist')->name('checklist.save');
        Route::get('/teacher-meetings', [TeacherMeetingReportController::class, 'index'])->name('teacher-meetings');
        Route::post('/teacher-meetings', [TeacherMeetingReportController::class, 'store'])->middleware('can:class_quality.teacher_meeting')->name('teacher-meetings.store');
        Route::put('/teacher-meetings/{id}', [TeacherMeetingReportController::class, 'update'])->whereNumber('id')->middleware('can:class_quality.teacher_meeting')->name('teacher-meetings.update');
        Route::delete('/teacher-meetings/{id}', [TeacherMeetingReportController::class, 'destroy'])->whereNumber('id')->middleware('can:class_quality.teacher_meeting')->name('teacher-meetings.destroy');
    });

    // ──────────────────────────────────────
    // Dự án học thuật (soạn sách, chương trình): mốc + deadline, cập nhật tiến độ, phản hồi, báo cáo
    // ──────────────────────────────────────
    Route::controller(AcademicProjectController::class)->prefix('academic-projects')->name('academic-projects.')
        ->middleware('can:academic_project.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/report', 'report')->middleware('can:academic_project.view_all')->name('report');
            Route::get('/create', 'create')->middleware('can:academic_project.manage')->name('create');
            Route::post('/', 'store')->middleware('can:academic_project.manage')->name('store');
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::get('/{id}/edit', 'edit')->whereNumber('id')->middleware('can:academic_project.manage')->name('edit');
            Route::put('/{id}', 'update')->whereNumber('id')->middleware('can:academic_project.manage')->name('update');
            Route::delete('/{id}', 'destroy')->whereNumber('id')->middleware('can:academic_project.manage')->name('destroy');
            Route::post('/{id}/lock', 'lock')->whereNumber('id')->middleware('can:academic_project.manage')->name('lock');
            Route::post('/{id}/status', 'changeStatus')->whereNumber('id')->middleware('can:academic_project.manage')->name('status');
            Route::post('/{id}/milestones', 'storeMilestone')->whereNumber('id')->middleware('can:academic_project.manage')->name('milestones.store');
            Route::put('/milestones/{milestoneId}', 'updateMilestone')->whereNumber('milestoneId')->middleware('can:academic_project.manage')->name('milestones.update');
            Route::delete('/milestones/{milestoneId}', 'destroyMilestone')->whereNumber('milestoneId')->middleware('can:academic_project.manage')->name('milestones.destroy');
            Route::post('/{id}/updates', 'storeUpdate')->whereNumber('id')->name('updates.store');
            Route::post('/updates/{updateId}/respond', 'respond')->whereNumber('updateId')->name('updates.respond');
        });

    // ──────────────────────────────────────
    // Ngân hàng câu hỏi luyện tập (Học thuật): danh sách / duyệt hàng loạt, sửa câu / ngữ liệu, import ZIP
    // ──────────────────────────────────────
    Route::controller(QuestionBankController::class)->prefix('question-bank')->name('question-bank.')
        ->middleware('can:question_bank.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/analysis', 'analysis')->name('analysis');
            Route::middleware('can:question_bank.manage')->group(function () {
                Route::post('/bulk', 'bulk')->name('bulk');
                Route::post('/import', 'import')->name('import');
                Route::get('/questions/{question}', 'editQuestion')->whereNumber('question')->name('questions.edit');
                Route::put('/questions/{question}', 'updateQuestion')->whereNumber('question')->name('questions.update');
                Route::get('/passages/{passage}', 'editPassage')->whereNumber('passage')->name('passages.edit');
                Route::put('/passages/{passage}', 'updatePassage')->whereNumber('passage')->name('passages.update');
            });
        });
    // Khung đề luyện tập khối × kỳ (cùng nhóm quyền question_bank.*)
    Route::controller(PracticeBlueprintController::class)->prefix('question-bank/blueprints')->name('question-bank.blueprints.')
        ->middleware('can:question_bank.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::middleware('can:question_bank.manage')->group(function () {
                Route::get('/{grade}/{term}', 'edit')->whereNumber('grade')->name('edit');
                Route::put('/{grade}/{term}', 'update')->whereNumber('grade')->name('update');
            });
        });
    // Đề cố định khối × kỳ × mã đề (cùng nhóm quyền question_bank.*): học viên chọn đề để làm, bên cạnh đề trộn
    Route::controller(PracticeExamController::class)->prefix('question-bank/exams')->name('question-bank.exams.')
        ->middleware('can:question_bank.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{exam}', 'show')->whereNumber('exam')->name('show');
            Route::middleware('can:question_bank.manage')->group(function () {
                Route::post('/import', 'import')->name('import');
                Route::post('/bulk', 'bulk')->name('bulk');
                Route::put('/{exam}', 'update')->whereNumber('exam')->name('update');
                Route::post('/{exam}/status', 'status')->whereNumber('exam')->name('status');
                Route::delete('/{exam}', 'destroy')->whereNumber('exam')->name('destroy');
            });
        });
    // Kết quả luyện tập (Học thuật / Admin / giáo viên): phạm vi học viên theo Student::visibleTo, kiểm tra trong controller.
    Route::controller(PracticeResultsController::class)->prefix('practice-results')->name('practice-results.')
        ->middleware('can:practice.view_results')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/students/{student}', 'student')->whereNumber('student')->name('student');
            Route::get('/attempts/{attempt}', 'attempt')->whereNumber('attempt')->name('attempt');
        });

    // ──────────────────────────────────────
    // KPI Học vụ: cấu hình chỉ số, đánh giá tháng, rà soát điểm danh
    // ──────────────────────────────────────
    Route::controller(KpiController::class)->prefix('kpi')->name('kpi.')->group(function () {
        Route::get('/criteria', 'criteria')->middleware('can:kpi.view')->name('criteria');
        Route::post('/criteria', 'criteriaStore')->middleware('can:kpi.manage')->name('criteria.store');
        Route::post('/criteria/cycle', 'criteriaCycle')->middleware('can:kpi.manage')->name('criteria.cycle');
        Route::put('/criteria/{id}', 'criteriaUpdate')->middleware('can:kpi.manage')->name('criteria.update');
        Route::delete('/criteria/{id}', 'criteriaDestroy')->middleware('can:kpi.manage')->name('criteria.destroy');
        Route::get('/monthly', 'monthly')->middleware('can:kpi.view')->name('monthly');
        // KPI của tôi: phiếu KPI tháng của chính mình (mọi nhân sự có tiêu chí KPI theo vai trò).
        Route::get('/mine', 'mine')->middleware('can:'.\App\Models\KpiCriterion::OWN_ABILITY)->name('mine');
        Route::get('/evaluate/{userId}', 'evaluate')->middleware('can:kpi.view')->name('evaluate');
        Route::post('/evaluate/{userId}', 'evaluateStore')->middleware('can:kpi.confirm')->name('evaluate.store');
        Route::post('/evaluate/{userId}/critical', 'evaluateCritical')->middleware('can:kpi.manage')->name('evaluate.critical');
        Route::get('/attendance-review', 'attendanceReview')->middleware('can:kpi.view')->name('attendance-review');
        Route::post('/attendance-review/{id}', 'reviewAttendance')->middleware('can:kpi.confirm')->name('attendance-review.update');
    });

    // ─────────────────────────────────────────────
    // 13. Quản lý Media & Tệp tin lưu trữ trên đĩa
    // ─────────────────────────────────────────────
    Route::prefix('media')->name('media.')->middleware('can:media.view')->group(function () {
        Route::get('/', [MediaManagerController::class, 'index'])->name('index');
        Route::post('/upload', [MediaManagerController::class, 'upload'])->middleware('can:media.upload')->name('upload');
        Route::post('/create-folder', [MediaManagerController::class, 'createFolder'])->middleware('can:media.manage')->name('create-folder');
        Route::delete('/delete-folder', [MediaManagerController::class, 'deleteFolder'])->middleware('can:media.delete')->name('delete-folder');
        Route::post('/move-files', [MediaManagerController::class, 'moveFiles'])->middleware('can:media.manage')->name('move-files');
        Route::delete('/bulk-destroy', [MediaManagerController::class, 'bulkDestroy'])->middleware('can:media.delete')->name('bulk-destroy');
        Route::delete('/destroy-filtered', [MediaManagerController::class, 'destroyFiltered'])->middleware('can:media.delete')->name('destroy-filtered');
        Route::get('/{id}/download', [MediaManagerController::class, 'download'])->name('download');
        Route::delete('/{id}', [MediaManagerController::class, 'destroy'])->middleware('can:media.delete')->name('destroy');
    });
});

// Cổng làm bài Test trực tuyến cho Lead / Học viên (Công khai)
Route::prefix('portal/placement-test')->name('portal.test.')->group(function () {
    Route::get('/{code}', [PlacementTestController::class, 'portalTakeTest'])->middleware('throttle:30,1')->name('take');
    Route::get('/{code}/submit', [PlacementTestController::class, 'portalSubmitTest'])->middleware('throttle:30,1');
    Route::post('/{code}/submit', [PlacementTestController::class, 'portalSubmitTest'])->middleware('throttle:10,1')->name('submit');
    Route::get('/{code}/done', [PlacementTestController::class, 'portalDone'])->middleware('throttle:30,1')->name('done');
    // Scorecard chứa điểm số/PII của lead nên yêu cầu link có chữ ký, không cho dò id
    Route::get('/scorecard/{id}', [PlacementTestController::class, 'portalScorecard'])->name('scorecard')->middleware(['signed', 'throttle:30,1']);
    Route::get('/results/{id}', [PlacementTestController::class, 'portalScorecard'])->name('results')->middleware(['signed', 'throttle:30,1']);
});

Route::middleware(['auth'])->group(function () {
    Route::get('/academic/reports', [AcademicDashboardController::class, 'reports'])->middleware('can:class.update')->name('academic.reports');
    Route::get('/academic/incidents', [AcademicDashboardController::class, 'incidents'])->middleware('can:class.update')->name('academic.incidents');
    Route::get('/syllabus', [SyllabusController::class, 'index'])->middleware('can:syllabus.view')->name('syllabus.index');
    Route::get('/portal/student/home', [StudentPortalController::class, 'studentHome'])->name('portal.student.home2');
    Route::get('/portal/student/homework', [StudentPortalController::class, 'studentHomework'])->name('portal.student.homework2');
    Route::get('/portal/student/pronunciation', [StudentPortalController::class, 'studentPronunciation'])->name('portal.student.pronunciation2');
    Route::get('/portal/student/notifications', [StudentPortalController::class, 'studentNotifications'])->name('portal.student.notifications2');
    Route::get('/portal/student/survey', [StudentPortalController::class, 'studentSurvey'])->name('portal.student.survey2');
    Route::get('/portal/student/feedback', [StudentPortalController::class, 'studentFeedback'])->name('portal.student.feedback2');
});

// Đổi vai trò trên bản thử nghiệm (dungthu): khách hay người đã đăng nhập đều dùng được; tắt → 404 (App\Support\RoleSwitcher).
Route::post('/doi-vai-tro/mo-khoa', [RoleSwitcherController::class, 'unlock'])->name('role-switcher.unlock');
Route::post('/doi-vai-tro/{user}', [RoleSwitcherController::class, 'switch'])->whereNumber('user')->name('role-switcher.switch');

require __DIR__.'/auth.php';
