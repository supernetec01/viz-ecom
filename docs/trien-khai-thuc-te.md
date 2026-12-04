# Checklist chuyển từ demo sang triển khai thực tế

## T45 — thống kê admin

- [ ] Migrate000028 và build entry statistics.css trước mở traffic; restart PHP/worker theo cách deploy. Không mất counter qua rollback; down có dữ liệu phải dừng bảo toàn lịch sử.
- [ ] Admin xem `/app/thong-ke`, khoảng tháng theo VN; staff/employer/Livewire giả bị403. Kiểm tháng biên, gift/trial0đ, paid và tổng hồ sơ trước/sau purge.
- [ ] Counter bắt đầu từ deploy, không backfill tưởng tượng. Danh sách bot/preview User-Agent được xem xét theo traffic thật; không coi lọc chuỗi UA là nhận dạng bot tuyệt đối.
- [ ] Theo dõi cảnh báo job_page_open_failed/counter_unavailable. Lỗi counter không chặn trang nhưng mất lượt của lần ghi lỗi, không tự bù.
- [ ] Giữ no-store trang tin. Nếu bật cache Laravel phải giữ middleware đếm ngoài cache, session/auth vẫn chạy, và test cache/bot/đăng nhập/trạng thái lại. Nếu CDN/proxy bypass PHP thì **chưa được bật với cách đếm hiện tại**: cần thiết kế edge hook/endpoint không cache và chốt cách đếm trước.
- [ ] Đối chiếu benchmark trên hạ tầng thật và dữ liệu lớn hơn: test hiện có10.000rows mỗi bảng chính, 5queries, EXPLAIN index. Không suy local/CI là SLA production. Không hiển thị doanh thu như đã trừ hoàn tiền/thuế/phí.

T45 không tạo báo cáo employer T47 hoặc tự bật retention/PDF production. Xem [vận hành T45](van-hanh-t45.md).

## T44 — sao chép nội dung đăng Zalo

- [ ] Build asset mới; APP_URL là HTTPS đúng tên miền, không localhost. Kiểm tin còn nhận hồ sơ có nút trong bảng/trang xem trước và link có mã nguồn đúng.
- [ ] Thử clipboard thành công và trường hợp trình duyệt không cho phép: có ô copy thủ công, không báo thành công giả. Dán thật vào Zalo trên điện thoại/máy tính và kiểm preview OG/link.
- [ ] Gỡ/tạm dừng/hết hạn/khóa công ty sau khi đã phát link: trang đích vẫn áp dụng trạng thái mới, không suy ra bài Zalo đã được rút lại. Không tích hợp API hoặc tự gửi tin.

T44 đã có HTTP/Filament tests và test JS giả lập clipboard; chưa kiểm việc dán/preview bằng Zalo thật. Xem [hướng dẫn T44](van-hanh-t44.md).

## T43 — điều kiện mở báo cáo và kiểm duyệt

- [ ] Migrate000027, config:clear, build assets và restart worker. Khóa JOB_REPORT_HMAC_KEY riêng tối thiểu32 ký tự, không dùng khóa local hoặc commit vào Git.
- [ ] Turnstile thật cho action report_job, hostname đúng; thử lỗi/replay. CSP Cloudflare chỉ ở form, có nonce, không eval/inline.
- [ ] Scheduler chạy mỗi phút, có cảnh báo khi `reports:purge --identifiers --force` lỗi/bỏ lỡ. Dữ liệu hết hạn không còn tính quota, nhưng máy chủ/cron ngừng sẽ làm chậm xóa vật lý; chưa kiểm chứng production.
- [ ] Ẩn/tắt IP ở access logs của web server/proxy/CDN cho đường dẫn báo cáo; không sao lưu report_rate_events và không log query bindings. Session reports.* không ghi IP/UA, reports không gắn reporter.
- [ ] Chủ hệ thống xem `reports:purge` dry-run trước bật REPORT_RETENTION_SCHEDULED và cổng xóa production T42. Reports giữ12tháng; ledger chống spam24h là lịch xóa tạm riêng đã duyệt.
- [ ] Thử admin gỡ/restore (draft→T12→T13), khóa công ty/thu hồi session, unlock bằng Authenticator thật và xem trước thu hồi toàn quyền. Giữ paid; unlock không phục hồi revoked.
- [ ] Xác nhận trên hạ tầng thật các request mới bị chặn, URL file ký cũ không vượt cờ, proxy tin cậy đúng cấu hình. Các test local/CI không thay kiểm tra cấu hình vận hành thật.

T03B/thiết bị tin cậy riêng chưa có; T43 thu hồi session registry/cookie nhớ và thêm thử thách MFA cho unlock, giữ cấu hình2FA. Không tự bật xóa hoặc PDF production. Xem [vận hành T43](van-hanh-t43.md).

## T42 — điều kiện bật lịch và xóa dữ liệu

