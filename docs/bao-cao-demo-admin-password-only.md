# Admin Docker đăng nhập bằng mật khẩu

Ngày04/12/2026, người dùng yêu cầu tắt 2FA sau khi đã khôi phục liên kết cũ. Phạm vi thực hiện: tài khoản admin mẫu của Docker demo local, không production hoặc tài khoản local cũ.

## Đã làm

Opt-in DEMO_ADMIN_PASSWORD_ONLY mặc địnhfalse. DemoAdminPasswordOnly kiểm local + DOCKER_DEMO + DBviz_ecom_demo/test, actor mới nhất roleadmin/statusactive/emailadmin@viz-ecom.test. Middleware dùng đúng helper này để không buộc đăng ký 2FA cho actor được chọn. Fortify vẫn challenge khi factor chưa tắt.

Lệnh demo:disable-admin-mfa dùng action Fortify trong transaction/rowlock cho đúng admin mẫu, xóa factor/recovery/confirmed, giữ password và thu hồi session/remember của actor. Idempotent khi đã tắt. Không có route mới, migration hoặc thư viện mới; không đổi cơ chế file/payment/policy/audit/CSRF/rate limit. Fresh MFA T43/T46 vẫn yêu cầu như cũ.

## Tiêu chí đạt

DemoAdminPasswordLoginTest21case: từ chối production/staging/testing/thiếu cờ/saiDB/staff/admin khác/locked/role đổi; đăng nhập password-only vào panel; tắt bằng Fortify và CLI; giữ mật khẩu, tài khoản/phiên khác; lặp lại an toàn; có factor vẫn challenge; thiếu CSRF vẫn419; fresh MFA nhạy cảm vẫn bị từ chối khi không factor. Viết các test từ chối trước, xác nhận red trước khi thêm ngoại lệ.

Nhóm AuthenticationTest + test mới local37passed/128assertions. Kết quả lint, HTTP Docker và CI ghi tại PR của nhánh codex/demo-admin-password-only khi chốt.

## Chưa đạt / giới hạn

Chỉ tắt bước2FA đăng nhập cho admin demo được chọn. Không làm chế độ tắt MFA toàn hệ thống hoặc sửa quy tắc xóa dữ liệu/mở khóa công ty; các thao tác đó vẫn cần factor. Không thay cờ PDF/xóa production hoặc các tiêu chí T48 còn mở.

## Giả định

Yêu cầu hiện tại thuộc Docker local tại localhost8080. Người dùng muốn giữ email/password đã chốt, không đổi tài khoản/quyền hoặc dữ liệu nghiệp vụ. Các cờ và enrollment không tự thay đổi trên clone/môi trường khác.

## Đề xuất

Sau áp dụng, mở lại /login để bắt đầu phiên mới. Giữ cờfalse khi cần trở về enrollment bắt buộc; đăng ký Authenticator lại trước dùng thao tác T43/T46 hoặc production.
