# T44 — sao chép nội dung đăng Zalo

Nhánh `codex/t44-zalo-copy`, dựa trên T43; chưa merge main. T44 không có migration mới hoặc dependency mới, không đổi .env/tài khoản. Database cần đã migrate đến000027 của T43.

```powershell
cd D:\AI\Viz-Ecom
$env:Path = "$PWD\.tools\php;$env:Path"
php artisan config:clear
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Nếu clone mới cần cài dependencies/migrate theo README trước. Không migrate:fresh database đang dùng. APP_URL phải là URL gốc đúng của website; link được tạo từ cấu hình này, không theo Host/query người dùng.

1. Đăng nhập admin hoặc nhân viên đang phụ trách công ty, vào **Tin Tuyển Dụng**.
2. Với tin published còn nhận hồ sơ, bấm **Sao chép nội dung đăng Zalo** trong bảng hoặc trang xem trước.
3. Nguồn mặc định `zalo`. Có thể nhập mã nhóm như `zalo_nhom_khanh_hoa` rồi **Tạo lại nội dung**. Quy tắc T21: 1–64 ký tự ASCII, đầu chữ/số, còn lại chữ/số/gạch ngang/gạch dưới, chuyển chữ thường. Mã sai trả422, không tự sửa thành mã khác.
4. Kiểm vị trí, công ty, lương, địa chỉ và link; bấm sao chép rồi tự dán vào Zalo. Nội dung không gồm mô tả/yêu cầu/quyền lợi hoặc dữ liệu ứng viên. Lương dùng đúng định dạng công khai; không tự thêm kỳ lương chưa có dữ liệu.

Clipboard API cần môi trường trình duyệt cho phép (thường HTTPS hoặc localhost). Nếu bị từ chối/không hỗ trợ, ô nội dung được chọn và hiện hướng dẫn sao chép thủ công; không báo thành công giả. Không JavaScript vẫn chọn nội dung trong textarea readonly để copy được. Đây là hành động người dùng bấm; không có API Zalo hoặc tự gửi tin nhắn.

Nút và URL trực tiếp dùng lại policy quản lý tin + scope công khai. Nhà tuyển dụng, staff công ty khác, tin không còn nhận hồ sơ hoặc bị gỡ/khóa không tạo được nội dung. Sau khi đã copy, hệ thống không rút lại văn bản trong clipboard/bài Zalo đã đăng; link công khai vẫn kiểm tra trạng thái mới mỗi lần truy cập. Địa chỉ cũ thiếu chi tiết được ghi rõ chưa đầy đủ, không tự suy ra địa chỉ.

Kiểm tra T44: `php .tools/composer.phar test -- --compact tests/Feature/ZaloJobCopyTest.php`, `php .tools/composer.phar lint`, `npm run test:clipboard`, `npm run build`. Test JavaScript dùng Node built-ins, không cài gói mới. Kiểm tra dán thực tế vào Zalo/preview trên tên miền production thuộc checklist vận hành, không được suy ra từ test clipboard giả lập.
