VĂN THÀNH MINI KIOTVIET
Theme slug: vanthanh-minikiotviet

CÀI ĐẶT
- Đặt thư mục vanthanh-minikiotviet vào wp-content/themes.
- Bật plugin mini-kiotviet phiên bản có class-storefront.php.
- Appearance > Themes > kích hoạt Văn Thành Mini KiotViet.
- Theme tự tạo trang Giỏ hàng, Đặt hàng, Đặt hàng thành công.
- Lưu lại Settings > Permalinks nếu đường dẫn sản phẩm chưa hoạt động.
- Theme hoạt động độc lập, không cần WooCommerce hoặc Blocksy.

CẤU TRÚC
front-page.php: trang chủ
archive-mkv_product.php / taxonomy-mkv_category.php / search.php: danh sách, lọc, tìm
single-mkv_product.php: chi tiết sản phẩm
page-templates/: giỏ hàng, checkout, xác nhận đơn
template-parts/: thẻ sản phẩm, bộ lọc và trạng thái trống
inc/: cài đặt theme, trang hệ thống và đăng ký assets
assets/: CSS, JS và minh họa SVG; không cần Node.js trên hosting

DỮ LIỆU VÀ NGHIỆP VỤ
- Theme dùng mkv_product và mkv_category, không dùng sản phẩm WooCommerce.
- Giá bán và tồn kho lấy trực tiếp từ plugin; không công khai giá nhập.
- Tên, logo, địa chỉ, email, VAT, tiền tệ lấy từ Cài đặt cửa hàng.
- Giỏ hàng là cookie ký HMAC, HttpOnly, SameSite=Lax; HTTPS dùng Secure.
- Đặt hàng không cần tài khoản. Nonce gắn với phiên khách; tổng tiền
  tính tại máy chủ, không tin giá từ trình duyệt. Gửi trùng trả cùng một đơn.
- Thông tin giao hàng được lưu riêng trong bảng mkv_web_orders và
  hiển thị ở danh sách đơn trong admin, không thay thông tin đơn cũ.
- COD: Pending -> Shipping trừ kho -> Completed ghi nhận thanh toán.
  Hủy Shipping hoàn kho; Shipping chưa thanh toán không tính doanh thu.
- Đơn Pending chưa giữ tồn. Cửa hàng kiểm tra lại tồn khi xác nhận giao.
  Một kho phải đủ toàn bộ giỏ; chưa tách một đơn thành nhiều kho.
- Phí giao hàng chưa tính tự động; giao diện thông báo cửa hàng sẽ xác nhận.
- Xác nhận đơn chỉ mở được bằng đúng phiên trình duyệt và liên kết hợp lệ.

KIỂM THỬ (tại wp-content/plugins)
php mini-kiotviet/tests/integration.php
php mini-kiotviet/tests/storefront-integration.php
node mini-kiotviet/tests/browser-storefront.cjs
Chrome cần cài trên máy kiểm thử; không phải phụ thuộc khi deploy.
Các bài kiểm thử storefront dùng và xóa dữ liệu VT-WEB-TEST của chính nó.

DEPLOY INFINITYFREE
- Cài WordPress, upload theme, plugin và uploads qua FTP.
- Import database đầy đủ, gồm mkv_web_orders và các bảng mkv_* cũ.
- Sửa cấu hình DB, thay URL localhost bằng công cụ hỗ trợ serialized data.
- Bật HTTPS, kiểm tra Permalinks, form đặt hàng.
- Các script giỏ hàng chạy cùng domain; không cần API từ dịch vụ bên ngoài.
