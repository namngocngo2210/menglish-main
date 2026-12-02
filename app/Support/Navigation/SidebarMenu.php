<?php

namespace App\Support\Navigation;

use App\Models\User;
use App\Providers\ApprovalServiceProvider;
use App\Support\Approvals\AdminOnlyApprovals;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use WeakMap;

/**
 * Nguồn duy nhất cho điều hướng ứng dụng: sidebar (1 mục = 1 workspace), tab của workspace, nút hành động của
 * workspace, menu con trang Cài đặt và menu "Tạo mới" trên topbar.
 *
 * Nguyên tắc hiển thị (tránh lệch quyền giữa menu và route):
 *  1. Ability của mỗi item được ĐỌC TỰ ĐỘNG từ middleware `can:<ability>` của route
 *     (bao gồm middleware của group). User phải thỏa TẤT CẢ ability đó.
 *  2. `can` (tuỳ chọn) — danh sách ability bổ sung, thỏa MỘT trong số đó. Chỉ dùng
 *     cho route không có middleware `can:` (controller tự kiểm tra quyền) hoặc khi
 *     cần hạn chế hơn route (vd. nút "Lập phiếu thu" cần tuition.create).
 *  3. `anchor` (item) / `can` (workspace) — quyền "neo" của khu nghiệp vụ, thỏa MỘT trong số đó (vd. tab Học phí cho
 *     người xử lý nghiệp vụ kế toán, việc dạy hằng ngày trong Lớp học cho portal.teacher / portal.assistant). Workspace không còn tab
 *     nào sẽ bị ẩn. Không kiểm tra tên vai trò — Admin đổi quyền là menu đổi theo.
 *  4. `except` (item) — ẩn với người có MỘT trong các ability này (vd. học viên dùng hộp thư của cổng học viên thay cho
 *     Trung tâm thông báo). `alt_label` (item / workspace) — ['label' => …, 'unless' => [...]]: đổi tên hiển thị khi user
 *     không có ability nào trong `unless` (vd. trợ giảng thấy "Bảng công trợ giảng" thay cho "Báo cáo giảng dạy").
 *  5. Kết quả `can()` được nhớ theo request (WeakMap theo Request) nên sidebar + tab + Cài đặt chỉ hỏi Gate
 *     một lần cho mỗi ability.
 */
final class SidebarMenu
{
    /** Quyền đối tượng giáo viên / trợ giảng. */
    private const TEACHING_PORTAL = ['portal.teacher', 'portal.assistant'];

    /**
     * Màn "phía giáo viên" (gửi đề xuất giáo trình, chặng đang dạy, order đề): chỉ giáo viên; Admin vẫn thấy để hỗ trợ.
     * Trợ giảng, Quản lý cơ sở, Học thuật, Học vụ không thấy (chủ dự án 26/10/2026) — Học thuật duyệt ở "Cần duyệt".
     */
    private const TEACHER_SIDE = ['portal.teacher', AdminOnlyApprovals::ABILITY];

    /** Tên hiển thị cho trợ giảng (không có quyền giáo viên). */
    private static function forAssistant(string $label): array
    {
        return ['label' => $label, 'unless' => ['portal.teacher', 'attendance_staff.view']];
    }

    /** Quyền "neo" của từng khu nghiệp vụ (xem nguyên tắc 3). */
    private const CRM = ['lead.create', 'lead.update']; // BA 26/09/2026: Học vụ là actor chính bên CRM.

    private const CLASS_MANAGER = ['class.update']; // Giáo viên xem lớp mình ở tab "Lớp của tôi".

    private const SYLLABUS_MANAGER = ['syllabus.manage']; // Giáo viên dùng "Syllabus & tài liệu".

    private const SYLLABUS_LIBRARY = ['syllabus.library_view']; // Kho syllabus gốc: Học thuật, Quản lý sửa; Học vụ xem (docs/kho-syllabus.md).

    private const TUITION = ['tuition.approve', 'tuition.reject', 'invoice.request_cancel', 'refund_transfer.request'];

    private const HR = ['user.view', 'kpi.view'];

    private const TASK_ASSIGNER = ['work_task.create']; // TA dùng "Nhiệm vụ hôm nay" ở Lớp học.

    /** Order học liệu: giáo viên tạo, Học vụ / Trưởng Học thuật xử lý. */
    private const MATERIAL_ORDER = ['material_order.create', 'material_order.view_all', 'material_order.process_ops', 'material_order.process_academic'];

    private const STAFF = ['portal.staff'];

    private const PAYROLL = ['payroll.view', 'payroll.view_own'];

    private const SYSTEM = ['role.view', 'permission.view', 'branch.view', 'activity_log.view'];

    /** @var array<string, list<string>> */
    private array $abilityCache = [];

    /** @var WeakMap<Request, array<string, bool>> Kết quả can() theo request. */
    private WeakMap $allowCache;

    public function __construct(private readonly Router $router)
    {
        $this->allowCache = new WeakMap;
    }

