# Báo cáo T47 — tổng quan nhà tuyển dụng

Nhánh codex/t47-employer-dashboard, [PR50](https://github.com/supernetec01/viz-ecom/pull/50), base T46. Một task/PR; không triển khai T48/T24B/T38B hoặc đổi dữ liệu/tài khoản demo.

## Đã làm

Trang Filament `/app/tong-quan-tuyen-dung`, /app chuyển employer tới đây; admin/staff giữ dashboard cũ. Tổng số tin và hồ sơ new,10tin/trang, quyền đang có/scheduled/chưa có quyền còn hiệu lực; chuỗi grant nối tiếp không hở/số ngày làm tròn24h/giờ VN. Nút danh sách hồ sơ, yêu cầu mở POST T37 hoặc đơn pending hiện có. Không employer self-renewal/thanh toán tự động.

Policy fresh employer active/cờ khóa T43, mount/hydrate/render/service kiểm lại; query tin T37 và ApplicationPolicy aggregate không identity. Dữ liệu view-only không Livewire public property, không company/job input mở scope. No-store/noindex, escaped output, CSS Vite tự host. AccessGrant::eligible tách điều kiện paid/scope đã có khỏi effective, effective vẫn [starts,ends). Không thư viện/migration mới.

## Tiêu chí và test

| Tiêu chí | Bằng chứng |
| --- | --- |
| 403 trước allow, guest/role/status/violation | EmployerDashboardAuthorizationTest8cases; EmployerDashboardTest `denies the actual employer page and direct Livewire access to admins and staff`, `rechecks dashboard permissions on the next Livewire request` |
| Chỉ scope T37, không draft/pending/removed/softdelete/unlinked/company khác | `does not expose unpublished removed or deleted job scopes`, `keeps all T37 approved job states visible without widening access to other companies` |
| Chỉ new còn lưu/không khóa/xóa, không archive/identity/auto đổi status | `shows only its allowed jobs and new retained applications without projecting identity fields` kiểm SQL/HTML/Livewire snapshot và hồ sơ30ngày trước |
| Active/nối tiếp/giây biên/revoked/expired/unpaid/scheduled | `shows active adjacent renewal coverage and immediately drops it after expiry or revocation`, `never calls unpaid revoked or expired grants active`; GrantCoverageTest8cases: half-open/ceil/day boundary/future gap/chain |
|10/trang, nhiều công ty cùng actor, bounded queries, input company/job không mở scope | `paginates ten jobs with bounded queries and keeps company scope after pagination`12tin hợp lệ/2trang, dưới30query và cùng số query giữa trang10/2tin |
| Refresh không giữ dữ liệu sau lock/unlink | `drops detached company rows and newly locked applications on refresh without exposing cached data` |
| Pending dùng lại T37, GET không tạo đơn, không self-renewal | `uses existing T37 pending orders without creating orders on GET or offering self renewal`, `does not create an order when the overview has no payment configuration` |
| Rỗng/entrypoint employer và root admin/staff | `renders an empty state and routes the employer home to its overview`, `keeps the existing admin and staff home available without employer data` |

Kiểm thử liên quan trước bộ đầy đủ:70passed/181assertions gồm AccessGrantDataTest do refactor scope chung. Bộ local đầy đủ có Docker đã phát hiện4case cũ AuthenticationTest/EmployerSessionsTest còn mong root employer trả200; các test mới T47 và phần còn lại đã qua (1549passed,2Windows symlink skips). Đã đổi đúng assertion entrypoint sang redirect tới tổng quan, giữ kiểm tra thu hồi phiên/cookie. Chạy lại đúng các file bị ảnh hưởng và T47/common scope: **112passed/397assertions**,30,96giây. Pint/Larastan217files và npm run build xanh. CI đầy đủ phải chạy đúng commit cuối, không dùng CI bản chuẩn bị; kết quả ghi tại PR50.

## Chưa đạt / giới hạn

Chưa kiểm trình duyệt/điện thoại thật, mạng chậm hoặc hạ tầng production; T48 vẫn còn. Không snapshot nhiều statement để làm báo cáo kế toán: số liệu vận hành có thể đổi giữa truy vấn khi hồ sơ/quyền đang thay đổi; không cache và đọc lại mỗi request. GrantCoverage chỉ trình bày, không cấp quyền; đường xem/tải vẫn kiểm ApplicationPolicy/effective riêng. Không sửa những lần xóa T42/T46 hay mất dữ liệu cũ.

## Giả định

Theo yêu cầu tiếp tục, dùng ba phương án đã đề xuất với phạm vi T37 hiện có, không mở quyền mới. Số tin là các trạng thái được employer xem theo T37; new là trạng thái thủ công, không người chưa đọc/7ngày gần đây. Chuỗi chỉ nối khi không có khoảng hở, số ngày ceil24h; scheduled không active. Active/scheduled không có nút tạo mới trong dashboard; backend T37 vẫn giữ quy tắc của T37 và kiểm lúc POST. Không ghi audit khi xem tổng hợp không định danh; xem chi tiết/file vẫn theo T35.

## Đề xuất

Review PR50. Tiếp theo xử lý các mục trong [danh sách hoàn thiện](hoan-thien-website.md), từng task riêng. T48 cần môi trường mục tiêu, mẫu PDF thiếu, cấu hình SMTP/Turnstile/URL thật và diễn tập backup/restore trước khi phát hành. Không đánh dấu website sẵn sàng production chỉ từ CI xanh.