T42 đã có lịch 02:00 Asia/Ho_Chi_Minh và migration mới000026. Deploy migration trước chạy worker/lịch, config:clear, queue:restart; không migrate:fresh DB hiện có. Cài cron schedule:run mỗi phút, worker database queue application-mail và cache database chung có lock; kiểm timezone hệ thống/DB UTC và hiển thị VN. Xem [hướng dẫn T42](van-hanh-t42.md).

- [ ] Chủ hệ thống xem dry-run maintenance:run, applications:purge-expired và logs:purge-expired trên production; số lượng hợp lý, không PII trong output/log.
- [ ] Giữ MAINTENANCE_PRODUCTION_DELETE_ENABLED=false, RETENTION_SCHEDULED=false, AUDIT_RETENTION_SCHEDULED=false tới khi chủ hệ thống báo duyệt. Không suy ra duyệt production từ kết quả test CI/local.
- [ ] Lần xóa thật đầu cap 50 hồ sơ, kiểm kết quả rồi mới nâng giới hạn. Đơn/quyền đã mua và lịch sử phải giữ; không tự hoàn tiền.
- [ ] Kiểm chứng quyền filesystem, kho ngoài public, đường dẫn chuẩn hóa/symlink và flock thực tế giữa web/worker/cleanup. Trên nhiều máy phải kiểm cơ chế khóa/kho chung, không mặc định flock local đủ bảo vệ.
- [ ] Thử file đang stream, worker chết sau claim, lỗi unlink/DB/audit: hồ sơ vẫn khóa, retry có giới hạn, không đếm trùng thống kê. Admin theo dõi danh sách xóa cần xử lý; không tự reset journal khi chưa rõ nguyên nhân.
- [ ] SMTP thật/worker chạy thường trực; xác nhận mail nhắc tail và thông báo trong hệ thống. MAIL_MAILER=log không chứng minh đã gửi. Theo dõi grant_reminders trạng thái sending/uncertain/failed; không gửi lại mù sau lỗi SMTP.
- [ ] Audit/cảnh báo hết 12 tháng (AUDIT_RETENTION_MONTHS) mới xóa qua RecordAudit console; không có web sửa/xóa. Theo dõi maintenance_runs kết quả từng tác vụ, mã lỗi và tồn đọng.

Các ô trên chưa được xác nhận trên production. T42 không cài cron hệ điều hành hoặc bật cờ xóa. PDF production vẫn tắt theo giới hạn T23; không mở theo việc có scheduler. Chưa tự dọn maintenance_runs/grant_reminders vì chưa duyệt thời hạn. T43 gỡ/khóa vi phạm và T46 xóa pháp lý là phạm vi riêng.

Cập nhật ngày 25/11/2026, đối chiếu mã đến T25, địa chỉ làm việc và bản sửa CSP T11. Tài liệu này ghi các chỗ phải thay cấu hình, kiểm tra vận hành hoặc hoàn thành chức năng trước khi mở cho người dùng thật. **Các ô chưa đánh dấu là chưa có bằng chứng kiểm tra production**, kể cả khi test tự động đang xanh.

## Những phần đang dùng cấu hình demo/local

Trạng thái mặc định của mọi hàng dưới đây: **chưa xác minh trên production**. Chỉ xác nhận đạt khi có kết quả kiểm tra thực tế, người thực hiện và ngày kiểm tra.