    /**
     * Workspace của sidebar, chia theo khu (`section`, hiển thị tiêu đề khu). `items` là các tab (màn hình) của
     * workspace, `actions` là nút hành động (mở modal nếu có `modal`). `active` là pattern cho Request::routeIs
     * (mặc định = route của item). Mỗi route chỉ thuộc đúng một workspace.
     *
     * @return list<array{id: string, section: string, label: string, icon: string, can?: list<string>, items: list<array<string, mixed>>, actions?: list<array<string, mixed>>}>
     */
    public function definition(): array
    {
        return [
            [
                // Khu "Phê duyệt": mọi màn duyệt / xin duyệt gom về đây (trước nằm rải rác trong từng workspace nghiệp vụ).
                // URL giữ nguyên, quyền của từng tab giữ như ở workspace cũ (quyền neo của khu nghiệp vụ gốc).
                'id' => 'approvals',
                'section' => 'Phê duyệt',
                'label' => 'Cần duyệt',
                'icon' => 'fact_check',
                // Cả mục "Cần duyệt" chỉ Admin thấy (yêu cầu 06/10/2026). Màn gốc của các tab vẫn mở được từ màn nghiệp vụ
                // (Học viên → Tiếp nhận & Xếp lớp, CRM → Xác nhận chính thức, thông báo…) theo quyền như trước.
                // TK-2026-0113: Kế toán thấy nhóm này (các mục tiền neo theo quyền duyệt tiền; mục còn lại vẫn chỉ Admin).
                'can' => [AdminOnlyApprovals::ABILITY, 'tuition.approve'],
                'items' => [
                    // Hộp chung: chỉ hiện khi duyệt được ít nhất 1 nguồn (Gate ApprovalServiceProvider::INBOX_ABILITY).
                    ['label' => 'Việc cần duyệt', 'route' => 'approvals.index', 'active' => ['approvals.*'], 'can' => [ApprovalServiceProvider::INBOX_ABILITY]],
                    ...self::anchored(self::TUITION, [
                        ['label' => 'Phiếu thu', 'route' => 'tuition.receipts.approve', 'active' => ['tuition.receipts.approve*']],
                        ['label' => 'Hủy hóa đơn', 'route' => 'tuition.invoices.cancellations', 'active' => ['tuition.invoices.cancellations*']],
                        ['label' => 'Hoàn tiền & Khất nợ', 'route' => 'tuition.refunds', 'active' => ['tuition.refunds*']],
                    ]),
                    ['label' => 'Xác nhận nhập học', 'route' => 'students.enrollments', 'can' => [AdminOnlyApprovals::ABILITY]],
                    ...self::anchored(self::CRM, [
                        ['label' => 'Xác nhận chính thức', 'route' => 'crm.confirmations'],
                    ]),
                    // Chỉ người có quyền duyệt (Học thuật / Admin); Học vụ xem đề xuất của mình ở "Xin duyệt".
                    ...self::anchored(['syllabus.approve_adjustment'], [
                        ['label' => 'Đề xuất sửa giáo trình', 'route' => 'syllabus.versions'],
                        ['label' => 'Điều chỉnh tiến độ', 'route' => 'syllabus.adjustment-requests'],
                    ]),
                    ...self::anchored(self::TASK_ASSIGNER, [
                        ['label' => 'Hoàn thành công việc', 'route' => 'tasks.manual-approvals'],
                    ]),
                ],
            ],
            [
                'id' => 'approval_requests',
                'section' => 'Phê duyệt',
                'label' => 'Xin duyệt',
                'icon' => 'outgoing_mail',
                // Phía giáo viên gửi yêu cầu lên Học vụ (ai xem được giáo trình đều thấy, như trước).
                'items' => [
                    // Mọi nhân sự: bổ sung công, xin đi muộn / về sớm, xin nghỉ (cũng mở từ trang Chấm công của tôi).
                    ['label' => 'Đơn chấm công & nghỉ', 'route' => 'my-attendance.requests'],
                    ['label' => 'Đề xuất sửa giáo trình', 'route' => 'syllabus.teacher-propose', 'can' => self::TEACHER_SIDE],
                    ['label' => 'Customize syllabus', 'route' => 'syllabus.teacher-adjust', 'can' => self::TEACHER_SIDE],
                ],
            ],
            [
                // Khu "Giao việc" (yêu cầu 04/10/2026): nút Tạo đầu việc (mở modal) + Danh sách đầu việc ngay trên sidebar.
                // Người có work_task.create giao cho mọi người; GV / TA (work_task.request) đề xuất việc cho Admin / Học vụ.
                'id' => 'task_create',
                'section' => 'Giao việc',
                'label' => 'Tạo đầu việc',
                'icon' => 'add_task',
                'modal' => '2xl',
                'items' => [
                    ['label' => 'Tạo đầu việc', 'route' => 'tasks.create', 'can' => ['work_task.create', 'work_task.request']],
                ],
            ],
            [
                // Mọi người có work_task.view thấy danh sách (phạm vi theo work_task.scope_*); GV / TA vẫn có "Nhiệm vụ hôm nay".
                'id' => 'tasks',
                'section' => 'Giao việc',
                'label' => 'Danh sách đầu việc',
                'icon' => 'task_alt',
                'items' => [
                    ['label' => 'Danh sách đầu việc', 'route' => 'tasks.index', 'active' => ['tasks.index', 'tasks.show', 'tasks.edit', 'tasks.ta-assign', 'tasks.class-reports.*']],
                    ...self::anchored(self::MATERIAL_ORDER, [
                        ['label' => 'Order học liệu', 'route' => 'material-orders.index', 'active' => ['material-orders.*']],
                    ]),
                ],
                'actions' => self::anchored(self::TASK_ASSIGNER, [
                    ['label' => 'Giao việc cho Trợ giảng', 'route' => 'tasks.ta-assign', 'icon' => 'support_agent', 'variant' => 'secondary', 'modal' => '4xl'],
                    // Form trợ giảng tự nộp: người giao việc (Quản lý / Học thuật / Học vụ) xem báo cáo ở chi tiết việc, không nộp thay
                    // (chủ dự án 26/10/2026); Admin giữ để hỗ trợ.
                    ['label' => 'Báo cáo trực lớp', 'route' => 'tasks.class-reports.create', 'icon' => 'rate_review', 'variant' => 'secondary', 'modal' => '2xl', 'can' => [AdminOnlyApprovals::ABILITY]],
                ]),
            ],
            [
                'id' => 'crm',
                'section' => 'Tuyển sinh',
                'label' => 'Khách hàng (CRM)',
                'icon' => 'person_search',
                // Tab: Kanban | Danh sách | Báo cáo. Các màn còn lại hiển thị dạng lọc nhanh (`as` => chip, dưới tab `chip_of`)
                // để thanh tab gọn.
                'items' => self::anchored(self::CRM, [
                    ['label' => 'Kanban', 'route' => 'crm.pipeline'],
                    ['label' => 'Danh sách', 'route' => 'crm.customers.index', 'active' => ['crm.customers.index', 'crm.customers.show', 'crm.customers.edit', 'crm.customers.create', 'crm.import*']],
                    // Lọc theo query trên cùng route Danh sách (không phải màn riêng).
                    ['label' => 'Chưa liên hệ >24h', 'route' => 'crm.customers.index', 'query' => ['sla' => 1], 'as' => 'chip', 'chip_of' => 'crm.customers.index', 'count' => 'sla', 'tone' => 'danger'],
                    ['label' => 'Hẹn test hôm nay', 'route' => 'crm.customers.index', 'query' => ['test_today' => 1], 'as' => 'chip', 'chip_of' => 'crm.customers.index', 'count' => 'test_today'],
                    ['label' => 'Cần gọi lại', 'route' => 'crm.customers.index', 'query' => ['follow_up' => 1], 'as' => 'chip', 'chip_of' => 'crm.customers.index', 'count' => 'follow_up', 'hide_empty' => true],
                    ['label' => 'Chờ xếp lớp', 'route' => 'crm.waiting-list', 'as' => 'chip', 'chip_of' => 'crm.customers.index', 'count' => 'waiting_class'],
                    ['label' => 'Đã nhập học', 'route' => 'crm.customers.won', 'as' => 'chip', 'chip_of' => 'crm.customers.index', 'count' => 'won'],
                    ['label' => 'Thất bại', 'route' => 'crm.lost-deals', 'as' => 'chip', 'chip_of' => 'crm.customers.index', 'count' => 'lost'],
                    ['label' => 'Đã xóa', 'route' => 'crm.customers.deleted', 'as' => 'chip', 'chip_of' => 'crm.customers.index', 'count' => 'deleted', 'hide_empty' => true],
                    // Báo cáo tuyển sinh thuộc CRM (30/09/2026, trước ở khu "Báo cáo" riêng). Quyền theo middleware
                    // report.view: chỉ Admin, hoặc người được Admin cấp riêng "Xem báo cáo".
                    ['label' => 'Báo cáo', 'route' => 'crm.reports'],
                    // Danh mục ưu đãi học phí (dùng lại khi chốt khách / lập phiếu thu).
                    ['label' => 'Ưu đãi', 'route' => 'crm.promotions.index', 'active' => ['crm.promotions.*']],
                ]),
                // Không đặt nút "Xếp lớp" ở header: Chốt & Xếp lớp mở từ thẻ Kanban / hồ sơ khách / Dashboard,
                // khách Chờ xếp lớp xếp từ cột Hành động của bảng Chờ xếp lớp. Quyền theo middleware (lead.create).
                'actions' => [
                    ['label' => 'Nhập Excel', 'route' => 'crm.import', 'icon' => 'upload_file', 'variant' => 'secondary', 'modal' => 'lg'],
                    ['label' => 'Thêm khách mới', 'route' => 'crm.customers.create', 'icon' => 'add', 'modal' => '2xl'],
                ],
            ],
            [
                'id' => 'trial',
                'section' => 'Tuyển sinh',
                'label' => 'Test đầu vào & học thử',
                'icon' => 'quiz',
                'items' => [
                    ...self::anchored(self::CLASS_MANAGER, [
                        ['label' => 'Lịch học thử', 'route' => 'classes.trial-booking', 'active' => ['classes.trial-booking*']],
                    ]),
                    ['label' => 'Đề test đầu vào (AI)', 'route' => 'placement-tests.index', 'active' => ['placement-tests.index', 'placement-tests.create', 'placement-tests.show', 'placement-tests.edit', 'placement-tests.results.*']],
                    ['label' => 'Thang điểm & Hướng dẫn chấm', 'route' => 'placement-tests.rubric-guide'],
                ],
            ],
            [
                'id' => 'students',
                'section' => 'Đào tạo',
                'label' => 'Học viên',
                'icon' => 'school',
                'items' => [
                    ['label' => 'Danh sách học viên', 'route' => 'students.index', 'active' => ['students.index', 'students.show', 'students.edit']],
                    ['label' => 'Tài khoản học viên', 'route' => 'students.accounts.index', 'active' => ['students.accounts.*']],
                ],
            ],
            [
                'id' => 'classes',
                'section' => 'Đào tạo',
                'label' => 'Lớp học',
                'icon' => 'co_present',
                'items' => [
                    ...self::anchored(self::CLASS_MANAGER, [
                        // Danh sách lớp → Trang lớp (tab con). Hồ sơ lớp / Sơ đồ khối / Danh sách chi tiết / Chi tiết học thuật
                        // cũ chuyển hướng về đây (chip lọc + tab con thay cho màn riêng).
                        ['label' => 'Danh sách lớp', 'route' => 'classes.index', 'active' => ['classes.index', 'classes.show', 'classes.session-report', 'classes.create', 'classes.edit', 'classes.profile', 'classes.academic-*']],
                        // Tên tab = tiêu đề trang; tránh trùng với tab "Lịch & buổi học" / "Điểm danh" bên trong Trang lớp.
                        ['label' => 'Lịch học các lớp', 'route' => 'tasks.classes-dashboard'],
                        // Học bù (chủ dự án 18/10/2026): học sinh nghỉ hiện ở đây để Học vụ xếp buổi bổ trợ, chuyển trợ giảng.
                        ['label' => 'Học bù & bổ trợ', 'route' => 'tasks.support-sessions'],
                    ]),
                    // Giáo viên / trợ giảng (docs/luong-giao-vien.md): việc dạy hằng ngày nằm ngay trong Lớp học (trước là nhóm riêng
                    // "Cổng Giáo viên", bỏ theo chủ dự án 27/10/2026). Đặt sau tab của người quản lý để link sidebar của họ vẫn là
                    // Danh sách lớp; với GV / TA, tab đầu (link sidebar) là việc trong ngày. Thứ tự theo luồng GV: lịch dạy & check-in →
                    // lớp → bài giảng → chấm bài.
                    ...self::anchored(self::TEACHING_PORTAL, [
                        // Trợ giảng: việc trong ngày của mình (chia ca Trước / Trong / Sau giờ học). Giáo viên xem việc của mình ở
                        // Danh sách đầu việc → "Của tôi" (chủ dự án 26/10/2026).
                        ['label' => 'Nhiệm vụ hôm nay', 'route' => 'portal.ta-tasks', 'can' => ['portal.assistant']],
                        // Chỉ 2 tab (chủ dự án 28/10/2026): Bài giảng, Chấm bài nộp, Khách học thử, Buổi bổ trợ mở từ thẻ ca dạy /
                        // Trang lớp nên không còn tab riêng; màn đó vẫn sáng tab tương ứng.
                        ['label' => 'Lịch dạy hôm nay', 'route' => 'teacher.home', 'active' => ['teacher.home', 'teacher.attendance*', 'teacher.trial-guests*', 'tasks.support-sessions'], 'can' => ['attendance_student.record']],
                        ['label' => 'Lớp của tôi', 'route' => 'classes.index', 'query' => ['mine' => 1], 'active' => ['classes.index', 'classes.show', 'classes.session-report', 'teacher.lesson-today*', 'portal.teacher.submissions*']],
                    ]),
                    // Tìm GV dạy thay (TK-2026-0057): GV đề xuất / đăng ký, Admin + Học vụ duyệt; trợ giảng không thấy.
                    ['label' => 'Dạy thay', 'route' => 'cover.board', 'can' => ['cover.request', 'cover.approve']],
                ],
                // Nút chung mọi tab Lớp học (trước nằm ở menu "Tạo mới" trên topbar); quyền theo middleware can:class.create.
                'actions' => [
                    // Ẩn trên trang một lớp cụ thể: ở đó nút chính là bước tiếp theo của lớp (`hide_on` = routeIs).
                    ['label' => 'Tạo lớp mới', 'route' => 'classes.create', 'icon' => 'add', 'hide_on' => ['classes.show', 'classes.edit', 'classes.session-report']],
                ],
            ],
            [
                'id' => 'syllabus',
                'section' => 'Đào tạo',
                'label' => 'Giáo trình',
                'icon' => 'menu_book',
                'items' => [
                    // Kho syllabus: danh sách → trang chi tiết (tài liệu theo buổi / chặng / chung nằm trong trang chi tiết);
                    // /builder, /documents cũ và Import thuộc tab này.
                    ...self::anchored(self::SYLLABUS_LIBRARY, [
                        ['label' => 'Kho syllabus', 'route' => 'syllabus.curriculums.index', 'active' => ['syllabus.curriculums.*', 'syllabus.builder', 'syllabus.documents', 'syllabus.import*']],
                    ]),
                    ...self::anchored(self::SYLLABUS_MANAGER, [
                        ['label' => 'Giao chặng', 'route' => 'syllabus.assignments'],
                    ]),
                    // Phía giáo viên (mockup 03_Cong_Giao_Vien/07–11, 14): ai xem được giáo trình đều thấy.
                    ['label' => 'Chặng đang dạy & Order Test', 'route' => 'syllabus.teaching-stages', 'active' => ['syllabus.teaching-stages', 'teacher.order-test*'], 'can' => self::TEACHER_SIDE],
                    // Syllabus & tài liệu của lớp mình dạy (giáo viên / trợ giảng).
                    ...self::anchored(self::TEACHING_PORTAL, [
                        ['label' => 'Syllabus & tài liệu', 'route' => 'syllabus.teacher-view'],
                    ]),
                    // Dự án soạn sách / xây chương trình của Học thuật (04/10/2026); quyền academic_project.* đọc từ middleware route.
                    ['label' => 'Dự án soạn sách & chương trình', 'route' => 'academic-projects.index', 'active' => ['academic-projects.index', 'academic-projects.show', 'academic-projects.create', 'academic-projects.edit']],
                ],
            ],
            [
                // E-learning: ngân hàng câu hỏi luyện tập + kết quả luyện tập của học viên (docs/luyen-tap-ngan-hang-cau-hoi.md).
                'id' => 'elearning',
                'section' => 'Đào tạo',
                'label' => 'E-learning',
                'icon' => 'computer',
                'items' => [
                    // Học thuật: quyền question_bank.view đọc từ middleware route.
                    ['label' => 'Ngân hàng câu hỏi', 'route' => 'question-bank.index', 'active' => ['question-bank.*']],
                    // Học thuật / Admin / giáo viên: quyền practice.view_results đọc từ middleware route.
                    ['label' => 'Kết quả luyện tập', 'route' => 'practice-results.index', 'active' => ['practice-results.*']],
                ],
            ],
            [
                'id' => 'big_test',
                'section' => 'Đào tạo',
                'label' => 'Big Test',
                'icon' => 'assignment',
                'items' => [
                    ...self::anchored(self::SYLLABUS_MANAGER, [
                        ['label' => 'Nhắc lịch', 'route' => 'syllabus.big-tests.schedules'],
                    ]),
                    // Cả quy trình Big Test ở một nhóm: Học vụ tạo đợt thi, Học thuật duyệt & phân phối đề.
                    // "Cần duyệt" chỉ còn số đếm + link sang tab này qua hộp "Việc cần duyệt".
                    ...self::anchored([...self::SYLLABUS_MANAGER, 'big_test.approve'], [
                        ['label' => 'Phân phối đề', 'route' => 'syllabus.big-tests.distribution'],
                    ]),
                    // Giáo viên (syllabus.update) nhập điểm Big Test lớp mình.
                    ['label' => 'Bảng điểm & Kết quả', 'route' => 'syllabus.big-tests.results', 'active' => ['syllabus.big-tests.results*'], 'anchor' => ['syllabus.update', 'big_test.approve']],
                ],
            ],
            [
                'id' => 'surveys',
                'section' => 'Đào tạo',
                'label' => 'Khảo sát',
                'icon' => 'poll',
                'items' => [
                    ['label' => 'Đợt khảo sát', 'route' => 'surveys.index', 'active' => ['surveys.*']],
                ],
            ],
            [
                'id' => 'tuition',
                'section' => 'Tài chính',
                'label' => 'Học phí',
                'icon' => 'monetization_on',
                // Người xử lý nghiệp vụ kế toán (duyệt / trả về phiếu, hủy hóa đơn, hoàn / chuyển phí).
                'items' => [
                    ...self::anchored(self::TUITION, [
                        ['label' => 'Công nợ học viên', 'route' => 'tuition.students', 'active' => ['tuition.students', 'tuition.receipts.create', 'tuition.receipts.edit', 'tuition.import*']],
                        ['label' => 'Lịch sử thu', 'route' => 'tuition.history', 'active' => ['tuition.history*']],
                        ['label' => 'Quá hạn & Nhắc phí', 'route' => 'tuition.overdue', 'active' => ['tuition.overdue*']],
                    ]),
                    // Chỉ đọc, theo tuition.view của route (Admin / Quản lý cơ sở / Học vụ / Kế toán) — không neo quyền duyệt.
                    ['label' => 'Rollup thu theo lớp', 'route' => 'tuition.class-rollup', 'active' => ['tuition.class-rollup*']],
                ],
                // Như nút cũ ở header trang Học phí: chỉ cần tuition.create (không neo kế toán).
                'actions' => [
                    ['label' => 'Nhập Excel', 'route' => 'tuition.import', 'icon' => 'upload_file', 'variant' => 'secondary', 'modal' => 'lg', 'can' => ['tuition.create']],
                    // Lập phiếu tự do giữ trang riêng (IX-3); lập từ dòng khoản học phí mới mở modal.
                    ['label' => 'Lập phiếu thu', 'route' => 'tuition.receipts.create', 'icon' => 'add_card', 'can' => ['tuition.create']],
                ],
            ],
            [
                'id' => 'finance',
                'section' => 'Tài chính',
                'label' => 'Thu - Chi',
                'icon' => 'query_stats',
                'items' => [
                    ['label' => 'Khoản chi vận hành', 'route' => 'finance.expenses.index', 'active' => ['finance.expenses.*']],
                ],
            ],
            [
                'id' => 'merchandise',
                'section' => 'Tài chính',
                'label' => 'Kho vật phẩm',
                'icon' => 'inventory_2',
                'items' => [
                    // Danh mục + tồn kho theo chi nhánh gộp một trang (27/10/2026); route không có can: nên quyền ghi ở đây.
                    ['label' => 'Hàng hóa & tồn kho', 'route' => 'merchandise.index', 'active' => ['merchandise.index', 'merchandise.create', 'merchandise.edit', 'merchandise.stock.*'], 'can' => ['system_category.manage', 'merchandise_stock.view']],
                ],
            ],
            [
                'id' => 'hr',
                'section' => 'Người dùng',
                'label' => 'Người dùng',
                'icon' => 'badge',
                'items' => self::anchored(self::HR, [
                    ['label' => 'Người dùng & Tài khoản', 'route' => 'users.index', 'active' => ['users.*']],
                ]),
            ],
            [
                'id' => 'tickets',
                'section' => 'Người dùng',
                'label' => 'Ticket hỗ trợ',
                'icon' => 'confirmation_number',
                'items' => self::anchored(self::STAFF, [
                    ['label' => 'Ticket hỗ trợ', 'route' => 'tickets.index', 'active' => ['tickets.index', 'tickets.show', 'tickets.create']],
                ]),
            ],
            [
                'id' => 'timesheets',
                'section' => 'Người dùng',
                'label' => 'Chấm công',
                'icon' => 'schedule',
                // Kế toán chỉ thấy tab chấm công nào Admin cấp quyền (attendance_staff.*).
                'items' => [
                    // Mọi nhân sự (portal.staff) chấm công vào / ra bằng ảnh khuôn mặt + GPS ngay tại đây, máy tính lẫn điện thoại
                    // (trước ở giao diện điện thoại riêng /m, bỏ 14/10/2026). Cũng mở từ menu tài khoản trên topbar.
                    ['label' => 'Chấm công của tôi', 'route' => 'my-attendance.home'],
                    ['label' => 'Lịch sử công của tôi', 'route' => 'my-attendance.history'],
                    ['label' => 'Báo cáo chấm công tháng', 'route' => 'my-attendance.monthly-report'],
                    ['label' => 'Chấm công hằng ngày', 'route' => 'staff-attendance.index', 'active' => ['staff-attendance.*']],
                    ['label' => 'Giờ dạy giáo viên', 'route' => 'payroll.timesheets.teachers', 'can' => ['attendance_staff.view', ...self::TEACHING_PORTAL], 'alt_label' => self::forAssistant('Giờ trợ giảng của tôi')],
                    ['label' => 'Chấm công đơn lẻ', 'route' => 'payroll.timesheets.manual'],
                    ['label' => 'AppSheet', 'route' => 'payroll.timesheets.appsheet'],
                    ['label' => 'Lịch sử đồng bộ', 'route' => 'payroll.timesheets.sync-history'],
                ],
            ],
            [
                'id' => 'payroll',
                'section' => 'Người dùng',
                'label' => 'Lương & Phạt',
                'icon' => 'payments',
                'items' => self::anchored(self::PAYROLL, [
                    ['label' => 'Bảng lương theo kỳ', 'route' => 'payroll.periods.index', 'active' => ['payroll.periods.*']],
                    ['label' => 'Vi phạm & Phạt', 'route' => 'penalties.index', 'active' => ['penalties.*']],
                ]),
            ],
            // Khu "Báo cáo" (04/10/2026): mọi màn báo cáo gom về đây, trừ báo cáo tuyển sinh vẫn là tab của CRM.
            // URL và quyền của từng tab giữ như ở workspace cũ (quyền neo của khu nghiệp vụ gốc).
            [
                'id' => 'report_finance',
                'section' => 'Báo cáo',
                'label' => 'Doanh thu',
                'icon' => 'query_stats',
                'items' => [
                    ['label' => 'Doanh thu tạm tính', 'route' => 'finance.reports.revenue', 'active' => ['finance.reports.revenue', 'finance.reports.revenue.*']],
                    ['label' => 'Doanh thu chính thức', 'route' => 'finance.reports.official-revenue', 'active' => ['finance.reports.official-revenue*']],
                ],
            ],
            [
                'id' => 'report_training',
                'section' => 'Báo cáo',
                'label' => 'Đào tạo & Chất lượng lớp',
                'icon' => 'monitoring',
                'items' => [
                    ...self::anchored(self::CLASS_MANAGER, [
                        ['label' => 'Báo cáo & sự vụ lớp', 'route' => 'academic.dashboards.reports', 'active' => ['academic.dashboards.*']],
                    ]),
                    ['label' => 'Tổng quan lớp', 'route' => 'academic.class-overview'],
                    // Dự giờ & chất lượng lớp (mockup Học vụ / Học thuật): quyền class_quality.view đọc từ middleware route.
                    ['label' => 'Dự giờ vận hành', 'route' => 'class-quality.operations'],
                    ['label' => 'Đánh giá dự giờ', 'route' => 'class-quality.academic'],
                    ['label' => 'Feedback buổi học', 'route' => 'class-quality.session-feedback'],
                    ['label' => 'Feedback phụ huynh', 'route' => 'class-quality.parent-feedback'],
                    ['label' => 'Checklist học phí & feedback', 'route' => 'class-quality.checklist'],
                    ['label' => 'Họp giáo viên', 'route' => 'class-quality.teacher-meetings'],
                    ['label' => 'Dự án học thuật', 'route' => 'academic-projects.report'],
                ],
            ],
            [
                'id' => 'report_staff',
                'section' => 'Báo cáo',
                'label' => 'Nhân sự & KPI',
                'icon' => 'leaderboard',
                'items' => [
                    // Báo cáo & nhật ký mọi nhân sự đã nộp (trước nằm trong Cài đặt → Hệ thống); route cần staff_report.view_all.
                    ['label' => 'Tổng hợp báo cáo & nhật ký', 'route' => 'reports.all'],
                    ...self::anchored(self::HR, [
                        ['label' => 'Nhật ký Học vụ', 'route' => 'reports.journal'],
                        ['label' => 'Phiếu KPI tháng', 'route' => 'kpi.monthly', 'active' => ['kpi.monthly', 'kpi.evaluate']],
                        ['label' => 'Rà soát điểm danh', 'route' => 'kpi.attendance-review'],
                    ]),
                    ...self::anchored(self::TASK_ASSIGNER, [
                        ['label' => 'KPI tự động', 'route' => 'tasks.kpi-dashboard'],
                    ]),
                    ...self::anchored(self::PAYROLL, [
                        ['label' => 'Xếp hạng KPI & Thưởng', 'route' => 'payroll.kpi-leaderboard'],
                    ]),
                ],
            ],
            [
                'id' => 'report_mine',
                'section' => 'Báo cáo',
                'label' => 'Báo cáo của tôi',
                'icon' => 'summarize',
                'items' => [
                    ['label' => 'Báo cáo định kỳ', 'route' => 'reports.my', 'active' => ['reports.my', 'reports.periodic.*']],
                    // Bảng công / báo cáo giảng dạy tháng của giáo viên (cũng mở từ thanh dưới trang Lịch dạy hôm nay).
                    ...self::anchored(self::TEACHING_PORTAL, [
                        ['label' => 'Báo cáo giảng dạy', 'route' => 'teacher.general-report', 'can' => ['attendance_student.record'], 'alt_label' => self::forAssistant('Bảng công trợ giảng')],
                    ]),
                ],
            ],
            [
                'id' => 'personal',
                'section' => 'Cá nhân',
                'label' => 'Của tôi',
                'icon' => 'person',
                'items' => [
                    // Trung tâm thông báo (cũng mở từ chuông trên topbar).
                    // Học viên / phụ huynh dùng "Hộp thư thông báo" và hướng dẫn trong cổng học viên (chủ dự án 26/10/2026).
                    ['label' => 'Thông báo', 'route' => 'notifications.index', 'active' => ['notifications.*'], 'except' => ['portal.student']],
                    ['label' => 'Lương của tôi', 'route' => 'portal.my-salary', 'can' => ['payroll.view_own']],
                    // Phiếu KPI tháng của chính mình (mọi nhân sự có tiêu chí KPI theo vai trò).
                    ['label' => 'KPI của tôi', 'route' => 'kpi.mine', 'can' => [\App\Models\KpiCriterion::OWN_ABILITY]],
                    // Hướng dẫn sử dụng theo vai trò: mọi người dùng (route chỉ cần đăng nhập), xem App\Support\Guide\UserGuide.
                    // Nằm trong "Của tôi" thay vì nhóm riêng để sidebar Admin không quá 26 mục (WorkspaceNavigationTest).
                    ['label' => 'Hướng dẫn sử dụng', 'route' => 'guide.index', 'except' => ['portal.student']],
                ],
            ],
            [
                'id' => 'student_portal',
                'section' => 'Cá nhân',
                // Học viên / phụ huynh chỉ có nhóm này (trước tên "Cổng Phụ huynh & Học sinh"; chủ dự án 27/10/2026).
                'label' => 'Học tập',
                'icon' => 'family_restroom',
                'can' => ['portal.student'],
                'items' => [
                    ['label' => 'Trang chủ', 'route' => 'portal.student.home', 'active' => ['portal.student.home*']],
                    ['label' => 'Học tập & Nộp bài tập', 'route' => 'portal.student.homework', 'active' => ['portal.student.homework*']],
                    ['label' => 'Luyện phát âm AI', 'route' => 'portal.student.pronunciation', 'active' => ['portal.student.pronunciation*']],
                    ['label' => 'Luyện tập', 'route' => 'portal.student.practice', 'active' => ['portal.student.practice*']],
                    ['label' => 'Ôn tập ME lớp 1–5', 'route' => 'portal.student.me-practice', 'active' => ['portal.student.me-practice*']],
                    ['label' => 'Hộp thư thông báo', 'route' => 'portal.student.notifications', 'active' => ['portal.student.notifications*']],
                    ['label' => 'Khảo sát 5 sao', 'route' => 'portal.student.survey', 'active' => ['portal.student.survey*']],
                    ['label' => 'Gửi góp ý', 'route' => 'portal.student.feedback', 'active' => ['portal.student.feedback*']],
                ],
            ],
        ];
    }

