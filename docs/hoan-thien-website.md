# Các phần còn lại để hoàn thiện website

Rà soát ngày04/12/2026 từ thiết kế, báo cáo task và checklist hiện có. Phân biệt mã đã có/test xanh với kiểm chứng trên môi trường thật. Không coi có đủ số task là đã sẵn sàng production, không tự đánh dấu các mục cũ hoàn tất.

| Phần | Bằng chứng hiện có | Việc còn lại |
| --- | --- | --- |
| T47 tổng quan nhà tuyển dụng | Thiết kế mục12.10: số tin/hồ sơ mới/hạn quyền/nút mở. Đã chuẩn bị Gate và test403 riêng | Chốt3điểm trong de-xuat-t47.md, rồi UI/query/tests/CI trên nhánh riêng |
| T48 rà soát và triển khai | Checklist mục12.12, trien-khai-thuc-te.md, pdf-inspector-t48.md, van-hanh-t46.md | Chốt hạ tầng/tên miền; rà soát bảo mật, cấu hình HTTPS/SMTP/Turnstile/queue/scheduler/rootless runner/AV; kiểm điện thoại thật/mạng chậm; diễn tập backup/restore, hướng dẫn phát hành và đối soát PR |
| T23 kiểm chứng tương thích PDF | Engine qpdf đã có, báo cáo vẫn ghi chưa hoàn tất | Thiếu mẫu Canva sạch không đính kèm và PDF xuất từ điện thoại có nguồn thật; kiểm đúng engine, không giả Producer hoặc nới denylist. Chốt production PDF riêng sau khi đạt |
| T20 và T44 tích hợp công khai | Code SEO/OG/clipboard và tests đã có | Kiểm Zalo preview/Google URL thật khi có tên miền HTTPS; thao tác clipboard trên thiết bị thật |
| T24B CV bắt buộc theo từng tin | T24 chốt CV tùy chọn toàn bộ, báo cáo/CODEMAP giữ task riêng | Cờ và tiêu chí task cần hoàn thiện riêng; không tự thêm trong T47 |
| T38B hủy pending/tạo đơn thay thế | Thiết kế13.5 và báo cáo T38: chưa triển khai, tiền lệch đang bị chặn an toàn | Chốt phạm vi/hạn chế/audit rồi nhánh/PR riêng; không sửa đơn paid hoặc số tiền đơn cũ |
| Backup/xóa sau restore | T46 đã ghi policy tối đa35ngày; chưa triển khai backup/sổ độc lập/lệnh replay | T48: vòng đời30–35ngày, nguồn đối soát mới hơn backup, restore offline rồi thực hiện lại xóa trước mở lại; diễn tập cả trường hợp thiếu audit sau backup cuối |
| SMTP và dịch vụ thật | Checklist ghi demo mailer/Turnstile và cấu hình còn chờ | Cấu hình thông tin thật qua môi trường bí mật, xác nhận lời mời/reset/notification tới hộp thư nhận, không coi mailer log là email đã gửi |

T03B/thiết bị tin cậy riêng được báo cáo là chưa có; T43 đã dùng cookie nhớ/session registry và fresh MFA. Đây là tính năng bổ sung cần chốt phạm vi riêng nếu muốn làm, không tự coi là phần đã triển khai hoặc tự mở rộng T47.

## Thứ tự và điều kiện dừng

T47 → báo cáo/review → từng task bổ sung đã được chốt → T48 và kiểm tra trên môi trường mục tiêu. Mỗi task một nhánh/PR; không thay đổi production hoặc xóa dữ liệu thật từ yêu cầu hoàn thiện chung. Việc không cần cấu hình môi trường thật vẫn tiếp tục độc lập khi có yêu cầu rõ.

Chủ hệ thống vẫn phải xem dry-run thật và duyệt bật các cờ xóa production theo T42/T46. Không đưa dữ liệu CV cá nhân vào Git để bổ sung corpus; mẫu cá nhân đã gửi không tự được phép công khai. Không tự merge chuỗi PR chỉ vì CI xanh.
