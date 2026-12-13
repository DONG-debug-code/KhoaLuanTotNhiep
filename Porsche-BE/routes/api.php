<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\NhanVienController;
use App\Http\Controllers\ChuyenGiaController;
use App\Http\Controllers\ChuyenGiaWorkspaceController;
use App\Http\Controllers\KhachHangController;
use App\Http\Controllers\ChucVuController;
use App\Http\Controllers\ChucNangController;
use App\Http\Controllers\PhanQuyenController;
use App\Http\Controllers\GoiDoXeController;
use App\Http\Controllers\PhuTungController;
use App\Http\Controllers\PhieuDatLichController;
use App\Http\Controllers\LichLamViecController;
use App\Http\Controllers\HoaDonController;
use App\Http\Controllers\HoSoXeController;
use App\Http\Controllers\SlideController;
use App\Http\Controllers\ThongKeController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\HomePageController;
use App\Http\Controllers\SanPhamController;
use App\Http\Controllers\ChuongTrinhSaleController;
use App\Http\Controllers\Admin\ProductController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ===================== 👑 I. API HỆ THỐNG QUẢN TRỊ (ADMIN) =====================
|--------------------------------------------------------------------------
*/

Route::post('/dang-nhap', [\App\Http\Controllers\DangNhapController::class, 'login'])->middleware('throttle:10,1');
Route::post('/admin/login', [AdminController::class, 'loginAdmin'])->middleware('throttle:10,1');
Route::post('/staff/activate', [\App\Http\Controllers\EmployeeAccessController::class, 'complete'])
    ->middleware('throttle:5,1');