    /**
     * Menu con trang Cài đặt (cấu hình + danh mục), chia nhóm. URL cũ giữ nguyên, layout tự hiện menu con
     * khi route hiện tại thuộc một mục ở đây.
     *
     * @return list<array{label: string, items: list<array<string, mixed>>}>
     */
    public function settingsDefinition(): array
    {
        return [
            [
                'label' => 'Tổ chức & Đào tạo',
                'items' => [
                    ...self::anchored(self::SYSTEM, [
                        ['label' => 'Cơ sở & Chi nhánh', 'route' => 'branches.index', 'active' => ['branches.*']],
                    ]),
                    ['label' => 'Khóa học & Bảng giá', 'route' => 'courses.index', 'active' => ['courses.*']],
                    ['label' => 'Trình độ (CEFR)', 'route' => 'course-levels.index', 'active' => ['course-levels.*']],
                    ...self::anchored(self::SYSTEM, [
                        ['label' => 'Ngày nghỉ lễ', 'route' => 'holidays.index', 'active' => ['holidays.*']],
                        ['label' => 'Danh mục hệ thống', 'route' => 'system-categories.index', 'active' => ['system-categories.*']],
                    ]),
                    ...self::anchored(self::CLASS_MANAGER, [
                        ['label' => 'Lịch & TKB lớp', 'route' => 'tasks.schedule-config'],
                        ['label' => 'Khung giờ ca dạy', 'route' => 'teaching-shifts.index', 'active' => ['teaching-shifts.*']],
                    ]),
                    // Quyền theo middleware can:room.view (Học vụ / Quản lý cơ sở / Học thuật / Admin).
                    ['label' => 'Phòng học', 'route' => 'rooms.index', 'active' => ['rooms.*']],
                    ...self::anchored(self::HR, [
                        ['label' => 'Tiêu chí KPI', 'route' => 'kpi.criteria'],
                    ]),
                ],
            ],
            [
                'label' => 'Lương',
                'items' => self::anchored(self::PAYROLL, [
                    ['label' => 'Tham số lương', 'route' => 'payroll.config.settings'],
                    ['label' => 'Đơn giá giáo viên', 'route' => 'payroll.config.teacher-rates'],
                    ['label' => 'Bậc KPI giữ học sinh', 'route' => 'payroll.config.kpi-tiers'],
                    ['label' => 'Mốc hoa hồng / Thưởng', 'route' => 'payroll.config.commission-tiers'],
                ]),
            ],
            [
                'label' => 'Học phí',
                'items' => [
                    ...self::anchored(self::TUITION, [
                        ['label' => 'Nhắc nợ học phí', 'route' => 'system-config.debt-reminders'],
                        ['label' => 'Dải số hóa đơn', 'route' => 'tuition.config', 'active' => ['tuition.config*']],
                    ]),
                    ...self::anchored(self::SYSTEM, [
                        ['label' => 'Tài khoản ngân hàng', 'route' => 'system-config.bank-accounts'],
                    ]),
                ],
            ],
            [
                'label' => 'Hệ thống',
                'items' => [
                    ...self::anchored(self::STAFF, [
                        ['label' => 'Email nhận Ticket', 'route' => 'system-config.ticket-emails', 'active' => ['system-config.ticket-emails*']],
                    ]),
                    ...self::anchored(self::SYSTEM, [
                        ['label' => 'Vai trò', 'route' => 'roles.index', 'active' => ['roles.*']],
                        ['label' => 'Quyền', 'route' => 'permissions.index', 'active' => ['permissions.*']],
                        ['label' => 'Nhật ký vận hành', 'route' => 'activity-logs.index', 'active' => ['activity-logs.*']],
                    ]),
                    ['label' => 'Cấu hình SLA', 'route' => 'system-config.sla', 'anchor' => ['sla.configure']],
                    ['label' => 'Media & File lưu trữ', 'route' => 'media.index', 'active' => ['media.*']],
                    ...self::anchored(self::SYSTEM, [
                        ['label' => 'Hosting & Máy chủ', 'route' => 'system-config.hosting'],
                    ]),
                ],
            ],
        ];
    }