| Phần | Hiện trạng và ảnh hưởng | Việc phải làm khi triển khai | Cách xác nhận đạt |
| --- | --- | --- | --- |
| Dọn file T26 | Dry-run mặc định; force/production/lịch có chốt riêng; không dọn PHP tmp hệ thống, không xóa metadata/hồ sơ | Chạy dry-run thật và người dùng review trước bật production force. Kiểm chứng root private/canonical và flock trên filesystem thực tế; giữ lịch tắt tới T42 | File có path/preview reference hoặc active lease được giữ; symlink không bị theo; ratio/empty-DB chặn, DB lỗi không dẫn đến xóa hàng loạt. Log chỉ số lượng/reason, không original_name |
| Portfolio T25 và tầng upload | Link HTTP/HTTPS hoặc file PDF/JPG/PNG, pending/private, không xem/tải; browser local đã upload PNG thật đúng 10 MiB | PHP 10M/file, 24M/request, tmp private có quyền ghi; Nginx 24m và trang 413 riêng. AV và bảo vệ xem/tải vẫn phải hoàn tất | Upload thật cả CV + portfolio gần giới hạn; thiếu tmp/oversize phải báo rõ, không trắng trang. Kiểm tra ảnh có cấu trúc không thay quét virus/decoder sandbox. Không mở PDF production trước khi T23 đủ điều kiện |
| Form ứng tuyển T24 | Nhận hồ sơ/file thật trên local, captcha dùng khóa demo; PDF production vẫn tắt. Chưa có xem/tải, AV hoặc retention vận hành | Khóa Turnstile thật, APP_URL HTTPS, APP_DEBUG=false, cache chung có lock/atomic add, build asset và migrate. Hoàn thành T27/T30–T35/T42 trước nhận dữ liệu thật | Gửi form trên hostname thật qua Siteverify; kiểm tra lỗi/dùng lại token, không log payload; quyền và lịch xóa chạy thật. Khóa demo có token cố định nên các lượt lặp có thể bị chặn 10 phút; không nới chống replay để chữa demo |
| Dịch vụ CV T23 đang triển khai | DOCX có kiểm tra MIME/ZIP, UUID/hash/private disk; PDF có qpdf JSON/object-stream inspector và container đã kiểm tra local/CI; đã nối form T24–T25. Production PDF vẫn tắt; thiếu mẫu điện thoại/Canva sạch, PR draft | T48 cài runner qpdf theo docs/pdf-inspector-t48.md, rootless Docker/cgroup v2/image ID pin; chạy đủ corpus/limits trên server thật trước mở. Giữ private ACL/serve=false. T27 bổ sung AV; T24–T25 được cho phép viết tiếp khi T23 còn draft | qpdf lỗi/thiếu/timeout/RAM/output/quá object/depth đều từ chối, original không đổi; test mạng/read-only/non-root/cgroup thực tế, không chỉ xem config. Ghi số đo 10 MiB và sau T24 đo tổng nộp; không đồng nhất local với production. Không phục vụ file trực tiếp |
| Schema hồ sơ/file T22 | Bảng, FK và CHECK chạy thật; chưa có upload/form/đọc hồ sơ hoặc file. Không có dữ liệu ứng viên thật được tạo để test | Chạy migration mới trên staging trước production, kiểm tra thời gian tạo unique index jobs(id,company_id), sao lưu. T23 kiểm tra file thật/private UUID, T24 chuẩn hóa SĐT/nguồn/đồng ý trước lưu, T30+ policy trước đọc. Không log SQL bindings/exception có PII | Ràng buộc DB và rollback đã test riêng; migration production thành công, bản ghi công ty/tin cũ giữ nguyên. Không nhận hồ sơ thật khi chưa đủ policy/audit/retention. T42/T46 cần xóa PII/file thật, soft delete chưa đáp ứng thời hạn 6 tháng |
| Chia sẻ và nguồn T21 | Copy link tin thật có nguồn chia-se; nguồn hợp lệ lưu theo phiên, chưa gắn hồ sơ vì chưa có T24. Không JS/lỗi clipboard có ô link để copy thủ công | APP_URL HTTPS đúng, build cả JS/CSS; session cookie hoạt động theo cấu hình thực. T24 đọc ApplicationSource::current khi lưu, không dùng nguồn POST để ghi đè | Copy rồi dán đúng link trên điện thoại/trình duyệt thực; lỗi clipboard không báo thành công giả. Nguồn từ link giữ qua chuyển trang và slug redirect, không đổi canonical/nội dung. Không coi source là định danh, không nhập PII vào nhãn |
| Chi tiết T18 và công ty T19 | Slug-id/301, closed tối thiểu, paused/expired/closed noindex; đã có link và trang công ty, chưa có form/POST. Giới thiệu là văn bản, không lấy dữ liệu nội bộ | Build CSS. T22–T24 nối form/POST và dùng canReceiveApplications trên tin đọc mới; T43 thêm cờ gỡ | Closed không có mô tả/lương; thu hồi xác minh làm trang công ty và tin trả 404 lần truy cập tiếp; link kênh mở tab mới an toàn. T24 test POST paused/expired/closed bị từ chối |
| SEO/OG/sitemap T20 | Meta và ảnh PNG thật đã có; sitemap XML động chỉ tin còn nhận, chia 1.000 URL/file. Google test mã giả nhận 1 JobPosting hợp lệ, thiếu baseSalary/postalCode tùy chọn. JobPosting mặc định tắt; localhost không kiểm chứng preview Zalo | Đặt APP_URL HTTPS đúng, triển khai public/images và robots động (xóa robots.txt tĩnh cũ khỏi gói phát hành). Chỉ bật SEO_JOB_POSTING_ENABLED sau khi T22–T24 nhận hồ sơ thật; config:cache lại. Không đoán kỳ lương/mã bưu chính để xóa cảnh báo | Canonical/OG/sitemap không có localhost, Google Rich Results thử URL thật sau bật; dán link tin vào Zalo để xem tiêu đề/lương/địa điểm/ảnh và mở đúng tin. Tin paused/expired/closed không JobPosting/sitemap. Proxy/CDN không giữ sitemap cũ, ảnh trả image/png và crawler truy cập được. Chưa xác minh production/Zalo |
| Bộ lọc/tìm kiếm T16/T17 | Bộ lọc GET và q chạy thật trên DB; bỏ dấu dùng unaccent, GIN dùng pg_trgm và cột chuẩn hóa do trigger duy trì | DB UTF-8, module có sẵn, role migration có quyền CREATE trên database hoặc DBA cài extension vào public trước. Chạy migration trước mã mới; thử backfill/tạo index trên staging theo dung lượng thực, build CSS. Nếu đổi quy tắc normalization phải backfill lại | `ke toan` ra “kế toán”, `Nguyen` ra “Nguyễn” trong dữ liệu published hợp lệ; sửa tên/tiêu đề vẫn tìm được mới. Link lưu, phân trang và Back giữ bộ lọc/từ khóa. Kiểm tra chuỗi dài trả 422, không 500; kiểm tra query plan/tải trên dữ liệu thật, không coi test index nhỏ là benchmark |
| Trang công khai T14/T15 | `/` và `/viec-lam` đã dùng dữ liệu/điều kiện thật; ảnh kiểm tra có tin giả lập đã được dọn. CSS build trong `public/build` không được Git theo dõi | Khi triển khai/cập nhật: `npm ci`, `npm run build`, đưa `public/build` vào gói phát hành; không cần Vite dev server. Kiểm tra tin thật đã duyệt/published, còn hạn và công ty xác minh; không seed tin giả vào production | Trang chủ/danh sách có CSS, không lỗi asset/CSP; kiểm tra 360 px, đổi trang không trùng với dữ liệu cố định; tin paused, bị từ chối hoặc vừa hết hạn không còn trong danh sách. Nếu chưa có tin hợp lệ thì hiện trạng thái trống, không phải lỗi gửi dữ liệu |
| Duyệt tin và thông báo T13 | Đã có hàng pending cho admin, duyệt/từ chối, lịch sử quyết định và thông báo database cho nhân viên phụ trách. Thông báo lưu thật, không dùng email/queue; polling 30 giây | Chạy migration T13 trước khi phục vụ mã mới; kiểm tra phân công staff và quyền admin thực tế. Không cấu hình SMTP/worker để sửa chuông thông báo. Nếu cần email kết quả duyệt, phải bổ sung và kiểm tra riêng | Tài khoản staff không mở được `/app/duyet-tin`; admin duyệt/từ chối được; staff đang phụ trách nhận chuông, mở đúng tin và thấy lý do. Thu hồi phân công thì link bị chặn; kiểm tra lỗi và thao tác lặp trên môi trường triển khai |
| Địa chỉ làm việc | Tỉnh chọn từ danh mục 34 tỉnh; xã/phường/đặc khu và địa chỉ chi tiết hiện nhập văn bản, chưa đối chiếu danh mục mã xã. Tin cũ giữ thiếu địa chỉ, không tự điền | Xác minh địa chỉ làm việc thực tế, tên đơn vị hành chính mới và danh mục tỉnh tại ngày triển khai. Bổ sung địa chỉ các tin cũ qua bản nháp. Nếu bổ sung bộ chọn xã/phường sau này, phải có nguồn chính thức, phiên bản và cách cập nhật, không nhập bộ dữ liệu chưa kiểm chứng | Thử tạo/sửa/xem trước và nhân bản tin; kiểm tra đủ số nhà/đường hoặc thôn, xã/phường/đặc khu và tỉnh. T18 phải hiển thị cùng địa chỉ đầy đủ cho ứng viên; kiểm tra trên thiết bị khác |
| Email lời mời/reset mật khẩu (T03, T09) | `MAIL_MAILER=log`: chỉ ghi nội dung email vào log, không gửi tới hộp thư. Tạo tài khoản thành công không có nghĩa người nhận đã nhận mail | Cấu hình SMTP/dịch vụ gửi thật, địa chỉ From và xác minh miền gửi theo yêu cầu nhà cung cấp. Không dùng `log`, `array` hoặc failover sang `log` làm bằng chứng gửi thành công | Người nhận nhận được email thật; link đặt mật khẩu dùng được một lần và hết hạn sau 24 giờ. Thử cả tình huống SMTP lỗi và gửi lại |
| URL trong email và link nội bộ | `APP_URL` local là localhost. Người nhận ở máy khác không truy cập được; bộ quét T12 dùng hostname này để phân biệt link nội bộ | Đặt URL HTTPS chính thức; kiểm tra URL Laravel thực sự sinh ra dưới cấu hình web server/proxy | Mở email và link từ thiết bị/mạng khác; không có localhost/127.0.0.1. Link nội bộ qua T12, link ngoài vẫn pending |
| Tài khoản và dữ liệu mẫu | Seeder local/testing tạo ba tài khoản mẫu; dữ liệu demo đã được người dùng nhập để thử. Seeder production không tạo mẫu nhưng cũng không tự xóa tài khoản đã có nếu sao chép DB demo | Dùng database production riêng, tạo admin thật với mật khẩu riêng và 2FA. Không mang tài khoản/mật khẩu/bí mật 2FA mẫu hoặc dữ liệu thử vào production | Đăng nhập được admin thật, mã khôi phục hoạt động một lần; không có tài khoản mẫu hoặc dữ liệu thử còn quyền truy cập |
| Bí mật và thư mục local | `.env`, `.tools/`, `.runtime/` là dữ liệu local bị Git bỏ qua; có thể chứa khóa, log và ghi chú đăng nhập demo | Không sao chép các thư mục/tệp này trong gói phát hành. Cấp secret production riêng, giới hạn người đọc; sao lưu APP_KEY của môi trường thật | Không tải được secret/log qua HTTP. Có quy trình giữ APP_KEY; không sinh lại tùy tiện khi đã có dữ liệu 2FA mã hóa |
| Cách chạy web server | `php artisan serve`, PostgreSQL local cổng 55432 và PHP portable phục vụ thử nghiệm trên máy hiện tại | Thiết lập dịch vụ web/database trên máy chủ; document root trỏ vào `public/`, cấu hình HTTPS, `APP_ENV=production`, `APP_DEBUG=false`, database riêng | Truy cập được tên miền thật qua HTTPS, `/up` hoạt động, trang lỗi không lộ stack trace; dịch vụ tự chạy lại sau khởi động máy |
| Cookie, HTTPS và CSP | Chạy HTTP local; CSP Filament đã có ngoại lệ nonce + eval chỉ `/app` | Kiểm tra HTTPS/proxy, cookie Secure/HttpOnly/SameSite và nonce trên môi trường triển khai. Giữ CSP công khai/đăng nhập không eval; không bật inline script để chữa lỗi giao diện | Đăng nhập/2FA và thao tác qua nhiều yêu cầu không mất phiên; kiểm tra header và console thực tế. Test CSP phải được sửa cùng mọi thay đổi policy |
| Queue | Cấu hình database queue dùng bảng `queue_jobs`; chưa có thiết lập worker chạy thường trực trên máy chủ | Khi chức năng dùng queue được đưa lên, cấu hình worker dưới trình quản lý tiến trình, theo dõi job lỗi và khởi động lại worker khi triển khai mã mới | Job thực sự được xử lý, lỗi được phát hiện và retry không tạo tác dụng phụ trùng. Lời mời T09 hiện gửi đồng bộ sau commit, nên bật worker không sửa được việc `MAIL_MAILER=log` |
| Scheduler và lưu trữ | Chưa có lịch nghiệp vụ T42 hoặc luồng xử lý CV hoàn chỉnh. Disk local mặc định trỏ vào `storage/app/private` và có `serve=true` | Khi đến task file/lịch: thiết lập lịch chạy, disk CV riêng tư và kiểm tra mọi đường truy cập đi qua policy/audit. Không coi tên thư mục private hoặc URL ký là đủ bảo vệ | Thử truy cập file trực tiếp/ký URL/đổi ID/hết quyền đều bị chặn đúng. T33 gắn `csp.private-file`; T42 chạy thật và chạy lặp an toàn |

