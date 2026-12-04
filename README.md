# Viz Ecom

T24B: form quản lý bản nháp có “Bắt buộc CV” theo từng tin; mặc định tắt cho tin cũ và mới. Chạy migration000030 khi cập nhật (Docker start tự chạy). Server kiểm lại cờ trước lưu; portfolio không thay CV. [Báo cáo và cách kiểm tra](docs/bao-cao-t24b.md).

## Chạy demo bằng Docker

Mở Docker Desktop ở chế độ Linux containers rồi chạy PowerShell tại thư mục repo:

```powershell
.\scripts\demo.ps1 start
```

Website: <http://localhost:8080>; hộp thư thử: <http://localhost:8025>. Script in tài khoản và mật khẩu demo ban đầu; admin/nhân viên vẫn thiết lập Authenticator. Dữ liệu Docker tách khỏi PostgreSQL Windows và được giữ khi dừng/khởi động lại. Không cần cài PHP/Node/PostgreSQL trên host.

Clone lại trên cùng máy đang có demo: sao chép **nguyên `.env.docker` từ thư mục cũ** trước khi start vì project dùng lại volume. Script sẽ chặn sinh khóa mới khi phát hiện volume cũ; không xóa volume để chữa lỗi mật khẩu. Xem [cách chuyển cấu hình giữa hai thư mục](docs/demo-docker.md).

Admin Docker có thể opt-in `DEMO_ADMIN_PASSWORD_ONLY=true` theo yêu cầu của chủ hệ thống để đăng nhập không 2FA. Mặc định tắt; chỉ admin mẫu active trong local/demo, không áp dụng staff/admin khác/production hoặc fresh MFA của thao tác nhạy cảm. [Cách áp dụng](docs/demo-docker.md).

Xem [hướng dẫn Docker từng bước](docs/demo-docker.md), [kết quả kiểm tra và giới hạn](docs/bao-cao-t48-demo.md), [các phần còn lại](docs/hoan-thien-website.md). Docker dùng Mailpit giữ thư local và khóa Turnstile thử nghiệm; không gửi email ra ngoài. Ngoại lệ lặp đúng dummy token chỉ cho local Docker/action ứng tuyển, vẫn xác minh server từng lần và token form một lần. Daemon riêng privileged chỉ được duyệt cho demo local; không dùng bộ này trên VPS.

Các mục theo task bên dưới ghi lịch sử triển khai; trạng thái tổng hợp hiện tại và điều kiện production nằm trong các tài liệu trên. Với Docker, email dùng SMTP tới Mailpit thay cho mailer log của cách chạy local cũ.

## T42 — chạy bảo trì và xem dry-run

Nhánh `codex/t42-nightly-maintenance` (PR draft, chưa merge main). Chạy `php artisan migrate` để thêm migration000026 rồi `php artisan config:clear`. Không migrate:fresh DB đang dùng. Xem thử bằng `php artisan maintenance:run`, `php artisan applications:purge-expired --limit=50` và `php artisan logs:purge-expired --limit=50`: mặc định chỉ thống kê, không xóa/gửi mail.

Lịch 02:00 giờ Việt Nam đổi tin published/paused quá hạn sang expired, ghi mốc quyền hết hạn, nhắc quyền cuối trước 3 ngày, dọn phiên/rate-limit đã hết. Chạy scheduler và queue application-mail theo [hướng dẫn T42](docs/van-hanh-t42.md). Email log vẫn chỉ demo. Hạn lưu hồ sơ 6 tháng lịch chặn ngay ở policy, kể cả khi quyền mua còn hạn; xóa file/thống kê có journal và chống lặp. Nhật ký/cảnh báo giữ 12 tháng cấu hình được.

Xóa production mặc định tắt. Chủ hệ thống phải xem dry-run đầu tiên rồi báo duyệt trước bật MAINTENANCE_PRODUCTION_DELETE_ENABLED và các cờ lịch tương ứng; lần xóa thật đầu tối đa 50 hồ sơ. T42 không bật cờ hoặc xóa dữ liệu demo hiện có. Xem [vận hành, giới hạn và lỗi cần xem tay](docs/van-hanh-t42.md).

Website tuyển dụng theo thiết kế trong [docs/thiet-ke.md](docs/thiet-ke.md). Các task được triển khai tuần tự trên từng nhánh và PR. Trang chủ tiếng Việt tại `/` có đầu trang, chân trang và bố cục ưu tiên điện thoại (T14). Danh sách tại `/viec-lam` chỉ hiển thị tin published còn hạn, 12 tin/trang, thứ tự ngày đăng mới trước rồi ID giảm dần (T15). Từ T03, đăng nhập bằng phiên Laravel Fortify tại `/login`; `/app/login` chuyển về đó. Filament phục vụ giao diện quản trị tại `/app`.

**Trước khi chạy thực tế:** xem [checklist chuyển từ demo sang production](docs/trien-khai-thuc-te.md). Email local hiện chỉ ghi log; tài khoản mẫu, URL localhost và các chức năng chưa triển khai không được coi là đã sẵn sàng chạy thật. Mỗi task có phần giả lập hoặc cấu hình chỉ dùng local cần cập nhật checklist này, kèm cách kiểm tra trên môi trường thật.

## Trang công ty và SEO (T19–T20)

Tên công ty trên trang tin dẫn tới `/cong-ty/{id}`: giới thiệu, ngành hàng/sản phẩm, kênh bán hàng/video và tin còn nhận hồ sơ. Chỉ công ty đã xác minh/chưa xóa có trang công khai; link ngoài mở tab mới an toàn.

Meta/canonical/Open Graph có sẵn trong HTML, ảnh thương hiệu tại `/images/social-card.png` (1200×630); PNG đã commit nên Linux/CI không cần công cụ sinh ảnh. Nếu đổi thiết kế, có thể tái tạo trên Windows bằng `scripts/generate-social-card.ps1`. `/sitemap.xml` là index, chia tối đa 1.000 URL/file; robots.txt động dẫn tới đó. Tin trong sitemap chỉ published còn hạn của công ty đã xác minh. Đặt `APP_URL` đúng tên miền HTTPS chính thức; URL SEO lấy từ cấu hình.

**JobPosting mặc định tắt** (`SEO_JOB_POSTING_ENABLED=false`): form/luồng ứng tuyển T22–T24 chưa có. Chỉ bật sau khi nhận hồ sơ hoạt động thật, rồi cập nhật cache cấu hình. Kể cả bật, chỉ tin qua `canReceiveApplications()` và có địa chỉ đầy đủ mới xuất JSON-LD; không xuất ở danh sách/công ty hoặc tin không nhận. JSON thoát ký tự và có nonce CSP, không nới script-src. Không đoán kỳ tính lương/mã bưu chính: `baseSalary`/`postalCode` tùy chọn được bỏ qua.

Google Rich Results đã kiểm tra mã mẫu: 1 JobPosting hợp lệ, 2 cảnh báo tùy chọn trên. Chưa chứng minh Google crawl/index tên miền thật hoặc Zalo tải preview từ localhost. Kiểm tra HTTPS, ảnh/OG trên thiết bị khác và dán link vào Zalo nằm trong [checklist triển khai](docs/trien-khai-thuc-te.md), xem [báo cáo T20](docs/bao-cao-t20.md). Không cần API Zalo.

## Chia sẻ và nguồn ứng tuyển (T21)

Tin còn nhận hồ sơ có nút sao chép link kèm `nguon=chia-se`; không có JavaScript vẫn copy từ ô link. Có thể đặt nguồn khác khi phát link, ví dụ `?nguon=zalo-nhom_1`. Nguồn chỉ 1–64 ký tự chữ/số không dấu, gạch ngang/gạch dưới, chuẩn hóa chữ thường. Nguồn hợp lệ gần nhất lưu trong phiên; thiếu hoặc sai không ghi đè, không đổi nội dung trang. T24 sẽ đọc nguồn từ phiên khi lưu hồ sơ. Chưa gửi tin tự động hay tích hợp API Zalo.