Route::group(['prefix' => 'admin', 'middleware' => ['auth:sanctum', 'admin.access', 'admin.2fa', 'admin.module']], function () {

    // Hệ thống & Xuất dữ liệu
    Route::post('khach-hang/xuat-excel', [AdminController::class, 'xuatExcelKhachHang']);
    Route::post('logout', [AdminController::class, 'logoutAdmin']);
    Route::get('/check-token', [AdminController::class, 'checkTokenAdmin']);

    // Profile Admin
    Route::get('profile/data', [AdminController::class, 'getProfile']);
    Route::post('profile/2fa/setup', [\App\Http\Controllers\AdminTwoFactorController::class, 'setup'])->middleware('throttle:5,1');
    Route::post('profile/2fa/enable', [\App\Http\Controllers\AdminTwoFactorController::class, 'enable'])->middleware('throttle:10,1');
    Route::post('profile/update', [AdminController::class, 'updateProfile']);
    Route::post('profile/update-avatar', [AdminController::class, 'updateProfileAvatar']);
    Route::post('profile/change-password', [AdminController::class, 'changePassword']);
    Route::post('hoa-don/chi-tiet', [PhieuDatLichController::class, 'hoaDonChiTiet']);

    // 🔑 CORE 1: QUẢN LÝ CHỨC VỤ (ROLES)
    Route::get('/chuc-vu/data', [ChucVuController::class, 'getData']);
    Route::post('/chuc-vu/create', [ChucVuController::class, 'store'])->middleware('permission:super_admin');
    Route::post('/chuc-vu/delete', [ChucVuController::class, 'destroyChucVu'])->middleware('permission:super_admin');
    Route::post('/chuc-vu/update', [ChucVuController::class, 'updateChucVu'])->middleware('permission:super_admin');
    Route::post('/chuc-vu/change-status', [ChucVuController::class, 'changeStatusChucVu'])->middleware('permission:super_admin');
    Route::post('/chuc-vu/search', [ChucVuController::class, 'searchChucVu']);

    // 🔑 CORE 2: QUẢN LÝ CHỨC NĂNG (PERMISSIONS SYSTEM)
    Route::get('/chuc-nang/data', [ChucNangController::class, 'getDataChucNang']);

    // 🔑 CORE 3: CẤU HÌNH PHÂN QUYỀN
    Route::get('/phan-quyen/chi-tiet-data', [PhanQuyenController::class, 'getData']);
    Route::post('/phan-quyen/create', [PhanQuyenController::class, 'createPhanQuyen'])->middleware('permission:super_admin');
    Route::post('/phan-quyen/delete', [PhanQuyenController::class, 'deletePhanQuyen'])->middleware('permission:super_admin');
    Route::post('/phan-quyen/update', [PhanQuyenController::class, 'updatePhanQuyen'])->middleware('permission:super_admin');

    // 👥 QUẢN LÝ NHÂN VIÊN WORKSHOP (Kỹ thuật viên, Remap-er, Cố vấn dịch vụ)
    Route::get('/nhan-vien/data', [NhanVienController::class, 'getDataNhanVien']);
    Route::post('/nhan-vien/search', [NhanVienController::class, 'searchNhanVien']);
    Route::post('/nhan-vien/create', [NhanVienController::class, 'storeNhanVien'])->middleware('permission:super_admin');
    Route::post('/nhan-vien/activation/resend', [NhanVienController::class, 'resendActivation'])->middleware('permission:super_admin');
    Route::post('/nhan-vien/password-reset', [NhanVienController::class, 'requestPasswordReset'])->middleware(['permission:super_admin', 'throttle:5,1']);
    Route::post('/nhan-vien/delete', [NhanVienController::class, 'destroyNhanVien'])->middleware('permission:super_admin');
    Route::post('/nhan-vien/update', [NhanVienController::class, 'updateNhanVien'])->middleware('permission:super_admin');
    Route::post('/nhan-vien/change-status', [NhanVienController::class, 'changeStatusNhanVien'])->middleware('permission:super_admin');

    // 🔐 QUẢN LÝ TÀI KHOẢN (khóa/mở khóa, đổi vai trò) - chỉ quản trị viên cao cấp
    Route::get('/workspace/tai-khoan', [\App\Http\Controllers\AccountController::class, 'danhSach'])->middleware('permission:super_admin');
    Route::get('/tai-khoan/nhat-ky', [\App\Http\Controllers\AuditLogController::class, 'index'])->middleware('permission:super_admin');
    Route::post('/tai-khoan/trang-thai', [\App\Http\Controllers\AccountController::class, 'doiTrangThai'])->middleware('permission:super_admin');
    Route::post('/tai-khoan/doi-vai-tro', [\App\Http\Controllers\AccountController::class, 'doiVaiTro'])->middleware('permission:super_admin');
    Route::post('/tai-khoan/dang-xuat-phien', [\App\Http\Controllers\AccountController::class, 'dangXuatTatCaPhien'])->middleware('permission:super_admin');
    Route::post('/tai-khoan/xoa-nhan-vien', [\App\Http\Controllers\AccountController::class, 'xoaNhanVien'])->middleware('permission:super_admin');

    // 🏎️ QUẢN LÝ KHÁCH HÀNG & CHỦ XE PORSCHE
    Route::get('/khach-hang/data', [KhachHangController::class, 'getDataKhachHang']);
    Route::post('/khach-hang/create', [KhachHangController::class, 'storeKhachHang']);
    Route::post('/khach-hang/phan-lead', [KhachHangController::class, 'assignLead']);
    Route::post('/khach-hang/delete', [KhachHangController::class, 'destroyKhachHang']);
    Route::post('/khach-hang/update', [KhachHangController::class, 'updateKhachHang']);
    Route::post('/khach-hang/change-status', [KhachHangController::class, 'changeStatusKhachHang']);
    Route::post('/khach-hang/search', [KhachHangController::class, 'searchKhachHang']);
    Route::post('/khach-hang/chi-tiet-lich-su-do/{id}', [KhachHangController::class, 'lichSuDoXeById']);

    // 🚗 ĐĂNG KÝ LÁI THỬ (nhân viên tư vấn xe xử lý)
    Route::get('/workspace/lai-thu', [\App\Http\Controllers\LaiThuController::class, 'adminData']);
    Route::post('/lai-thu/cap-nhat', [\App\Http\Controllers\LaiThuController::class, 'adminCapNhat']);

    // 🎟️ QUẢN LÝ MÃ GIẢM GIÁ
    Route::prefix('/khuyen-mai')->middleware('permission:super_admin')->group(function () {
        Route::get('/data', [\App\Http\Controllers\AdminVoucherController::class, 'index']);
        Route::post('/create', [\App\Http\Controllers\AdminVoucherController::class, 'store']);
        Route::post('/update', [\App\Http\Controllers\AdminVoucherController::class, 'update']);
        Route::post('/change-status', [\App\Http\Controllers\AdminVoucherController::class, 'changeStatus']);
        Route::delete('/delete/{id}', [\App\Http\Controllers\AdminVoucherController::class, 'destroy'])->whereNumber('id');
    });
    Route::get('/workspace/khuyen-mai', [\App\Http\Controllers\AdminVoucherController::class, 'index'])->middleware('permission:super_admin');

    // 🚘 LỊCH SỬ XE KHÁCH HÀNG (nâng cấp / thay đổi tại showroom)
    Route::get('/workspace/xe-khach-hang', [\App\Http\Controllers\XeKhachHangController::class, 'adminDanhSach']);
    Route::get('/xe-khach-hang/{id}/lich-su', [\App\Http\Controllers\XeKhachHangController::class, 'adminLichSu'])->whereNumber('id');
    Route::post('/xe-khach-hang/lich-su/them', [\App\Http\Controllers\XeKhachHangController::class, 'adminThemLichSu']);

    // 💬 CHAT VỚI KHÁCH HÀNG
    Route::get('/workspace/chat', [\App\Http\Controllers\ChatController::class, 'nhanVienDanhSach']);
    Route::get('/chat/{id}/tin-nhan', [\App\Http\Controllers\ChatController::class, 'nhanVienTinNhan'])->whereNumber('id')->middleware('throttle:240,1');
    Route::post('/chat/{id}/gui', [\App\Http\Controllers\ChatController::class, 'nhanVienGui'])->whereNumber('id')->middleware('throttle:60,1');
    Route::post('/chat/{id}/nhan', [\App\Http\Controllers\ChatController::class, 'nhanVienNhan'])->whereNumber('id');
    Route::post('/chat/{id}/dong', [\App\Http\Controllers\ChatController::class, 'nhanVienDong'])->whereNumber('id');

    // 🖼️ QUẢN LÝ SLIDE & BANNER MARKETING
    Route::get('/slide/data', [SlideController::class, 'getDataSlide']);
    Route::post('/slide/create', [SlideController::class, 'createSlide']);
    Route::post('/slide/update', [SlideController::class, 'updateSlide']);
    Route::post('/slide/delete', [SlideController::class, 'deleteSlide']);
    Route::post('/slide/change-status', [SlideController::class, 'changeStatusSlide']);

    // 📑 QUẢN LÝ HỒ SƠ BỆNH ÁN XE (HISTORY LOG / TUNING SPECIFICATION)
    Route::get('/ho-so-xe/data', [HoSoXeController::class, 'getDataHoSoXe']);
    Route::post('/ho-so-xe/tim-kiem', [HoSoXeController::class, 'timKiemHoSoXe']);
    Route::post('/ho-so-xe/create', [HoSoXeController::class, 'createHoSoXe']);
    Route::post('/ho-so-xe/update', [HoSoXeController::class, 'updateHoSoXe']);
    Route::post('/ho-so-xe/delete', [HoSoXeController::class, 'deleteHoSoXe']);
    Route::post('/ho-so-xe/change-status', [HoSoXeController::class, 'changeStatusHoSoXe']);

    // 📅 QUẢN LÝ LỊCH HẸN ĐỘ XE / BẢO DƯỠNG DETAIING
    Route::get('/lich-hen/data', [PhieuDatLichController::class, 'getLichHenData']);
    Route::post('/lich-hen/tim-kiem', [PhieuDatLichController::class, 'timKiemLichHen']);
    Route::post('/lich-hen/hoan-thanh', [PhieuDatLichController::class, 'hoanThanhLichHen'])->middleware('permission:service_advisor');
    Route::post('/lich-hen/create', [PhieuDatLichController::class, 'createLichHen']);
    Route::post('/lich-hen/xac-nhan', [PhieuDatLichController::class, 'xacNhanLichHen'])->middleware('permission:service_advisor');
    Route::post('/lich-hen/phan-cong', [PhieuDatLichController::class, 'phanCongLichHen'])->middleware('permission:service_advisor');
    Route::post('/lich-hen/doi-lich', [PhieuDatLichController::class, 'doiLichHen'])->middleware('permission:service_advisor');
    Route::post('/lich-hen/doi-chuyen-gia', [PhieuDatLichController::class, 'doiChuyenGia'])->middleware('permission:service_advisor');
    Route::post('/lich-hen/huy', [PhieuDatLichController::class, 'huyLichHen']);
    Route::post('/lich-hen/change-status', [PhieuDatLichController::class, 'changeStatusLichHen']);

    // ⏱️ QUẢN LÝ LỊCH CỦA CHUYÊN GIA / THỢ MÁY (ROSTER)
    Route::post('/lich-lam-viec/data/{id_chuyen_gia}', [LichLamViecController::class, 'getNgayLamViecChuyenGia']);
    Route::get('/lich-lam-viec-chuyen-gia/data', [LichLamViecController::class, 'getDataLichLamViecChuyenGia']);
    Route::post('/lich-lam-viec-chuyen-gia/create', [LichLamViecController::class, 'createLichLamViecChuyenGia']);

    // 👨‍🔧 QUẢN LÝ CHUYÊN GIA / TUNER ĐỘ XE CHÍNH
    Route::get('/chuyen-gia/data', [ChuyenGiaController::class, 'getDataChuyenGia']);
    Route::post('/chuyen-gia/create', [ChuyenGiaController::class, 'storeChuyenGia']);
    Route::post('/chuyen-gia/update', [ChuyenGiaController::class, 'updateChuyenGia']);
    Route::post('/chuyen-gia/delete', [ChuyenGiaController::class, 'destroyChuyenGia']);
    Route::post('/chuyen-gia/search', [ChuyenGiaController::class, 'searchChuyenGia']);
    Route::post('/chuyen-gia/change-status', [ChuyenGiaController::class, 'changeStatusChuyenGia']);

    // Quản lý sản phẩm, tồn kho và nhật ký biến động kho
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{id}', [ProductController::class, 'show']);
    Route::post('/products', [ProductController::class, 'store'])->middleware('permission:tao_san_pham');
    Route::put('/products/{id}', [ProductController::class, 'update'])->middleware('permission:sua_san_pham');
    Route::delete('/products/{id}', [ProductController::class, 'destroy'])->middleware('permission:xoa_san_pham');
    Route::post('/products/{id}/restock', [ProductController::class, 'restock'])->middleware('permission:inventory_manager');
    Route::post('/products/{id}/export-stock', [ProductController::class, 'exportStock'])->middleware('permission:inventory_manager');
    Route::get('/products/{id}/stock-history', [ProductController::class, 'stockHistory'])->middleware('permission:inventory_manager');

    // Quản lý Flash Sale và gói độ khuyến mãi
    Route::prefix('chuong-trinh-sale')->middleware('permission:sales_manager')->group(function () {
        Route::get('/data', [ChuongTrinhSaleController::class, 'index']);
        Route::get('/detail/{id}', [ChuongTrinhSaleController::class, 'show']);
        Route::post('/create', [ChuongTrinhSaleController::class, 'store']);
        Route::post('/change-status', [ChuongTrinhSaleController::class, 'changeStatus']);
        Route::delete('/delete/{id}', [ChuongTrinhSaleController::class, 'destroy']);
    });
    Route::post('/goi-do-xe/create', [GoiDoXeController::class, 'storeGoiDoXe'])->middleware('permission:sales_manager');

    // Xử lý đơn hàng xe
    Route::post('/don-hang/cap-nhat-trang-thai', [\App\Http\Controllers\DonHangController::class, 'capNhatTrangThai'])
        ->middleware('permission:sales_executive');
    Route::post('/don-hang/duyet-huy-hoan-kho', [\App\Http\Controllers\DonHangController::class, 'duyetHuyVaHoanKho'])
        ->middleware('permission:sales_manager');

    // 📦 QUẢN LÝ PHÒNG TRƯNG BÀY / KHU VỰC WORKSHOP (BAY ĐỘ XE)
    Route::get('/khu-vuc-workshop/data', [GoiDoXeController::class, 'getDataKhuVuc']);
    Route::post('/khu-vuc-workshop/search', [GoiDoXeController::class, 'searchKhuVuc']);
    Route::post('/khu-vuc-workshop/create', [GoiDoXeController::class, 'storeKhuVuc']);
    Route::post('/khu-vuc-workshop/delete', [GoiDoXeController::class, 'destroyKhuVuc']);
    Route::post('/khu-vuc-workshop/update', [GoiDoXeController::class, 'updateKhuVuc']);
    Route::post('/khu-vuc-workshop/change-status', [GoiDoXeController::class, 'changeStatusKhuVuc']);

    // 🛠️ QUẢN LÝ PHÂN LOẠI GÓI ĐỘ / HÃNG PHỤ TÙNG (Akrapovič, TechArt, Fi Exhaust...)
    Route::get('/hang-phu-tung/data', [PhuTungController::class, 'getDataPhuTung']);
    Route::post('/hang-phu-tung/search', [PhuTungController::class, 'searchPhuTung']);
    Route::post('/hang-phu-tung/create', [PhuTungController::class, 'storePhuTung'])->middleware('kho:quan_ly');
    Route::post('/hang-phu-tung/delete', [PhuTungController::class, 'destroyPhuTung'])->middleware('kho:quan_ly');
    Route::post('/hang-phu-tung/update', [PhuTungController::class, 'updatePhuTung'])->middleware('kho:quan_ly');
    Route::post('/hang-phu-tung/change-status', [PhuTungController::class, 'changeStatusPhuTung'])->middleware('kho:quan_ly');

    // 📈 THỐNG KÊ DOANH THU & ĐƠN HÀNG WORKSHOP
    Route::post('/thong-ke/lich-hen-theo-hang', [ThongKeController::class, 'getLichHenTheoHangPhuTung']);
    Route::post('/thong-ke/do-xe-theo-chuyen-gia', [ThongKeController::class, 'getLichDoXeTheoChuyenGia']);
    Route::post('/thong-ke/xe-theo-khu-vuc-workshop', [ThongKeController::class, 'getXeTheoKhuVuc']);
    Route::post('/thong-ke/khach-hang-theo-chuyen-gia', [ThongKeController::class, 'getKhachHangTheoChuyenGia']);
    Route::post('/thong-ke/lich-do-xe-theo-khu-vuc', [ThongKeController::class, 'getLichLamViecTheoKhuVuc']);

    // Dashboard Executive
    Route::get('/dashboard/data', [ThongKeController::class, 'getDashboardData'])->middleware('permission:executive');
    Route::get('/hoa-don/data', [HoaDonController::class, 'getDataHoaDon']);
    Route::prefix('workspace')->controller(\App\Http\Controllers\AdminWorkspaceController::class)->group(function () {
        Route::get('/dashboard', 'dashboard');
        Route::get('/doanh-thu', [\App\Http\Controllers\DoanhThuController::class, 'tongQuan']);
        Route::get('/doanh-thu/xuat', [\App\Http\Controllers\DoanhThuController::class, 'xuat']);
        Route::get('/lich-hen', 'lichHen');
        Route::get('/don-hang', 'donHang');
        Route::get('/hoa-don', 'hoaDon');
        Route::get('/khach-hang', 'khachHang');
        Route::get('/chuyen-gia', 'chuyenGia');
        Route::get('/lich-lam-viec', 'lichLamViec');
        Route::get('/nhan-vien', 'nhanVien')->middleware('permission:super_admin');
        Route::get('/nhan-vien/{id}/danh-gia', 'danhGiaNhanVien')->whereNumber('id')->middleware('permission:super_admin');
        Route::get('/khu-vuc', 'khuVuc');
        Route::get('/san-pham', 'sanPham');
    });
    Route::prefix('workspace/kho')->controller(\App\Http\Controllers\KhoController::class)->group(function () {
        Route::get('/', 'index');
        Route::middleware('kho:quan_ly')->group(function () {
            Route::post('/{loai}', 'store')->whereIn('loai', ['xe', 'phu-tung']);
            Route::post('/{loai}/{id}', 'update')->whereIn('loai', ['xe', 'phu-tung'])->whereNumber('id');
            Route::post('/{loai}/{id}/xoa', 'destroy')->whereIn('loai', ['xe', 'phu-tung'])->whereNumber('id');
        });
        Route::middleware('kho:nhap_xuat')->group(function () {
            Route::post('/{loai}/{id}/dieu-chinh', 'dieuChinh')->whereIn('loai', ['xe', 'phu-tung'])->whereNumber('id');
            Route::get('/{loai}/{id}/lich-su', 'lichSu')->whereIn('loai', ['xe', 'phu-tung'])->whereNumber('id');
        });
    });
    Route::get('/don-hang/{id}/chi-tiet', [\App\Http\Controllers\DonHangController::class, 'chiTietDonHangAdmin'])->whereNumber('id');
    Route::get('/don-hang/{id}/pdf', [\App\Http\Controllers\DonHangController::class, 'inHoaDonAdmin'])->whereNumber('id');
    Route::post('/kiem-tra-phieu-dat-lich', [PhieuDatLichController::class, 'kiemTraMaDatLich']);
});

