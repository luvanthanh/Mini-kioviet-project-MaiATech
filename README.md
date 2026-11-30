# Văn Thành Mini KiotViet
## 🌐 Live Demo

Dự án đã được triển khai trên InfinityFree.

- [Giao diện khách hàng](https://mini-kiotviet-luvanthanh.infy.click/)
- [Trang quản trị Mini KiotViet](https://mini-kiotviet-luvanthanh.infy.click/wp-admin/admin.php?page=mkv-dashboard)

Trang quản trị yêu cầu đăng nhập và phân quyền phù hợp.

Dự án Test 3 quản lý bán hàng trên WordPress, gồm plugin quản trị `mini-kiotviet` và theme khách hàng `vanthanh-minikiotviet`.

## Thành phần

```text
wp-content/
├── plugins/mini-kiotviet/          # Sản phẩm, kho, khách, đơn, báo cáo, phân quyền
├── themes/vanthanh-minikiotviet/   # Trang chủ, danh sách/chi tiết, giỏ hàng, COD
└── uploads/                       # Ảnh và logo của cửa hàng
```

WordPress core trong `wp-admin`, `wp-includes` và các file khởi động được giữ nguyên. Dự án không cần WooCommerce hoặc Blocksy.

## Chạy local

1. Bật Apache/MySQL trong XAMPP, sử dụng PHP 8.0 trở lên.
2. Cấu hình database trong `wp-config.php`, cài WordPress nếu dùng database mới.
3. Kích hoạt plugin Mini KiotViet và theme Văn Thành Mini KiotViet.
4. Theme tạo các trang Giỏ hàng, Đặt hàng và Đặt hàng thành công. Lưu lại Permalinks nếu đường dẫn chưa hoạt động.
5. Tạo danh mục/sản phẩm, nhập kho và cấu hình tên/logo/VAT/thông tin liên hệ trong Mini KiotViet.

Website local: `http://localhost/mini-kiotviet-project/`.

## Luồng nghiệp vụ

- Admin: Dashboard, sản phẩm CPT, kho riêng, khách hàng, đơn nhiều sản phẩm, báo cáo ngày/tuần/tháng/năm, roles, cài đặt, thông báo.
- Website: lấy trực tiếp sản phẩm Mini KiotViet; giỏ hàng ký HMAC; giá và tồn kiểm tra tại máy chủ; gửi trùng checkout trả cùng đơn.
- Đơn admin: Draft → Pending → Paid trừ kho → Shipping → Completed.
- Đơn COD từ website: Pending → Shipping trừ kho → Completed ghi nhận doanh thu; hủy Shipping hoàn kho.
- Pending chưa giữ tồn; một kho phải đủ toàn bộ giỏ hàng. Phí giao hàng chưa tính tự động.
- Sales quản lý khách/đơn; Warehouse quản lý kho; Manager và Administrator quản lý các module được cấp.

## Kiểm thử

Chạy từ `wp-content/plugins`:

```text
php mini-kiotviet/tests/integration.php
php mini-kiotviet/tests/storefront-integration.php
node mini-kiotviet/tests/browser-storefront.cjs
```

Hai bộ kiểm thử PHP có tổng 71 kiểm tra. Kiểm thử trình duyệt dùng Chrome local và dữ liệu tạm được tự dọn. Node.js/Chrome chỉ cần cho kiểm thử, không cần trên hosting.

## Tài liệu

- [Hướng dẫn plugin](wp-content/plugins/mini-kiotviet/HUONG-DAN-CAI-DAT.txt)
- [Cấu trúc theme và deploy](wp-content/themes/vanthanh-minikiotviet/README.txt)

Khi deploy, chuyển đủ WordPress, plugin, theme, uploads và database gồm các bảng `mkv_*`. Thay URL localhost bằng công cụ hỗ trợ dữ liệu serialized, cấu hình HTTPS và kiểm tra lại Permalinks. Chart.js ở trang quản trị cần kết nối Internet.
