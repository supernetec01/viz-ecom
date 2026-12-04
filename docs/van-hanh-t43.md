# T43 — báo cáo và kiểm duyệt vi phạm

Đã chốt theo câu trả lời người dùng ngày 30/11/2026; không còn ba câu hỏi chờ xử lý. Tiếp tục trên codex/t43-job-reports, PR46 draft, không merge main.

## Chạy local

```powershell
cd D:\AI\Viz-Ecom
$env:Path = "$PWD\.tools\php;$env:Path"
php artisan migrate
php artisan config:clear
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Migration mới000027, không migrate:fresh DB đang dùng. JOB_REPORT_HMAC_KEY là khóa riêng tối thiểu32 ký tự ngẫu nhiên trong .env. Sinh bằng `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`, đặt vào .env rồi config:clear; không commit/gửi khóa. Local đã có khóa phát triển riêng, không in ra log. Thiếu khóa thì chức năng báo cáo trả503, không dùng khóa demo công khai hoặc băm trơn thay thế. Khóa production phải riêng; không đổi khóa giữa cửa sổ24h nếu muốn giữ nguyên quota hiện tại.

Mở tin công khai → Báo cáo tin. Không cần tài khoản, chỉ chọn4 lý do, không nhập tên/liên hệ/ghi chú. Turnstile local/testing dùng khóa thử chính thức như T24, production cần khóa thật/action report_job/hostname đúng. Kết quả chỉ xác nhận chung bằng tiếng Việt, không cho người gửi xem kết quả kiểm duyệt. Nhiều báo cáo chỉ tăng ưu tiên hàng admin, không tự gỡ.

Admin vào `/app/bao-cao-tin`, hàng có nhiều báo cáo pending ưu tiên trước. Bấm hàng để mở kiểm duyệt tin; bỏ qua từng báo cáo hoặc gỡ tin. Job/Company resource có link Kiểm duyệt. Lịch sử ghi mã actor, lý do danh mục và thời gian VN; danh mục tránh đưa PII vào audit. Khôi phục cần lý do, đưa về draft, xóa ngày đăng/hạn và kết quả quét; gửi lại phải quét T12 và vào pending dù sạch để admin duyệt T13. Không sửa máy trạng thái thông thường để staff tự vượt luồng.

## Công ty và quyền đã mua

Trang `/app/kiem-duyet-cong-ty/{id}` chỉ admin. Khóa vì vi phạm đặt cờ, khóa employer liên kết, xóa session, thu hồi registry và đổi remember_token; không xóa thiết lập Authenticator. Không có bảng thiết bị tin cậy/T03B trong dự án hiện tại; cookie ghi nhớ là cơ chế hiện có đã được thu hồi. Tài khoản dùng chung bị khóa toàn tài khoản. Mở khóa chỉ kích hoạt lại tài khoản do luồng này tạm khóa và không còn thuộc công ty nào khác bị khóa; giữ nguyên khóa thủ công có trước. Staff không dùng trang tài khoản cũ để mở vượt cờ.

Mở khóa cần lý do và mã Authenticator mới. Dùng provider Fortify có sẵn, chống dùng lại mã và tối đa5 thử/phút/admin; không nhận recovery code ở thao tác này, không lưu/flash/log code. Không triển khai toàn bộ T03B. Phiên/cookie cũ không sống lại sau mở khóa, employer cần đăng nhập lại.

Gỡ tin/khóa công ty giữ grant, đơn paid và đồng hồ thời hạn; không tự hoàn tiền. Chặn non-admin đọc hồ sơ qua ApplicationPolicy và ApplicationRestriction, gồm URL file đã ký. Bỏ cờ cho phép dùng phần quyền còn hạn, vẫn chịu hạn lưu T42. Thu hồi mọi quyền là thao tác riêng: hiển thị toàn bộ quyền còn hạn/đã lên lịch, lý do bắt buộc và chữ ký danh sách. Dữ liệu thay đổi thì409/phải xem lại; dùng cùng bước thu hồi/audit T39, không bật lại revoked. Mở khóa không phục hồi grant đã thu hồi. Đơn pending bị chặn xác nhận/cấp mới khi phạm vi có cờ, không tự hủy/sửa đơn.

## IP, quota và xóa

Quota rolling3 báo cáo hợp lệ/IP/giờ và1/IP/tin/24h. Chỉ đếm sau captcha và commit thành công. Chuẩn hóa IP nhị phân (IPv4-mapped IPv6 cùng IPv4), HMAC-SHA256 khóa config; không tin X-Forwarded-For không được cấu hình trusted proxy. DB mutex + transaction kiểm đếm/insert chống gửi đồng thời. reports không có IP, hash, user_id hoặc ô nhập tự do; report_rate_events riêng không có report_id, chỉ giữ HMAC/job/time tới24h. Audit guest không IP/UA. Session database không ghi IP/UA ở route báo cáo; các route khác giữ hành vi cũ. Guard web thô120 request/phút dùng bucket chung cho trang báo cáo, không tạo cache key từ IP; quota hợp lệ vẫn theo HMAC ở DB.

```powershell
php artisan reports:purge --identifiers
php artisan reports:purge --identifiers --force
php artisan reports:purge
php artisan reports:purge --force --limit=50
php artisan schedule:list
```

Default dry-run. HMAC hết24h được xóa bởi lịch mỗi phút (chống chồng), và lúc có lượt nộp tiếp theo; dữ liệu hết hạn không còn được dùng kiểm đếm. Đây là dữ liệu chống spam tạm đã được duyệt tự hết hạn, không phụ thuộc cổng xóa hồ sơ T42. **Production phải có scheduler hoạt động và giám sát lỗi để thực hiện xóa vật lý đúng hạn; nếu cron dừng/máy chủ ngừng thì dữ liệu chỉ được dọn khi tiến trình chạy lại.** Không coi test đồng hồ là bằng chứng cron production. Không sao lưu report_rate_events hoặc ghi query bindings/access logs chứa định danh của reporter. Với Nginx/proxy/CDN phải tắt/ẩn IP ở log đường dẫn báo cáo; artisan serve/PHP development access log không chứng minh cấu hình privacy production.

Báo cáo đủ12 tháng lịch VN mới xóa, không lấy AUDIT_RETENTION_MONTHS để đổi hạn này. Nối report_retention vào T42; REPORT_RETENTION_SCHEDULED=false mặc định, production còn chịu MAINTENANCE_PRODUCTION_DELETE_ENABLED và cap50. Chủ hệ thống xem dry-run trước bật theo T42. Lịch sử kiểm duyệt không chứa PII, chưa tự xóa vì chưa có hạn riêng được duyệt. Không có chức năng ứng viên tự xóa hồ sơ.

## Trước production

Kiểm khóa HMAC riêng, trusted proxies có danh sách tin cậy, Siteverify thật/action/hostname, CSP đúng trang/nonce; cron1phút và cảnh báo nếu xóa định danh lỗi; tắt/ẩn IP ở các access log và backup ledger; kiểm MFA/mở khóa bằng thiết bị thật. Không bật xóa production hoặc PDF production từ task này. T44 trở đi, T24B, T38B và quản lý thiết bị T03B nằm ngoài phạm vi.
