# Báo cáo T43 — báo cáo và xử lý vi phạm

Ngày 01/12/2026. Nhánh `codex/t43-job-reports`, [PR #46](https://github.com/supernetec01/viz-ecom/pull/46) giữ draft, base T42; chưa merge main. Không làm T44 trở đi.

## Đã làm

- Migration mới000027: reports không định danh, ledger HMAC tạm, cờ vi phạm riêng và lịch sử xử lý. Không sửa migration cũ.
- Form công khai bốn lý do, Turnstile server, quota rolling3/IP/giờ và1/IP/tin/24h có kiểm tra đồng thời. Không ô nhập tự do, không tự gỡ tin dù nhiều báo cáo. HMAC có khóa riêng, tách khỏi reports, session/guest audit không IP/UA; không flash token hoặc dữ liệu giả gửi lên.
- Admin queue ưu tiên theo số pending; gỡ/khôi phục tin, lịch sử và audit atomic. Gỡ chặn public/apply/employer đọc hồ sơ/file; khôi phục về draft bắt buộc T12 và T13. Grant và paid được giữ nguyên.
- Khóa công ty, khóa employer, thu hồi phiên/remember cookie; mở khóa cần lý do và Authenticator mới. Thu hồi toàn quyền công ty là thao tác riêng có preview và chữ ký tập quyền, dùng cùng dịch vụ T39, không phục hồi revoked/không hoàn tiền.
- Cờ đọc qua ApplicationRestriction ở public scopes, ApplicationPolicy, nhận hồ sơ, tài khoản, quyền/boost và thông báo. Dọn ledger mỗi phút; xóa reports12tháng nối tác vụ độc lập T42, production deletion off mặc định.
- Đã cập nhật README, thiết kế, CODEMAP, quyết định và checklist triển khai. Không thêm package.

## Tiêu chí đạt và bằng chứng

| Tiêu chí | Test tiêu biểu (tên chính xác) |
| --- | --- |
| 403 trước khi đọc dữ liệu; admin active kiểm tra fresh | JobReportAuthorizationTest: `denies report management to staff and employers with 403`, `rechecks a cached admin actor after locking or changing role`; JobModerationTest: `denies every moderation endpoint to staff and employers before reading target records` |
| Lý do cố định, captcha sai/replay/lỗi, CSP, không tự nhập/PII | PublicJobReportsTest: `rejects missing and unknown reasons without storing or verifying a report`, `rejects Turnstile failure and replay without consuming valid report quotas`, `has no free text fields and limits Cloudflare CSP permission to the report form`, `stores no reporter identity or arbitrary input in reports audit or flashed session`, `rejects captcha service errors and timeouts without storing a report or leaking the exception` |
| Quota giờ/24h, IP HMAC chuẩn hóa và chống đua | `limits to three valid reports per IP in a rolling hour`, `enforces the rolling 24 hour per job limit at the exact boundary`, `canonicalizes IPv4 mapped IPv6 addresses before HMAC quota checks`; JobReportConcurrencyTest: `serializes two actual report submissions so one IP cannot report the same job twice` (hai tiến trình thật) |
| Dọn IP/session, báo cáo12tháng, không tự gỡ | `deletes expired HMAC events after 24 hours without deleting anonymous reports`, `does not persist raw reporter IP or user agent through the database session driver`, `purges reports only after twelve calendar months with dry run force and production gates`, `does not automatically hide a job after many reports` |
| Gỡ/restore và giữ quyền/file URL cũ kiểm lại | JobModerationTest: `removes a job without changing paid rights and blocks every public entry point and private read`, `restores only to draft and forces T12 and T13 before publication while paid application access resumes`, `rechecks moderation on existing signed file URLs and restores access only while the original grant remains valid` |
| Khóa công ty/session, unlock/MFA, revoke độc lập | CompanyModerationTest: `locks company accounts sessions and remember cookies immediately without revoking rights`, `requires a reason and fresh valid MFA to unlock and does not reactivate old sessions`, `uses the real Fortify provider for a fresh authenticator challenge and refuses replay`, `revokes current and scheduled grants only through the separate irreversible company action`, `requires a new preview if grants changed before company revocation` |
| Không mở nhầm tài khoản, không vượt cờ, audit rollback | `keeps previously manually locked accounts locked after unlocking a company`, `does not unlock shared accounts while another linked company is still locked`, `prevents staff from manually enabling an account whose company remains blocked`, `rolls back company flag account session and token changes when audit fails`, `rolls back job removal and history when audit fails` |

Local `composer test` với PDF_SANDBOX_TESTS=1 và FILE_PROCESSING_TESTS=1: **1391 passed, 5430 assertions, 2 skipped, 317.57 giây**, exit0. Hai test symlink có sẵn (ApplicationRetentionTest/CandidateCleanupTest) bỏ qua vì Windows không cấp quyền tạo symlink; cần CI Ubuntu xác nhận. Không có test T43 bị bỏ qua. `composer lint` xanh: Pint và Larastan197files, không lỗi. `npm run build` xanh. Log local trong .runtime/t43-full-final.log và .runtime/t43-lint.log (không commit).

Trình duyệt Edge: mở form với tin giả ở server riêng cổng8013, layout rõ ràng, chọn lý do + Turnstile thử nghiệm, không có ô liên hệ/ghi chú, console không lỗi. Không gửi báo cáo qua trình duyệt. Luồng quản trị và các POST được kiểm bằng HTTP/Filament tests, chưa kiểm tương tác bằng tài khoản admin thật trên trình duyệt. Tin/công ty giả đã dọn, server QA riêng đã dừng; không thay mật khẩu/2FA tài khoản hiện có.

## Chưa xác nhận

- CI đúng commit cuối sẽ được ghi vào PR sau push; không suy kết quả từ commit cũ.
- Chưa kiểm production: khóa/hostname Turnstile thật, trusted proxy, giám sát cron, cấu hình access logs và backup. HMAC hết hạn không còn tính quota; xóa vật lý phụ thuộc scheduler hoạt động. Khi cron/máy ngừng không bảo đảm xóa đúng thời điểm24h, cần vận hành giám sát trước mở thật.
- Chưa bật lịch xóa production, chưa merge, chưa bật PDF production. Chưa có T03B/thiết bị tin cậy riêng.

## Giả định đã dùng

- Lý do admin dùng danh mục bắt buộc, theo cách làm T39, không ô văn bản tự do để tránh PII trong nhật ký.
- Employer liên kết nhiều công ty bị khóa toàn tài khoản; mở khóa chỉ khôi phục tài khoản do luồng moderation khóa và không còn công ty bị khóa khác. Khóa thủ công có trước giữ nguyên.
- Fresh2FA cho unlock dùng Fortify hiện có; thu hồi session registry và cookie nhớ, không xóa enrollment/recovery codes. Đây không phải triển khai toàn bộ T03B.

## Đề xuất thêm

- Kiểm tra production theo [checklist](trien-khai-thuc-te.md) và [vận hành T43](van-hanh-t43.md), đặc biệt cron/ẩn IP/backup ledger. Chủ hệ thống xem dry-run trước bật xóa reports12tháng.
- Lịch sử kiểm duyệt chưa có hạn lưu riêng; không tự xóa. T44+, T24B, T38B và T03B tách task, không làm trong T43.