    /**
     * Các lối tắt của nút "Tạo mới" trên topbar.
     *
     * @return list<array<string, mixed>>
     */
    public function quickCreateDefinition(): array
    {
        return [
            ['label' => 'Thêm khách mới', 'icon' => 'person_add', 'route' => 'crm.customers.create', 'can' => ['lead.create']],
            ['label' => 'Tạo lớp', 'icon' => 'add_home', 'route' => 'classes.create', 'can' => ['class.create']],
            ['label' => 'Lập phiếu thu', 'icon' => 'receipt_long', 'route' => 'tuition.receipts.create', 'can' => ['tuition.create']],
            ['label' => 'Tạo đầu việc', 'icon' => 'assignment_add', 'route' => 'tasks.create', 'can' => ['work_task.create']],
            ['label' => 'Tạo ticket hỗ trợ', 'icon' => 'confirmation_number', 'route' => 'tickets.create', 'can' => ['portal.staff']],
        ];
    }

    /**
     * Workspace đã lọc theo quyền của user: `items` = tab được xem (kèm url + active), `actions` = nút hành động,
     * `url` = tab đầu tiên (link của sidebar), `is_active` = route hiện tại thuộc workspace.
     *
     * @return list<array<string, mixed>>
     */
    public function groupsFor(?User $user, ?Request $request = null): array
    {
        if (! $user) {
            return [];
        }

        $groups = [];
        foreach ($this->definition() as $group) {
            if (! empty($group['can']) && ! $this->allowsAny($user, $group['can'], $request)) {
                continue;
            }

            $items = $this->visibleItems($user, $group['items'], $request);
            if ($items === []) {
                continue;
            }

            // Active theo mọi tab của workspace (kể cả tab user không thấy) để sidebar luôn đánh dấu đúng khu.
            $group['is_active'] = $request !== null && $this->matchesAny($request, $group['items']);
            $group['label'] = $this->labelFor($user, $group, $request);
            $group['items'] = $items;
            $group['actions'] = $this->visibleItems($user, $group['actions'] ?? [], $request);
            $group['url'] = $items[0]['url'];
            $groups[] = $group;
        }

        return $groups;
    }

