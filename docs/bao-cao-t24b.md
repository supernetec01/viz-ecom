# T24B — CV bắt buộc theo từng tin

Ngày04/12/2026, triển khai sau yêu cầu hoàn thiện các task còn lại. Nhánh riêng `codex/t24b-required-cv`, nối sau Docker demo T48; không gộp T38B hoặc tác vụ production.

## Đã làm

Migration mới000030 thêm `jobs.cv_required`, boolean NOT NULL mặc địnhfalse. Tin cũ và tin tạo mới tiếp tục tùy chọn CV trừ khi người có quyền bật cờ. Không đổi hồ sơ đã nộp. Admin/nhân viên phụ trách dùng toggle “Bắt buộc CV” trên form tạo/sửa bản nháp; trang xem trước hiển thị Có/Không. Giữ nguyên JobPolicy, không thêm quyền cho nhà tuyển dụng.

Theo quy tắc sửa tin hiện có, chỉ đổi cờ trong draft; model cũng chặn thay đổi khi pending/published/paused/expired/closed. Khi nhân bản, cờ đi cùng nội dung sang bản nháp mới; không copy hồ sơ, ngày đăng hoặc quyền.

Form công khai hiển thị nhãn bắt buộc và thuộc tính HTML required từ cờ server. `CvRequirement::rules` dùng chung ở controller và SubmitApplication. Service kiểm lại trên hàng tin vừa khóa, sau Siteverify và trước lưu file/metadata/hồ sơ; không đọc cờ do ứng viên gửi. Portfolio link/file không thay thế CV. File đính kèm vẫn qua đúng kiểm tra nội dung, giới hạn10MB và pipeline T23/T27.

## Tiêu chí đạt và test

`RequiredCvTest` viết test từ chối trước, đã kiểm red trước mã:

- 403: employer, staff không phụ trách, admin khóa không đổi được cờ; employer không vào trang tạo tin.
- `rejects a missing CV before captcha and storage...`: thiếu CV, giả cờfalse, gửi portfolio link/file đều bị từ chối, không ghi bản ghi/file, không gọi Siteverify khi validation ban đầu thất bại.
- `rechecks the current locked job CV requirement...`, `enforces CV presence on direct service calls...`: không vượt qua bằng dữ liệu cũ hoặc gọi thẳng service.
- Tin mặc định tùy chọn nhận hồ sơ không CV; cờtrue giả từ ứng viên không đổi cấu hình.
- CV DOCX sạch được lưu private/pending để worker xử lý; file giả bị từ chối, không có dữ liệu dở dang.
- `renders the server requirement...`: nhãn và required đúng cho cả hai giá trị.
- Form Filament admin/staff tạo/sửa được cờ trong draft; model chặn từng trạng thái khác; giá trị sai bị từ chối; nhân bản giữ cờ.
- `migrates existing jobs...`: schema mới giữ cờfalse cho tin có sẵn và giữ nguyên hồ sơ đã nộp không CV.

Các file hồi quy liên quan: ApplicationSubmissionTest, JobManagementTest, JobDataTest, PublicJobDetailTest. Kết quả local/CI đúng commit cuối ghi tại PR của nhánh, không dùng kết quả từ commit trước.

Local: RequiredCvTest28case, nhóm liên quan **158passed/640assertions**, một test symlink không hỗ trợ trên Windows bị skip; Pint/Larastan220files xanh. Docker đã rebuild và migrate trên volume demo hiện có. Trình duyệt thật kiểm tin mẫu CV bắt buộc có nhãn và required=true, tin cũ required=false; console không lỗi. Tin thử riêng đã được gỡ khỏi hiển thị công khai bằng xóa mềm; không đổi tin/hồ sơ người dùng.

## Chưa đạt / giới hạn

Không xác minh lại toàn bộ phần không liên quan trên Windows. CI chạy đầy đủ `composer test`/`composer lint`; kiểm thử điện thoại thật/mạng chậm và các chốt production T48 còn riêng. T23 vẫn thiếu mẫu Canva sạch/điện thoại, không mở PDF production hoặc nới kiểm file để đáp ứng cờ bắt buộc. Khi PDF production chưa mở, ứng viên vẫn có thể nộp DOCX hợp lệ.

## Giả định

Cờ là một phần nội dung tin, áp dụng quy tắc draft và nhân bản hiện có; mặc địnhfalse để giữ hành vi T24. Hồ sơ đã nộp không phải bổ sung CV khi tin được sửa và đăng lại. Không có quyền sửa cờ riêng hoặc upload CV thay cho hồ sơ cũ.

## Đề xuất và cách kiểm tra

Chạy `php artisan migrate` và rebuild asset/image khi cập nhật. Với Docker: `scripts/demo.ps1 start` tự migrate/rebuild, giữ dữ liệu. Admin hoặc staff phụ trách tạo/sửa bản nháp, bật Bắt buộc CV, gửi quét/duyệt như cũ rồi mở trang tin bằng cửa sổ riêng tư. Thử không chọn CV, gửi thẳng POST thiếu CV, gửi DOCX sạch; chỉ trường hợp cuối được nhận. Không dùng migrate:fresh cho DB đang dùng. Review PR này trước task tiếp theo.