/*
|--------------------------------------------------------------------------
| ===================== 👨‍🔧 II. API CHO CHUYÊN GIA / TUNER =====================
|--------------------------------------------------------------------------
*/
Route::post('chuyen-gia/login', [ChuyenGiaController::class, 'loginChuyenGia']);
Route::post('chuyen-gia/register', [ChuyenGiaController::class, 'registerChuyenGia']);
Route::post('chuyen-gia/kich-hoat', [ChuyenGiaController::class, 'kichHoatChuyenGia']);
Route::post('chuyen-gia/quen-mat-khau', [ChuyenGiaController::class, 'quenMatKhauChuyenGia'])->middleware('throttle:5,1');
Route::post('chuyen-gia/doi-mat-khau', [ChuyenGiaController::class, 'doiMatKhauChuyenGia'])->middleware('throttle:5,1');

Route::group(['prefix' => '/chuyen-gia', 'middleware' => ['auth:sanctum', 'expert.access']], function () {
    Route::post('logout', [ChuyenGiaController::class, 'logoutChuyenGia']);
    Route::get('/check-token', [ChuyenGiaController::class, 'checkTokenChuyenGia']);

    // Quản Lý Khách Hàng Thuộc Cố Vấn Của Mình
    Route::get('/khach-hang/data', [ChuyenGiaController::class, 'getDataKhachHang']);
    Route::post('/khach-hang/lich-su-do', [ChuyenGiaController::class, 'getLichSuDoXe']);
    Route::post('/khach-hang/tim-kiem', [ChuyenGiaController::class, 'timKiemKhachHang']);

    // Cá nhân Profile
    Route::get('/profile/data', [ChuyenGiaController::class, 'getProfile']);
    Route::post('/profile/update', [ChuyenGiaController::class, 'updateProfile']);
    Route::post('/profile/update-avatar', [ChuyenGiaController::class, 'updateProfileAvatar']);
    Route::post('/profile/change-password', [ChuyenGiaController::class, 'changePassword']);

    // Quản lý Workflow & Tiến độ nâng cấp xe
    Route::get('/bang-lam-viec', [ChuyenGiaWorkspaceController::class, 'bangLamViec']);
    Route::get('/khu-vuc-workshop/tong-quan', [ChuyenGiaWorkspaceController::class, 'khuVucWorkshop']);
    Route::get('/khach-hang-phu-trach', [ChuyenGiaWorkspaceController::class, 'khachHangPhuTrach']);
    Route::post('/khach-hang-phu-trach/thong-so', [ChuyenGiaWorkspaceController::class, 'luuThongSoTuning']);
    Route::post('/khach-hang-phu-trach/ghi-chu', [ChuyenGiaWorkspaceController::class, 'luuGhiChuKhach']);
    Route::post('/lich-dat-do/tien-do', [ChuyenGiaWorkspaceController::class, 'capNhatTienDo']);
    Route::get('/lich-dat-do/data', [ChuyenGiaController::class, 'getDataLichHenDoXe']);
    Route::post('/lich-dat-do/cap-nhat', [ChuyenGiaController::class, 'capNhatTrangThaiLichHen']);
    Route::post('/lich-lam-viec/dang-ky', [ChuyenGiaController::class, 'dangKyCaLamViec']);
    Route::post('/lich-lam-viec/xoa', [ChuyenGiaController::class, 'xoaCaLamViec']);
    Route::get('/khu-vuc-workshop/data', [ChuyenGiaController::class, 'getDataKhuVucWorkshop']);
    Route::get('/hang-phu-tung/data', [ChuyenGiaController::class, 'getDataHangPhuTung']);
    Route::get('/lich-lam-viec/data', [ChuyenGiaController::class, 'getDataLichLamViecCaNhan']);
    Route::get('/ho-so-xe/data', [ChuyenGiaController::class, 'getDataHoSoXeCuaChuyenGia']);
    Route::post('/ho-so-xe/create', [ChuyenGiaController::class, 'createHoSoXe']);
    Route::post('/ho-so-xe/update', [ChuyenGiaController::class, 'updateHoSoXe']);
});

