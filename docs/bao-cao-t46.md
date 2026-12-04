# Báo cáo T46 — xóa pháp lý từng hồ sơ

Nhánh `codex/t46-legal-application-deletion`, [PR49](https://github.com/supernetec01/viz-ecom/pull/49), base T45. Chỉ T46; không xóa hồ sơ thật/tài khoản demo, không triển khai T47/T48.

## Đã làm

Admin xác nhận từng ULID, preview đúng tin/công ty/ngày; căn cứ đóng, ticket ngoài, checkbox danh tính, retype ULID, Authenticator mới. Lock tức thì qua policy/marker chung, không undo/bulk. Queue database atomic, worker kiểm lại actor, quota ngày VN/cảnh báo/watchdog. Dùng **chính bộ xóa T42**, orphan UUID/metadata đúng folder và preview cũ; file-first, stats+DB+audit atomic, idempotent/3retry. Paid/grants giữ nguyên. Policy công khai ghi backup tối đa35ngày; nghĩa vụ T48 đã ghi.

Migration mới000029, không sửa migration cũ/thêm thư viện. Sáu test migration roundtrip cập nhật thứ tự rollback/reapply, không đổi logic task cũ. Audit qua RecordAudit duy nhất, không IP/UA/company/contact/nội dung; journal mất sau xóa, receipt tra cứu từ audit12tháng.

## Tiêu chí đạt và tên test

Các tên rút gọn dưới đây là phần đầu của tên test trong LegalDeletionTest; bộ phân quyền riêng LegalDeletionAuthorizationTest gồm403 trước allow và kiểm lại actor từ DB.

| Tiêu chí | Test |
| --- | --- |
| Chỉ admin, staff/employer403 và audit thất bại | `denies legal deletion pages and attempts to staff and employers and records the failed attempt` |
| Basis/ticket/identity/ULID/OTP sai hoặc thiếu, không PII trong audit | `rejects missing or forged confirmation fields and audits every refusal without personal input` (12cases) |
| Không replay OTP/login, secret đổi giữa chừng | `refuses OTP replay...`, `requires a new real Fortify OTP after one has been used for login`, `refuses a confirmation if the Authenticator secret changes between verification and the row lock` |
| Chặn detail/list/file ngay mọi vai trò | `locks detail file and summary access immediately for every role before the worker runs` |
| Xóa rows/file/metadata, stats giữ tổng, paid/grants nguyên, chạy lại đúng1lần | `uses the same T42 eraser to remove rows all attachments and metadata exactly once while preserving statistics and paid rights` |
| Soft-deleted và preview không identity | `supports soft deleted scopes without opening identity data on the confirmation page` |
| File orphan/preview cũ, không đụng scope khác | `removes scoped orphan uploads unattached metadata and old previews but preserves other scopes`, `fails closed before deleting any bytes when the owned folder contains an unsafe entry` |
| Lỗi giữ khóa/3retry/fresh reapproval | `keeps a failing worker locked with bounded retries and allows only freshly confirmed retry`, `requires the worker actor to remain active and permits a new admin to confirm again` |
| Audit lỗi/rollback, OTP vẫn đã tiêu thụ, unlink chạy lại an toàn | `fails closed on request audit failure...`, `keeps identity locked after completion audit rollback and resumes missing files exactly once` |
| Quota/cảnh báo/ngày biên VN/backlog | `blocks the daily request limit...`, `enforces the execution budget for yesterday backlog until the next Vietnam day` |
| Queue atomic, recover dry-run, crash bounded | `rolls back the request and lock when the database queue cannot be inserted`, `recovers only stale accepted jobs with dry run and bounds interrupted attempts` |
| Guest/inactive/bulk/CSRF bị từ chối có audit; không bulk/public route | `audits guest inactive and invalid bulk transport attempts without adding a deletion route`, `audits CSRF rejection without accepting or locking the application` |
| Production off riêng T42 | `keeps production deletion disabled independently of the T42 production gate`, `holds a previously accepted request if production deletion is disabled before worker execution` |
| Không kéo dài retention6tháng | `never extends six month retention while a legal request awaits a different admin`; ApplicationRetentionTest bảo vệ shared eraser gồm unsafe paths/symlink/shared file |

Local `composer test` đầy đủ, có PDF_SANDBOX_TESTS=1 và FILE_PROCESSING_TESTS=1: **1508passed, 5928assertions, 2skipped, 348,46giây**, exit0. Hai test symlink cũ thiếu quyền Windows; không test T46 nào skip. Sau sửa cuối về secret Authenticator/POST base, chạy lại đúng LegalDeletionTest: **35passed/273assertions**, exit0; không chạy lại phần không đổi. `composer lint` Pint/Larastan212files và `npm run build` xanh. Logs .runtime/t46-full.log, t46-final-focused.log, t46-lint.log, t46-build.log không commit. CI phải đúng commit cuối PR, không lấy T45 thay T46.

## Chưa đạt / giới hạn

Chưa kiểm production/thiết bị thật, cờ xóa production vẫn tắt. Backup hết hạn30–35ngày, nguồn đối soát/replay và diễn tập restore thuộc T48 chưa triển khai. Không thu hồi bản tải ra ngoài; staging chưa gắn hồ sơ thuộc T26. Chưa có sổ độc lập/lệnh replay tự động: sau restore cần audit mới hơn backup/phiếu ngoài, admin+OTP mới.

DB/audit mất kết nối không thể ghi bền chính lần thử lỗi kết nối: fail closed, không nhận/xác nhận hoàn tất. Không có admin active khác thì quota vẫn chặn/audit nhưng không có người nhận cảnh báo thay thế. Receipt hết hạn theo audit12tháng, không giữ ULID vĩnh viễn.

## Giả định

Căn cứ đồng thời là lý do đóng. Ticket ASCII3–48ký tự, có số/không9số liên tiếp; không thể tự bảo đảm mã tùy ý không mã hóa danh tính, người vận hành phải chỉ dùng mã vô danh. Quota tính yêu cầu/retry được nhận và hồ sơ bắt đầu xử lý, gồm lỗi; retry tự động cùng ngày không tính lại hồ sơ. Cache web/worker và private disk/lease phải chung. OTP một lần trong cửa sổ TOTP hợp lệ; cùng6chữ số xuất hiện lại ở thời điểm xa không coi là cùng challenge.

## Đề xuất

Review PR49 trước task sau. T48 hoàn tất [backup/restore](van-hanh-t46.md), giám sát worker/scheduler, thử trên deployment rồi xác nhận trước bật production. Bảng lọc nhiều yêu cầu lỗi theo mã kỹ thuật có thể bổ sung task riêng; T46 hiện tra từng ULID đúng phạm vi.