## Kiểm tra riêng email trước khi mở tính năng mời tài khoản

- [ ] Cấu hình thực tế đã nạp đúng mailer/host/port/From; không chỉ sửa `.env` mà quên cập nhật cache cấu hình hoặc tiến trình đang chạy.
- [ ] Gửi lời mời đến hộp thư thử do người kiểm tra kiểm soát, xác nhận email đến hộp thư và kiểm tra cả thư rác; kết quả `Notification::fake()` chỉ chứng minh mã có yêu cầu gửi, không chứng minh giao hàng thật.
- [ ] Link trỏ đúng tên miền HTTPS, mở được trên thiết bị khác, đặt được mật khẩu; không gửi mật khẩu qua email.
- [ ] Gửi lại lời mời tạo link mới; link trước đó không còn dùng được. Kiểm tra dùng lại link, hết 24 giờ và tài khoản bị khóa.
- [ ] Mô phỏng SMTP lỗi: thông báo đúng trạng thái, không báo đã giao đến hộp thư; tài khoản đã tạo sau commit vẫn có thể gửi lại lời mời mà không tạo tài khoản trùng. Đây là trường hợp cần xác minh/xử lý trước mở thật, chưa coi là đã đạt chỉ dựa trên luồng thành công hiện tại.
- [ ] Email reset/lời mời và liên kết có token không bị ghi vào log production hoặc đưa ra trang công khai; kiểm tra cấu hình transport và logging thực tế.

