# T47 — kiểm tra tổng quan nhà tuyển dụng

Nhánh `codex/t47-employer-dashboard`, [PR50](https://github.com/supernetec01/viz-ecom/pull/50), base T46. Chưa merge main. Không migration mới; database cần đã có schema tới T46. Không tạo tài khoản/demo hoặc xóa dữ liệu từ task này.

```powershell
cd D:\AI\Viz-Ecom
$env:Path = "$PWD\.tools\php;$env:Path"
php artisan config:clear
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

PostgreSQL local phải đang chạy đúng .env. Nếu clone từ đầu, làm các bước cài phụ thuộc/migrate an toàn trong README trước; không migrate:fresh database đang dùng. Không cần worker riêng cho dashboard, các worker file/mail/xóa hiện có vẫn chạy theo tài liệu của chúng.

## Kiểm tra giao diện

Đăng nhập bằng **tài khoản nhà tuyển dụng** đã được mời/đặt mật khẩu. Mở `/app`: chuyển sang **Tổng quan tuyển dụng** tại `/app/tong-quan-tuyen-dung`. Admin/nhân viên vẫn dùng dashboard cũ và nhận403 nếu cố mở trang employer.

1. Hai ô tổng **Tin đã đăng**, **Hồ sơ trạng thái Mới** chỉ tính các tin trong phạm vi T37. Công ty chưa có tin phù hợp có thông báo rỗng, không dữ liệu mẫu giả.
2. Bảng10tin/trang có tên tin/công ty, trạng thái, số hồ sơ new và quyền xem. Hồ sơ xóa mềm/khóa T46/đủ6tháng không tính. Hồ sơ đã viewed/interview/hired/rejected không tính; new30ngày trước còn hợp lệ vẫn tính. Không hiển thị tên/liên hệ/file ứng viên.
3. Active hiển thị ngày còn và giờ hết hạn VN; các grant nối tiếp không hở được cộng, có khoảng hở thì không cộng qua. Scheduled ghi ngày bắt đầu, không coi là đang có quyền. Không có quyền/hết hạn/revoked/đơn không paid đều hiện chưa có quyền còn hiệu lực.
4. **Danh sách hồ sơ** dẫn tới T31 có bộ lọc tin. **Yêu cầu mở hồ sơ** dùng form POST T37; thiếu cấu hình giá/ngân hàng thì T37 báo503, không tạo đơn giả. Có pending thì **Xem đơn chờ xác nhận**. Active/scheduled không hiện nút tạo đơn mới từ dashboard, không gia hạn tự động.
5. **Cập nhật số liệu** hoặc đổi trang đọc lại quyền/phạm vi từ DB. Thu hồi/gỡ tin/xóa/đổi phân công ảnh hưởng yêu cầu kế tiếp; trang đang mở không tự cập nhật khi không có request. Đổi query company_id/job_id không mở rộng phạm vi.

Số ngày làm tròn lên theo24giờ, không phải số ngày lịch; giờ kết thúc là mốc chính xác. Dashboard là số liệu vận hành hiện tại, không gồm archive ẩn danh T42 hoặc báo cáo tháng T45. Không có thu tiền/email/đơn/grant mới khi GET/refresh.

## Kiểm tra mã

```powershell
php .tools/composer.phar test -- --compact tests/Feature/EmployerDashboardAuthorizationTest.php tests/Feature/EmployerDashboardTest.php tests/Unit/GrantCoverageTest.php
php .tools/composer.phar lint
```

Test dùng database `viz_ecom_test`, không chạy vào production. Kiểm trình duyệt/điện thoại thật, mạng chậm và cấu hình Ubuntu nằm ở T48; HTTP/Livewire tests không thay bằng chứng thiết bị thật. Production PDF/cleanup/retention/legal-delete vẫn giữ cờ hiện có, không bật từ T47.
