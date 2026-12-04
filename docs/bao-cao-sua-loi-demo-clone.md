# Sửa lỗi Docker demo khi clone lại trên cùng máy

Ngày04/12/2026. Nguyên nhân: tên project cố định viz-ecom-demo dùng volume PostgreSQL cũ, trong khi clone mới sinh .env.docker với mật khẩu và APP_KEY khác. POSTGRES_PASSWORD trong container không đổi mật khẩu của database đã khởi tạo, nên setup bị từ chối đăng nhập. Đã khôi phục nguyên cấu hình gốc vào bản clone, giữ một bản sao cấu hình sai trong .runtime/recovery; không xóa volume, không đổi mật khẩu hoặc dữ liệu.

## Đã làm

`demo-preflight.ps1` chạy trước startup: chặn sinh bí mật khi thiếu file nhưng có volume, kiểm cấu hình Compose riêng không in bí mật, thử SELECT1 qua TCP khi database đang chạy bằng mật khẩu truyền stdin (không argv), kiểm cấu hình cũ khi database dừng và APP_KEY của web đã từng chạy. Không coi khóa của web mới Created do setup thất bại là khóa đã dùng. Chỉ start/start-core có chốt này; các lệnh vận hành khác giữ nguyên. Hướng dẫn clone lại được bổ sung vào README/demo-docker.md.

## Tiêu chí đạt

`scripts/test-demo-preflight.ps1`:9trường hợp với Docker giả, không thư viện mới; PowerShell5.1 và7 đều kiểm được. Bao gồm máy mới, thiếu env trên volume cũ, mật khẩu sai, APP_KEY sai, cấu hình đúng, container env cũ nhưng DB thật nhận mật khẩu, DB dừng đúng/sai, web Created chưa dùng khóa. Chặn trước mutation, không sửa file env hoặc lộ bí mật trong lỗi. Đã thử chốt với DB demo thật; startup bản clone đã thành công sau khôi phục cấu hình cũ. CI Docker nối test này trước build.

## Chưa đạt / giới hạn

Không thể tái tạo APP_KEY đã mất hoặc tự đoán cấu hình đúng khi không còn file gốc. Nếu container database đã bị xóa mà volume vẫn còn và người dùng tự cung cấp file sai, setup vẫn phải từ chối kết nối; không sửa password tự động. Không thay các chốt production hoặc xử lý backup T48. Bộ PHP không đổi nên không chạy lại các test không liên quan ở local; CI tiêu chuẩn vẫn hoạt động.

## Giả định

Người dùng muốn giữ dataset/2FA cũ khi clone trên cùng máy, không tạo demo độc lập với project/volume/port khác. Dùng nguyên bộ cấu hình cũ thay vì chỉ mật khẩu PostgreSQL.

## Đề xuất

Giữ .env.docker trong nơi bí mật cùng bản sao lưu demo; chỉ chuyển trực tiếp giữa thư mục do mình kiểm soát, không gửi lên Git/chat. Chạy lại start sau khi cập nhật mã; nếu báo cấu hình không khớp thì dừng, đối chiếu bản gốc, không dùng down-v.
