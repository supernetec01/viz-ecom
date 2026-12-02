# Báo cáo T45 — thống kê admin

Ngày02/12/2026; nhánh codex/t45-admin-statistics, [PR48](https://github.com/supernetec01/viz-ecom/pull/48) draft từ T44, không merge/T46. Ba quy tắc đã duyệt đầy đủ ở [quyết định T45](de-xuat-t45.md).

## Đã làm

- Trang Filament admin-only, lọc khoảng tháng VN, cards/tables lượt mở/hồ sơ/doanh thu/đơn tặng-thử/nguồn/trạng thái; nhãn theo yêu cầu. Tháng đang áp dụng được Locked, luôn kiểm fresh Gate khi mount/hydrate/render/service, không serialize số liệu thành public state Livewire.
- Middleware guest GET200 còn nhận, loại bot/preview theo cấu hình, HEAD, redirect và signed-in; bucket ngày VN tăng bằng INSERT SELECT ON CONFLICT. Không IP/cookie/định danh. Cache route Laravel không cần chạy controller vẫn đếm và kiểm lại trạng thái; không hỗ trợ CDN bypass PHP nếu chưa có điểm ghi nhận khác.
- ApplicationPolicy trả aggregate qua UNION ALL một snapshot, gồm soft-deleted/retention-pending và stats T42; không hydrate danh tính. Cùng nhóm nguồn T42 qua ApplicationRetention, không suy mã nhóm đã gộp. Tổng/status/source bất biến sau purge.
- Revenue paid/confirmed_at bằng PostgreSQL SUM và chuỗi số nguyên Dong, không float kể cả vượt PHP_INT_MAX. Tách loại, gia hạn riêng, gift/trial0đ đếm riêng. Giữ khoản paid sau revoked/vi phạm/softdelete, ghi nhãn chưa trừ hoàn tiền ngoài hệ thống.
- Migration mới000028, partial paid index/counter date index và các index hiện có. Không sửa migration cũ, không thêm thư viện. Test rollback cập nhật thứ tự migration phụ thuộc, không thay dữ liệu nghiệp vụ. README/CODEMAP/thiết kế/checklist và hướng dẫn local đã cập nhật.

## Tiêu chí đạt kèm test

| Yêu cầu | Tên test |
| --- | --- |
| 403 admin-only trước cho phép; recheck cached actor | AdminStatisticsAuthorizationTest (7case): `denies statistics to staff and employers with 403`, `rechecks the database before allowing a cached admin actor to view statistics` |
| Trang thật và Livewire trực tiếp không lộ doanh thu | AdminStatisticsTest: `denies the statistics page and direct Livewire access to staff and employers`, `rechecks admin access on a subsequent Livewire request before returning revenue` |
| Dữ liệu cố định, ngày biên VN, nguồn/trạng thái, không PII/ULID | `aggregates fixed live and archived applications and paid revenue at Vietnam month boundaries without identity data` (application query chỉ1 UNION statement, không cột liên hệ) |
| T42 chuyển rows→stats không đổi báo cáo | `does not lose submitted applications or final statuses when T42 purges them` (gọi lệnh applications:purge-expired --force, so nguyên báo cáo trước/sau, gồm softdelete) |
| Revenue đúng, gia hạn riêng, revoked không giảm; số nguyên lớn | `keeps paid revenue after grant revocation moderation and soft deletion and counts renewal orders separately`, `uses exact integer dong even when paid totals exceed PHP integer capacity` |
| Khoảng tháng hợp lệ, mặc định VN, zero months | `validates month ranges and renders zero months without inventing old views` |
| Reload/ngày VN/không identity, bot cấu hình, signed-in/HEAD/trạng thái | JobPageOpenTest: `increments one anonymous daily bucket for reloads without persisting viewer identity`, `excludes configured bots and social preview agents`, `supports a configurable case insensitive bot exclusion list`, `does not count any signed in role`, `does not count redirects missing pages or nonreceiving and removed jobs` |
| Cache route Laravel và kiểm lại trạng thái | `counts cached Laravel route responses without depending on controller execution or cached eligibility` |
| Không loại rộng theo tên app trong UA trình duyệt | `does not mistake an app brand in a normal browser agent for its link preview crawler` (3chuỗi browser giả lập); agent ngắn dùng exact/prefix thay vì chuỗi con thương hiệu |
| Tăng nguyên tử thực đồng thời | JobPageOpenConcurrencyTest: `atomically preserves increments from two real concurrent processes in one daily bucket` (hai worker thật cùng chờ khóa; kết quả40lượt/1bucket) |
|10.000dòng/index/truy vấn bounded | AdminStatisticsPerformanceTest: `aggregates ten thousand rows per input table with bounded queries and records actual plans` |

Benchmark local PostgreSQL18:10.000rows **mỗi** bảng applications/orders/job_page_opens (30.000tổng), 5queries cho report (gồm2kiểm quyền), khoảng14ms. EXPLAIN ANALYZE ba aggregate khoảng0,45ms/0,04ms/1,30ms; trả1row mỗi aggregate trong fixture chọn1tháng. Có sử dụng applications_company_id_job_id_submitted_at_index/application_statistics_bucket, job_page_opens_viewed_on_index, orders_paid_statistics. Số đo không gồm seed/PHP bootstrap/UI; không là SLA. JSON local/CI .runtime/t45-benchmark.json không chứa PII. CI in kết quả vào logs.

Local `composer test` đầy đủ với PDF_SANDBOX_TESTS=1 và FILE_PROCESSING_TESTS=1: **1459 passed, 5624 assertions, 2 skipped, 367,50giây**, exit0. Hai test symlink có sẵn bị giới hạn quyền Windows; không test T45 nào skip. Pint/Larastan204files và Vite build xanh. Log .runtime/t45-full.log/.runtime/t45-lint.log không commit. CI Ubuntu đúng commit cuối sẽ được ghi ở PR, không dùng kết quả commit chuẩn bị cũ. Migration000028 đã áp dụng vào môi trường local, không migrate:fresh hoặc đổi tài khoản.

Sau lượt kiểm tra đầy đủ: cố định mốc giờ test concurrency sau publication (1test/5assertions xanh), và thu hẹp bộ lọc thương hiệu trong UA để tránh false positive trình duyệt mang tên ứng dụng. Chạy lại đúng phần liên quan JobPageOpenTest: **33passed/68assertions**, gồm8case bổ sung (agent crawler/preview và browser app). Không chạy lại các chức năng không đổi; CI commit cuối chạy toàn bộ với8case mới.

## Chưa xác minh / giới hạn còn lại

- Chưa kiểm production, thiết bị thật hoặc CDN. Cache ngoài Laravel bypass PHP cần đổi điểm ghi nhận; giữ no-store, không tự thêm beacon/cookie. Route cache cần giữ session/auth trước khi trả cache và giữ counter ngoài cache. Fallback lỗi counter trả trang bình thường và cảnh báo generic, lượt ghi lỗi có thể mất.
- Lọc User-Agent cấu hình được, không bảo đảm loại bot giả UA hoặc tránh mọi false positive/prefetch. Không người xem duy nhất, không bù lịch sử trước deploy.
- Benchmark gồm30.000rows ở3bảng chính; archive statistics chỉ có fixture chức năng, chưa đo khối lượng lịch sử hàng triệu bucket hoặc hiệu năng production.
- Chưa thay đổi thời hạn lưu aggregate không định danh, chưa thêm hoàn tiền/tax/fee, chưa mở dashboard employer hoặc T46. Không sửa tài khoản, không bật retention/PDF production.

## Giả định đã dùng

Khoảng xem tối đa120tháng cấu hình được, mặc định tháng hiện tại; giữ kết quả hợp lệ trước nếu nhập sai. Đếm toàn bộ paid kể cả công ty/tin softdeleted theo quyết định. Chi tiết hồ sơ vẫn chặn T42; aggregate không mở quyền đọc danh tính quá hạn. Không phát sinh audit từng lần xem tổng hợp vì không đọc hồ sơ cá nhân và T35 không yêu cầu action đó.

## Đề xuất thêm

Theo [checklist production](trien-khai-thuc-te.md), đối chiếu số tiền thực/hoàn tiền ngoài hệ thống riêng và giám sát lỗi counter. Nếu muốn bật CDN cache, chốt thiết kế điểm đếm mới rồi mới mở cache. Sau review T45 mới sang T46 theo quy tắc từng task.