## Chức năng chưa xây không phải là cấu hình demo

Không thể chỉ đổi `.env` để biến các phần sau thành chức năng hoàn chỉnh:

- T13 đã có duyệt/từ chối và thông báo trong hệ thống; chưa có email kết quả duyệt. Nút Gửi đăng đã nối bộ quét T12. Vẫn cần kiểm tra production theo bảng trên, không đồng nhất test local với vận hành thật.
- T14–T22 đã có trang chủ, danh sách/bộ lọc/tìm kiếm, chi tiết, công ty, meta/OG/ảnh, sitemap, copy link/ghi nguồn và schema hồ sơ/file. JobPosting có bộ tạo đã kiểm tra nhưng mặc định chưa bật do thiếu luồng ứng tuyển T23–T24; Zalo preview chưa kiểm tra bằng tên miền thật. Chưa có form/POST ứng tuyển; không coi schema T22 là luồng nhận hồ sơ đã hoàn tất.
- T22 trở đi: nhận hồ sơ/CV, đồng ý xử lý dữ liệu, captcha, kiểm tra file, quét virus/chuyển đổi xem trước và thông báo. Phải hoàn tất các task liên quan trước nhận hồ sơ thật.
- T29–T39: quyền xem hồ sơ, chính sách trả dữ liệu theo quyền, audit, đơn hàng/cấp quyền. Không được vận hành dữ liệu ứng viên thật khi các hàng rào này chưa đủ.
- T40–T42 và T46: gói đẩy tin, lịch hết hạn/paused và xóa PII/file sau 6 tháng, công cụ admin xóa hợp lệ. Chỉ cấu hình cron không tự tạo các chức năng chưa viết.
- T47: trang tổng quan nhà tuyển dụng. T48: rà soát cuối và hướng dẫn vận hành; phải dùng cả môi trường gần production, không chỉ máy local hoặc CI.