    /**
     * Workspace chứa route hiện tại (hoặc theo `$id`), đã lọc quyền; null nếu route không thuộc workspace nào.
     * Tab đang mở giữ nguyên query (bộ lọc) nếu vẫn ở đúng route đó.
     *
     * @return array<string, mixed>|null
     */
    public function workspaceFor(?User $user, Request $request, ?string $id = null): ?array
    {
        if (! $user) {
            return null;
        }

        // Route thuộc nhiều workspace → workspace đầu tiên mà người xem thấy tab của route này;
        // không có thì workspace đầu tiên còn tab / nút.
        $candidates = $id !== null
            ? collect($this->definition())->where('id', $id)
            : collect($this->definition())->filter(fn (array $group) => $this->matchesAny($request, $group['items']));
        $fallback = null;
        foreach ($candidates as $definition) {
            if ($workspace = $this->buildWorkspace($user, $request, $definition)) {
                $ownTabs = array_filter($definition['items'], fn (array $item) => $this->canSee($user, $item, $request));
                if ($this->matchesAny($request, $ownTabs)) {
                    return $workspace;
                }
                $fallback ??= $workspace;
            }
        }

        return $fallback;
    }

    /** @return array<string, mixed>|null */
    private function buildWorkspace(User $user, Request $request, array $definition): ?array
    {
        if (! empty($definition['can']) && ! $this->allowsAny($user, $definition['can'], $request)) {
            return null;
        }

        // Nút hành động hiện cả khi user không thấy tab nào (vd. Học vụ được lập phiếu thu nhưng không xử lý kế toán).
        $workspace = [
            ...$definition,
            'label' => $this->labelFor($user, $definition, $request),
            'items' => $this->visibleItems($user, $definition['items'], $request),
            'actions' => $this->visibleItems($user, $definition['actions'] ?? [], $request),
        ];
        if ($workspace['items'] === [] && $workspace['actions'] === []) {
            return null;
        }

        $current = $request->route()?->getName();
        $workspace['items'] = array_map(
            fn (array $item) => $item['route'] === $current && empty($item['query']) && empty($item['as']) ? [...$item, 'url' => $request->fullUrl()] : $item,
            $workspace['items'],
        );

        return $workspace;
    }

