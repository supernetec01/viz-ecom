# Báo cáo T42 — lịch đêm và hạn lưu

## Đã làm

Lịch 02:00 VN có khóa chống chồng, kết quả riêng từng tác vụ. Chuyển published/paused quá hạn sang expired; ghi mốc grant hết hạn nhưng không revoked; nhắc tail trước 3 ngày bằng notification/email có receipt và kiểm lại người nhận; nối dọn T26, phục hồi counter T28, dọn phiên/rate-limit hết hiệu lực.

Hạn lưu 6 tháng lịch dùng một helper PHP/SQL trong ApplicationPolicy, chặn mọi vai trò ngay tại hạn. Purger mặc định dry-run, --force mới xóa, journal/lease/path guard, xóa file trước rồi thống kê + xóa rows + audit cùng transaction. Có soft delete, portfolio, preview cũ, missing files, retry/backoff và cảnh báo admin. Nhật ký/cảnh báo giữ 12 tháng cấu hình được, xóa qua console; không có web CRUD audit. Thêm migration000026, không sửa migration cũ/thêm thư viện.

## Tiêu chí đạt và test

| Tiêu chí | Test |
| --- | --- |
| Published/paused quá hạn, đúng giây, idempotent, giữ nội dung/thời gian, xử lý địa chỉ legacy | ExpireJobsTest: `expires published and paused jobs at the inclusive deadline`, các case còn lại trong file (15 case) |
| Mọi vai trò/grant còn hạn vẫn bị chặn chi tiết, sửa, signed inline/download tại hạn lưu | ApplicationRetentionTest: `denies expired retention detail edits and signed downloads to every role despite a paid grant` |
| Cùng ngày biên PHP/PG, 31→30/28/29 và trước/đúng/sau hạn | `uses the same clamped Vietnam calendar deadline in PHP and PostgreSQL` |
| Xóa soft-deleted, original/preview/portfolio, audit và thống kê đúng một lần, giữ order/grant | `purges soft deleted applications and all file variants once while preserving paid history`; `deletes both CV and portfolio and treats already missing files as successfully removed` |
| Audit lỗi sau unlink không đếm/xóa rows, retry tiếp tục | `rolls back statistics and identity deletion when audit fails and safely resumes after unlink` |
| Bận/backoff/worker chết đủ3 dừng, một alert; chặn worker tái tạo | `keeps busy files locked for bounded delayed retries and raises one admin alert`; `bounds retries when a purging process repeatedly dies without reporting its failure`; `does not recreate files through a queued processing job after retention starts` |
| Scope/symlink/shared file, batch/time budget, cổng production và cap50 | Các case tương ứng ApplicationRetentionTest; symlink chạy Ubuntu CI, Windows cần đặc quyền nên bỏ qua |
| Journal admin-only, không PII, thời gian VN | `denies nonadmins the deletion journal page`; `shows only safe deletion state to administrators` |
| Employer active/role/membership/company kiểm lại; tail/nối tiếp/catch-up/shortgrant; không gửi trùng | NightlyMaintenanceTest: `rechecks reminder recipient status role membership and company before delivery`; `reminds once within three days including missed schedules and short grants`; `suppresses queued reminders if a consecutive grant has since been confirmed` |
| SMTP uncertain không replay, lỗi trước gửi bounded/delay; không đói hàng đợi vì recipient đã gửi/đã xóa | `does not replay mail after an ambiguous SMTP failure`; `bounds pre-send failures with delayed retries`; các case starvation/recovery |
| Giữ grant/order cũ, log12tháng, session/window/cooldown đúng biên | `marks expired grants once without revoking them or changing the paid order`; `purges audit and alert records at exactly twelve calendar months while keeping unrelated notifications`; `preserves active session and rate-limit windows including alert cooldown` |
| Mỗi tác vụ lỗi độc lập, cả logger lỗi; dry-run không thay đổi; cron/lock/production gates; migration giữ dữ liệu | Các case NightlyMaintenanceTest (34 case) |

Local Windows: vòng composer test đầy đủ với Docker/PDF_SANDBOX_TESTS=1, FILE_PROCESSING_TESTS=1, COMPOSER_PROCESS_TIMEOUT=900 đạt **1330 passed, 2 Windows symlink skips, 5054 assertions**, 321.35s. Sau rà soát bổ sung case/fix dry-run, timestamp VN, nguồn không xác định và lỗi logger: bộ T42 đạt 73 passed/1 symlink skip/312 assertions, rồi NightlyMaintenanceTest bản cuối đạt 34 passed/150 assertions, gồm lỗi đọc DB trước receipt không mở lại sent/sending/uncertain/cancelled/failed và từ chối grant sai company/job. CI Ubuntu chạy lại toàn bộ trên commit PR cuối (xem Checks của PR), gồm cả hai symlink case. composer lint (Pint/Larastan) xanh. Các test migration cũ chỉ cập nhật thứ tự down/up migration con000026; vòng tích hợp liên quan đạt 366 passed/1 symlink skip/1210 assertions.

## Chưa xác minh thực tế

Đã áp dụng duy nhất migration000026 lên DB demo local. maintenance:run dry-run cho cả 8 tác vụ status ok, không có hồ sơ tới hạn/file cần dọn; không xóa hoặc gửi mail. schedule:list đã có lịch (19:00 UTC tương ứng 02:00 VN ngày sau). Không tạo/sửa tài khoản hoặc đơn/quyền demo; thư mục CV cá nhân không đưa vào Git.

Chưa bật xóa production, chưa chạy xóa thật dữ liệu demo hiện có, chưa cài cron/worker hệ điều hành, chưa kiểm SMTP thật hoặc khóa/kho nhiều máy. Đây là các bước chủ hệ thống phải xem dry-run và duyệt trước bật, không phải bằng chứng production từ test xanh. PDF production vẫn theo giới hạn T23. T43/T46 chưa làm trong nhánh này.

## Giả định

Kho private là local canonical, cùng cơ chế flock đang có. Nhóm nguồn đóng direct/zalo/facebook/other; mọi giá trị thiếu/ngoài danh sách là other. Actor công việc hệ thống là system với actor_id null. Thời gian xóa là ngân sách kiểm giữa thao tác, có SQL/lock timeout, không phải kill tiến trình đúng mili giây. Bảo toàn sổ vận hành/chống trùng chưa có thời hạn dọn.

## Đề xuất và vận hành

Xem docs/van-hanh-t42.md và checklist triển khai. Chưa tự reset journal đã cạn lượt hoặc tự gửi lại SMTP uncertain; cần kiểm nguyên nhân/nhà cung cấp trước quyết định xử lý. Đề xuất duyệt cơ chế thao tác hỗ trợ này và thời hạn maintenance_runs/grant_reminders khi rà vận hành T48. T43 chờ quyết định riêng về báo cáo/khóa/gỡ và tác động quyền đã mua. Giữ PR draft chờ người dùng review, không merge.
