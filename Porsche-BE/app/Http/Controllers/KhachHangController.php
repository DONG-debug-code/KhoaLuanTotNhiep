<?php

namespace App\Http\Controllers;

use App\Services\VoucherService;
use App\Services\SalesVisibility;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Exception;

class KhachHangController extends Controller
{
    private const OTP_QUEN_MAT_KHAU_PHUT = 10;
    private const OTP_QUEN_MAT_KHAU_SO_LAN_NHAP = 5;

    // =========================================================================
    // I. API HỆ THỐNG QUẢN TRỊ (ADMIN) & CHUYÊN GIA ĐIỀU HÀNH KHÁCH HÀNG
    // =========================================================================

    public function getDataKhachHang(Request $request): JsonResponse
    {
        try {
            $data = DB::table('users')
                ->join('vai_tros', 'vai_tros.id', '=', 'users.vai_tro_id')
                ->whereIn('vai_tros.ma_vai_tro', ['customer', 'vip_customer'])
                ->select('users.id', 'ho_ten', 'email', 'so_dien_thoai', 'dia_chi', 'trang_thai', 'users.created_at')
                ->orderBy('users.id', 'desc')
                ->when($request->user() instanceof Admin, function ($query) use ($request) {
                    $visibleIds = app(SalesVisibility::class)->visibleCustomerIds($request->user());
                    if ($visibleIds !== null) {
                        $query->whereIn('users.id', $visibleIds);
                    }
                })
                ->get();

            return response()->json(['status' => true, 'data' => $data], 200);
        } catch (Exception $e) {
            Log::error('Lỗi getDataKhachHang: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Không thể tải danh sách khách hàng.'], 500);
        }
    }

    public function assignLead(Request $request): JsonResponse
    {
        $data = $request->validate([
            'khach_hang_id' => 'required|integer|exists:users,id',
            'admin_id' => 'nullable|integer|exists:admins,id',
        ]);
        $manager = $request->user();
        if (!$manager instanceof Admin || !$manager->hasRole('sales_manager')) {
            return response()->json(['status' => false, 'message' => 'Chỉ Trưởng phòng kinh doanh được phân lead.'], 403);
        }
        $customer = DB::table('users')
            ->join('vai_tros', 'vai_tros.id', '=', 'users.vai_tro_id')
            ->where('users.id', $data['khach_hang_id'])
            ->whereIn('vai_tros.ma_vai_tro', ['customer', 'vip_customer'])
            ->exists();
        if (!$customer) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy khách hàng hợp lệ.'], 404);
        }

        $eligibleIds = app(SalesVisibility::class)->assignableStaff($manager)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $targetId = $data['admin_id'] ?? null;
        if ($targetId !== null && !in_array((int) $targetId, $eligibleIds, true)) {
            return response()->json(['status' => false, 'message' => 'Chỉ được phân lead cho bản thân hoặc nhân viên báo cáo trực tiếp.'], 422);
        }

        DB::table('users')->where('id', $data['khach_hang_id'])->update([
            'assigned_to_admin_id' => $targetId,
            'updated_at' => now(),
        ]);

        return response()->json(['status' => true, 'message' => 'Đã cập nhật người phụ trách khách hàng.']);
    }

    public function storeKhachHang(Request $request): JsonResponse
    {
        $request->validate([
            'ho_ten'        => 'required|string|max:255',
            'email'         => [
                'required',
                'email',
                'unique:users,email',
                function ($attribute, $value, $fail) {
                    foreach (['admins', 'chuyen_gias'] as $table) {
                        if (DB::table($table)->where('email', $value)->exists()) {
                            $fail('Email đã được sử dụng.');
                            return;
                        }
                    }
                },
            ],
            'so_dien_thoai' => 'required|string|regex:/^([0-9\s\-\+\(\)]*)$/|min:10|max:20',
            'password'      => 'required|string|min:6',
            'dia_chi'       => 'nullable|string|max:500'
        ]);

        try {
            DB::table('users')->insert([
                'ho_ten'        => $request->ho_ten,
                'email'         => $request->email,
                'so_dien_thoai' => $request->so_dien_thoai,
                'password'      => Hash::make($request->password),
                'dia_chi'       => $request->dia_chi,
                'vai_tro_id'     => 3, // Mặc định là vai trò Khách hàng
                'trang_thai'    => 1,
                'created_at'    => now(),
                'updated_at'    => now()
            ]);

            return response()->json(['status' => true, 'message' => 'Thêm tài khoản khách hàng thành công.'], 201);
        } catch (Exception $e) {
            Log::error('Lỗi storeKhachHang: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Lỗi hệ thống, không thể tạo khách hàng.'], 500);
        }
    }

    public function updateKhachHang(Request $request): JsonResponse
    {
        $request->validate([
            'id'            => 'required|integer|exists:users,id',
            'ho_ten'        => 'required|string|max:255',
            'email'         => [
                'required',
                'email',
                Rule::unique('users', 'email')->ignore($request->id),
                function ($attribute, $value, $fail) {
                    foreach (['admins', 'chuyen_gias'] as $table) {
                        if (DB::table($table)->where('email', $value)->exists()) {
                            $fail('Email đã được sử dụng.');
                            return;
                        }
                    }
                },
            ],
            'so_dien_thoai' => 'required|string|min:10|max:20',
            'dia_chi'       => 'nullable|string|max:500',
            'password'      => 'nullable|string|min:6'
        ]);

        try {
            $updateData = [
                'ho_ten'        => $request->ho_ten,
                'email'         => $request->email,
                'so_dien_thoai' => $request->so_dien_thoai,
                'dia_chi'       => $request->dia_chi,
                'updated_at'    => now()
            ];

            if ($request->filled('password')) {
                $updateData['password'] = Hash::make($request->password);
            }

            DB::table('users')->where('id', $request->id)->update($updateData);

            return response()->json(['status' => true, 'message' => 'Cập nhật thông tin khách hàng thành công.'], 200);
        } catch (Exception $e) {
            Log::error('Lỗi updateKhachHang: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Không thể cập nhật thông tin khách hàng.'], 500);
        }
    }

    public function destroyKhachHang(Request $request): JsonResponse
    {
        $request->validate(['id' => 'required|integer|exists:users,id']);

        DB::beginTransaction();
        try {
            DB::table('personal_access_tokens')
                ->where('tokenable_id', $request->id)
                ->where('tokenable_type', 'App\Models\User') // 👈 Đổi App\Models\User
                ->delete();

            DB::table('users')->where('id', $request->id)->delete();

            DB::commit();
            return response()->json(['status' => true, 'message' => 'Xóa vĩnh viễn tài khoản khách hàng thành công.'], 200);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Lỗi destroyKhachHang: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Lỗi xung đột dữ liệu lịch sử, không thể xóa khách hàng này.'], 500);
        }
    }

    public function changeStatusKhachHang(Request $request): JsonResponse
    {
        $request->validate([
            'id' => 'required|integer|exists:users,id',
            'ly_do' => 'required|string|min:3|max:500',
        ]);
        try {
            $user = DB::table('users')->where('id', $request->id)->first();
            $newStatus = ($user->trang_thai == 1) ? 0 : 1;
            $error = app(\App\Services\AccountService::class)->setActive(
                'khach_hang',
                (int) $request->id,
                $newStatus === 1,
                $request->user(),
                $request->ly_do,
                $request->ip(),
                $request->userAgent()
            );
            if ($error) {
                return response()->json(['status' => false, 'message' => $error], 422);
            }

            return response()->json([
                'status' => true,
                'trang_thai_moi' => $newStatus,
                'message' => 'Thay đổi trạng thái và xử lý phiên đăng nhập thành công.'
            ], 200);
        } catch (Exception $e) {
            Log::error('Lỗi changeStatusKhachHang: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function searchKhachHang(Request $request): JsonResponse
    {
        try {
            $key = (string) $request->input('value', '');
            $data = DB::table('users')
                ->join('vai_tros', 'vai_tros.id', '=', 'users.vai_tro_id')
                ->where(function ($query) use ($key) {
                    $query->where('ho_ten', 'LIKE', "%{$key}%")
                        ->orWhere('email', 'LIKE', "%{$key}%")
                        ->orWhere('so_dien_thoai', 'LIKE', "%{$key}%");
                })
                ->whereIn('vai_tros.ma_vai_tro', ['customer', 'vip_customer'])
                ->when($request->user() instanceof Admin, function ($query) use ($request) {
                    $visibleIds = app(SalesVisibility::class)->visibleCustomerIds($request->user());
                    if ($visibleIds !== null) {
                        $query->whereIn('users.id', $visibleIds);
                    }
                })
                ->orderBy('users.id', 'desc')
                ->limit(100)
                ->get(['users.id', 'users.ho_ten', 'users.email', 'users.so_dien_thoai', 'users.dia_chi', 'users.trang_thai']);

            return response()->json(['status' => true, 'data' => $data], 200);
        } catch (Exception $e) {
            return response()->json(['status' => false, 'message' => 'Lỗi tìm kiếm nâng cao.'], 500);
        }
    }

    public function lichSuDoXeById(Request $request, int $id): JsonResponse
    {
        try {
            if ($request->user() instanceof Admin) {
                $visibleIds = app(SalesVisibility::class)->visibleCustomerIds($request->user());
                if ($visibleIds !== null && !in_array($id, $visibleIds, true)) {
                    return response()->json(['status' => false, 'message' => 'Không tìm thấy khách hàng.'], 404);
                }
            }

            $data = DB::table('ho_so_xes')
                ->join('phieu_dat_lichs', 'ho_so_xes.id_phieu_dat_lich', '=', 'phieu_dat_lichs.id')
                ->join('chuyen_gias', 'phieu_dat_lichs.id_chuyen_gia', '=', 'chuyen_gias.id')
                ->select('ho_so_xes.*', 'chuyen_gias.ho_ten as ten_chuyen_gia', 'phieu_dat_lichs.ma_dat_lich')
                ->where('ho_so_xes.id_khach_hang', $id)
                ->orderBy('ho_so_xes.id', 'desc')
                ->get();

            return response()->json(['status' => true, 'data' => $data], 200);
        } catch (Exception $e) {
            return response()->json(['status' => false, 'message' => 'Không thể kết xuất lịch sử nâng cấp cấu hình xe.'], 500);
        }
    }


    // =========================================================================
    // II. API PHÂN HỆ PORTAL KHÁCH HÀNG & THỦ TỤC XÁC THỰC
    // =========================================================================

    public function loginKhachHang(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string'
        ]);

        try {
            $user = DB::table('users')->where('email', $request->email)->first();

            if (!$user || !Hash::check($request->password, $user->password)) {
                app(\App\Services\AuditLogService::class)->record(
                    null,
                    'login_failed',
                    'khach_hang',
                    $user?->id,
                    null,
                    ['email' => $request->email, 'result' => 'invalid_credentials'],
                    null,
                    $request->ip(),
                    $request->userAgent()
                );
                return response()->json(['status' => false, 'message' => 'Thông tin đăng nhập không chính xác.'], 401);
            }

            if ($user->trang_thai != 1) {
                app(\App\Services\AuditLogService::class)->record(
                    null,
                    'login_failed',
                    'khach_hang',
                    (int) $user->id,
                    null,
                    ['email' => $request->email, 'result' => 'locked_account'],
                    null,
                    $request->ip(),
                    $request->userAgent()
                );
                return response()->json(['status' => false, 'message' => 'Tài khoản của bạn đã bị khóa hoặc chưa được kích hoạt.'], 403);
            }

            $token = Str::random(60);
            DB::table('personal_access_tokens')->insert([
                'tokenable_type' => 'App\Models\User', // 👈 Đã sửa thành App\Models\User
                'tokenable_id'   => $user->id,
                'name'           => 'KhachHang_AuthToken',
                'token'          => hash('sha256', $token),
                'abilities'      => json_encode(['*']),
                'created_at'     => now(),
                'updated_at'     => now()
            ]);
            app(\App\Services\AuditLogService::class)->record(
                (int) $user->id,
                'login_succeeded',
                'khach_hang',
                (int) $user->id,
                null,
                ['email' => $user->email],
                null,
                $request->ip(),
                $request->userAgent()
            );

            return response()->json([
                'status'       => true,
                'message'      => 'Đăng nhập thành công.',
                'access_token' => $token,
                'token_type'   => 'Bearer',
                'user'         => [
                    'id'     => $user->id,
                    'ho_ten' => $user->ho_ten,
                    'email'  => $user->email
                ]
            ], 200);
        } catch (Exception $e) {
            Log::error('Lỗi loginKhachHang: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Lỗi kết nối máy chủ xác thực.'], 500);
        }
    }

    public function registerKhachHang(Request $request): JsonResponse
    {
        $request->validate([
            'ho_ten'        => 'required|string|max:255',
            'email'         => ['required', 'email', 'unique:users,email', function ($attribute, $value, $fail) {
                if (\App\Support\AccountRole::isReservedForInternal($value)) {
                    $fail('Email này thuộc tên miền nội bộ, vui lòng dùng email cá nhân (ví dụ @gmail.com).');
                    return;
                }
                foreach (['admins', 'chuyen_gias'] as $table) {
                    if (DB::table($table)->where('email', $value)->exists()) {
                        $fail('Email đã được sử dụng.');
                        return;
                    }
                }
            }],
            'so_dien_thoai' => 'required|string|min:10|max:15',
            'password'      => 'required|string|min:6|confirmed'
        ]);

        DB::beginTransaction();
        try {
            $maKichHoat = Str::upper(Str::random(6));
            $customerRoleId = DB::table('vai_tros')
                ->where('ma_vai_tro', 'customer')
                ->value('id');

            if (!$customerRoleId) {
                throw new Exception('Không tìm thấy vai trò khách hàng để tạo tài khoản.');
            }

            $khachHangId = DB::table('users')->insertGetId([
                'ho_ten'        => $request->ho_ten,
                'email'         => $request->email,
                'so_dien_thoai' => $request->so_dien_thoai,
                'password'      => Hash::make($request->password),
                'vai_tro_id'    => $customerRoleId,
                'trang_thai'    => 0, // Chờ kích hoạt
                'ma_kich_hoat'  => $maKichHoat,
                'created_at'    => now(),
                'updated_at'    => now()
            ]);

            $now = now();
            $vouchers = DB::table('phieu_giam_gias')
                ->where('trang_thai', true)
                ->where(function ($query) {
                    $query->whereNull('nhom')->orWhereNotIn('nhom', ['chao_mung', 'chi_tieu']);
                })
                ->where(function ($query) use ($now) {
                    $query->whereNull('ngay_bat_dau')->orWhere('ngay_bat_dau', '<=', $now);
                })
                ->where(function ($query) use ($now) {
                    $query->whereNull('ngay_ket_thuc')->orWhere('ngay_ket_thuc', '>=', $now);
                })
                ->whereRaw(
                    '(SELECT COUNT(*) FROM lich_su_su_dung_phieus WHERE phieu_id = phieu_giam_gias.id AND trang_thai = ?) < phieu_giam_gias.so_luong',
                    ['da_su_dung']
                )
                ->orderBy('id')
                ->get();

            if ($vouchers->isNotEmpty()) {
                DB::table('user_vouchers')->insert(
                    $vouchers->map(fn ($voucher) => [
                        'user_id' => $khachHangId,
                        'phieu_id' => $voucher->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all()
                );
            }

            $welcomeVoucher = app(VoucherService::class)->grantWelcome($khachHangId, $now);
            if ($welcomeVoucher) {
                $vouchers->prepend($welcomeVoucher);
            }

            Mail::send('emails.kich_hoat', [
                'ho_ten' => $request->ho_ten,
                'ma' => $maKichHoat,
                'vouchers' => $vouchers,
            ], function ($message) use ($request) {
                $message->to($request->email)->subject('🏁 Kích hoạt tài khoản Porsche Workshop Portal');
            });

            DB::commit();
            return response()->json(['status' => true, 'message' => 'Đăng ký thành công. Vui lòng kiểm tra Email để nhận mã kích hoạt.'], 201);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Lỗi registerKhachHang: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Đăng ký thất bại. Xin thử lại sau.'], 500);
        }
    }

    public function kichHoatKhachHang(Request $request): JsonResponse
    {
        $request->validate([
            'email'        => 'required|email|exists:users,email',
            'ma_kich_hoat' => 'required|string|size:6'
        ]);

        try {
            $user = DB::table('users')->where('email', $request->email)->first();

            if ($user->ma_kich_hoat !== strtoupper($request->ma_kich_hoat)) {
                return response()->json(['status' => false, 'message' => 'Mã xác nhận không trùng khớp.'], 400);
            }

            DB::table('users')->where('id', $user->id)->update([
                'trang_thai'   => 1,
                'ma_kich_hoat' => null,
                'updated_at'   => now()
            ]);

            return response()->json(['status' => true, 'message' => 'Kích hoạt tài khoản thành công. Bạn hiện có thể đăng nhập.'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => false, 'message' => 'Không thể kích hoạt tài khoản vào lúc này.'], 500);
        }
    }

    public function quenMatKhauKhachHang(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|email|exists:users,email']);

        try {
            $otp = Str::upper(Str::random(6));

            DB::table('password_resets')->updateOrInsert(
                ['email' => $request->email],
                [
                    'token'      => Hash::make($otp),
                    'created_at' => now()
                ]
            );
            RateLimiter::clear('doi-mat-khau:' . $request->email);

            Mail::send('emails.quen_mat_khau', [
                'email'  => $request->email,
                'otp'    => $otp,
                'phut'   => self::OTP_QUEN_MAT_KHAU_PHUT,
            ], function ($message) use ($request) {
                $message->to($request->email)->subject('🔑 Mã OTP khôi phục mật khẩu Porsche Workshop');
            });

            return response()->json(['status' => true, 'message' => 'Mã OTP khôi phục mật khẩu đã được gửi vào Email của bạn.'], 200);
        } catch (Exception $e) {
            Log::error('Lỗi quenMatKhauKhachHang: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Trục trặc dịch vụ Mail OTP.'], 500);
        }
    }

    public function doiMatKhauKhachHang(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => 'required|email|exists:users,email',
            'token'    => 'required|string|size:6',
            'password' => 'required|string|min:6|confirmed'
        ]);

        $khoaGioiHan = 'doi-mat-khau:' . $request->email;
        if (RateLimiter::tooManyAttempts($khoaGioiHan, self::OTP_QUEN_MAT_KHAU_SO_LAN_NHAP)) {
            return response()->json(['status' => false, 'message' => 'Bạn đã nhập sai quá nhiều lần. Vui lòng yêu cầu mã OTP mới.'], 429);
        }

        try {
            $resetRecord = DB::table('password_resets')
                ->where('email', $request->email)
                ->where('created_at', '>=', now()->subMinutes(self::OTP_QUEN_MAT_KHAU_PHUT))
                ->first();

            if (!$resetRecord || !Hash::check(Str::upper(trim($request->token)), $resetRecord->token)) {
                RateLimiter::hit($khoaGioiHan, self::OTP_QUEN_MAT_KHAU_PHUT * 60);
                return response()->json(['status' => false, 'message' => 'Mã OTP đã hết hạn hoặc không đúng.'], 400);
            }

            RateLimiter::clear($khoaGioiHan);

            DB::table('users')->where('email', $request->email)->update([
                'password'   => Hash::make($request->password),
                'updated_at' => now()
            ]);

            DB::table('password_resets')->where('email', $request->email)->delete();

            return response()->json(['status' => true, 'message' => 'Đổi mật khẩu tài khoản thành công.'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => false, 'message' => 'Đổi mật khẩu thất bại.'], 500);
        }
    }

    public function logoutKhachHang(Request $request): JsonResponse
    {
        try {
            $hashedToken = hash('sha256', $request->bearerToken());
            DB::table('personal_access_tokens')->where('token', $hashedToken)->delete();

            return response()->json(['status' => true, 'message' => 'Đăng xuất phiên làm việc hiện tại thành công.'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => false, 'message' => 'Lỗi kết thúc phiên hoạt động.'], 500);
        }
    }

    public function logoutAllKhachHang(Request $request): JsonResponse
    {
        try {
            $khachHangId = $request->attributes->get('id_khach_hang') ?? $request->user()->id;

            DB::table('personal_access_tokens')
                ->where('tokenable_id', $khachHangId)
                ->where('tokenable_type', 'App\Models\User')
                ->delete();

            return response()->json(['status' => true, 'message' => 'Đã thu hồi quyền truy cập và hủy phiên trên toàn bộ các thiết bị.'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => false, 'message' => 'Xử lý lỗi hệ thống đăng xuất.'], 500);
        }
    }

    public function checkTokenKhachHang(Request $request): JsonResponse
    {
        return response()->json([
            'status'  => true,
            'message' => 'Phiên làm việc Porsche Portal hợp lệ.',
            'time'    => now()
        ], 200);
    }

    public function getProfile(Request $request): JsonResponse
    {
        $khachHangId = $request->attributes->get('id_khach_hang') ?? $request->user()->id;

        try {
            $profile = DB::table('users')
                ->select('id', 'ho_ten', 'email', 'so_dien_thoai', 'dia_chi', 'avatar', 'created_at')
                ->where('id', $khachHangId)
                ->first();

            $garage = collect();
            if (Schema::hasTable('xe_khach_hangs')) {
                $tuningByPlate = collect();
                if (Schema::hasTable('thong_so_tuning_xes')) {
                    $tuningByPlate = DB::table('thong_so_tuning_xes')
                        ->where('khach_key', 'u' . $khachHangId)
                        ->orderByDesc('updated_at')
                        ->orderByDesc('id')
                        ->get()
                        ->groupBy(fn ($item) => mb_strtoupper(trim((string) $item->bien_so_xe)));
                }

                $garage = DB::table('xe_khach_hangs')
                    ->where('user_id', $khachHangId)
                    ->orderByDesc('id')
                    ->get()
                    ->map(function ($xe) use ($tuningByPlate) {
                        $plate = mb_strtoupper(trim((string) $xe->bien_so_xe));
                        $tuning = $tuningByPlate->get($plate, collect())
                            ->unique('hang_muc')
                            ->map(fn ($item) => [
                                'hang_muc' => $item->hang_muc,
                                'truoc' => $item->gia_tri_truoc,
                                'hien_tai' => $item->gia_tri_hien_tai,
                                'updated_at' => $item->updated_at,
                            ])
                            ->values();

                        return \App\Http\Controllers\XeKhachHangController::present($xe) + [
                            'thong_so_tuning' => $tuning,
                        ];
                    });
            }

            $vouchers = $this->getAssignedVouchers($khachHangId);

            return response()->json([
                'status' => true,
                'data' => ['profile' => $profile, 'garage' => $garage, 'vouchers' => $vouchers],
            ], 200);
        } catch (Exception $e) {
            Log::error('Lỗi getProfile khách hàng: ' . $e->getMessage(), [
                'id_khach_hang' => $khachHangId,
            ]);
            return response()->json(['status' => false, 'message' => 'Không tải được Profile.'], 500);
        }
    }

    public function getMyVouchers(Request $request): JsonResponse
    {
        $khachHangId = $request->attributes->get('id_khach_hang') ?? $request->user()->id;

        try {
            return response()->json([
                'status' => true,
                'data' => $this->getAssignedVouchers($khachHangId),
            ], 200);
        } catch (Exception $e) {
            Log::error('Lỗi tải voucher khách hàng: ' . $e->getMessage(), [
                'id_khach_hang' => $khachHangId,
            ]);
            return response()->json(['status' => false, 'message' => 'Không tải được danh sách voucher.'], 500);
        }
    }

    private function getAssignedVouchers(int $khachHangId)
    {
        $assigned = DB::table('user_vouchers')
            ->join('phieu_giam_gias', 'user_vouchers.phieu_id', '=', 'phieu_giam_gias.id')
            ->where('user_vouchers.user_id', $khachHangId)
            ->select(
                'phieu_giam_gias.id',
                'phieu_giam_gias.code',
                'phieu_giam_gias.loai',
                'phieu_giam_gias.gia_tri',
                'phieu_giam_gias.gia_tri_don_hang_toi_thieu',
                'phieu_giam_gias.giam_toi_da',
                'phieu_giam_gias.gia_san_pham_toi_da',
                'phieu_giam_gias.nhom',
                'phieu_giam_gias.so_luong',
                'phieu_giam_gias.trang_thai',
                'phieu_giam_gias.cong_khai',
                'phieu_giam_gias.mo_ta',
                'phieu_giam_gias.ngay_bat_dau',
                'user_vouchers.created_at as ngay_duoc_cap',
                'user_vouchers.nguon'
            )
            // Hạn dùng thực tế của khách: sớm hơn giữa hạn riêng của khách và hạn của chương trình.
            ->selectRaw('CASE WHEN user_vouchers.het_han_luc IS NOT NULL AND (phieu_giam_gias.ngay_ket_thuc IS NULL OR user_vouchers.het_han_luc < phieu_giam_gias.ngay_ket_thuc) THEN user_vouchers.het_han_luc ELSE phieu_giam_gias.ngay_ket_thuc END AS ngay_ket_thuc')
            ->selectSub(function ($query) use ($khachHangId) {
                $query->from('lich_su_su_dung_phieus')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('lich_su_su_dung_phieus.phieu_id', 'phieu_giam_gias.id')
                    ->where('lich_su_su_dung_phieus.user_id', $khachHangId)
                    ->where('lich_su_su_dung_phieus.trang_thai', 'da_su_dung');
            }, 'so_lan_da_su_dung')
            ->selectSub(function ($query) {
                $query->from('lich_su_su_dung_phieus')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('lich_su_su_dung_phieus.phieu_id', 'phieu_giam_gias.id')
                    ->where('lich_su_su_dung_phieus.trang_thai', 'da_su_dung');
            }, 'tong_so_lan_da_su_dung')
            ->orderByDesc('user_vouchers.created_at')
            ->get();

        $public = DB::table('phieu_giam_gias as p')
            ->where('p.cong_khai', true)
            ->where('p.trang_thai', true)
            ->where(fn ($query) => $query->whereNull('p.ngay_bat_dau')->orWhere('p.ngay_bat_dau', '<=', now()))
            ->where(fn ($query) => $query->whereNull('p.ngay_ket_thuc')->orWhere('p.ngay_ket_thuc', '>=', now()))
            ->whereNotExists(function ($query) use ($khachHangId) {
                $query->selectRaw('1')
                    ->from('user_vouchers as uv')
                    ->whereColumn('uv.phieu_id', 'p.id')
                    ->where('uv.user_id', $khachHangId);
            })
            ->whereRaw("(SELECT COUNT(*) FROM lich_su_su_dung_phieus h WHERE h.phieu_id = p.id AND h.trang_thai = 'da_su_dung') < p.so_luong")
            ->select([
                'p.id',
                'p.code',
                'p.loai',
                'p.gia_tri',
                'p.gia_tri_don_hang_toi_thieu',
                'p.giam_toi_da',
                'p.gia_san_pham_toi_da',
                'p.nhom',
                'p.so_luong',
                'p.trang_thai',
                'p.cong_khai',
                'p.mo_ta',
                'p.ngay_bat_dau',
                'p.ngay_ket_thuc',
                DB::raw('NULL as ngay_duoc_cap'),
                DB::raw("'khuyen_mai_cong_khai' as nguon"),
            ])
            ->selectSub(function ($query) use ($khachHangId) {
                $query->from('lich_su_su_dung_phieus')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('lich_su_su_dung_phieus.phieu_id', 'p.id')
                    ->where('lich_su_su_dung_phieus.user_id', $khachHangId)
                    ->where('lich_su_su_dung_phieus.trang_thai', 'da_su_dung');
            }, 'so_lan_da_su_dung')
            ->selectSub(function ($query) {
                $query->from('lich_su_su_dung_phieus')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('lich_su_su_dung_phieus.phieu_id', 'p.id')
                    ->where('lich_su_su_dung_phieus.trang_thai', 'da_su_dung');
            }, 'tong_so_lan_da_su_dung')
            ->get();

        return $assigned->concat($public)->values();
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $khachHangId = $request->attributes->get('id_khach_hang') ?? $request->user()->id;

        $request->validate([
            'ho_ten'        => 'required|string|max:255',
            'so_dien_thoai' => [
                'required',
                'string',
                'regex:/^[0-9\s\-\+\(\)]{10,15}$/',
                Rule::unique('users', 'so_dien_thoai')->ignore($khachHangId),
            ],
            'dia_chi'       => 'nullable|string|max:500'
        ], [
            'so_dien_thoai.regex' => 'Số điện thoại không đúng định dạng.',
            'so_dien_thoai.unique' => 'Số điện thoại đã được tài khoản khác sử dụng.',
        ]);

        try {
            DB::table('users')->where('id', $khachHangId)->update([
                'ho_ten'        => $request->ho_ten,
                'so_dien_thoai' => $request->so_dien_thoai,
                'dia_chi'       => $request->dia_chi,
                'updated_at'    => now()
            ]);

            return response()->json(['status' => true, 'message' => 'Cập nhật Profile cá nhân thành công.'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => false, 'message' => 'Lỗi đồng bộ thông tin cá nhân.'], 500);
        }
    }

    public function updateProfileAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,webp|max:2048'
        ]);

        try {
            $khachHangId = $request->attributes->get('id_khach_hang') ?? $request->user()->id;

            if ($request->hasFile('avatar')) {
                $file = $request->file('avatar');
                $filename = 'avatar_porsche_' . $khachHangId . '_' . time() . '.' . $file->getClientOriginalExtension();

                $file->move(public_path('uploads/avatars'), $filename);
                $avatarUrl = '/uploads/avatars/' . $filename;

                $oldAvatar = DB::table('users')->where('id', $khachHangId)->value('avatar');
                if ($oldAvatar && file_exists(public_path($oldAvatar))) {
                    @unlink(public_path($oldAvatar));
                }

                DB::table('users')->where('id', $khachHangId)->update([
                    'avatar'     => $avatarUrl,
                    'updated_at' => now()
                ]);

                return response()->json(['status' => true, 'message' => 'Cập nhật ảnh đại diện thành công.', 'avatar_url' => $avatarUrl], 200);
            }

            return response()->json(['status' => false, 'message' => 'Không tìm thấy tệp tin được truyền lên.'], 400);
        } catch (Exception $e) {
            return response()->json(['status' => false, 'message' => 'Lỗi xử lý lưu trữ tệp vật lý.'], 500);
        }
    }

    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'old_password' => 'required|string',
            'password'     => 'required|string|min:6|confirmed|different:old_password'
        ], [
            'password.different' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
        ]);

        try {
            $khachHangId = $request->attributes->get('id_khach_hang') ?? $request->user()->id;
            $user = DB::table('users')->where('id', $khachHangId)->first();

            if (!Hash::check($request->old_password, $user->password)) {
                return response()->json(['status' => false, 'message' => 'Mật khẩu cũ không chính xác.'], 400);
            }

            DB::table('users')->where('id', $khachHangId)->update([
                'password'   => Hash::make($request->password),
                'updated_at' => now()
            ]);

            return response()->json(['status' => true, 'message' => 'Thay đổi mật khẩu tài khoản thành công.'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => false, 'message' => 'Lỗi thay đổi thông tin mật khẩu bảo mật.'], 500);
        }
    }

    public function getDataLichHenCuaToi(Request $request): JsonResponse
    {
        try {
            $khachHangId = $request->attributes->get('id_khach_hang') ?? $request->user()->id;

            $data = DB::table('phieu_dat_lichs')
                ->leftJoin('chuyen_gias', 'phieu_dat_lichs.id_chuyen_gia', '=', 'chuyen_gias.id')
                ->select(
                    'phieu_dat_lichs.id',
                    'phieu_dat_lichs.ma_dat_lich',
                    'phieu_dat_lichs.ngay_dat',
                    'phieu_dat_lichs.gio_dat',
                    'phieu_dat_lichs.thong_tin_xe',
                    'phieu_dat_lichs.trang_thai',
                    'phieu_dat_lichs.id_chuyen_gia',
                    'chuyen_gias.ho_ten as ten_chuyen_gia'
                )
                ->where('phieu_dat_lichs.id_khach_hang', $khachHangId)
                ->orderBy('phieu_dat_lichs.id', 'desc')
                ->get();

            // Lịch sử thay đổi (xác nhận, đổi giờ, đổi chuyên gia, hủy) đồng bộ với lịch hẹn của khách.
            $changes = DB::table('lich_su_phieu_dat_lichs')
                ->whereIn('id_phieu_dat_lich', $data->pluck('id'))
                ->orderByDesc('id')
                ->get(['id_phieu_dat_lich', 'loai', 'noi_dung', 'nguoi_thuc_hien', 'created_at'])
                ->groupBy('id_phieu_dat_lich');
            $data->each(fn ($row) => $row->lich_su_thay_doi = ($changes[$row->id] ?? collect())->take(10)->values());

            return response()->json(['status' => true, 'data' => $data], 200);
        } catch (Exception $e) {
            Log::error('Lỗi getDataLichHenCuaToi: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Không thể kết xuất dữ liệu lịch hẹn của bạn.'], 500);
        }
    }
}