Thanh toán chuyển khoản do admin xác nhận thủ công và chia sẻ link Zalo không qua API là **phạm vi thật đã chốt cho giai đoạn đầu**, không phải phần demo cần tự đổi sang thanh toán tự động, API Zalo, JWT/Sanctum hoặc OTP ứng viên.

## Điều kiện xác nhận sẵn sàng triển khai

T38: migration000023 trước mã; thêm ACCESS_DURATION_DAYS cho đơn mới, min/max mặc định1/366. Không backfill số ngày cũ. Migration chỉ dẫn xuất bankkey từ snapshot/ref đã có, không đổi tài chính gốc; giao dịch lịch sử trùng thì dừng để đối chiếu. Rà soát paid legacy thiếu snapshot/ref hoặc thiếu grant trước vận hành, không gán config hiện tại vào lịch sử. Giữ tên bank/account nhất quán. Hai tiến trình test chứng minh khóa/unique, không chứng minh nhận tiền. Admin đối chiếu tài khoản/số tiền/mã thật. Lỗi audit rollback, giám sát503; thử nhiều admin/ngàyVN/nửa đêm/mất roleadmin/thiết bị thật. Chưa email, T38B hủy/thay thế, T39 gia hạn/thu hồi. PDF production T23 giữ tắt.

T37: migration000022 trước mã; điền ACCESS_PRICE_VND nguyên dương và ACCESS_BANK_NAME/ACCOUNT/HOLDER thật, kiểm tra config cache; mặc định trống và chặn tạo đơn (không phải lỗi cần bỏ qua). Test chỉ dùng ngân hàng/giá giả trong DB testing, chưa chứng minh nhận tiền. Đơn đã tạo giữ snapshot khi đổi cấu hình; đối chiếu/giải quyết đơn cũ khi ngân hàng thay đổi là việc vận hành, không tự sửa đơn hoặc mặc định tiền đã vào. Pending legacy job_id null cần đối chiếu, không tự ghép. T38 mới paid/cấp quyền/thời hạn; trước đó chưa cho người dùng chuyển tiền thật chỉ dựa vào việc có nút T37. Kiểm chứng hai tài khoản cùng công ty, công ty khác, request đồng thời và dữ liệu qua HTML/Livewire; nghiệm thu chuyển khoản thật và audit workflow ở T38/T48.

T36: chạy migration000021 trước mã, dùng chung PostgreSQL/session driver giữa các instance; thông báo employer cần đăng nhập lại một lần. Kiểm tra bằng ba hồ sơ trình duyệt độc lập: phiên đăng nhập cũ nhất mất hiệu lực ở request kế tiếp (cả Livewire/file), hai phiên còn lại hoạt động; thử cookie ghi nhớ cũ không phục hồi phiên. Admin/staff không giới hạn. Test HTTP database session đã có; kiểm chứng đa máy/đa instance thực tế và dọn registry cũ chờ T42/T48, chưa coi là hoàn tất production.

T31: deploy migration000018 tạo function application_summary_name trên PostgreSQL18 UTF-8 trước mã UI/query. Cần quyền tạo function, không thêm extension/Composer. Thử tài khoản hai công ty, mất membership/role khi tab đang mở; kiểm tra cả Livewire JSON, không chỉ DOM. Search/query chỉ dùng tên đã che liên hệ, dữ liệu gốc không đổi. Kiểm chứng collation Unicode và benchmark trên dữ liệu thật; theo dõi mẫu né hoặc false positive, bổ sung regression, không tắt che tên để chữa demo. UI hiện chưa có chi tiết/file/mua quyền (task sau).

