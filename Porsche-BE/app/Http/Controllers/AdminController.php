<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Http\JsonResponse;
use App\Models\Admin;
use App\Services\SalesVisibility;
use App\Support\Permissions;
use Exception;

class AdminController extends Controller
{
    public function loginAdmin(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        try {
            return DB::transaction(function () use ($request) {
                $admin = DB::table('admins')->where('email', $request->email)->lockForUpdate()->first();
                if (!$admin) {
                    $this->auditLoginAttempt($request, null, false, 'unknown_account');
                    return response()->json(['status' => false, 'message' => 'Thông tin đăng nhập không chính xác.'], 401);
                }

                if ($admin->login_locked_until && now()->lt($admin->login_locked_until)) {
                    $this->auditLoginAttempt($request, (int) $admin->id, false, 'temporarily_locked');
                    return response()->json(['status' => false, 'message' => 'Tài khoản tạm khóa do đăng nhập sai nhiều lần. Vui lòng thử lại sau 15 phút.'], 423);
                }
                if (!Hash::check($request->password, $admin->password)) {
                    $attempts = (int) $admin->failed_login_attempts + 1;
                    $lockedUntil = $attempts >= 5 ? now()->addMinutes(15) : null;
                    DB::table('admins')->where('id', $admin->id)->update([
                        'failed_login_attempts' => $attempts,
                        'login_locked_until' => $lockedUntil,
                        'updated_at' => now(),
                    ]);
                    $this->auditLoginAttempt($request, (int) $admin->id, false, 'invalid_credentials');

                    return response()->json([
                        'status' => false,
                        'message' => $lockedUntil
                            ? 'Tài khoản tạm khóa do đăng nhập sai 5 lần. Vui lòng thử lại sau 15 phút.'
                            : 'Thông tin đăng nhập không chính xác.',
                    ], $lockedUntil ? 423 : 401);
                }

                if ($admin->deleted_at || ($admin->account_status ?? 'active') !== 'active') {
                    $this->auditLoginAttempt($request, (int) $admin->id, false, $admin->account_status === 'pending' ? 'pending_account' : 'locked_account');
                    return response()->json([
                        'status' => false,
                        'message' => $admin->account_status === 'pending'
                            ? 'Tài khoản chưa được kích hoạt.'
                            : 'Tài khoản đang bị khóa.',
                    ], 403);
                }
                if ((int) $admin->trang_thai !== 1) {
                    $this->auditLoginAttempt($request, (int) $admin->id, false, 'locked_account');
                    return response()->json(['status' => false, 'message' => 'Tài khoản đang bị khóa.'], 403);
                }

                $roleCode = DB::table('vai_tros')->where('id', $admin->vai_tro_id)->value('ma_vai_tro');
                $totp = app(\App\Services\TotpService::class);
                $twoFactorRequired = $totp->requiredForRole($roleCode);
                if ($twoFactorRequired && $admin->totp_enabled_at) {
                    $code = (string) $request->input('totp_code', '');
                    if ($code === '') {
                        return response()->json([
                            'status' => false,
                            'code' => 'two_factor_code_required',
                            'message' => 'Nhập mã xác thực hai bước để tiếp tục.',
                        ], 422);
                    }
                    $secret = $admin->totp_secret ? \Illuminate\Support\Facades\Crypt::decryptString($admin->totp_secret) : '';
                    if (!$secret || !$totp->verify($secret, $code)) {
                        $this->auditLoginAttempt($request, (int) $admin->id, false, 'invalid_two_factor_code');
                        return response()->json(['status' => false, 'message' => 'Mã xác thực hai bước không chính xác.'], 401);
                    }
                }
                DB::table('admins')->where('id', $admin->id)->update([
                    'failed_login_attempts' => 0,
                    'login_locked_until' => null,
                    'updated_at' => now(),
                ]);

                $token = Str::random(60);
                DB::table('personal_access_tokens')->insert([
                    'tokenable_type' => 'App\Models\Admin',
                    'tokenable_id' => $admin->id,
                    'name' => 'Admin_Token',
                    'token' => hash('sha256', $token),
                    'abilities' => json_encode(['*']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->auditLoginAttempt($request, (int) $admin->id, true, 'authenticated');

                return response()->json([
                    'status' => true,
                    'access_token' => $token,
                    'two_factor_required' => $twoFactorRequired,
                    'two_factor_setup_required' => $twoFactorRequired && !$admin->totp_enabled_at,
                    'message' => 'Đăng nhập thành công.',
                    'user' => ['ho_ten' => $admin->ho_ten, 'email' => $admin->email],
                ], 200);
            });
        } catch (Exception $e) {
            Log::error('Lỗi loginAdmin: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Lỗi máy chủ cục bộ.'], 500);
        }
    }

    public function xuatExcelKhachHang(Request $request): JsonResponse
    {
        try {
            $query = DB::table('users')
                ->join('vai_tros', 'vai_tros.id', '=', 'users.vai_tro_id')
                ->whereIn('vai_tros.ma_vai_tro', ['customer', 'vip_customer'])
                ->select('users.id', 'users.ho_ten', 'users.email', 'users.so_dien_thoai', 'users.created_at');
            $staff = $request->user();
            if ($staff instanceof Admin) {
                $visibleCustomerIds = app(SalesVisibility::class)->visibleCustomerIds($staff);
                if ($visibleCustomerIds !== null) {
                    $query->whereIn('users.id', $visibleCustomerIds);
                }
            }
            $data = $query->get();
            $staff = $request->user();
            app(\App\Services\AuditLogService::class)->record(
                $staff instanceof Admin ? (int) $staff->id : null,
                'export_customers',
                'customers',
                null,
                null,
                ['record_count' => $data->count()],
                null,
                $request->ip(),
                $request->userAgent()
            );
            return response()->json(['status' => true, 'data' => $data, 'message' => 'Kết xuất luồng dữ liệu excel thành công.'], 200);
        } catch (Exception $e) {
            Log::error('Lỗi xuatExcelKhachHang: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Lỗi kết xuất Excel.'], 500);
        }
    }

    private function auditLoginAttempt(Request $request, ?int $targetId, bool $success, string $result): void
    {
        app(\App\Services\AuditLogService::class)->record(
            $success ? $targetId : null,
            $success ? 'login_succeeded' : 'login_failed',
            'admins',
            $targetId,
            null,
            ['email' => $request->input('email'), 'result' => $result],
            null,
            $request->ip(),
            $request->userAgent()
        );
    }

    public function logoutAdmin(Request $request): JsonResponse
    {
        try {
            $hashedToken = hash('sha256', $request->bearerToken());
            DB::table('personal_access_tokens')->where('token', $hashedToken)->delete();
            return response()->json(['status' => true, 'message' => 'Admin hủy token phiên làm việc thành công.'], 200);
        } catch (Exception $e) {
            Log::error('Lỗi logoutAdmin: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Đăng xuất thất bại.'], 500);
        }
    }

