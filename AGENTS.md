# Quy tắc làm việc

Người dùng yêu cầu tắt 2FA đăng nhập admin Docker demo. Ngoại lệ opt-in DEMO_ADMIN_PASSWORD_ONLY=true, chỉ APP_ENV=local + DOCKER_DEMO=true + DBdemo/test + admin@viz-ecom.test roleadmin active được kiểm lại. Mặc địnhfalse; không staff/admin khác/production. DemoAdminPasswordOnly dùng chung; CLI demo:disable-admin-mfa qua Fortify chỉ tài khoản đó, giữ password, thu hồi session/remember khi thay đổi. Không bỏ fresh MFA của T43/T46. Không xóa hoặc đổi 2FA trong database local cũ.

T24B triển khai theo yêu cầu hoàn thiện các task còn lại: jobs.cv_required mặc địnhfalse giữ tin/hồ sơ cũ; dùng quyền sửa draft hiện có cho admin/staff phụ trách, duplicate giữ cờ. CvRequirement chung cho controller và SubmitApplication với hàng khóa; không đọc cờ từ ứng viên, portfolio không thay CV. Không đổi engine/chốt production T23/T27, không thêm upload cho hồ sơ cũ hoặc gộp T38B.

T48 demo Docker đã được người dùng yêu cầu thay triển khai VPS lúc này: daemon Docker riêng privileged chỉ local, không mount socket host; web/DB/worker/scheduler/Mailpit và kiểm CV cô lập dùng đúng T23/T27. Chưa coi T48 production xong; không bật production PDF/xóa. Ngoại lệ Turnstile được duyệt chỉ DOCKER_DEMO=true + APP_ENV=local + action apply_job + đúng cặp khóa pass chính thức và đúng XXXX.DUMMY.TOKEN.XXXX: Siteverify vẫn mỗi lần, submission_token một lần; report_job/production không đổi. Restore demo chỉ vào DB/kho thử, không phục vụ; backup30–35ngày/sổ replay xóa production vẫn cần hoàn thiện riêng.

T46 đã duyệt: active admin, một ULID/lần không bulk; đối chiếu chỉ tin/công ty/ngày nộp. Basis đóng+ticket ngoài không PII, checkbox kiểm danh tính, retype ULID, fresh Authenticator một lần. Mọi attempt audit actor/ULID/basis/ticket/time/result giữ12tháng, không IP/UA/nội dung; quota20/admin/ngày VN cấu hình, vượt chặn+cảnh báo admin khác. Khóa marker chung ngay mọi vai trò, worker recheck actor; đúng PurgeExpiredApplications::erase T42 file-first/stats+DB+audit atomic/idempotent/3retry, không undo. Giữ paid/grants, production cờ riêng off. T48 backup30–35ngày, restore offline replay xóa từ audit/sổ ULID+ngày trước mở lại; sau backup cuối có thể làm lại theo phiếu. Policy ghi tối đa35ngày backup. Không tự triển khai T47/T48.

T43 đã duyệt: báo cáo khách chỉ lý do đóng, không nhập tự do; Turnstile server/report_job,3 hợp lệ/IP/giờ và1/IP/tin/24h. HMAC khóa config riêng, ledger riêng xóa24h, báo cáo12tháng theo T42; không tự ẩn/gỡ. Admin-only gỡ/khôi phục có lý do/audit/history; restore draft bắt buộc T12 rồiT13. Gỡ tin giữ grant/paid; khóa company cũng giữ grant nhưng khóa employer, thu hồi session/remember. Company revoke riêng dùng T39, preview toàn bộ quyền hiện tại/tương lai+lý do, không phục hồi revoked. Unlock admin cần lý do+MFA mới; không bật lại tài khoản khóa thủ công hoặc vẫn thuộc company khóa. Mọi đọc cờ qua ApplicationRestriction. Không tự làm T44 trở đi.

T42 duyệt ngày30/11: hạn lưu 6 tháng lịch VN giữ giờ/clamp cuối tháng, ưu tiên hơn grant; ApplicationRetention/Policy chặn mọi vai trò ngay hạn. Xóa cả soft-deleted: journal khóa → lease/path không symlink → xóa file → stats+hủy rows+audit atomic, missing file idempotent. Nhóm nguồn đóng direct/zalo/facebook/other, không identity/ULID trong stats. Default dry-run/--force, production off đến chủ xem dry-run/báo duyệt, batch đầu <=50; retry tối đa3/backoff và admin alert. Audit retention_deleted mã/thời điểm. 02:00VN chống chồng, nhắc tail trước3ngày/catch-up/shortgrant, active employer recheck, receipt chống trùng. Grant expired giữ lịch sử, không revoked. Audit/alerts giữ12tháng cấu hình được rồi xóa qua RecordAudit console/dry-run/force; không web CRUD. Mỗi subtask lỗi độc lập, dọn session/rate-limit hết hiệu lực, T26 theo cờ cũ. Không tự bật production hoặc T46/T43 trước phạm vi.

T40 duyệt ngày28/11: admin/staff phụ trách tạo pending job_boost, chỉ admin xác nhận paid+boost+audit cùng transaction. Gift/trial0đ cần reason, không đơn thì không boost. Chỉ published/paused còn đủ hạn; starts servernow, ends=starts+N×24h UTC, [starts,ends), không cắt ngày/kéo hạn tin; paused vẫn chạy. Admin quản lý/ngừng bán plans, staff chọn; snapshot giá/ngày/priority vào đơn, sửa plan không ảnh hưởng cũ, gói đã dùng không xóa. Cho nhiều boost chồng nhau; T41 dùng MAXpriority hiệu lực, chưa đổi public order ở T40. Một pending boost/company/job, order_id boost unique, FK cùng phạm vi.

