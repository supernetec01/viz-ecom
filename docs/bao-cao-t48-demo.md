# T48 — bản demo Docker local

Ngày 04/12/2026. Phạm vi người dùng chốt: hoàn thiện code demo Docker trước; tự triển khai VPS sau. T48 production chưa được đánh dấu hoàn tất.

## Đã làm

Một lệnh PowerShell build và khởi chạy PHP/Laravel, PostgreSQL18, Mailpit, queue worker, scheduler, FreshClam/updater và daemon riêng TLS. Chỉ daemon riêng có privileged theo phê duyệt demo; không mount Docker socket host; các cổng publish chỉ loopback. Không sửa database Windows cũ, không thêm Composer package hoặc migration. Seed chỉ chạy khi cờ demo và database riêng đúng; khởi động lại không đặt lại mật khẩu, MFA, xác minh công ty hoặc trạng thái đã chỉnh.

Thêm CI Docker riêng kiểm build/start/HTTP/mail/khôi phục. Sửa bố cục tổng quan employer khi bảng rộng làm tràn màn hình nhỏ. Ngoại lệ dummy Turnstile đúng phạm vi người dùng duyệt, có test phủ các ranh giới và không thay đổi production.

## Tiêu chí đã kiểm tra

- `DemoSetupTest`: từ chối thiếu cờ, sai database, thiếu mật khẩu và production; seed hữu ích/idempotent, giữ mật khẩu/MFA/trạng thái đã sửa.
- `DemoTurnstileTest`, `TurnstileTest`: ngoại lệ chỉ đúng local/demo/khóa/token/action; testing/production/cờ tắt/khóa thật/token khác/report_job vẫn chống lặp; mỗi lần vẫn Siteverify; lỗi xác minh bị chặn; token từng form vẫn một lần.
- HTTP thật `demo-smoke.py --submit-twice`: tin công khai, employer login/tổng quan/no-store, thư reset đến Mailpit, hai form độc lập nộp thành công; tổng quan không chứa tên ứng viên thử.
- `demo.ps1 check-files`: PDF object stream qua qpdf cô lập; ClamAV chữ ký thật; DOCX chuyển preview qua cùng qpdf và quét; queue candidate-files thật hoàn tất clean/ready. Một lần đo PDF mẫu: 915 ms, peak 10.428.416 byte; đây là file mẫu nhỏ, không phải benchmark 10 MB hay cam kết độ trễ.
- `demo.ps1 check-backup`: full pg_dump/pg_restore vào database mới thành công, so dữ liệu trùng; tar/restore kho thử và SHA-256 trùng; không thay dữ liệu đang phục vụ. Tạm dừng writers, không mở bản restore cho web.
- Trình duyệt thật: tổng quan employer và nút cập nhật hoạt động; viewport390 px không tràn trang, bảng cuộn riêng; console không có lỗi.

Kết quả `composer test`, `composer lint` và CI được bổ sung khi chốt đúng commit PR.

## Chưa đạt / chưa thuộc bản demo

Không tick đủ checklist T48 production: chưa kiểm điện thoại thật/mạng chậm, HTTPS/tên miền/SMTP/Turnstile thật, máy chủ rootless và giám sát triển khai. Mailpit không chứng minh người ngoài nhận email. Diễn tập backup hiện xóa bản thử sau kiểm tra; chưa có kho backup mã hóa độc lập, lịch hết hạn30–35ngày, sổ xóa độc lập hoặc lệnh replay T46 sau restore. Chưa đưa dữ liệu đã khôi phục trở lại phục vụ nên không có bước mở lại hệ thống từ backup trong demo này.

T23 vẫn thiếu corpus Canva sạch và điện thoại có nguồn thật; không mở PDF production. T24B (CV bắt buộc theo tin), T38B (hủy/thay đơn tiền lệch) và T03B mở rộng vẫn là phần riêng đã ghi trong inventory, không tự gộp vào Docker.

## Giả định

Docker Desktop Linux hoạt động, có Internet tải image/chữ ký và gọi Siteverify; máy đủ tài nguyên. Tất cả tài khoản/tin/hồ sơ kiểm tra là tổng hợp trong database viz_ecom_demo riêng. Dữ liệu cá nhân đã gửi trước đó và thư mục myCV không được đưa vào image hoặc Git.

## Đề xuất

Review PR demo và thử theo [hướng dẫn Docker](demo-docker.md). Khi chuẩn bị phát hành, làm từng mục còn mở ở [inventory](hoan-thien-website.md), diễn tập khôi phục offline kèm xóa T46 trước phục vụ và đối chiếu checklist production; không dùng Compose privileged local làm cấu hình VPS.
