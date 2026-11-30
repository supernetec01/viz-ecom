# Báo cáo T41 — thứ tự đẩy tin và nhãn Nổi bật

Ngày hoàn thiện: 30/11/2026. Nhánh riêng codex/t41-featured-job-ordering từ T40, một PR draft, chưa merge main.

## Đã làm

ListPublicJobs dùng đúng scope JobBoost::effective của T40 (starts<=now<ends và đơn paid đúng phạm vi), tính MAX(priority) theo job/company trong SQL. Sắp priority DESC NULLS LAST, rồi published_at DESC, id DESC. Một tin chỉ có một dòng dù nhiều boost; không cộng priority, không phụ thuộc lịch chạy. Khi gói cao hết hạn, dùng gói thấp còn hạn; khi hết mọi gói, tin về thứ tự thường.

Danh sách /viec-lam và danh sách tin trên trang công ty dùng chung truy vấn và view con featured-badge: chỉ tin có gói đang hiệu lực có chữ Nổi bật. CSS giữ flex-wrap/max-width cho nhãn. Sửa gói hoặc ngừng bán catalog không đổi ranking từ snapshot đã cấp. Paused không hiện công khai nhưng đồng hồ vẫn chạy; resume giữ nguyên boost, không bù ngày.

Cache-Control no-store cho danh sách việc làm (trang công ty đã có) để lần tải tiếp theo đọc lại hiệu lực; CSP công khai không đổi. Cập nhật hướng dẫn quản trị, bỏ thông báo T40 rằng boost chưa làm thay đổi thứ tự. Không migration, thư viện, route mới hoặc sửa thanh toán/quyền hồ sơ. Không đọc applications/files hoặc trả invoice/bank/IDs boost trong projection công khai.

## Tiêu chí và test

PublicJobBoostOrderingTest có 28 trường hợp tham số hóa:

- puts an older active boosted job ahead of newer ordinary jobs with a featured label.
- sorts highest effective priority then publication time then descending id.
- takes the maximum overlapping boost rather than adding priorities or duplicating a job.
- removes expired boosts and featured labels exactly at the end without running a scheduler.
- ignores future boosts until their inclusive start boundary.
- applies the same ranking and label inside a public company while keeping other companies out.
- falls back to the remaining lower boost when the highest one expires.
- keeps the ordinary publication and id order and no label when there are no active boosts.
- does not promote a pending order or allow client supplied priority to alter ranking.
- keeps boosted nonpublic jobs out of the list regardless of their priority: draft/pending/paused/expired/closed, job/company xóa mềm, thiếu xác minh, quá hạn, ngày đăng tương lai.
- preserves boost time and ranking across pause resume and expiry while paused.
- applies filters and accent insensitive search before ranking the matching jobs.
- paginates a mix of overlapping boosts and ordinary jobs without duplicates on both public lists: 27 tin, ba trang, gói chồng, kiểm tổng/ID/nhãn cho cả hai URL.
- keeps query count bounded and public projection free of financial details with multiple boosts: không quá năm lượt query cho một trang và các quan hệ card, không N+1/eager invoice.
- marks time sensitive public lists no store and does not enable script eval on public pages.
- keeps ranking on the issued snapshot when the catalog priority changes or stops selling.
- ignores an active dated boost whose order is no longer paid: dữ liệu không nhất quán pending/cancelled mô phỏng trong test, không nới guard ghi thật.

JobBoostManagementTest cập nhật test tích hợp T40 thành promotes a paid boost in the public list and keeps financial pages no store and noindex để kiểm luồng xác nhận đã nối hiển thị; các kiểm tra invoice/audit giữ nguyên.

## Kết quả kiểm tra

28 test riêng T41 đạt /117 assertions. Composer test đầy đủ trên Windows ngày30/11 với PDF_SANDBOX_TESTS=1, FILE_PROCESSING_TESTS=1 và COMPOSER_PROCESS_TIMEOUT=900 đạt **1260 passed, 1 skipped, 4761 assertions**, 270.52 giây. Skip là test symlink thiếu quyền Windows; CI Ubuntu kiểm tra đủ trường hợp này. Composer lint (Pint/Larastan), npm run build và git diff --check xanh.

Lượt chạy cũ ngày28/11 bị ngắt. Sau khi khởi động lại PostgreSQL/Docker ngày30/11, lượt đầy đủ đầu chạm process timeout mặc định300giây sau khi test T41 đã qua; tăng timeout chỉ cho CLI kiểm tra, giữ nguyên giới hạn runner/file, rồi chạy lại đủ và nhận kết quả trên. Không nới kiểm tra hoặc thay composer.json. CI Ubuntu đúng commit được ghi trong PR trước báo hoàn tất.

Local config:clear thành công, migrate:status xác nhận schema T40 đến000025 đã có; T41 không thêm migration, dữ liệu gói/đơn hoặc tài khoản demo. Không đổi mật khẩu/2FA/tài chính thật, không lặp kiểm tra trình duyệt các chức năng không liên quan.

## Chưa làm / giới hạn

Không làm lịch đêm, email nhắc hoặc xóa dữ liệu T42; không thay luồng gán/thanh toán T40. Gợi ý tin tương tự vẫn theo nhóm vị trí/địa điểm đã chốt T18, sitemap/SEO không đổi thứ tự. Không thêm xếp hạng ở trang chủ tĩnh.

Nhãn/thứ tự cập nhật khi có yêu cầu tải trang mới; không tự thay trang đang mở bằng JavaScript. Phân trang offset ổn định khi tập dữ liệu và hiệu lực không đổi; khi có tin/gói mới hoặc hết hạn giữa hai lần tải, vị trí các trang có thể dịch chuyển theo dữ liệu mới. Không giữ snapshot cũ làm gói quá hạn tiếp tục được đẩy.

Kiểm tra HTML/HTTP và SQL tự động; điện thoại thật nằm ở T48. Dữ liệu thử chỉ trong viz_ecom_test, không đọc hoặc đưa CV cá nhân vào Git; production PDF vẫn giữ nguyên cấu hình T23.

## Giả định dùng

Thứ tự T41 áp dụng hai danh sách đang dùng ListPublicJobs: /viec-lam và trang công ty. Mức ưu tiên dùng snapshot JobBoost.priority, không giá/priority catalog hiện tại. Không có boost hiệu lực thì alias NULL và xếp sau tin nổi bật. Không mở thêm API hay bộ lọc hiển thị nội bộ.

## Đề xuất

Xem lại PR T41 trước T42. Nếu muốn thêm đẩy tin vào gợi ý tương tự, cần chốt riêng cách kết hợp ưu tiên với độ phù hợp nhóm vị trí/địa điểm; chưa tự thay quy tắc T18 trong task này.