/*
|--------------------------------------------------------------------------
| ===================== 🏎️ III. API KHÁCH HÀNG (CHỦ XE PORSCHE) =====================
|--------------------------------------------------------------------------
*/
Route::post('khach-hang/login', [KhachHangController::class, 'loginKhachHang']);
Route::post('khach-hang/register', [KhachHangController::class, 'registerKhachHang']);
Route::post('khach-hang/kich-hoat', [KhachHangController::class, 'kichHoatKhachHang']);
Route::post('khach-hang/quen-mat-khau', [KhachHangController::class, 'quenMatKhauKhachHang'])->middleware('throttle:5,1');
Route::post('khach-hang/doi-mat-khau', [KhachHangController::class, 'doiMatKhauKhachHang'])->middleware('throttle:5,1');

Route::group(['prefix' => '/khach-hang', 'middleware' => ['auth:sanctum', 'customer.access']], function () {
    Route::post('logout', [KhachHangController::class, 'logoutKhachHang']);
    Route::post('logout-all', [KhachHangController::class, 'logoutAllKhachHang']);
    Route::get('/check-token', [KhachHangController::class, 'checkTokenKhachHang']);

    // Khách hàng quản lý Profile & Garage cá nhân
    Route::get('profile/data', [KhachHangController::class, 'getProfile']);
    Route::post('profile/update', [KhachHangController::class, 'updateProfile']);
    Route::post('profile/update-avatar', [KhachHangController::class, 'updateProfileAvatar']);
    Route::post('profile/change-password', [KhachHangController::class, 'changePassword']);
    Route::get('vouchers', [KhachHangController::class, 'getMyVouchers']);
    Route::get('lai-thu', [\App\Http\Controllers\LaiThuController::class, 'cuaToi']);

    // Đánh giá sản phẩm và chuyên gia (chỉ khách đã mua / đã hoàn thành lịch)
    Route::get('/danh-gia/dieu-kien', [\App\Http\Controllers\ReviewController::class, 'dieuKien']);
    Route::post('/danh-gia/san-pham', [\App\Http\Controllers\ReviewController::class, 'guiSanPham'])->middleware('throttle:10,1');
    Route::post('/danh-gia/chuyen-gia', [\App\Http\Controllers\ReviewController::class, 'guiChuyenGia'])->middleware('throttle:10,1');

    // Chat với nhân viên
    Route::get('/chat/hien-tai', [\App\Http\Controllers\ChatController::class, 'khachHienTai'])->middleware('throttle:120,1');
    Route::post('/chat/ket-noi', [\App\Http\Controllers\ChatController::class, 'khachKetNoi'])->middleware('throttle:20,1');
    Route::get('/chat/{id}/tin-nhan', [\App\Http\Controllers\ChatController::class, 'khachTinNhan'])->whereNumber('id')->middleware('throttle:240,1');
    Route::post('/chat/{id}/gui', [\App\Http\Controllers\ChatController::class, 'khachGui'])->whereNumber('id')->middleware('throttle:30,1');
    Route::post('/chat/{id}/dong', [\App\Http\Controllers\ChatController::class, 'khachDong'])->whereNumber('id');
    Route::post('/chat/{id}/danh-gia', [\App\Http\Controllers\ChatController::class, 'khachDanhGia'])->whereNumber('id')->middleware('throttle:10,1');

    // Quản lý xe trong garage
    Route::get('/xe', [\App\Http\Controllers\XeKhachHangController::class, 'index']);
    Route::post('/xe', [\App\Http\Controllers\XeKhachHangController::class, 'store']);
    Route::put('/xe/{id}', [\App\Http\Controllers\XeKhachHangController::class, 'update'])->whereNumber('id');
    Route::delete('/xe/{id}', [\App\Http\Controllers\XeKhachHangController::class, 'destroy'])->whereNumber('id');
    Route::get('/xe/{id}/lich-su', [\App\Http\Controllers\XeKhachHangController::class, 'lichSu'])->whereNumber('id');

    // Theo dõi tiến độ đơn hàng
    Route::get('/lich-hen/data', [KhachHangController::class, 'getDataLichHenCuaToi']);

    // Đặt lịch Workshop & Nâng cấp
    Route::get('/workshop/options', [PhieuDatLichController::class, 'getWorkshopBookingOptions']);
    Route::post('/dat-lich-kham', [PhieuDatLichController::class, 'datLichKhamBenhNhan']);
    Route::post('/huy-lich-kham', [PhieuDatLichController::class, 'huyLichKhamBenhNhan']);
    Route::post('/chuyen-gia/by-hang-phu-tung', [PhieuDatLichController::class, 'getBacSiTheoChuyenKhoa']);

    // Đặt mua xe, áp dụng voucher và theo dõi đơn hàng
    Route::post('/dat-mua-xe', [\App\Http\Controllers\DonHangController::class, 'datMuaXe']);
    Route::post('/dat-don-hang', [\App\Http\Controllers\DonHangController::class, 'datDonHang']);
    Route::post('/ap-ma-giam-gia', [\App\Http\Controllers\DonHangController::class, 'apMaGiamGia']);
    Route::get('/vnpay/xac-nhan', [\App\Http\Controllers\VnpayController::class, 'confirmReturn']);
    Route::post('/don-hang/yeu-cau-huy', [\App\Http\Controllers\DonHangController::class, 'khachYeuCauHuy']);
    Route::get('/don-hang/cua-toi', [\App\Http\Controllers\DonHangController::class, 'donHangCuaToi']);
    Route::get('/don-hang/{id}/chi-tiet', [\App\Http\Controllers\DonHangController::class, 'chiTietDonHang'])->whereNumber('id');
    Route::get('/don-hang/{id}/pdf', [\App\Http\Controllers\DonHangController::class, 'inHoaDon'])->whereNumber('id');
    Route::get('/lich-su-mua-hang', [HoaDonController::class, 'getLichSuMuaHangKhachHang']);

    // 🤖 LỊCH SỬ CHAT VÀ XÓA LỊCH SỬ (Bắt buộc phải đăng nhập)
    Route::get('/ai/history', [AiController::class, 'getHistory']);
    Route::delete('/ai/clear-history', [AiController::class, 'clearHistory']);
});

