# T46 — xóa hồ sơ theo yêu cầu pháp lý

Nhánh `codex/t46-legal-application-deletion`, [PR49](https://github.com/supernetec01/viz-ecom/pull/49), từ T45; chưa merge main. Migration mới000029. Không chạy migrate:fresh trên DB đang dùng. Không thư viện mới.

## Chạy local

PostgreSQL cần đang chạy đúng .env. Trong PowerShell:

```powershell
cd D:\AI\Viz-Ecom
$env:Path = "$PWD\.tools\php;$env:Path"
php artisan migrate
php artisan config:clear
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

PowerShell thứ hai, cùng thư mục/PATH:

```powershell
php artisan queue:work database --queue=legal-deletions --tries=1 --timeout=90
```

PowerShell thứ ba chạy `php artisan schedule:work` để watchdog khôi phục công việc gián đoạn. Worker chỉ xử lý yêu cầu đã xác nhận. Windows không có timeout pcntl như Linux: kiểm lỗi tiến trình bằng test/watchdog; production dùng worker Linux có giám sát.

Admin đăng nhập/2FA → menu **Xóa hồ sơ theo yêu cầu pháp lý**, hoặc `/app/xoa-ho-so-phap-ly`. Nhập ULID → đối chiếu tin/công ty/ngày nộp. Chọn căn cứ, mã phiếu, checkbox, gõ lại ULID và Authenticator vừa sinh. Nếu vừa dùng mã đăng nhập, đợi mã mới; không dùng mã khôi phục thay OTP. Không xóa hồ sơ thật chỉ để kiểm giao diện.

Mã phiếu kỹ thuật3–48ký tự ASCII chữ/số/gạch ngang/gạch dưới, phải có số, không có9chữ số liên tiếp, ví dụ `REQ-AB12`; chuẩn hóa chữ hoa. Không nhập tên/SĐT/email/nội dung. Định dạng chặn liên hệ thông thường, không bảo đảm mã tùy ý không mã hóa danh tính: người vận hành phải chỉ dùng mã phiếu vô danh. Lý do dùng danh mục căn cứ, không ghi chú tự do.

Sau gửi, hồ sơ khóa ngay dù worker chưa chạy. Tra cứu ULID: đang xóa/đã xóa/lỗi cần xử lý. Retry cần xác nhận đầy đủ/OTP mới; căn cứ/phiếu không đổi. Không undo/bulk. Admin cũ khóa/đổi vai trò: admin active khác xác nhận lại. Audit hết hạn12tháng thì không còn chứng nhận trạng thái đã xóa trong app; đối soát phiếu ngoài.

## Giới hạn và phục hồi

`LEGAL_DELETION_DAILY_LIMIT=20`, chấp nhận1–1000. Giới hạn cả yêu cầu/retry được chấp nhận và số hồ sơ worker bắt đầu mỗi admin/ngày VN. Backlog vượt ngân sách chờ nửa đêm VN, vẫn khóa. Retry tự động cùng yêu cầu/ngày không tính thêm hồ sơ. Quota gồm lượt bắt đầu nhưng xóa lỗi, không chỉ lượt thành công. MFA sai có giới hạn hiện có5/phút và web throttle.

Mọi lần thử audit; khi DB/audit mất kết nối không thể ghi bền chính sự cố đó: trả lỗi, không chấp nhận yêu cầu. Audit cuối lỗi sau unlink: DB vẫn khóa, stats chưa tăng, retry coi file mất là thành công. Tối đa3lượt, backoff1/5phút, rồi admin xác nhận lại. Cảnh báo dữ liệu chung, không ứng viên; quota gửi admin active khác. Nếu không có admin khác vẫn chặn/lưu audit nhưng không có người nhận thay thế.

```powershell
php artisan legal-deletions:recover
```

Mặc định dry-run request ID kỹ thuật; `--force` mới enqueue lại tối đa50yêu cầu đã duyệt, tới hạn và quá10phút chưa dispatch. Không xóa tùy ý qua console. Lịch mỗi phút chống chồng; cần giám sát worker/scheduler. Queue chỉ request ID, không ứng viên/ULID hồ sơ. T42 độc lập vẫn xóa đủ6tháng dù T46 lỗi/chờ đổi admin; tổng chỉ tăng một lần. Hồ sơ trẻ không bị T42 tự chọn.

## File và production

Xóa kho private: CV/portfolio gốc, toàn bộ preview/tmp theo mã file, UUID hợp lệ sót trong đúng thư mục công ty/tin/ULID và metadata cùng phạm vi. Canonical/lease/không symlink; file chia sẻ sang hồ sơ khác hoặc mục lạ làm dừng/giữ khóa. Không quét thư mục cá nhân/tạm hệ thống/ngoài phạm vi. Staging chưa gắn hồ sơ thuộc T26; bản đã tải ra ngoài không thu hồi được. Không báo hoàn tất nếu file trong phạm vi chưa xóa được.

Production `LEGAL_DELETION_PRODUCTION_ENABLED=false` riêng T42. Chỉ bật sau review, kiểm database queue cùng connection, cache lock chung web/worker, quyền kho, worker/scheduler và backup T48. Clear/cache config phù hợp và restart workers khi đổi cấu hình. Không bật từ hướng dẫn demo. Down migration từ chối khi có journal/quota, bảo toàn yêu cầu không hoàn tác.

## Nghĩa vụ backup T48

T46 chưa cấu hình/chạy backup/restore. Trước production T48 phải:

1. Mã hóa/giới hạn truy cập backup DB/file, tự hết hạn30–35ngày; không bản nào quá35ngày, gồm replica/snapshot/dự phòng. Chính sách công khai đã ghi giới hạn này, phải thực thi trước phát hành.
2. Có nguồn đối soát xóa mới hơn backup: audit T46 hoàn tất và T42, hoặc sổ chỉ ULID/ngày xóa được bảo vệ. T46 chưa tạo sổ độc lập/export/lệnh replay.
3. Restore khi offline, không phục vụ người dùng/API. Đối chiếu nguồn mới nhất/phiếu, thực hiện lại T46 bằng admin+OTP mới; chạy retention T42. Kiểm rows/file/metadata đã mất rồi mới mở hệ thống.
4. Audit cùng DB backup thiếu các lần xóa sau backup. Nếu mất nguồn mới hơn, phải lấy lại phiếu và làm lại; không coi restore thuần là tuân thủ xóa. Diễn tập tình huống này ở T48.

Kiểm thử `composer test`/`composer lint`; Windows dùng `php .tools/composer.phar` nếu cần. Test dùng `viz_ecom_test` và kho giả, không hồ sơ thật.
