# T45 — thống kê admin

Nhánh codex/t45-admin-statistics, PR48 từ T44. Chưa merge main. Migration mới000028, không sửa/xóa dữ liệu demo hoặc tài khoản; không dùng migrate:fresh.

```powershell
cd D:\AI\Viz-Ecom
$env:Path = "$PWD\.tools\php;$env:Path"
php artisan migrate
php artisan config:clear
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Admin đăng nhập/2FA như hiện có → **Thống kê** `/app/thong-ke`. Chọn từ tháng/đến tháng rồi **Xem thống kê**. Mặc định tháng hiện tại theo giờ VN, gồm toàn bộ tháng đầu và cuối. Tối đa120tháng mỗi lần, đổi tại config/statistics.php. Tháng sai hoặc khoảng quá lớn báo lỗi, giữ kết quả hợp lệ trước đó. Staff/employer không có menu và truy cập trực tiếp/Livewire bị403.

## Ý nghĩa số liệu

- **Lượt mở trang (gồm tải lại):** mỗi guest GET200 tin còn nhận hồ sơ tính1, không số người duy nhất. Đếm bắt đầu sau migrate/deploy; không suy ra quá khứ. Loại User-Agent theo config/statistics.php (chuỗi con tên bot/crawler, khớp chính xác hoặc tiền tố agent ngắn; không phân biệt hoa thường), HEAD, redirect/404/trạng thái không nhận và mọi tài khoản đang đăng nhập. Không dùng chuỗi con thương hiệu zalo/whatsapp để loại toàn bộ browser mang tên ứng dụng. Bot giả UA có thể lọt, người thật có UA khớp mẫu có thể bị loại; đây không phải bot authentication hoặc danh sách UA chính thức bất biến của nhà cung cấp. Chỉ job_id/ngày VN/total trong DB, không IP/cookie/người xem. Cơ chế session của website trước đây không được dùng làm định danh đếm.
- **Hồ sơ đã nộp:** gồm xóa mềm/chờ xóa và thống kê ẩn danh T42; không hiển thị ứng viên hoặc nguồn tự nhập. Sau xóa chỉ chuyển bên lưu, tổng không đổi. Nguồn theo T42: mã chính xác direct/zalo/facebook, còn lại other (kể cả zalo_nhom_1). Không tự đổi lịch sử đã gộp. Trạng thái dùng trạng thái hiện tại của row hoặc trạng thái cuối đã lưu khi xóa.
- **Doanh thu đã xác nhận:** chỉ đơn paid trong khoảng confirmed_at, gồm gia hạn; không tính pending/cancelled. Tặng/thử0đ đếm riêng. Nhãn **Chưa trừ hoàn tiền ngoài hệ thống**; revoke/vi phạm/soft delete không giảm tiền. Không float hoặc tự thêm hoàn tiền/thuế/phí.

## Cache và độ tin cậy

Hiện trang tin giữ Cache-Control no-store. Middleware đếm global nằm ngoài route middleware, đọc lại trạng thái công khai bằng SQL khi tăng; test đã mô phỏng cache route không chạy controller mà vẫn tăng đúng. Nếu thêm cache Laravel, phải giữ bộ đếm ở **ngoài** lớp cache và chạy lại test. Không cache tài khoản/CSRF/form/token của trang ứng tuyển.

**CDN/reverse proxy/browser trả trang mà không gọi Laravel:** PHP không nhận request nên bộ đếm hiện tại không thể ghi nhận. Trước khi bật cần một thiết kế edge hook hoặc endpoint không cache có quy tắc chống đếm đôi, bot và đăng nhập; phải báo chủ hệ thống/chốt cách đếm rồi kiểm chứng. T45 không tự bật cache hoặc thêm beacon/tracking cookie. Không tuyên bố hỗ trợ mọi loại cache. Client prefetch có UA người thật có thể được tính nếu đáp ứng GET200; danh sách UA không phân biệt được hoàn hảo.

Upsert PostgreSQL nguyên tử, không tạo row cho mỗi lượt. Lỗi ghi counter không làm trang/ứng tuyển hỏng; ghi mã job_page_open_failed/counter_unavailable không IP/UA/URL/nội dung exception. Cần theo dõi lỗi vận hành; lượt thất bại không được đoán/bù. Thiếu migration thì deploy phải xử lý trước mở traffic.

## Kiểm tra

`php .tools/composer.phar test -- --compact tests/Feature/AdminStatisticsTest.php tests/Feature/JobPageOpenTest.php tests/Feature/JobPageOpenConcurrencyTest.php tests/Feature/AdminStatisticsPerformanceTest.php` và `php .tools/composer.phar lint`.

Benchmark seed10.000rows mỗi bảng applications/orders/job_page_opens trên DB testing, không DB demo; log .runtime/t45-benchmark.json chỉ timings/counts/index names. Có2process thật chờ khóa cùng bucket rồi tăng40lần, không mất lượt. Test T42 chạy lệnh xóa và so sánh nguyên báo cáo trước/sau, không chỉ so tổng.

Chưa kiểm production/CDN; tốc độ local/CI không đại diện dung lượng lớn hơn hoặc hạ tầng thật. Không tự bật xóa retention/PDF production hoặc làm T46+.
