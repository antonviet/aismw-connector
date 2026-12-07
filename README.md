# AISMW Connector

Plugin WordPress kết nối website với ứng dụng **AISMW** (quản lý marketing chạy trên máy tính).

- Đăng nhập bằng **Mật khẩu ứng dụng** của WordPress, kể cả khi hosting chặn header `Authorization`.
- **Kết nối bằng đăng nhập WordPress** (trang Cấp quyền ứng dụng của WordPress, chuyển quyền về ứng dụng trên máy).
- Ghi phần **SEO** (tiêu đề, mô tả, từ khóa chính) vào **Rank Math** hoặc **Yoast**.
- **Tự cập nhật** như plugin trên wordpress.org: WordPress báo "Có bản cập nhật", có thể bật *Tự động cập nhật*.

Plugin không tạo tài khoản, không lưu mật khẩu, không gửi dữ liệu ra ngoài. Mã nguồn đầy đủ ở thư mục `aismw-connector/`.

## Cài đặt
Tải `aismw-connector.zip` ở mục **Releases** (hoặc từ ứng dụng AISMW: Website Manager → *Tải plugin AISMW Connector*), rồi
WordPress → Plugin → Cài mới → Tải plugin lên → Kích hoạt.

## Cập nhật
WordPress đọc `update.json` trong kho này để biết bản mới nhất; gói cài chỉ được nhận từ mục Releases của kho này.
Bản phát hành được tạo từ ứng dụng AISMW (`scripts/release_connector.py`).
