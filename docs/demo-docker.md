# Chạy demo Docker trên Windows

Bản này phục vụ kiểm tra local, không phải cấu hình triển khai VPS. Cần Docker Desktop đang chạy **Linux containers** và PowerShell. Không cần cài PHP, Composer, Node hoặc PostgreSQL trên Windows để mở demo. Nên dành khoảng 8 GB RAM cho Docker; lần đầu cần Internet để tải image, build bộ kiểm tra và cơ sở dữ liệu virus, có thể mất nhiều phút.

## Khởi chạy

Trong PowerShell tại thư mục mã nguồn:

```powershell
cd D:\AI\Viz-Ecom
.\scripts\demo.ps1 start
```

Nếu PowerShell chặn script, chạy riêng lệnh này, không đổi chính sách toàn máy:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo.ps1 start
```

Chờ lệnh hoàn tất rồi mở:

- Website: <http://localhost:8080>
- Đăng nhập: <http://localhost:8080/login>
- Hộp thư demo Mailpit: <http://localhost:8025>

Ba tài khoản mẫu là `admin@viz-ecom.test`, `staff@viz-ecom.test`, `employer@viz-ecom.test`. Mật khẩu ban đầu được sinh ngẫu nhiên, in khi chạy `start` và lưu tại dòng `DEMO_PASSWORD` trong `.env.docker`. Không dùng mật khẩu admin của database local cũ. Admin/nhân viên vẫn phải thiết lập Authenticator; nhà tuyển dụng vào trang tổng quan. Mật khẩu đã đổi, 2FA và dữ liệu đã sửa được giữ khi khởi động lại; dòng trên chỉ là mật khẩu **ban đầu**.

Theo yêu cầu riêng của chủ hệ thống ngày04/12/2026, có chế độ chỉ mật khẩu cho **admin mẫu trong Docker local**: thêm `DEMO_ADMIN_PASSWORD_ONLY=true` vào `.env.docker`, chạy lại start rồi:

```powershell
docker compose --env-file .env.docker -f compose.demo.yaml exec -T web php artisan demo:disable-admin-mfa
```

Lệnh chỉ tắt enrollment của admin@viz-ecom.test đang active, giữ mật khẩu, thu hồi phiên/cookie nhớ của tài khoản đó và yêu cầu đăng nhập lại. Không đổi staff/admin khác hoặc 2FA của database local cũ. Cờ mặc địnhfalse, bị bỏ qua ngoài local/demo/DBdemo; không có tác dụng ở production. CSRF, giới hạn đăng nhập và audit vẫn giữ. Fresh Authenticator cho xóa pháp lý T46/mở khóa công ty T43 vẫn bắt buộc; các thao tác đó chưa dùng được khi tài khoản không có 2FA. Muốn bật lại: đặt cờfalse, start rồi đăng ký Authenticator qua trang bảo mật.

Script chỉ tạo `.env.docker` nếu chưa có; không sửa `.env` đang dùng. File bí mật này được Git bỏ qua. Không gửi hoặc commit nó. Muốn đổi cổng, sửa `DEMO_PORT` hoặc `DEMO_MAIL_PORT` trong file này rồi chạy lại `start`. Không đổi khóa/mật khẩu database của volume đã có một cách tùy tiện.

**Nếu clone lại trên cùng máy đã chạy demo:** project Docker vẫn tên `viz-ecom-demo`, nên các thư mục clone dùng chung volume cũ. Hãy sao chép **toàn bộ `.env.docker` từ thư mục demo trước đó** sang thư mục clone mới trước khi start; không chỉ chép mật khẩu database vì APP_KEY còn bảo vệ dữ liệu 2FA. Ví dụ từ thư mục gốc sang một bản clone lồng bên trong:

```powershell
Copy-Item -LiteralPath D:\AI\Viz-Ecom\.env.docker -Destination D:\AI\Viz-Ecom\viz-ecom\.env.docker
cd D:\AI\Viz-Ecom\viz-ecom
.\scripts\demo.ps1 start
```

Nếu file đích đã được sinh sai, sao lưu nó vào `.runtime` trước khi thay bằng bản gốc. Không xóa volume, không đổi mật khẩu PostgreSQL hoặc sinh APP_KEY mới để chữa lỗi này. Nếu không còn file gốc, dừng và khôi phục nó từ bản sao lưu; không đoán khóa. Máy mới chưa có volume demo sẽ tự sinh bộ cấu hình riêng như bình thường.

Startup có chốt kiểm tra trước khi thay container: thiếu `.env.docker` nhưng đã có volume thì dừng, không sinh bí mật mới; cấu hình không khớp database đang chạy hoặc APP_KEY đã dùng cũng bị chặn. Chốt không thay cấu hình, mật khẩu hoặc dữ liệu. Chạy test riêng bằng `powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\test-demo-preflight.ps1` hoặc `pwsh -File .\scripts\test-demo-preflight.ps1`.

Database, file và trạng thái daemon ở các volume riêng của project `viz-ecom-demo`. PostgreSQL Windows ở cổng 55432 và dữ liệu local trước đây không bị thay thế. Không chạy `down -v`, `volume prune` hoặc `migrate:fresh` nếu muốn giữ dữ liệu demo.

## Kiểm tra chức năng

1. Mở `/viec-lam`: có hai tin minh họa và một công ty đã xác minh. Đây không phải tin tuyển dụng thật.
2. Dùng cửa sổ riêng tư để nộp hồ sơ **tổng hợp**, không cần CV. Captcha dùng khóa thử nghiệm chính thức, server vẫn gọi Cloudflare Siteverify; mất mạng hoặc xác minh lỗi thì không nhận hồ sơ.
3. Đăng nhập nhà tuyển dụng: tổng quan có số hồ sơ Mới, liên kết danh sách và một tin có quyền tặng mẫu 7 ngày. Tin còn lại chưa mở khóa để thử luồng yêu cầu quyền. Dữ liệu liên hệ chỉ xuất khi đủ quyền.
4. Thử quên mật khẩu hoặc tạo lời mời bằng admin rồi xem thư tại Mailpit. Thư bị giữ trong hộp thư demo, **không gửi tới Gmail/hộp thư người nhận thật**. Đây là chủ ý của cấu hình Docker này.
5. Các thông tin giá/ngân hàng ghi rõ DEMO; không chuyển tiền vào thông tin mẫu. Đối chiếu thủ công vẫn là thao tác admin theo T38.

Ngoại lệ captcha đã duyệt chỉ áp dụng đồng thời khi `DOCKER_DEMO=true`, `APP_ENV=local`, action `apply_job`, đúng cặp khóa thử nghiệm pass chính thức và đúng token `XXXX.DUMMY.TOKEN.XXXX`. Token dummy được phép lặp giữa các form riêng; Siteverify vẫn chạy từng lần và `submission_token` của mỗi form vẫn dùng một lần. Không áp dụng cho báo cáo tin hoặc production. Xem [tài liệu khóa thử của Cloudflare](https://developers.cloudflare.com/turnstile/troubleshooting/testing/).

## Lệnh vận hành

```powershell
.\scripts\demo.ps1 status
.\scripts\demo.ps1 logs
.\scripts\demo.ps1 check-files
.\scripts\demo.ps1 check-backup
.\scripts\demo.ps1 stop
```

`stop` giữ volume. Chạy lại `start` để tiếp tục; lệnh này cũng rebuild khi mã nguồn thay đổi. Xem `status`: `web`, `database`, `sandbox`, `worker`, `scheduler`, `mail`, `signatures-updater` phải đang chạy; `setup`, `permissions`, `inspectors`, `signatures` kết thúc mã 0 là bình thường.

`check-files` dùng PDF/DOCX mẫu không có thông tin cá nhân, gọi đúng qpdf/ClamAV/LibreOffice và gửi một file mẫu vào queue thật. Chỉ xóa file/metadata thử do chính lệnh tạo; không đọc `myCV` hoặc CV cá nhân. FreshClam tải chữ ký chính thức lúc đầu và updater kiểm tra định kỳ. Nếu tải bị chặn hoặc chữ ký cũ, không tắt quét để chữa: xem log `signatures`, thử lại khi kết nối hoạt động; có thể khởi động lại updater bằng `refresh-signatures`.

`check-backup` tạm dừng web/worker/scheduler đang chạy, dump và khôi phục vào **database thử mới**, so sánh dữ liệu, sao chép kho file sang thư mục thử rồi so SHA-256. Database và file đang dùng không bị thay thế; bản khôi phục không được phục vụ. Lệnh tự dọn đúng bản thử và khởi động lại các dịch vụ trước đó. Đây là diễn tập, không tạo bản sao lưu lâu dài để dùng khi ổ đĩa hỏng.

Kiểm tra HTTP tự động tùy chọn cần Python 3 trên máy host:

```powershell
python .\scripts\demo-smoke.py
python .\scripts\demo-smoke.py --submit-twice
```

Lệnh thứ hai tạo hai hồ sơ tổng hợp và gửi xác minh thật tới endpoint thử của Cloudflare; chỉ chạy trên demo riêng. Không chạy các script này với dữ liệu production. `start-core` chỉ dùng CI, không bật đầy đủ worker/chữ ký virus, không phải cách chạy demo hoàn chỉnh.

## Giới hạn và an toàn

Chỉ web và Mailpit được publish trên `127.0.0.1`; không mở database hoặc daemon ra máy khác. Có một daemon Docker riêng chạy `privileged` theo phê duyệt **chỉ demo local**. Website không mount socket Docker của host; kết nối daemon riêng dùng TLS hai chiều. qpdf/LibreOffice/ClamAV vẫn chạy trong container con không mạng, có giới hạn và kiểm chứng cô lập của T23/T27. Không dùng bộ Compose này trên VPS hoặc mở port ra Internet.

CV nằm ngoài web root. PDF production, xóa production và các lịch xóa đều giữ tắt. Các lệnh xóa thật trong giao diện/lệnh thủ công vẫn cần đúng quyền và xác nhận vốn có; chỉ dùng dữ liệu mẫu. Không thêm thư viện Composer. Các điểm cần làm trước chạy thật nằm ở [checklist triển khai](trien-khai-thuc-te.md) và [báo cáo demo](bao-cao-t48-demo.md), gồm SMTP/Turnstile thật, rootless runner, HTTPS, backup 30–35 ngày và replay xóa sau restore.