    public function checkTokenAdmin(): JsonResponse
    {
        return response()->json(['status' => true, 'message' => 'Token Admin hợp lệ.'], 200);
    }

    public function getProfile(Request $request): JsonResponse
    {
        try {
            $adminId = $request->user()->id;
            $profile = DB::table('admins')->where('id', $adminId)->select('id', 'ho_ten', 'email', 'avatar', 'totp_enabled_at')->first();
            $roleCode = $request->user()->vaiTro?->ma_vai_tro;
            $profile->vai_tro = $roleCode;
            $profile->modules = Permissions::modulesForRole($roleCode);
            $profile->two_factor_required = app(\App\Services\TotpService::class)->requiredForRole($roleCode);
            $profile->two_factor_enabled = (bool) $profile->totp_enabled_at;
            unset($profile->totp_enabled_at);
            return response()->json(['status' => true, 'data' => $profile], 200);
        } catch (Exception $e) {
            Log::error('Lỗi getProfile Admin: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Không đọc được hồ sơ.'], 500);
        }
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $request->validate(['ho_ten' => 'required|string']);
        try {
            $adminId = $request->user()->id;
            DB::table('admins')->where('id', $adminId)->update(['ho_ten' => $request->ho_ten, 'updated_at' => now()]);
            return response()->json(['status' => true, 'message' => 'Đồng bộ hồ sơ quản trị viên thành công.'], 200);
        } catch (Exception $e) {
            Log::error('Lỗi updateProfile Admin: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Đồng bộ lỗi.'], 500);
        }
    }

    public function updateProfileAvatar(Request $request): JsonResponse
    {
        $request->validate(['avatar' => 'required|image|mimes:jpeg,png,jpg|max:2048']);
        try {
            $adminId = $request->user()->id;
            if ($request->hasFile('avatar')) {
                $file = $request->file('avatar');
                $filename = 'admin_' . $adminId . '_' . time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/admins'), $filename);
                $avatarUrl = '/uploads/admins/' . $filename;

                DB::table('admins')->where('id', $adminId)->update(['avatar' => $avatarUrl, 'updated_at' => now()]);
                return response()->json(['status' => true, 'avatar_url' => $avatarUrl, 'message' => 'Cập nhật Avatar thành công.'], 200);
            }
            return response()->json(['status' => false, 'message' => 'Tệp không hợp lệ.'], 400);
        } catch (Exception $e) {
            Log::error('Lỗi updateProfileAvatar Admin: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Xử lý file ảnh thất bại.'], 500);
        }
    }

    public function changePassword(Request $request): JsonResponse
    {
        $request->validate(['old_password' => 'required|string', 'password' => 'required|string|min:6|confirmed|different:old_password'], [
            'password.different' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
        ]);
        try {
            $adminId = $request->user()->id;
            $admin = DB::table('admins')->where('id', $adminId)->first();
            if (!Hash::check($request->old_password, $admin->password)) {
                return response()->json(['status' => false, 'message' => 'Mật khẩu cũ không đúng.'], 400);
            }
            DB::table('admins')->where('id', $adminId)->update(['password' => Hash::make($request->password), 'updated_at' => now()]);
            return response()->json(['status' => true, 'message' => 'Thay đổi mật khẩu quản trị cấp cao thành công.'], 200);
        } catch (Exception $e) {
            Log::error('Lỗi changePassword Admin: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Lỗi bảo mật.'], 500);
        }
    }
}