T28 bổ sung queue application-mail riêng, local vẫn MAIL_MAILER=log, không chứng minh nhận thư. Cần worker `queue:work database --queue=application-mail --timeout=60`, SMTP thật/MAIL_TIMEOUT10s và giám sát failed jobs + receipts uncertain/sending bỏ dở. Command `application-summaries:dispatch` phục hồi từ counter, chưa tự có lịch. Lô SMTP chưa rõ kết quả không tự gửi lại; kiểm tra với nhà cung cấp trước xử lý tay. Kiểm tra gửi thật tới hộp thư thử do mình kiểm soát, số gộp và giới hạn một giờ trước mở production.

T27 đã có worker database/candidate-files, admin metadata/retry và readiness; chưa có worker thường trực trên máy chủ. Build image LibreOffice/ClamAV, chuẩn bị FreshClam definitions chính thức (daily tối đa72h), cấu hình FILE_PROCESSOR_IMAGE ID cố định/rootless, DB_QUEUE_RETRY_AFTER=300, kiểm chứng mạng/cgroup/lock trên server, giám sát queue và updater. Xem [hướng dẫn T48](pdf-inspector-t48.md). CI fake AV không chứng minh definitions production hoạt động; local đã quét thật dữ liệu tổng hợp nhưng chưa đại diện máy chủ.

Không coi thông báo “tải về để xem” là route tải đã có: T33 mới tạo route có policy/audit/CSP. PDF production vẫn tắt. Migration T27 giữ bytes file cũ nhưng đánh error/verification_required nếu thiếu bằng chứng quét; cần admin xử lý theo kế hoạch trước dùng thật. T26 chỉ dọn root upload/PDF staging/processor staging riêng, mặc định dry-run và chưa bật scheduler.

- [ ] Các task cần cho đợt phát hành đã hoàn tất và PR được xem lại/merge theo đúng thứ tự; không tự coi các nhánh đang mở là bản production.
- [ ] `composer test`, `composer lint` và CI xanh trên đúng commit phát hành; build asset cần thiết và kiểm tra trình duyệt trên bản triển khai.
- [ ] Từng hàng áp dụng ở bảng trên có bằng chứng kiểm tra môi trường thật, người xác nhận và ngày kiểm tra. Nếu chưa áp dụng phải ghi rõ lý do/tính năng nào chưa mở.
- [ ] SMTP, URL, đăng nhập/2FA, mất phiên, dữ liệu theo công ty, các thao tác thật và luồng lỗi đã được thử từ thiết bị người dùng.
- [ ] Có sao lưu database/file và thử khôi phục; có cách theo dõi lỗi, queue/scheduler nếu đã dùng; có kế hoạch quay lại bản trước mà không mất dữ liệu.
- [ ] Không chạy `migrate:fresh`, test hoặc seed dữ liệu mẫu vào database production. Chỉ chạy migration phù hợp của bản phát hành theo kế hoạch đã kiểm tra và có sao lưu.

## Mẫu cập nhật khi làm task tiếp theo

Nếu task dùng giả lập, mailer log, dữ liệu mẫu, đường dẫn local hoặc phụ thuộc dịch vụ chưa cấu hình, bổ sung một hàng gồm:

`Task/phần → đang mô phỏng gì → ảnh hưởng khi chạy thật → việc phải làm → cách kiểm tra → trạng thái → người/ngày xác nhận`.

Đóng task mã nguồn không tự đánh dấu các ô kiểm tra production. Tài liệu này chưa thay thế việc cấu hình SMTP hoặc triển khai máy chủ; yêu cầu hiện tại chỉ ghi chú và theo dõi, không đổi cấu hình đang chạy.


## T39 — triển khai quản lý vòng đời quyền

Chạy migration000024 trước mã mới, không đổi migration đã chạy; không backfill parent chuỗi cũ. Không rollback xóa lịch sử renewal/revocation: migration sẽ dừng nếu có dữ liệu mới. Dùng backup/quy trình đối chiếu trước mọi rollback. T39 không yêu cầu thư viện hay biến môi trường mới, dùng cấu hình ACCESS_* đã có. Không thêm giá/số ngày/ngân hàng giả vào production.

Chỉ admin active + 2FA có giao diện `/app/quyen-xem-ho-so`; CSRF cho POST, kiểm role lại trong transaction. Trước thu hồi xem danh sách active/future của tin và chọn lý do. Có409 do tập quyền đổi thì xem lại; audit lỗi503 thì không hoàn tất. Giữ paid orders; hoàn tiền xử lý bên ngoài hệ thống, không có nút tự hoàn. Gia hạn tạo đơn mới qua đối chiếu T38; pending không tự chuyển loại sau thu hồi, hủy/thay thế thuộc T38B. Không tự bật production PDF hay job cleanup từ task này.