T39 đã duyệt ngày28/11: mỗi gia hạn là đơn mới + grant mới nối tiếp, previous_grant_id nullable lưu chuỗi, không sửa hạn cũ. Starts=max(server now, ends_at cuối chưa revoked); [starts,ends) dùng chung, adjacent được phép. Admin-only tạo pending theo snapshot cấu hình hiện tại, gift/trial0đ cần reason; không employer self-renewal. Thu hồi theo tin toàn bộ grant active còn hạn và tương lai, xem danh sách trước + lý do bắt buộc, không sửa đơn paid/không tự hoàn tiền. Audit từng quyền qua RecordAudit, fail closed; bộ quyền thay đổi phải xem lại. Không phục hồi revoked, không thu hồi cả công ty T39 (chờ T43), không tự làm T38B.

T38 đã duyệt ngày28/11: starts_at server lúc xác nhận; ends_at giờ VN trong min/max cấu hình (mặc định1–366ngày), điền từ duration_days +end-of-dayVN. Duration server snapshot ACCESS_DURATION_DAYS, đơn cũnull nhập tay, không backfill. Chuẩn hóa mã giao dịch bỏ whitespace/hoa; partial unique bank+account+ref khi paid. Paid+grant+hai audit order.paid_confirmed/access_grant.created cùng transaction, failclosed. Override expiry ghi default/selected. Amount mismatch giữ pending, không grant, audit order.confirm_rejected reason_code amount_mismatch metadata chỉorder_id/order_amount/received_amount. T38B hủy/tạo thay thế riêng, không làm trongT38. Cờ vi phạm đi qua ApplicationRestriction, T43 mới có cờ thật.

Người dùng duyệt T34–T35: PDF.js npm chính thức, asset tự host, không script trongPDF/khôngunsafe-eval, CSP file giữ nguyên. T35 mọi vai trò chung ngưỡng10 lượt xem/tải file và30 lượt chi tiết/tài khoản/cửa sổ60s,429/Retry-After, cảnh báo admin trong hệ thống gộp15phút, cấu hình được, không tự khóa/thu hồi. Đăng nhập audit fail closed; hook cấp/thu hồi có actor rõ và test, T38–T39 mới nối workflow thật, không làm UI thanh toán trước.

Quyết định T32 đã duyệt: detail Blade riêng; admin active/staff phụ trách/employer grant còn hạn đọc và sửa. Status thủ công5 giá trị, không tự đổi khi mở. Notes chung công ty2000 ký tự/escape + editor role/time. Save recheck policy, khóa dòng/edit_version chống ghi đè. Audit tối thiểu T32 qua RecordAudit append-only, fail closed trước trả detail, status/note audits cùng transaction; T35 bổ sung. Nút yêu cầu/đơn chờT37; T31 chỉ link khi có quyền hoặc nhãn Chưa mở khóa. T43 nối cờ vi phạm qua ApplicationRestriction duy nhất, non-admin bị chặn; hiện chưa có cờ và helper false.

- Đọc `docs/thiet-ke.md`, đặc biệt mục 3–6, và các quyết định đã chốt trước khi làm.
- Làm từng task T00–T48: một task, một nhánh, một pull request. Không làm trước task sau. Dừng sau báo cáo để người dùng xem lại.
- Chỉ làm đúng phạm vi task. Việc ngoài phạm vi ghi vào đề xuất. Không rõ về phân quyền, file, thanh toán hoặc xóa dữ liệu thì hỏi.
- Stack: Laravel, PostgreSQL, Pest, Pint, Larastan. Filament, Blade, Tailwind, Alpine.js được bổ sung ở task tương ứng.
- Không thêm thư viện ngoài phạm vi được duyệt. Không sửa migration đã chạy ở task trước; thêm migration mới.
- Viết test cùng mã; task chỉ hoàn tất khi `composer test` và `composer lint` xanh. Task phân quyền viết test từ chối 403 trước test cho phép.
- Mọi truy vấn hồ sơ phải qua ApplicationPolicy. Kiểm tra lại quyền và ghi audit_logs mỗi lần xem chi tiết, xem file hoặc tải file.
- Chưa có quyền: HTML và JSON không chứa SĐT, email, link CV hoặc portfolio. Không chỉ ẩn bằng giao diện.
- Không ghi SĐT, email hoặc nội dung CV vào log.
- CV nằm ngoài web root, tên UUID, kiểm tra loại thật, tối đa 10 MB.
- Lưu thời gian UTC, hiển thị Asia/Ho_Chi_Minh. Chuỗi giao diện tiếng Việt đặt trong file ngôn ngữ.
- Xác thực bằng phiên cookie Laravel. Chưa dùng JWT, access/refresh token hoặc Sanctum.
- Fortify đã được người dùng duyệt cho đăng nhập, đặt lại mật khẩu và 2FA; Filament dùng cho giao diện quản trị.
- Quyền xem chỉ theo tin tuyển dụng, xem được hồ sơ nộp trước khi mua, hết hạn/thu hồi chặn ngay yêu cầu kế tiếp.
- Xóa thông tin cá nhân và file sau 6 tháng; chỉ giữ thống kê không định danh. Không có chức năng ứng viên tự xóa. Admin xử lý xóa thủ công ở T46.
- Chưa làm thanh toán tự động, API Zalo hoặc OTP ứng viên.
- Báo cáo cuối task: đã làm; tiêu chí đạt kèm tên test; chưa đạt; giả định; đề xuất.

<!-- CODEGRAPH_START -->
## CodeGraph

Nếu repo có `.codegraph/`, dùng `codegraph_explore` trước khi grep/tìm/đọc để tìm hiểu code. Nếu không có thì bỏ qua; không tự tạo index.
<!-- CODEGRAPH_END -->
