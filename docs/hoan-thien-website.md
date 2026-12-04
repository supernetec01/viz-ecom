# Các phần còn lại để hoàn thiện website

Rà soát ngày04/12/2026 từ thiết kế, báo cáo task và checklist hiện có. Phân biệt mã đã có/test xanh với kiểm chứng trên môi trường thật. Không coi có đủ số task là đã sẵn sàng production, không tự đánh dấu các mục cũ hoàn tất.

| Phần | Bằng chứng hiện có | Việc còn lại |
| --- | --- | --- |
| T47 tổng quan nhà tuyển dụng | PR50 commit9887159: CI1555test/6097assertion, lint/build xanh; UI Docker/viewport390px/refresh kiểm được | Review PR theo chuỗi; xem bao-cao-t47.md. Bố cục hẹp bổ sung trong PR Docker |
| T48 rà soát và triển khai | Demo Docker local có web/DB/worker/scheduler/Mailpit/AV thật, HTTP hai form, diễn tập restore DB/file riêng; xem bao-cao-t48-demo.md | Production chưa hoàn tất: HTTPS/SMTP/Turnstile/rootless runner/AV trên VPS/điện thoại thật, backup lâu dài và replay xóa trước phục vụ |
| T23 kiểm chứng tương thích PDF | Engine qpdf đã có, báo cáo vẫn ghi chưa hoàn tất | Thiếu mẫu Canva sạch không đính kèm và PDF xuất từ điện thoại có nguồn thật; kiểm đúng engine, không giả Producer hoặc nới denylist. Chốt production PDF riêng sau khi đạt |
| T20 và T44 tích hợp công khai | Code SEO/OG/clipboard và tests đã có | Kiểm Zalo preview/Google URL thật khi có tên miền HTTPS; thao tác clipboard trên thiết bị thật |
| T24B CV bắt buộc theo từng tin | Migration000030, model/form/validation chung controller+locked service, test403 và server, nhánh riêng codex/t24b-required-cv | Review PR và CI đúng commit cuối; xem bao-cao-t24b.md. Production giữ chốt file T23/T48 |
| T38B hủy pending/tạo đơn thay thế | Thiết kế13.5 và báo cáo T38: chưa triển khai, tiền lệch đang bị chặn an toàn | Chốt phạm vi/hạn chế/audit rồi nhánh/PR riêng; không sửa đơn paid hoặc số tiền đơn cũ |
| Backup/xóa sau restore | T46 ghi policy tối đa35ngày; Docker đã diễn tập full restore vào DB mới và so file SHA-256, không phục vụ bản restore | Chưa có backup lâu dài/sổ độc lập/lệnh replay: cần vòng đời30–35ngày, nguồn đối soát mới hơn backup, xóa lại trước mở lại; diễn tập thiếu audit sau backup cuối |
| SMTP và dịch vụ thật | Checklist ghi demo mailer/Turnstile và cấu hình còn chờ | Cấu hình thông tin thật qua môi trường bí mật, xác nhận lời mời/reset/notification tới hộp thư nhận, không coi mailer log là email đã gửi |

T03B/thiết bị tin cậy riêng được báo cáo là chưa có; T43 đã dùng cookie nhớ/session registry và fresh MFA. Đây là tính năng bổ sung cần chốt phạm vi riêng nếu muốn làm, không tự coi là phần đã triển khai hoặc tự mở rộng T47.

## Thứ tự và điều kiện dừng

T47 → báo cáo/review → từng task bổ sung đã được chốt → T48 và kiểm tra trên môi trường mục tiêu. Mỗi task một nhánh/PR; không thay đổi production hoặc xóa dữ liệu thật từ yêu cầu hoàn thiện chung. Việc không cần cấu hình môi trường thật vẫn tiếp tục độc lập khi có yêu cầu rõ.

Chủ hệ thống vẫn phải xem dry-run thật và duyệt bật các cờ xóa production theo T42/T46. Không đưa dữ liệu CV cá nhân vào Git để bổ sung corpus; mẫu cá nhân đã gửi không tự được phép công khai. Không tự merge chuỗi PR chỉ vì CI xanh.