## T40 — triển khai gói đẩy tin

Chạy migration000025 trước mã mới; FK/check/unique không được bỏ qua. Không sửa migration cũ, không backfill đoán gói cho đơn job_boost legacy, không rollback catalog hoặc lịch sử mới (down sẽ dừng). Không thêm gói Composer/npm.

Admin phải nhập catalog và ngân hàng thật, chưa có gói/thiếu ngân hàng thì chưa chạy bán bank transfer. Khoảng kỹ thuật days1–366, priority1–1.000.000, giá nguyên VND dương. Gift/trial0đ đi đơn có reason, chỉ admin xác nhận. Staff chỉ tạo yêu cầu thuộc công ty đang phụ trách, không xác nhận tiền, không sửa catalog hoặc tự nhận boost.

Đối chiếu tiền thủ công vẫn do người vận hành; test không chứng minh đã nhận chuyển khoản. Mã giao dịch unique dùng chung với T38. Nếu đơn còn pending nhưng tin hết đủ hạn lúc confirm, dừng và đối chiếu, không tự kéo hạn/cắt ngày hoặc hủy/thay; T38B sẽ quyết việc thay thế. Không hoàn tiền/email/API. Ngừng bán plan không xóa snapshot cũ.

T40 tạo gói/đơn; T41 đã nối public list/nhãn Nổi bật bằng effective MAXpriority. Khi tin paused, gói vẫn chạy, không bù ngày hoặc thay thứ tự khi tiếp tục. PDF production và các cấu hình demo trước đó giữ nguyên; không bật tự động từ T40.


## T41 — triển khai thứ tự nổi bật

Không migration, thư viện hoặc cấu hình giá/ngân hàng mới. Cần schema T40 (000025); deploy code rồi config:clear và npm run build để có CSS nhãn. Không tạo boost/đơn/demo giá thật tự động khi triển khai.

/viec-lam và trang công ty phải được phục vụ với Cache-Control no-store; không cấu hình CDN/reverse proxy bỏ qua header này hoặc cache nguyên trang giữ boost đã hết. Thứ tự và nhãn dựa vào JobBoost::effective tại request: [starts,ends), đơn paid, MAXpriority snapshot. Không cần scheduler để hạ tin hết gói. Paused/resume không bù ngày. Không sửa CSP, file viewer, xác thực hoặc quyền xem hồ sơ. Kiểm tra điện thoại thật và cấu hình máy chủ cuối cùng vẫn thuộc T48.

## T46 — điều kiện trước khi mở xóa pháp lý production

Migration mới000029, không migrate:fresh/rollback mất journal. Cờ `LEGAL_DELETION_PRODUCTION_ENABLED=false` mặc định; không bật theo test hoặc cờ T42. Kiểm queue database cùng connection, cache lock/kho/lease chung web-worker, worker legal-deletions/scheduler mỗi phút, quyền kho và cảnh báo admin. Windows local không chứng minh timeout pcntl Linux; kiểm worker có giám sát trên deployment.

T48 phải thực thi backup DB/file hết hạn30–35ngày gồm mọi snapshot/bản sao, mã hóa/giới hạn truy cập. Sau restore giữ offline, dùng audit/sổ chỉ ULID+ngày mới hơn backup và phiếu ngoài để thực hiện lại T46/retention T42 trước mở lại; xác minh không còn rows/file/metadata. Lần xóa sau backup cuối có thể phải làm lại từ phiếu nếu mất nguồn audit mới hơn. T46 chưa có sổ độc lập hoặc lệnh replay tự động, chưa cấu hình hay diễn tập restore. Chính sách công khai đã ghi tối đa35ngày backup, cần thực thi trước phát hành. Xem [vận hành T46](van-hanh-t46.md).
# Bản Docker demo local không thay thế checklist production

Ngày04/12/2026: người dùng chốt demo Docker trước, tự triển khai thật sau. [Hướng dẫn demo](demo-docker.md) dùng Mailpit, ngân hàng/khóa captcha mẫu, HTTP loopback và daemon riêng privileged được duyệt chỉ local. Không deploy nguyên Compose này lên VPS. Chưa đánh dấu T48 production hoàn tất hoặc tự bật bất kỳ cờ xóa/PDF production nào.

Đã kiểm restore DB đầy đủ vào database mới và file vào thư mục thử, so dữ liệu/hash; bản restore không được phục vụ. Đây chưa có lưu trữ backup lâu dài, mã hóa/quyền truy cập, lịch hết hạn30–35ngày hoặc sổ/lệnh replay xóa T46. Trước mở production cần hoàn thiện và diễn tập chu trình đó, kể cả xóa phát sinh sau backup cuối; chỉ mở sau khi xác minh lại dữ liệu bị yêu cầu xóa không còn. Hộp thư Mailpit không chứng minh SMTP ngoài hoạt động; responsive viewport không thay kiểm điện thoại thật/mạng chậm.