## Nền database hồ sơ (T22)

Migration T22 thêm `files`, `applications` và khóa ghép bảo đảm hồ sơ thuộc công ty của tin. Mã hồ sơ là ULID; mỗi tin chỉ có một hồ sơ còn hiệu lực cho cùng SĐT chuẩn hóa. Có cờ/thời điểm đồng ý, nguồn, trạng thái và xóa mềm; xóa mềm tin/công ty không làm mất hồ sơ. Đây mới là cấu trúc dữ liệu, chưa có form hoặc dịch vụ lưu file. Chạy `php artisan migrate` khi cập nhật local; không dùng `migrate:fresh` trên DB có dữ liệu cần giữ. T23 trở đi mới xử lý file và T24 mới nhận hồ sơ.

## File CV riêng tư — T23 đang triển khai, chưa hoàn tất

Disk `candidate-files` tách khỏi disk local mặc định, lưu dưới `storage/app/candidate-files`, không symlink, không route trực tiếp. Dịch vụ kiểm tra kích thước thật tối đa 10 MiB, MIME từ nội dung và DOCX package; lưu UUID theo công ty/tin/ULID hồ sơ, hash SHA-256 và metadata chờ quét. Chưa có endpoint upload/download hoặc form T24.

DOCX sạch được nhận sau kiểm tra cấu trúc. DOC cũ/DOCM chưa hỗ trợ; DOCX có VBA/macro, OLE/ActiveX, quan hệ ngoài (kể cả hyperlink/mẫu từ xa), path nguy hiểm, ZIP mã hóa/bomb bị từ chối. Các giới hạn ZIP: tối đa 512 mục, 8 MiB/mục, tổng 32 MiB và tối đa 100:1 với mục trên 64 KiB; XML có giới hạn riêng. Đây không thay thế ClamAV T27.

**Đã triển khai qpdf + JSON v2 trong container cô lập** theo phương án được duyệt, không thêm Composer package. Nhận được object stream; kiểm tra cấu trúc đã mở rộng, từ chối mã hóa (cả mật khẩu rỗng), lỗi/timeout/OOM/output quá lớn. Chặn `JS`, `JavaScript`, `OpenAction`, `AA`, `Launch`, `GoToR`, `GoToE`, `SubmitForm`, `ImportData`, `XFA`, `RichMedia`/3D và các biến thể, `EmbeddedFile`/`EmbeddedFiles`/`Filespec`/`EF`. Giữ nguyên file gốc. File có marker bị chặn dù chỉ là hành động mở trang hoặc đính kèm vô hại; không tự rewrite để bỏ marker.

Mặc định `PDF_INSPECTION_ENABLED=false`; **giữ `PDF_PRODUCTION_ENABLED=false`** khi bộ mẫu/kiểm tra triển khai còn thiếu. Production còn yêu cầu rootless Docker và image ID cố định; thiếu điều kiện thì từ chối. PR T23 vẫn draft, chờ mẫu điện thoại/Canva không đính kèm; T24 chưa làm theo quyết định mới nhất. [Hướng dẫn Windows/Ubuntu, test thật, số đo và yêu cầu T48](docs/pdf-inspector-t48.md). Không tiếp nhận CV thật khi các task nhận hồ sơ, quét, phân quyền/audit/retention chưa hoàn tất. Trên Windows cần ACL phù hợp; CI Linux kiểm tra Unix private mode.

## Yêu cầu

- PHP 8.4 với các extension chuẩn Laravel, `pdo_pgsql`, `pgsql`, `mbstring`, `intl`, `fileinfo`, `curl`, `openssl`, `zip` và XML/DOM.
- Composer 2.
- PostgreSQL 18 đang chạy; có thể dùng PostgreSQL cài riêng hoặc Laragon có PostgreSQL.
- Git, Node.js 22.12+ và npm để build CSS công khai từ T14.

PHP 8.4 được chọn để chạy Pest 5. Phiên bản dependencies cụ thể nằm trong `composer.lock`; dùng `composer install`, không dùng `composer update` khi thiết lập máy mới.

## Chạy trên máy cá nhân

```sh
git clone https://github.com/supernetec01/viz-ecom.git
cd viz-ecom
git switch codex/t38-confirm-access-payments
composer install
npm ci
npm run build
```

Sao chép `.env.example` thành `.env`, `.env.testing.example` thành `.env.testing`. Trên PowerShell:

```powershell
Copy-Item .env.example .env
Copy-Item .env.testing.example .env.testing
```

Trên Linux/macOS dùng `cp` thay cho `Copy-Item`.

Tạo tài khoản database và hai database riêng bằng `psql` với tài khoản quản trị PostgreSQL:

```sql
CREATE ROLE viz_ecom LOGIN;
\password viz_ecom
CREATE DATABASE viz_ecom OWNER viz_ecom;
CREATE DATABASE viz_ecom_test OWNER viz_ecom;
```

Điền mật khẩu vừa đặt vào `DB_PASSWORD` trong cả hai file môi trường. Điều chỉnh `DB_HOST`, `DB_PORT` nếu PostgreSQL không dùng `127.0.0.1:5432`. `.env` dùng `DB_DATABASE=viz_ecom`; `.env.testing` dùng `DB_DATABASE=viz_ecom_test`. Không commit các file môi trường chứa mật khẩu.

```sh
php artisan key:generate
php artisan key:generate --env=testing
php artisan migrate --seed
php artisan serve
```

Mở `http://localhost:8000`; health endpoint là `/up`. `migrate:fresh` xóa toàn bộ bảng trong database đang cấu hình: chỉ dùng trên database phát triển/test.

Mở `http://localhost:8000/viec-lam` để kiểm tra danh sách, lọc T16 và tìm kiếm T17; bấm tiêu đề để mở chi tiết T18. Nếu danh sách trống, tin cần Gửi đăng/duyệt thành published, còn hạn và thuộc công ty đã xác minh. Draft/pending/paused/closed/expired và tin vừa quá hạn không nằm trong danh sách. Link chi tiết paused/expired vẫn 200 có thông báo; closed chỉ thông tin tối thiểu, không mô tả/yêu cầu/quyền lợi/lương. Chưa có form/POST nhận hồ sơ; tên công ty dạng chữ chờ T19 gắn link. Xem báo cáo [T15](docs/bao-cao-t15.md), [T16](docs/bao-cao-t16.md), [T17](docs/bao-cao-t17.md), [T18](docs/bao-cao-t18.md) và [CODEMAP](docs/CODEMAP.md).

T17: nhập `ke toan` để tìm tiêu đề “kế toán”, `Nguyen` để tìm tên công ty “Nguyễn”. Từ khóa tối đa 200 ký tự, tìm cả cụm từ trong tiêu đề hoặc tên công ty; bộ lọc cùng URL được giữ khi phân trang/Back. Khi nâng cấp chạy `php artisan migrate` trước mã mới: migration thêm unaccent/pg_trgm, cột tìm kiếm chuẩn hóa, trigger và GIN index. PostgreSQL cần UTF-8 và module tương ứng; role migration cần CREATE trên database hoặc DBA cài extension trước vào public. Nội dung gốc không bị đổi. Không dùng `migrate:fresh` cho DB đang sử dụng.

