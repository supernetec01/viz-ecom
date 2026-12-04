# Vận hành T42

Hạn lưu: 6 tháng lịch từ submitted_at theo Asia/Ho_Chi_Minh, giữ giờ nộp, tháng thiếu ngày lấy ngày cuối. ApplicationRetention/ApplicationPolicy chặn danh sách/chi tiết/xem/tải với mọi vai trò ngay tại hạn, ưu tiên hơn grant còn hạn, không đợi cron. Worker/nút chạy lại file không phục hồi hồ sơ đang xóa.

Purger khóa hồ sơ bằng retention_pending_at và journal retention_deletions, lấy khóa file T26/T27/T33, chỉ xóa đúng kho/phạm vi hồ sơ, không theo symlink. Xóa CV/portfolio và preview/temp thuộc worker trước; file đã mất coi là thành công. Sau đó một transaction cộng application_statistics, ghi audit, xóa journal/hồ sơ/metadata. Bao gồm hồ sơ xóa mềm. Không sửa đơn/grant hoặc hoàn tiền.

Thống kê chỉ giữ tháng nộp giờ VN, mã công ty/tin, trạng thái, nguồn đóng direct/zalo/facebook/other và tổng. Chỉ mã direct là trực tiếp; nguồn thiếu hoặc ngoài danh sách gộp other; không ULID hoặc nguồn tự nhập. Audit application.retention_deleted giữ mã hồ sơ/thời điểm, actor system/null ID, không PII; nhật ký giữ 12 tháng riêng với thống kê.

Lỗi/bận: vẫn khóa hồ sơ, tối đa 3 lượt, chờ 60/300 giây. Claim worker chết có hạn 10 phút, lượt đã ghi vẫn tính. Đường dẫn không an toàn/file dùng chung chuyển xem tay ngay. Cảnh báo admin một lần, trang `/app/xoa-ho-so-can-xu-ly` chỉ mã/trạng thái, không xem file. Không tự reset lượt thất bại; cần vận hành kiểm tra nguyên nhân và quyết định riêng.

DB/audit lỗi sau unlink giữ hồ sơ và không cộng thống kê; lần sau tiếp tục với file đã mất. Không báo deleted trước commit. Mặc định 50 hồ sơ/lượt, cap local 200/production 50; ngân sách xóa 60 giây, tối đa 300. Kiểm tra giữa hồ sơ/file, SQL statement timeout theo ngân sách, lock timeout 1 giây, claim/ghi lỗi tối đa 5 giây. Không kill tiến trình chính xác tại mili giây. Kho local/flock phải kiểm chứng lại nếu mở rộng nhiều máy.

## Chạy thử

Lấy nhánh codex/t42-nightly-maintenance, migrate mới 000026; không migrate:fresh DB đang dùng.

```powershell
cd D:\AI\Viz-Ecom
$env:Path = "$PWD\.tools\php;$env:Path"
php artisan migrate
php artisan config:clear
php artisan maintenance:run
php artisan applications:purge-expired --limit=50 --max-seconds=60
php artisan logs:purge-expired --limit=50
php artisan schedule:list
```

Ba lệnh bảo trì mặc định dry-run: không xóa/gửi mail/đổi trạng thái, không tạo maintenance_runs, chỉ log số lượng/mã an toàn. jobs:expire là lệnh riêng có đổi dữ liệu, không dùng chỉ để xem thử.

Local/testing dùng dữ liệu thử mới: applications:purge-expired --force hoặc logs:purge-expired --force. maintenance:run --force chạy vận hành và chỉ xóa hồ sơ/nhật ký khi RETENTION_SCHEDULED/AUDIT_RETENTION_SCHEDULED bật. T26 vẫn theo CANDIDATE_CLEANUP_SCHEDULED và cổng production riêng.

Production mặc định MAINTENANCE_PRODUCTION_DELETE_ENABLED=false, hai cờ lịch xóa false, cap 50. Chủ hệ thống xem dry-run đầu tiên và báo duyệt rồi mới bật. Lần xóa thật đầu tối đa 50 hồ sơ, xem kết quả trước nâng cap. Lệnh xóa riêng có --force cũng bị chặn khi cổng production tắt. T42 không bật các cờ hoặc xóa dữ liệu demo hiện có.

Ubuntu cron gọi `php /duong-dan-du-an/artisan schedule:run` mỗi phút dưới user ứng dụng; Windows thử lịch bằng `php artisan schedule:work`. Lịch 02:00 VN (schedule:list có thể hiện 19:00 UTC ngày trước), withoutOverlapping/onOneServer và khóa trong lệnh; cache database chung. Chưa tự cài cron hệ điều hành. Từng tác vụ ghi kết quả riêng, một lỗi không chặn tác vụ khác; force lưu maintenance_runs chỉ số liệu/mã lỗi, không danh sách ULID ứng viên.

## Nhắc quyền và email

Nhắc quyền cuối chưa thu hồi đang hiệu lực còn <=3 ngày; có quyền nối tiếp thì không nhắc quyền trước. Lịch lỡ nhắc bù khi chưa hết, quyền ngắn nhắc lần chạy đầu. Receipt unique grant/user/kind; worker kiểm lại employer active/đúng công ty, tin/công ty chưa xóa và grant cuối trước gửi. Nội dung chỉ công ty, tiêu đề tin, hạn giờ VN, link /app.

```powershell
php artisan queue:work database --queue=application-mail --timeout=60 --tries=3
```

Lỗi trước vận chuyển thử 3 lượt, chờ 60/300 giây. Ghi sending trước SMTP; lỗi/worker chết sau marker giữ sending/uncertain, không tự gửi lại để tránh trùng. Vận hành xem grant_reminders.email_status/error_code, đối chiếu nhà cung cấp trước xử lý. Không hứa SMTP chính xác một lần khi mất phản hồi. MAIL_MAILER=log là demo, không gửi hộp thư thật; production cần SMTP/worker/kiểm nhận mail T48.

MarkExpiredGrants chỉ ghi expiry_noted_at khi ends_at <= now, không đổi status revoked hoặc lịch sử; hiệu lực [starts,ends). Dọn phiên idle/revoked và rate-limit khi cả hai cửa sổ/cooldown hết. Nối phục hồi T28 từ counter bền vững.

## Nhật ký

AUDIT_RETENTION_MONTHS mặc định 12, phạm vi 1–120, cộng tháng lịch VN và xóa tại hạn. RecordAudit::purgeExpired là đường xóa audit duy nhất, console qua cổng production; ngoại lệ lưu trữ đã duyệt cho append-only, không web CRUD. Xóa access_alerts và notification nhóm cảnh báo/nhắc; cảnh báo T35 cũ nhận diện URL kết thúc chính xác /app/canh-bao-truy-cap. Không xóa notification nghiệp vụ khác; mỗi bảng tối đa --limit/lượt.

maintenance_runs/grant_reminders là sổ vận hành/chống trùng không chứa hồ sơ, chưa tự dọn vì chưa duyệt hạn. File sai đường dẫn/shared cần xem tay, chưa có lệnh tự reset journal. Xóa pháp lý T46/gỡ vi phạm T43 chưa làm. PDF production vẫn theo cổng T23; không đổi SMTP/captcha/CSP.