/*
|--------------------------------------------------------------------------
| ===================== 🌐 IV. API CLIENT (PORTAL WEB CÔNG KHAI) =====================
|--------------------------------------------------------------------------
*/
// 🔥 🤖 ROUTE CHATBOT TRỢ LÝ AI (Công khai - Cho phép cả khách vãng lai trải nghiệm)
Route::post('/ai/ask', [AiController::class, 'askAI'])->middleware('throttle:20,1');
Route::post('/lai-thu/dang-ky', [\App\Http\Controllers\LaiThuController::class, 'dangKy'])->middleware('throttle:5,1');
Route::get('/webhooks/vnpay', [\App\Http\Controllers\VnpayController::class, 'ipn']);

Route::get('/flash-sale/active', [ChuongTrinhSaleController::class, 'getActiveFlashSale']);
Route::get('/goi-do-xe/khuyen-mai-active', [GoiDoXeController::class, 'getGoiDoKhuyenMaiActive']);

Route::get('/home-page/data', [HomePageController::class, 'homePageData']);
Route::get('/client/hang-phu-tung/data', [HomePageController::class, 'getChuyenKhoaClient']);
Route::get('/client/hang-phu-tung/chi-tiet/{id}', [HomePageController::class, 'getChuyenKhoaClientById']);
Route::get('/client/chuyen-gia-tuning/data', [HomePageController::class, 'getBacSiClient']);
Route::get('/client/chuyen-gia-tuning/chi-tiet/{id}', [HomePageController::class, 'getBacSiClientByIds']);
Route::get('/client/chuyen-gia-tuning/{id}/khung-gio', [PhieuDatLichController::class, 'getKhungGioChuyenGia'])->whereNumber('id');
Route::get('/client/goi-do/data', [HomePageController::class, 'getGoiDoClient']);
Route::get('/client/goi-do/chi-tiet/{id}', [HomePageController::class, 'getGoiDoClientById']);
Route::get('/client/phu-tung/data', [HomePageController::class, 'getPhuTungClient']);
Route::get('/client/phu-tung/chi-tiet/{id}', [HomePageController::class, 'getPhuTungClientById']);
Route::get('/client/mau-xe/data', [HomePageController::class, 'getMauXeClient']);

// 🏎️ 🟢 SẢN PHẨM / XE PORSCHE (CÔNG KHAI - MỚI BỔ SUNG)
Route::get('/san-pham', [SanPhamController::class, 'index']);
Route::get('/san-pham/{id}', [SanPhamController::class, 'show']);

// Xem đánh giá công khai: loai = san_pham | phu_tung | chuyen_gia
Route::get('/danh-gia/{loai}/{id}', [\App\Http\Controllers\ReviewController::class, 'danhSach'])
    ->whereIn('loai', ['san_pham', 'phu_tung', 'chuyen_gia'])->whereNumber('id');
/*
|--------------------------------------------------------------------------
| ===================== ⚙️ V. CRONJOB / WEBHOOK AUTOMATION =====================
|--------------------------------------------------------------------------
*/