Từ T02, seeder tạo ba tài khoản local/testing: `admin@viz-ecom.test`, `staff@viz-ecom.test`, `employer@viz-ecom.test`. Điền `SEED_SAMPLE_PASSWORD` trong `.env` trước lần seed đầu để tự chọn mật khẩu mẫu (khuyến nghị ít nhất 12 ký tự); để trống thì mật khẩu ngẫu nhiên không được in ra log. Seed lại không đổi mật khẩu hoặc tạo trùng tài khoản. Không tạo tài khoản mẫu ở production.

Từ T03, admin/nhân viên phải thiết lập và xác nhận 2FA bằng ứng dụng Authenticator trước khi mở bảng điều khiển. Trang `/bao-mat` yêu cầu xác nhận lại mật khẩu, hiển thị mã QR và mã khôi phục. Nhà tuyển dụng có thể bật 2FA tùy chọn. Lưu mã khôi phục ở nơi an toàn. Link đặt lại mật khẩu dùng một lần, hết hạn 24 giờ. Môi trường thật cần cấu hình SMTP; local mặc định ghi email vào `storage/logs/laravel.log`, chỉ dùng dữ liệu thử. Không công khai log này. Tài nguyên Filament được xuất khi `composer install`. Fortify là phần mềm miễn phí theo giấy phép MIT.

Từ T09, admin/nhân viên mở `/app/cong-ty`, sửa công ty được phân công rồi dùng bảng **Tài khoản công ty** để mời, gửi lại lời mời hoặc khóa/mở khóa tài khoản. Email mời chỉ chứa liên kết đặt mật khẩu dùng một lần trong 24 giờ. Khóa tài khoản thu hồi phiên đăng nhập và liên kết đặt mật khẩu hiện có.

T10 có dữ liệu/model tin tuyển dụng; T11 thêm giao diện tại `/app/tin-tuyen-dung`: tạo/sửa bản nháp, xem trước, nhân bản, tạm dừng/tiếp tục, đóng tin. Chỉ công ty đã được admin xác minh mới tạo được tin. Lương là số nguyên VND, khoảng lương có thể để trống một hoặc cả hai đầu; không âm và tối thiểu không lớn hơn tối đa. Slug được giữ khi sửa tiêu đề và không tái dùng sau xóa mềm. Bảng hàng đợi đổi thành `queue_jobs` bằng migration mới, giữ dữ liệu cũ. Nếu đã đặt `DB_QUEUE_TABLE=jobs` trong môi trường riêng, đổi thành `queue_jobs` khi nâng cấp.

## CSP và ngoại lệ Filament

Người dùng duyệt ngoại lệ ngày 21/11/2026 vì phiên bản Filament hiện tại sinh biểu thức JavaScript chưa tương thích runtime CSP-safe của Livewire. `SecurityHeaders` gọi `Vite::useCspNonce()` của Laravel trước khi render: nonce ngẫu nhiên mới cho mỗi yêu cầu, được Filament/Livewire gắn vào script và khớp header. Không thêm gói Composer và không sửa vendor.

| Phạm vi | Chính sách script |
| --- | --- |
| `/app`, `/app/*`, trừ `/app/login` | `script-src 'self' 'nonce-…' 'unsafe-eval'`, không `unsafe-inline` |
| Trang công khai, đăng nhập, các đường dẫn khác | `script-src 'self' 'nonce-…'`, không `unsafe-eval` hoặc `unsafe-inline` |
| Profile file riêng tư `csp.private-file` | `default-src 'none'; script-src 'none'; …; sandbox`, không eval/inline/nonce, ưu tiên hơn profile `/app` |

`style-src` vẫn cho inline style phục vụ Filament; ngoại lệ này không áp dụng cho script. HTML quản trị không cache (`no-store, private`). Runtime chuẩn được chèn ở hook footer của panel; trang khác vẫn dùng runtime CSP-safe. Endpoint asset Livewire trả build theo version ID (có/không hậu tố `-csp`), nhưng header của asset không được cấp `unsafe-eval`. Cấu hình runtime được phục hồi sau middleware để không rò sang yêu cầu khác.

Điều kiện bỏ ngoại lệ: khi nâng cấp Filament và xác minh tương thích runtime CSP-safe của Livewire, bỏ `unsafe-eval` của panel, chuyển panel về runtime an toàn, sửa `ContentSecurityPolicyTest` cùng lúc rồi kiểm tra đủ thao tác trên trình duyệt. Mỗi lần đổi CSP phải cập nhật các test tương ứng.

T33 trở đi phải gắn middleware `csp.private-file` cho **mọi** endpoint xem/tải CV và portfolio, kể cả endpoint nằm dưới `/app`; kiểm tra lại quyền và audit vẫn bắt buộc. Hiện mới có profile CSP và test header, chưa tạo endpoint CV. Khi có luồng PDF/xem/tải thật phải kiểm tra chức năng với sandbox; mọi điều chỉnh policy phải kèm test và giữ nguyên việc chặn script.

T11 đã được kiểm tra thao tác thật sau sửa CSP: mở menu, tạo/sửa/xem trước/nhân bản và tạm dừng. T12 cung cấp backend `SubmitJob`: kiểm tra quyền, quét tin draft rồi chuyển published nếu sạch hoặc pending nếu cần duyệt. T13 nối nút **Gửi đăng** tại trang xem trước và menu thao tác tin; chọn ngày hết hạn còn hiệu lực khi gửi.

**T13 — Duyệt tin:** admin mở `/app/duyet-tin` để xem các tin pending, xem trước và lý do bị giữ (gồm URL ngoài cụ thể), duyệt đăng hoặc từ chối kèm lý do bắt buộc. Từ chối trả tin về bản nháp để sửa/gửi lại. Nhân viên phụ trách còn hoạt động nhận thông báo ở chuông Filament; mở tin để xem lý do theo quyền hiện tại. Đây là thông báo lưu trong database, không cần SMTP hay queue worker; khác với email lời mời T09 hiện vẫn cần cấu hình gửi thật. Nâng cấp bằng `php artisan migrate`; không dùng `migrate:fresh` với dữ liệu đang sử dụng. Xem [báo cáo T13](docs/bao-cao-t13.md) để kiểm tra theo vai trò.

Địa chỉ làm việc theo từng tin gồm **Tỉnh/Thành phố → Xã/Phường/Đặc khu → Số nhà, đường / thôn, tổ dân phố**. Hai ô sau nhập văn bản theo địa chỉ mới, bắt buộc khi tạo/sửa bản nháp và gửi đăng; chưa có danh mục chọn xã/phường hoặc xác minh địa chỉ tự động. Không yêu cầu quận/huyện. Đổi tỉnh trên form sẽ xóa hai ô để nhập lại. Xem trước hiển thị đủ địa chỉ, nhân bản giữ địa chỉ của tin gốc; địa chỉ trụ sở công ty là dữ liệu riêng.

Nâng cấp bằng `php artisan migrate` (không dùng `migrate:fresh`). Migration mới giữ nguyên tin cũ với hai trường địa chỉ null; xem trước báo thiếu, cần bổ sung trong bản nháp trước lưu/gửi/nhân bản. Tin cũ đã đăng vẫn tạm dừng/đóng/hết hạn được. Trang công khai cho ứng viên ở T18 chưa xây; phải dùng `Job::workplaceAddress()` khi triển khai, tránh chỉ hiển thị tỉnh. Chi tiết và kiểm tra: [báo cáo địa chỉ làm việc](docs/dia-chi-lam-viec.md).

Đặt `APP_URL` đúng URL chuẩn của website để T12 nhận diện link nội bộ. So sánh hostname chính xác, không tự cho phép www hoặc tên miền con khác. Kênh công ty tách riêng không bị quét. Bộ quét dùng chuẩn hóa Unicode, mẫu SĐT/email/từ khóa và tên miền; đây là heuristic, cần bổ sung test nếu phát hiện cách viết né lọc mới. Server không mở các link được quét.

