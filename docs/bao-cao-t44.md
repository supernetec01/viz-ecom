# Báo cáo T44 — sao chép nội dung đăng Zalo

Ngày 01/12/2026. Nhánh `codex/t44-zalo-copy`, base T43. Một task/nhánh/PR, chưa merge và chưa làm T45. Báo cáo CI đúng commit cuối sẽ được ghi trong PR.

## Đã làm

- Nút **Sao chép nội dung đăng Zalo** tại bảng tin và trang xem trước Filament, dùng policy hiện có và scope công khai. URL trực tiếp kiểm lại vai trò/phạm vi/trạng thái.
- Trang Blade có nội dung văn bản sẵn để copy: vị trí, công ty, lương, địa chỉ làm việc và URL chuẩn có nguồn. Nguồn mặc định zalo, đổi mã nhóm theo T21, không đưa query khác hoặc Host từ request vào link.
- Textarea readonly thoát ký tự, no-store/noindex, asset Vite theo nonce CSP hiện có. Không thay CSP hoặc đưa nội dung ứng viên vào trang.
- Clipboard chỉ báo thành công sau khi ghi thành công; lỗi/thiếu API chọn nội dung để copy thủ công. Không JS vẫn đọc/chọn văn bản được. Không API Zalo hoặc gửi tin nhắn tự động.
- Không migration, package mới hoặc thay .env/tài khoản. README, thiết kế, CODEMAP và hướng dẫn local/production đã cập nhật. Bốn test JS dùng Node built-ins được nối vào CI.

## Tiêu chí đạt, tên test

`tests/Feature/ZaloJobCopyTest.php`: **26 passed, 73 assertions**, exit0.

| Tiêu chí | Test |
| --- | --- |
| Viết 403 trước; không trả dữ liệu cho employer/staff công ty khác, ID không tồn tại | `denies employers and unassigned staff Zalo copy with 403 before returning job data`, `denies unknown jobs with the same 403 as an inaccessible job` |
| Cần đăng nhập; kiểm lại phân công/vai trò | `requires authentication for Zalo copy`, `rechecks staff assignment and role on each copy request` (đổi vai trò thu hồi phiên cũ theo cơ chế sẵn có, redirect đăng nhập; policy vẫn403) |
| Chỉ tin còn công khai/nhận hồ sơ, áp dụng cờ T43 | `does not generate Zalo content for nonreceiving or restricted jobs` — từng trạng thái draft/pending/paused/expired/closed, hết hạn, chưa tới ngày đăng, bị gỡ, công ty khóa/chưa xác minh và xóa mềm |
| Đủ vị trí/lương/địa chỉ/link có nguồn, admin/staff đúng công ty | `renders plain copyable position salary full address and a canonical tracked link for assigned staff and admin` |
| Nguồn mặc định/định dạng lương; từ chối nguồn giả | `defaults to zalo source and reuses negotiable salary presentation`, `rejects invalid source codes rather than copying injected text or parameters` |
| Không chạy HTML, nút đúng ở list/preview | `escapes job text in the readonly copy area without adding executable HTML`, `shows Zalo content actions on the management list and preview only while shareable` |

`npm run test:clipboard`: **4/4 đạt** — `copies all Vietnamese lines and the tracked URL before announcing success`, `selects the text for manual copy when clipboard permission is denied`, `falls back to manual copy when the Clipboard API is unavailable`, `does not announce success while the browser is still writing the clipboard`.

`composer lint`: Pint xanh, Larastan198files không lỗi. `npm run build` xanh. `composer test` đầy đủ với PDF_SANDBOX_TESTS=1 và FILE_PROCESSING_TESTS=1: **1417 passed, 5506 assertions, 2 skipped, 342.93 giây**, exit0. Hai test symlink cũ bị bỏ qua vì quyền Windows; CI Ubuntu của PR sẽ kiểm đủ và ghi kết quả đúng commit. Không test T44 nào bị bỏ qua. Log local .runtime/t44-full.log và .runtime/t44-lint.log không đưa vào Git.

## Chưa đạt / chưa xác minh thực tế

- Chưa dán nội dung bằng ứng dụng Zalo thật hoặc kiểm preview trên tên miền production; đây là bước checklist vận hành, không tuyên bố test JS giả lập chứng minh điều đó.
- Chưa kiểm tương tác trang admin trên trình duyệt bằng tài khoản thật. HTTP/Filament tests đã kiểm trang, quyền, nội dung và nút; JS tests kiểm clipboard qua mô phỏng browser API.
- PR chưa merge; không đổi cấu hình production hoặc làm T45+.

## Giả định đã dùng

- Công cụ phục vụ admin/staff đang phụ trách, kế thừa quyền quản lý tin, không mở quyền quản trị cho employer. Chia sẻ tin chỉ khi còn nhận hồ sơ, cùng quy tắc nút chia sẻ công khai T21.
- Nguồn mặc định zalo và cho mã nhóm tùy chỉnh theo chuẩn T21 để theo dõi nhóm. Nội dung là mẫu ngắn, không copy toàn bộ rich text và không tự thêm kỳ lương chưa lưu.
- Bản ghi cũ thiếu địa chỉ hiển thị tỉnh + thông báo chưa đầy đủ như T18, không suy ra địa chỉ. Nội dung đã copy/bài đã đăng ngoài hệ thống không tự rút lại; URL đích vẫn kiểm trạng thái hiện tại.

## Đề xuất thêm

Chủ hệ thống thử dán trên Zalo thật bằng APP_URL production/HTTPS theo [checklist](trien-khai-thuc-te.md). Hướng dẫn kiểm tra local: [van-hanh-t44.md](van-hanh-t44.md). Không cần bổ sung API Zalo hoặc thư viện clipboard.