    /**
     * Menu con Cài đặt đã lọc quyền (bỏ nhóm rỗng), kèm url + active.
     *
     * @return list<array{label: string, items: list<array<string, mixed>>}>
     */
    public function settingsFor(?User $user, ?Request $request = null): array
    {
        if (! $user) {
            return [];
        }

        $sections = [];
        foreach ($this->settingsDefinition() as $section) {
            $items = $this->visibleItems($user, $section['items'], $request);
            if ($items !== []) {
                $sections[] = ['label' => $section['label'], 'items' => $items];
            }
        }

        return $sections;
    }

    /** Route hiện tại có thuộc trang Cài đặt không (không phụ thuộc quyền). */
    public function isSettingsRoute(Request $request): bool
    {
        return collect($this->settingsDefinition())->contains(fn (array $section) => $this->matchesAny($request, $section['items']));
    }

    /** URL mục Cài đặt đầu tiên user được xem (null nếu không có). */
    public function settingsUrlFor(?User $user, ?Request $request = null): ?string
    {
        return $this->settingsFor($user, $request)[0]['items'][0]['url'] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function quickCreateFor(?User $user): array
    {
        return $user ? $this->visibleItems($user, $this->quickCreateDefinition(), null) : [];
    }

    /**
     * Danh sách màn hình user được mở (tab workspace + Cài đặt), dùng cho tìm kiếm theo tên màn.
     * `title` = "Workspace › Tab" (hoặc "Cài đặt › Mục").
     *
     * @return list<array{title: string, label: string, url: string}>
     */
    public function screensFor(?User $user, ?Request $request = null): array
    {
        $screens = [];
        foreach ($this->groupsFor($user, $request) as $group) {
            foreach ($group['items'] as $item) {
                $title = $item['label'] === $group['label'] ? $group['label'] : $group['label'].' › '.$item['label'];
                $screens[] = ['title' => $title, 'label' => $item['label'], 'url' => $item['url']];
            }
        }
        foreach ($this->settingsFor($user, $request) as $section) {
            foreach ($section['items'] as $item) {
                $screens[] = ['title' => 'Cài đặt › '.$item['label'], 'label' => $item['label'], 'url' => $item['url']];
            }
        }

        return $screens;
    }

    /**
     * Màn hình có tên khớp từ khóa (không phân biệt hoa thường / dấu tiếng Việt).
     *
     * @return list<array{title: string, label: string, url: string}>
     */
    public function searchScreens(?User $user, string $term, ?Request $request = null): array
    {
        $needle = self::normalize($term);
        if (mb_strlen($needle) < 2) {
            return [];
        }

        return array_values(array_filter(
            $this->screensFor($user, $request),
            fn (array $screen) => str_contains(self::normalize($screen['title']), $needle),
        ));
    }

    /**
     * Ability lấy từ middleware `can:` của route (kể cả middleware của group route).
     *
     * @return list<string>
     */
    public function routeAbilities(string $routeName): array
    {
        if (array_key_exists($routeName, $this->abilityCache)) {
            return $this->abilityCache[$routeName];
        }

        $route = $this->router->getRoutes()->getByName($routeName);
        $abilities = [];
        foreach ((array) ($route?->middleware() ?? []) as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                // can:ability,model -> chỉ lấy ability (menu không có tham số model).
                $abilities[] = explode(',', substr($middleware, 4), 2)[0];
            }
        }

        return $this->abilityCache[$routeName] = array_values(array_unique($abilities));
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function canSee(User $user, array $item, ?Request $request = null): bool
    {
        if (! $this->router->has($item['route'])) {
            return false;
        }

        foreach ($this->routeAbilities($item['route']) as $ability) {
            if (! $this->allows($user, $ability, $request)) {
                return false;
            }
        }

        foreach (['can', 'anchor'] as $key) {
            if (! empty($item[$key]) && ! $this->allowsAny($user, $item[$key], $request)) {
                return false;
            }
        }

        return empty($item['except']) || ! $this->allowsAny($user, $item['except'], $request);
    }

    /**
     * Gắn quyền neo của một khu nghiệp vụ cho các item (thỏa MỘT trong số đó, cộng dồn với `can` của item).
     *
     * @param  list<string>  $anchor
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private static function anchored(array $anchor, array $items): array
    {
        return array_map(fn (array $item) => [...$item, 'anchor' => $anchor], $items);
    }

    /** Tên hiển thị theo người xem (`alt_label`, nguyên tắc 4). */
    private function labelFor(User $user, array $entry, ?Request $request): string
    {
        $alt = $entry['alt_label'] ?? null;

        return $alt && ! $this->allowsAny($user, $alt['unless'], $request) ? $alt['label'] : $entry['label'];
    }

    private static function normalize(string $text): string
    {
        return Str::lower(Str::ascii(trim($text)));
    }

    /** can() có nhớ kết quả theo request (không có request thì hỏi Gate trực tiếp). */
    private function allows(User $user, string $ability, ?Request $request): bool
    {
        if ($request === null) {
            return $user->can($ability);
        }

        $cache = $this->allowCache[$request] ?? [];
        $key = $user->getKey().'|'.$ability;
        if (! array_key_exists($key, $cache)) {
            $cache[$key] = $user->can($ability);
            $this->allowCache[$request] = $cache;
        }

        return $cache[$key];
    }

    /**
     * @param  list<string>  $abilities
     */
    private function allowsAny(User $user, array $abilities, ?Request $request): bool
    {
        foreach ($abilities as $ability) {
            if ($this->allows($user, $ability, $request)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function matchesAny(Request $request, array $items): bool
    {
        foreach ($items as $item) {
            if ($request->routeIs(...($item['active'] ?? [$item['route']]))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function visibleItems(User $user, array $items, ?Request $request): array
    {
        $visible = [];
        foreach ($items as $item) {
            if (! $this->canSee($user, $item, $request)) {
                continue;
            }

            $item['label'] = $this->labelFor($user, $item, $request);
            $item['url'] = route($item['route'], $item['query'] ?? []);
            $item['active'] = $request !== null && $request->routeIs(...($item['active'] ?? [$item['route']]))
                && collect($item['query'] ?? [])->every(fn ($value, $key) => (string) $request->query($key) === (string) $value);
            $visible[] = $item;
        }

        return $visible;
    }
}