Trang chào mặc định chạy được mà chưa build Vite. Nếu phát triển CSS/JavaScript, cài dependencies và build trước khi chạy:

```sh
npm ci
npm run build
```

## Kiểm tra trước khi tạo pull request

### T24 — thử form ứng tuyển local

Mở một tin đang đăng, còn hạn và thuộc công ty đã xác minh; form ở cuối trang. Họ tên, SĐT và đồng ý xử lý dữ liệu bắt buộc; email, CV và link portfolio tùy chọn. SĐT 0/+84/84 được chuẩn hóa; nộp trùng cùng tin bị chặn. Thành công báo “Đã nhận hồ sơ”; khi lỗi giữ dữ liệu chữ và yêu cầu chọn lại file/xác minh captcha. CV pending ở disk riêng tư, chưa có giao diện đọc hoặc URL xem/tải. File portfolio thuộc T25.

Form dùng **Cloudflare Turnstile**. Local/testing mặc định khóa thử nghiệm chính thức, có ghi demo trên form, vẫn gọi Siteverify ở server; không bỏ qua xác minh. Khóa demo có thể phát cùng token cố định: cơ chế một lần dùng sẽ từ chối token lặp trong 10 phút. Để kiểm tra nhiều lượt thực tế, cấu hình widget phát token thật cho tên miền phát triển thay vì tắt chống replay. Test tự động dùng `Http::fake` và token mẫu riêng. Xem [khóa thử nghiệm](https://developers.cloudflare.com/turnstile/troubleshooting/testing/) và [Siteverify](https://developers.cloudflare.com/turnstile/get-started/server-side-validation/).

Production bắt buộc đặt `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` thật và `APP_URL` đúng hostname HTTPS, `APP_DEBUG=false`; secret chỉ ở môi trường, không trong HTML. Thiếu cấu hình, khóa demo, hostname/action sai, dịch vụ lỗi hoặc timeout 5s đều chặn gửi; không log token. CSP chỉ trang có form thêm `https://challenges.cloudflare.com` cho script/frame, giữ nonce, không script inline/eval. Tham chiếu [CSP Turnstile](https://developers.cloudflare.com/turnstile/reference/content-security-policy/). Chính sách tại `/chinh-sach-du-lieu` nêu dịch vụ này.

**Giữ `PDF_PRODUCTION_ENABLED=false`.** T23 còn thiếu corpus Canva sạch/điện thoại; người dùng cho phép viết tiếp T24–T25 ngày 25/11, không đồng nghĩa T23 hoàn tất hoặc cho mở production PDF. PDF local cũng mặc định tắt; chỉ bật sau chuẩn bị runner theo hướng dẫn T23. DOCX vẫn kiểm tra cấu trúc. Chưa mở nhận hồ sơ thật trước khi hoàn thành AV, quyền xem/audit và lịch xóa dữ liệu ở các task sau. Không tự gửi email báo hồ sơ mới ở T24.

Sau pull chạy `php artisan migrate` và `npm run build`; không `migrate:fresh` trên DB local đang dùng. Kết quả và giới hạn ở [báo cáo T24](docs/bao-cao-t24.md).

```sh
composer validate --strict
composer test
composer lint
```

- `composer test`: Pest chạy trên PostgreSQL thật, bao gồm đăng nhập/2FA, phân quyền công ty, thao tác Filament, lời mời tài khoản, dữ liệu/máy trạng thái tin, quét nội dung và gửi đăng. `ContentScannerTest` chạy độc lập không cần database; `JobSubmissionTest` kiểm tra tích hợp và quyền trên PostgreSQL.
- `composer lint`: Pint kiểm tra định dạng, Larastan phân tích tĩnh ở mức 5. Sửa định dạng bằng `vendor/bin/pint` nếu cần.
- `phpunit.xml` buộc database test là `viz_ecom_test` và bỏ `DB_URL`, tránh vô tình dùng database phát triển. Test migration làm mới database test; không trỏ cấu hình test vào dữ liệu thật.
- GitHub Actions chạy mỗi lần push và mở/cập nhật PR: PostgreSQL 18, PHP 8.4, cài dependencies từ lockfile, migration + seed, Pest, Pint và Larastan.

Đọc [AGENTS.md](AGENTS.md) trước khi làm task. Mỗi task một nhánh và một PR; chờ xem lại trước khi chuyển task kế tiếp.

## T26 — Kiểm tra và dọn file mồ côi

Chạy `php artisan candidate-files:cleanup --json` để **dry-run**. Không cờ thì không xóa; `--force` mới xóa file đủ điều kiện. Chỉ file tối thiểu 24 giờ theo mtime, không còn tham chiếu trong files.path/preview_path và không có lease đang dùng. Giữ file hồ sơ xóa mềm và metadata chưa gắn hồ sơ; metadata đó chỉ liệt kê ID khi dry-run, không bị xóa.

Lệnh chỉ đi trong disk candidate-files và PDF staging riêng; không theo symlink/đường dẫn `..`, không dọn thư mục tạm PHP/hệ thống hoặc dữ liệu hồ sơ. Chốt dừng khi orphan >20% tổng file quét hoặc files rỗng nhưng đĩa >10 file. `--force` không vượt chốt; DB lỗi cũng dừng. Báo cáo chỉ có hash định danh file/mtime và số lượng/lý do, không tên file gốc.

Production mặc định không cho xóa thật (`CANDIDATE_CLEANUP_PRODUCTION_FORCE=false`), lịch tự động tắt (`CANDIDATE_CLEANUP_SCHEDULED=false`). Lần đầu chỉ chạy dry-run trên server thật, người dùng xem kết quả rồi mới bật cấu hình xóa. Chưa gắn lịch ở T26; T42 mới thực hiện. Không bật các cờ chỉ để chữa demo hoặc vượt chốt bất thường. Xem [báo cáo T26](docs/bao-cao-t26.md).

## T25 — Portfolio và giới hạn upload

Form nhận **một link HTTP/HTTPS hoặc một file PDF/JPG/JPEG/PNG**, cũng có thể bỏ trống. Không gửi link và file cùng lúc. Server không tự mở link; file lưu UUID ở disk private, trạng thái pending, chưa có xem/tải. Ảnh kiểm tra MIME/nội dung, kích thước header và cấu trúc PNG CRC/chunk hoặc JPEG marker; giới hạn 16.384 px mỗi chiều, 40 triệu pixel. Đây không phải giải mã toàn bộ pixel hoặc antivirus. PDF dùng lại qpdf T23; production vẫn tắt.

PHP phải đặt `upload_max_filesize=10M`, `post_max_size=24M` (hai file 10 MiB và dữ liệu form), `upload_tmp_dir` riêng ngoài web root và có quyền ghi của user chạy PHP. Kiểm tra file ini thật bằng `php --ini`, đổi cấu hình rồi khởi động lại server/PHP-FPM. Máy local hiện dùng `.tools/php/php.ini`, upload tạm ở `.runtime/php-upload`; đường dẫn này chỉ dành cho máy hiện tại, không sao chép lên server. Nginx dùng `client_max_body_size 24m`; PHP/Laravel vẫn kiểm tra tối đa 10 MiB cho từng file. Cấu hình trang lỗi 413 tương ứng ở Nginx khi triển khai; ứng dụng đã có 413 tiếng Việt nếu request tới PHP. Xác nhận bằng upload thật, không chỉ dựa vào UploadedFile::fake.

Browser local đã gửi PNG tổng hợp đúng 10 MiB qua form và Turnstile demo sau khi sửa giới hạn/thư mục tạm. Chỉ dữ liệu mẫu, không CV thật. Test DB/ảnh/PDF/rollback và giới hạn được ghi tại [báo cáo T25](docs/bao-cao-t25.md). T26 vẫn giữ lệnh dọn mồ côi và test lỗi nhiều tầng; T27 mới quét AV/chuyển đổi, T33 mới xem/tải có policy/audit/CSP.

## T31 — Danh sách hồ sơ nhà tuyển dụng

Chạy `php artisan migrate` trước khi phục vụ mã mới (migration000018 tạo hàm che liên hệ trong tên, không đổi tên gốc). Đăng nhập tài khoản **nhà tuyển dụng** và mở `/app/ho-so` hoặc menu **Hồ Sơ Ứng Tuyển**. Chỉ thấy tên tóm tắt, vị trí và thời gian nộp của các công ty đang liên kết. Admin/staff không dùng trang employer này. Chưa mua vẫn xem tóm tắt; kể cả đã mua, danh sách vẫn không có SĐT/email/file/portfolio/ghi chú.

Tìm theo tên/vị trí, lọc tin và ngày nộp theo giờ Việt Nam; phân trang10/25/50. Chuỗi giống liên hệ trong tên hiện [ẩn liên hệ], phần tên khác giữ lại; tìm kiếm dùng cùng tên đã che, không tìm theo SĐT/email riêng tư. Đây là lọc theo mẫu, có thể có false positive hoặc bỏ sót kiểu mã hóa mới; không thay policy/projection. Chưa có link chi tiết T32, nút mua T37 hoặc route file T33. [Báo cáo T31](docs/bao-cao-t31.md).

## T30 — Policy hồ sơ

T30 chỉ thêm backend kiểm tra quyền, chưa có trang danh sách/chi tiết hoặc route xem/tải. Employer cần quyền đúng tin còn hạn để xem chi tiết/file, nhưng xem summary không cần mua. Admin/staff phụ trách active không cần mua; mọi role vẫn bị chặn file chưa sạch. Thu hồi/hết hạn/mất liên kết được kiểm tra lại ở DB cho mỗi lần gọi, không cần đăng nhập lại. [Báo cáo T30](docs/bao-cao-t30.md).

## T29 — Dữ liệu đơn và quyền

Sau pull chạy `php artisan migrate`. T29 chỉ thêm schema/model/kiểm tra hiệu lực, **chưa có nút thanh toán hoặc cấp quyền**. Mọi quyền gắn đúng một đơn paid, đúng công ty/loại;0đ tặng/dùng thử vẫn cần reason và admin duyệt. Một đơn tối đa một quyền. Thời hạn starts_at<=now<ends_at và status active, revoke/hết hạn có hiệu lực ở lần kiểm tra DB kế tiếp. Đây chưa thay policy xem hồ sơ T30. Không tự nhập SQL cấp quyền để thử giao diện chưa có; xem [báo cáo T29](docs/bao-cao-t29.md).

## T28 — Cảm ơn và email hồ sơ mới

POST thành công chuyển tới `/cam-on-ung-tuyen`, không chứa dữ liệu ứng viên. Email gộp tối đa một lô mỗi tin/người nhận trong một giờ; chỉ công ty, vị trí, số hồ sơ mới và link `/app`. Người nhận được kiểm tra lại ngay lúc worker chạy: employer active thuộc công ty, không admin/staff.

Chạy worker mail ở terminal riêng: `php artisan queue:work database --queue=application-mail --timeout=60`. Không chỉ chạy queue candidate-files. `MAIL_MAILER=log` trên local **không gửi tới hộp thư**. Production cần SMTP thật, MAIL_TIMEOUT10s, giám sát worker/failed jobs và DB_QUEUE_RETRY_AFTER300s. Sau deploy restart worker.

Lỗi mail không làm hỏng việc nộp; counter được giữ trong DB. Nếu enqueue lỗi hoặc cần phục hồi sau khi worker dừng, chạy `php artisan application-summaries:dispatch`; chưa tự gắn lịch T42. Retry lỗi trước SMTP tối đa ba lượt; đã bắt đầu SMTP mà kết quả chưa rõ thì không tự gửi lại lô đó để tránh trùng. Kiểm tra receipts uncertain/sending bị bỏ dở và log mã lỗi; lô sau chỉ tính hồ sơ mới hơn watermark đã thử. Đây là đánh đổi ưu tiên không gửi trùng, có thể mất một thông báo khi SMTP không rõ kết quả. [Báo cáo T28](docs/bao-cao-t28.md).

## Cấu hình worker file T27

Sau pull chạy `php artisan migrate` (không migrate:fresh). Migration đánh dấu file cũ chưa có bằng chứng quét là `error`/`verification_required` để admin xử lý, giữ nguyên bytes. Nộp hồ sơ mới ghi job vào database queue cùng giao dịch, kể cả khi queue mặc định là sync. Chưa chạy worker thì file giữ pending.

```sh
docker build -t viz-ecom-file-processor:local docker/file-processor
docker build -t viz-ecom-qpdf:local docker/pdf-inspector
php artisan queue:work database --queue=candidate-files --timeout=180
```

Docker phải chạy Linux containers. Cần definitions ClamAV chính thức (`main.cvd/cld`, `daily.cvd/cld`) trong `storage/app/clamav-definitions`, hoặc đặt `CLAMAV_DATABASE_DIR` tới thư mục được cập nhật riêng bằng FreshClam. Daily quá 72 giờ, thiếu signatures/image, lỗi công cụ, cô lập hoặc timeout đều từ chối xử lý; không tự coi file sạch. Không commit definitions. Worker không có mạng; tiến trình cập nhật signatures có mạng riêng, không nhận CV. Giữ `DB_QUEUE_RETRY_AFTER=300` hoặc lớn hơn timeout/lock hiện tại. Hướng dẫn Ubuntu và kiểm chứng production ở [T48](docs/pdf-inspector-t48.md).

DOCX tạo PDF bằng LibreOffice có profile tạm riêng, `InitialPage=0` để không sinh OpenAction; không sửa file hậu kỳ. Preview vẫn qua **đúng qpdf T23** và ClamAV. Bất kỳ OpenAction nào vẫn bị chặn, PDF ứng viên không có ngoại lệ. Không thêm Composer package. [Lý do và kiểm tra tương đương](docs/t27-libreoffice-openaction.md).

Admin mở `/app/file-can-xem-tay` hoặc bộ đếm trên dashboard, chỉ có metadata trạng thái. Chạy lại chỉ bước lỗi; file infected không retry. `FileReadiness` là điểm dùng chung cho T30/T33, không thay quyền truy cập. Chưa có route xem/tải; thông báo tải gốc khi preview lỗi chỉ là trạng thái sẵn sàng để task sau tích hợp. Ba lượt thực chạy tối đa, chờ 60s/300s; hết lỗi scan thành error, chỉ lỗi preview giữ clean/failed. [Báo cáo T27](docs/bao-cao-t27.md).

Test trên Windows cần Docker Desktop Linux hoặc WSL/Docker với image trên; đặt `FILE_PROCESSING_TESTS=1` và `PDF_SANDBOX_TESTS=1` rồi `composer test`. CI Ubuntu luôn bật cả hai; AV dùng fake trong test pipeline, LibreOffice/qpdf/sandbox chạy thật. Thử quét thật cần definitions đã cập nhật. PDF production **vẫn tắt** theo chốt T23; preview DOCX production cũng fail closed khi bộ qpdf chưa được mở. Không bật để chữa demo; chưa nhận dữ liệu thật trước khi đủ quyền/audit/retention.

## Viewer và nhật ký truy cập T34–T35

Sau pull, chạy `php artisan migrate --force` rồi `php artisan config:clear` trước khi đăng nhập bằng mã mới. Không dùng `migrate:fresh` với database đang có dữ liệu. Audit đăng nhập bắt buộc ghi thành công; thiếu schema hoặc DB lỗi sẽ trả 503 và không hoàn tất đăng nhập.

Chạy `npm ci` và `npm run build`, deploy cả thư mục `public/build`, gồm worker PDF.js và `build/pdfjs` (CMap, font, giấy phép). PDF.js 6.5.438 được khóa phiên bản, asset tự host. Trang chi tiết có trạng thái file, viewer và nút tải bản gốc khi được phép. Viewer dùng canvas; response file T33 vẫn giữ CSP sandbox. Không bật PDF production T23 để sửa demo.

Các giá trị mặc định có thể thêm vào `.env` khi cần điều chỉnh:

```dotenv
ACCESS_FILE_LIMIT=10
ACCESS_DETAIL_LIMIT=30
ACCESS_WINDOW_SECONDS=60
ACCESS_ALERT_COOLDOWN_SECONDS=900
```

Hạn mức theo tài khoản cho mọi vai trò, không theo IP hay phiên; file inline/download cộng chung. Vượt ngưỡng trả 429 và Retry-After, admin nhận cảnh báo trong chuông và `/app/canh-bao-truy-cap`. Thông báo ghi database đồng bộ, không cần queue worker hoặc SMTP. Không tự khóa tài khoản/thu hồi quyền. Audit chỉ thêm dòng, không nội dung ứng viên; company_id null dành cho sự kiện toàn hệ thống. Chưa tự xóa nhật ký/cảnh báo. Hook cấp/thu hồi sẽ được nối vào workflow T38/T39.

Đối chiếu [báo cáo T34](docs/bao-cao-t34.md), [báo cáo T35](docs/bao-cao-t35.md) và [CODEMAP](docs/CODEMAP.md) trước triển khai thực tế. Kiểm tra điện thoại thật, proxy và tải production vẫn thuộc T48.
## T36: giới hạn phiên nhà tuyển dụng

Nhánh T36: `codex/t36-employer-session-limit`. Chạy migration trước khi phục vụ mã mới (`php artisan migrate`); không dùng migrate:fresh trên DB demo/production. Nhà tuyển dụng hiện có đăng nhập lại một lần. Mỗi tài khoản tối đa hai phiên; đăng nhập thứ ba thu hồi phiên đăng nhập cũ nhất ở yêu cầu kế tiếp, kể cả Livewire/xem/tải file. Admin và nhân viên không chịu giới hạn này. Các tab cùng cookie là một phiên, không phải một phiên mỗi tab.

Thu hồi do vượt giới hạn vô hiệu cookie ghi nhớ cũ toàn tài khoản để không tự phục hồi phiên bị thu hồi; hai phiên còn hiệu lực tiếp tục qua cookie phiên hiện tại. Hết thời gian không hoạt động dùng SESSION_LIFETIME; không lưu JWT hay quyền xem hồ sơ trong session. T42 sẽ bổ sung dọn registry; không tự xóa ở T36. Kiểm tra local bằng ba hồ sơ trình duyệt độc lập; trang ẩn danh của cùng một trình duyệt có thể dùng chung cookie, nên không tính là ba hồ sơ độc lập.

## T37: yêu cầu mở hồ sơ và đơn chuyển khoản chờ xác nhận

Nhánh mới nhất: `codex/t37-access-request-orders`, nối tiếp T36; các PR vẫn draft, chưa merge main. Nhà tuyển dụng mở menu **Mở quyền xem hồ sơ** tại `/app/mo-ho-so` hoặc link ở đầu danh sách hồ sơ. Mỗi dòng là một tin published/paused/expired/closed của công ty mình, kể cả chưa có hồ sơ. Bấm **Yêu cầu mở hồ sơ** gửi POST có CSRF, tạo đơn pending và mở hướng dẫn chuyển khoản. Có quyền còn hạn không tạo thêm; yêu cầu lặp hoặc tài khoản khác cùng công ty dùng lại đơn chờ cùng tin. Không mở quyền chỉ vì tạo đơn; xác nhận/cấp quyền và thời hạn do T38 thực hiện.

Chạy migration000022 trước mã (`php artisan migrate`), không dùng migrate:fresh trên DB cần giữ. Cấu hình bốn biến dưới đây trong `.env`, dùng giá VND nguyên dương và tài khoản nhận do chủ hệ thống quyết định, sau đó `php artisan config:clear` (production tạo lại config cache):

```dotenv
ACCESS_PRICE_VND=
ACCESS_BANK_NAME=
ACCESS_BANK_ACCOUNT=
ACCESS_BANK_HOLDER=
```

**Không có giá hoặc ngân hàng giả mặc định.** Thiếu/sai cấu hình thì báo503 tiếng Việt và không tạo đơn, cả local và production. Dữ liệu ngân hàng và số tiền giả chỉ có trong test tự động. Đơn lưu số tiền, ngân hàng và mã nội dung chuyển khoản tại thời điểm tạo; thay cấu hình không đổi đơn cũ. Đơn chờ cũ chưa có job_id cần admin đối chiếu trước khi tạo đơn mới cùng công ty, không đoán phạm vi. Migration chỉ backfill job_id khi đã có access_grants làm bằng chứng; không mất bản ghi cũ. Rollback dừng nếu còn hướng dẫn thanh toán đã lưu để không làm mất dữ liệu đối chiếu.

T37 chưa có UI xác nhận paid/cấp quyền, gửi tiền, API thanh toán, QR ngân hàng hay email đơn hàng. Xem [báo cáo T37](docs/bao-cao-t37.md); kiểm tra thực tế chuyển khoản, đối chiếu và xử lý cấu hình sai thuộc checklist T38/T48.

## T38: admin xác nhận chuyển khoản và cấp quyền

Nhánh T38: `codex/t38-confirm-access-payments`; PR vẫn draft, chưa merge main. Admin mở **Xác nhận thanh toán** tại `/app/xac-nhan-thanh-toan`, chọn đơn, đối chiếu số tiền/mã giao dịch và chọn ngày giờ kết thúc. Mật khẩu/2FA/cookie giữ nguyên. Staff và employer nhận403, kể cả POST trực tiếp.

Chạy migration000023 trước mã. Bổ sung cấu hình sau; không có số ngày demo mặc định:

```dotenv
ACCESS_DURATION_DAYS=
ACCESS_MIN_DAYS=1
ACCESS_MAX_DAYS=366
```

ACCESS_DURATION_DAYS phải nguyên dương không vượt max, bắt buộc khi tạo đơn mới cùng các cấu hình giá/ngân hàng T37. Server chụp vào duration_days và duration_max_days (giới hạn CHECK DB), bỏ qua số ngày employer gửi. Đổi config không sửa đơn đã tạo. Đơn cũ không backfill, ends_at phải nhập tay, không gợi ý. Giao diện mua T37 giữ nguyên.

starts_at do server lấy. Gợi ý ends_at = lúc xác nhận+Nngày tới23:59:59VN; admin đổi trong min/max và audit gợi ý/đã chọn. Min đủ24h ×số ngày, max gồm hết ngày cuốiVN. Form chưa sửa qua nửa đêm tính lại theo lúc xác nhận; chữ ký trạng thái form chỉ bảo vệ gợi ý, không phải token đăng nhập/quyền truy cập. Gia hạn/thu hồi xem T39 bên dưới; không sửa trực tiếp khoảng quyền đã cấp.

Mã giao dịch bỏ whitespace/viết hoa; partial unique DB khi paid chống trùng cùng bank/account snapshot. Tiền thực nhận phải bằng đơn, bank transfer không nhận0/âm/không phải số. Tiền lệch giữ pending, báo cả hai số tiền và audit; không tự hủy/tạo lại. **T38B** mới làm luồng hủy/thay thế; chưa có ở T38. Gift/trial0đ hiện có cần reason, không cần mã giao dịch. Chưa thêm UI tạo gift/trial, API thanh toán hay email.

Paid+grant+hai audit bắt buộc cùng transaction, lỗi rollback. Bấm lại trả quyền cũ, không đổi ngày/phục hồi revoked. Thiếu scope/paid thiếu grant/overlap báo lỗi và audit, không tự sửa. Vi phạm gọi ApplicationRestriction, cờ thật chờ T43. Không dùng verified làm cờ khóa mới.

Ngân hàng định danh bằng tên và account snapshot sau normalize; giữ tên định danh nhất quán khi cấu hình. Migration chỉ suy ra bank key cho paid cũ có đủ snapshot ngân hàng và mã giao dịch đã lưu, giữ nguyên reference gốc/số tiền/trạng thái/quyền và không điền số ngày. Trùng giao dịch lịch sử thì dừng migration để đối chiếu, không tự sửa. Thiếu snapshot/reference thì không lấy config mới để đoán ngân hàng. Test dùng dữ liệu giả và kiểm chứng khóa/unique, không chứng minh có tiền thật. Xem [báo cáo T38](docs/bao-cao-t38.md).


## T39 — gia hạn và thu hồi quyền

Nhánh T39 `codex/t39-access-grant-lifecycle` (PR draft, chưa merge main). Sau khi lấy đúng nhánh, chạy `php artisan migrate` và `php artisan config:clear`; không chạy migrate:fresh trên DB đang dùng. Chỉ thêm migration000024, giữ nguyên tài khoản và dữ liệu trước đó.

Admin vào **Quyền xem hồ sơ** tại `/app/quyen-xem-ho-so`, chọn quyền của tin:

- **Gia hạn**: tạo đơn chờ mới, rồi đối chiếu/xác nhận trên trang T38. Bank transfer dùng cấu hình giá/ngân hàng/số ngày hiện tại; gift/free_trial0đ cần lý do, số ngày có thể để trống để chọn hạn tay. Không sửa đơn/grant cũ. Starts mới nối đúng ends cuối chưa revoked hoặc now nếu đã hết, tùy lúc nào muộn hơn. [starts,ends) không hở/trùng tại ranh giới.
- **Thu hồi**: xem toàn bộ mã quyền và khoảng đang hiệu lực/lên lịch của tin, chọn lý do, xác nhận. Danh sách đổi thì phải xem lại. Đơn paid không đổi; không hoàn tiền tự động. Phiên employer đang mở và URL file đã ký bị chặn ở yêu cầu kế tiếp. Các quyền hết hạn/tin khác giữ nguyên.

Không bật lại revoked, không gia hạn khi không còn quyền chưa thu hồi; cần cấp mới qua T37/T38. Nếu có pending gia hạn cũ sau khi thu hồi hết, dừng đối chiếu; hủy/thay thế chờ T38B, không sửa DB tay. Thu hồi cả công ty vì vi phạm để T43. Lý do audit dùng danh mục, tránh thông tin cá nhân. Xem [quyết định T39](docs/de-xuat-t39.md) và [báo cáo](docs/bao-cao-t39.md). Cấu hình demo SMTP/PDF production vẫn theo các lưu ý triển khai trước đó.


## T40 — quản lý gói và đơn đẩy tin

Nhánh T40 `codex/t40-boost-plans` (draft, chưa merge main). Lấy đúng nhánh rồi chạy `php artisan migrate`, `php artisan config:clear`, `npm run build`. Migration mới000025, không migrate:fresh trên DB đang dùng và không thay tài khoản demo.

1. Admin vào **Gói đẩy tin** `/app/goi-day-tin`: tạo gói, nhập tên/số ngày/priority/giá VND thật. Không có giá demo tự điền. Dùng “Đang bán” để ngừng bán; không xóa gói đã dùng.
2. Admin hoặc staff phụ trách vào **Đẩy tin** `/app/day-tin`, chọn tin published/paused còn đủ hạn và gói để tạo đơn pending. Các yêu cầu trùng theo tin dùng lại đơn cũ. Staff được đề nghị gift/trial0đ với lý do, vẫn phải chờ admin duyệt.
3. Admin vào **Đơn đẩy tin** `/app/don-day-tin`, mở đơn và đối chiếu số tiền thực nhận/mã giao dịch. Mã chuẩn hóa chống dùng trùng cả với đơn quyền hồ sơ. Gift/trial0đ có reason, không mã chuyển khoản. Paid và boost được tạo cùng audit, lỗi rollback, bấm lại không cấp thêm.
4. Xem **Gói đẩy đã gán** `/app/goi-da-gan`: thời gian và priority đã chụp, không sửa trực tiếp. N ngày là N×24h từ xác nhận (UTC lưu/VN hiển thị), tin phải đủ hạn. Paused không bù ngày, duplicate không sao chép gói.

Ngân hàng dùng ACCESS_BANK_NAME/ACCOUNT/HOLDER đã cấu hình T37; giá/ngày/priority từ catalog, không dùng ACCESS_PRICE_VND hoặc ACCESS_DURATION_DAYS của quyền hồ sơ. Thay gói sau này không đổi invoice/boost cũ. Một tin được nhiều boost chồng nhau, thứ tự công khai và nhãn Nổi bật đã được nối ở T41 theo mức ưu tiên cao nhất còn hiệu lực. Không tự hủy/thay đơn khi thiếu hạn, không hoàn tiền/email/API thanh toán. Xem [quyết định](docs/de-xuat-t40.md) và [báo cáo T40](docs/bao-cao-t40.md).


## T41 — đẩy tin trên danh sách công khai

Nhánh mới nhất `codex/t41-featured-job-ordering` (PR draft, chưa merge main). Không migration mới; sau khi lấy code chạy `php artisan config:clear` và `npm run build`. T40 cần đã migrate000025.

Sau khi admin xác nhận đơn đẩy tin, mở `/viec-lam` hoặc trang công ty: tin có gói đang hiệu lực lên trước và có nhãn **Nổi bật**. Nhiều gói chồng lấy mức cao nhất, không cộng. Cùng mức ưu tiên sắp theo ngày đăng mới nhất, sau đó ID lớn hơn. Gói chưa bắt đầu/hết hạn hoặc đơn không paid không được ưu tiên. Hết gói cao vẫn dùng gói thấp còn hạn; hết mọi gói trở lại thứ tự thường ngay lần tải tiếp theo, không cần chạy lịch đêm.

Paused không hiện trong danh sách, thời gian gói vẫn chạy. Resume trước hạn giữ ngày/gói/thứ tự, không bù thời gian; nếu gói đã hết thì không nổi bật. Bộ lọc/tìm kiếm và giới hạn công ty giữ nguyên. Danh sách dùng no-store; trang đang mở không tự đổi trước khi tải lại. Gợi ý tin tương tự vẫn giữ quy tắc T18. Xem [báo cáo T41](docs/bao-cao-t41.md).


Khi chạy đủ kiểm tra Docker trên Windows, nếu Composer dừng vì giới hạn 300 giây, có thể tăng timeout cho phiên PowerShell chạy test:

```powershell
$env:COMPOSER_PROCESS_TIMEOUT = '900'
$env:PDF_SANDBOX_TESTS = '1'
$env:FILE_PROCESSING_TESTS = '1'
php .tools/composer.phar test
```

Biến này chỉ tăng thời gian chờ của Composer cho lệnh kiểm tra; không đổi giới hạn thời gian chạy bộ kiểm tra file. Xem [tài liệu Composer](https://getcomposer.org/doc/03-cli.md#composer-process-timeout).

## T43 — báo cáo và kiểm duyệt vi phạm

Nhánh `codex/t43-job-reports`, [PR #46](https://github.com/supernetec01/viz-ecom/pull/46), chưa merge main. Sau khi lấy nhánh, chạy `php artisan migrate` (migration mới000027), `php artisan config:clear`, `npm run build`, rồi `php artisan serve --host=127.0.0.1 --port=8000`. Không migrate:fresh DB đang dùng. Cần `JOB_REPORT_HMAC_KEY` riêng tối thiểu32 ký tự ngẫu nhiên trong .env; thiếu khóa thì báo cáo bị chặn. Không commit khóa.

Mở một tin công khai và bấm **Báo cáo tin**: chỉ chọn lý do, không nhập thông tin cá nhân. Local dùng Turnstile thử nghiệm; production cần khóa thật. Admin xem **Báo cáo tin** `/app/bao-cao-tin`, hoặc link **Kiểm duyệt** trong tin/công ty. Gỡ tin chặn công khai/ứng tuyển/employer đọc hồ sơ nhưng giữ quyền và đơn paid. Khôi phục về draft, phải quét/duyệt lại. Khóa công ty thu hồi phiên; mở khóa cần lý do và Authenticator mới. **Thu hồi mọi quyền công ty** là thao tác riêng, phải xem danh sách và không đảo ngược.

`php artisan reports:purge --identifiers` xem trước định danh hết24h; thêm `--force` mới xóa. `php artisan reports:purge` xem trước báo cáo đủ12tháng. Lịch dọn định danh chạy mỗi phút; lịch xóa báo cáo production tắt mặc định và chịu cổng T42. Cần giám sát cron và ẩn IP ở proxy/access logs, không sao lưu ledger tạm. Xem [hướng dẫn vận hành và giới hạn](docs/van-hanh-t43.md), [quyết định](docs/de-xuat-t43.md), [báo cáo kiểm tra](docs/bao-cao-t43.md).

## T44 — sao chép nội dung đăng Zalo

Nhánh `codex/t44-zalo-copy`, từ T43; không có migration mới. Chạy `php artisan config:clear`, `npm run build` và server như trên. Admin/nhân viên phụ trách mở **Tin Tuyển Dụng**, bấm **Sao chép nội dung đăng Zalo** trong bảng hoặc trang xem trước của tin đang nhận hồ sơ. Nội dung có vị trí, công ty, lương, địa chỉ đầy đủ và link `?nguon=zalo`; có thể đổi mã nhóm theo T21 rồi tạo lại nội dung.

Bấm sao chép, sau đó tự dán vào Zalo. Clipboard bị chặn thì copy thủ công từ ô văn bản; không gửi qua API Zalo. Link dùng APP_URL, production cần URL HTTPS đúng; chưa kiểm preview Zalo trên tên miền thật. Kiểm tra JavaScript: `npm run test:clipboard` (Node built-ins, không gói mới). Xem [cách kiểm tra local](docs/van-hanh-t44.md) và [báo cáo T44](docs/bao-cao-t44.md).

## T45 — thống kê admin

Nhánh `codex/t45-admin-statistics`, [PR #48](https://github.com/supernetec01/viz-ecom/pull/48), chưa merge main. Chạy `php artisan migrate` (migration mới000028), `php artisan config:clear`, `npm run build`; không migrate:fresh DB đang dùng. Admin vào **Thống kê** `/app/thong-ke`, chọn khoảng tháng Việt Nam rồi **Xem thống kê**. Staff/employer không truy cập được, kể cả gọi Livewire trực tiếp.

Trang có lượt mở trang (gồm tải lại), số hồ sơ, nguồn/trạng thái, doanh thu paid tách quyền hồ sơ/boost và số đơn tặng/thử0đ. Hồ sơ đã xóa T42 vẫn nằm trong tổng ẩn danh. Doanh thu dùng số nguyên đồng, nhãn **Chưa trừ hoàn tiền ngoài hệ thống**. Không có dữ liệu cá nhân ứng viên.

Bộ đếm chỉ guest GET200 tin còn nhận, loại bot/preview/HEAD và tài khoản đăng nhập; danh sách User-Agent chỉnh tại config/statistics.php. Bắt đầu đo từ deploy, không có lượt cũ. Cache route trong Laravel vẫn được đếm khi nằm bên trong middleware và giữ session/auth; CDN/proxy trả trang không gọi Laravel cần thiết kế điểm đếm khác trước khi bật. Hiện giữ no-store. Xem [vận hành và giới hạn](docs/van-hanh-t45.md), [quy tắc đã duyệt](docs/de-xuat-t45.md), [báo cáo kiểm tra](docs/bao-cao-t45.md).

## T46 — xóa hồ sơ theo căn cứ pháp lý

Nhánh `codex/t46-legal-application-deletion`, [PR49](https://github.com/supernetec01/viz-ecom/pull/49), từ T45, chưa merge main. Chạy `php artisan migrate` (mới000029), `php artisan config:clear`, `npm run build`, rồi server như trên. PowerShell khác chạy `php artisan queue:work database --queue=legal-deletions --tries=1 --timeout=90`; thêm `php artisan schedule:work` cho watchdog. Không migrate:fresh DB đang dùng.

Admin vào **Xóa hồ sơ theo yêu cầu pháp lý** `/app/xoa-ho-so-phap-ly`: tra ULID, đối chiếu tin/công ty/ngày, chọn căn cứ/ticket không PII, checkbox danh tính, gõ lại ULID và OTP mới. Khóa ngay; worker dùng chung bộ xóa T42; tra cùng ULID biết đang xóa/đã xóa/lỗi. Không undo/bulk/đổi paid/grants. Quota20/admin/ngày VN cấu hình, retry3lượt rồi admin xác nhận lại. `legal-deletions:recover` dry-run; `--force` chỉ enqueue yêu cầu đã xác nhận.

Production `LEGAL_DELETION_PRODUCTION_ENABLED=false` riêng T42. Backup có thể giữ dữ liệu đã xóa tối đa35ngày; T48 phải cấu hình vòng đời30–35ngày và replay offline sau restore trước mở lại. T46 chưa triển khai backup/diễn tập. [Hướng dẫn và giới hạn](docs/van-hanh-t46.md), [quyết định](docs/de-xuat-t46.md), [báo cáo](docs/bao-cao-t46.md).

## T47 — tổng quan nhà tuyển dụng

Nhánh `codex/t47-employer-dashboard`, [PR50](https://github.com/supernetec01/viz-ecom/pull/50), base T46. Không migration mới. Chạy `php artisan config:clear`, `npm run build`, server như trên; đăng nhập bằng nhà tuyển dụng rồi mở `/app`, hệ thống chuyển tới `/app/tong-quan-tuyen-dung`. Admin/nhân viên vẫn giữ trang cũ.

Tổng số tin theo phạm vi T37, hồ sơ trạng thái new còn lưu/chưa khóa/xóa,10tin/trang. Quyền active tính chuỗi gia hạn nối tiếp không hở và số ngày làm tròn24h; scheduled chỉ ghi ngày bắt đầu. Nút danh sách hồ sơ/yêu cầu mở dùng T31/T37; có pending thì mở đơn đó, không tạo đơn khi xem trang hoặc tự gia hạn. Cập nhật số liệu đọc lại quyền/phạm vi. [Hướng dẫn local](docs/van-hanh-t47.md), [báo cáo](docs/bao-cao-t47.md), [các phần còn lại](docs/hoan-thien-website.md). Không bật PDF hoặc xóa production từ T47.
