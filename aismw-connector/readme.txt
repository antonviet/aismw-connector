=== AISMW Connector ===
Requires at least: 5.6
Requires PHP: 7.4
Stable tag: 0.5.0
License: GPLv2 or later

Kết nối ứng dụng AISMW với website WordPress.

== Mô tả ==

* Cho phép ứng dụng AISMW đăng nhập bằng Mật khẩu ứng dụng (Application Password) của WordPress kể cả khi
  hosting chặn header Authorization: ứng dụng gửi thêm header X-AISMW-Auth, plugin kiểm tra bằng chính cơ chế
  Mật khẩu ứng dụng của WordPress (cùng user, cùng quyền; thu hồi mật khẩu là ứng dụng hết quyền). Chỉ qua HTTPS.
* GET /wp-json/aismw/v1/health: phiên bản plugin, WordPress, plugin SEO (cần quyền viết bài).
* Cài đặt → AISMW Connector: kiểm tra website đã sẵn sàng chưa.
* Nút "Kết nối bằng đăng nhập WordPress" trong ứng dụng: dùng trang Cấp quyền ứng dụng của WordPress; plugin chuyển
  mật khẩu ứng dụng vừa được duyệt về ứng dụng trên máy (chỉ địa chỉ localhost, người duyệt phải đang đăng nhập).

Plugin không tạo tài khoản, không lưu mật khẩu, không gửi dữ liệu ra ngoài.

== Cài đặt ==

1. Trong ứng dụng AISMW: Website Manager → "Tải plugin AISMW Connector".
2. WordPress: Plugin → Cài mới → Tải plugin lên → chọn file zip → Cài đặt → Kích hoạt.
3. Trong ứng dụng: bấm "Kiểm tra kết nối".

== Changelog ==

= 0.5.0 =
* Tự cập nhật: WordPress báo "Có bản cập nhật" khi có bản mới (có thể bật Tự động cập nhật).

= 0.4.0 =
* Cho phép ứng dụng ghi tiêu đề SEO, mô tả, từ khóa chính (Rank Math / Yoast) khi đăng bài.

= 0.3.0 =
* Không nhận địa chỉ trả về trong đường dẫn nữa (chỉ cổng), tránh bị tường lửa hosting chặn (403).

= 0.2.0 =
* Kết nối bằng đăng nhập WordPress (chuyển tiếp từ trang Cấp quyền ứng dụng về ứng dụng trên máy).

= 0.1.0 =
* Đăng nhập qua header X-AISMW-Auth; endpoint health; trang trạng thái.
