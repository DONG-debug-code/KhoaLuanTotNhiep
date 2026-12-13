<?php

namespace App\Http\Controllers;

use App\Services\AccountService;
use App\Services\AuditLogService;
use App\Services\EmployeeAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Exception;

class NhanVienController extends Controller
{
    public function getDataNhanVien(): JsonResponse
    {
        try {
            $staff = DB::table('admins')
                ->join('vai_tros', 'admins.vai_tro_id', '=', 'vai_tros.id')
                ->leftJoin('admins as managers', 'admins.manager_id', '=', 'managers.id')
                ->leftJoinSub(
                    DB::table('danh_gia_chat_nhan_viens')
                        ->select('nhan_vien_id')
                        ->selectRaw('AVG(so_sao_nhan_vien) as diem_danh_gia, COUNT(*) as so_danh_gia')
                        ->groupBy('nhan_vien_id'),
                    'chat_ratings',
                    'chat_ratings.nhan_vien_id',
                    '=',
                    'admins.id'
                )
                ->whereNull('admins.deleted_at')
                ->select(
                    'admins.id',
                    'admins.ho_ten',
                    'admins.email',
                    'admins.so_dien_thoai',
                    'admins.trang_thai',
                    'admins.account_status',
                    'admins.manager_id',
                    'admins.start_date',
                    'vai_tros.ten as ten_chuc_vu',
                    'vai_tros.ma_vai_tro',
                    'managers.ho_ten as ten_quan_ly',
                    'chat_ratings.diem_danh_gia',
                    DB::raw('COALESCE(chat_ratings.so_danh_gia, 0) as so_danh_gia')
                )
                ->orderBy('admins.id', 'desc')
                ->get();
            $roles = DB::table('vai_tros')
                ->whereNotIn('ma_vai_tro', ['customer', 'vip_customer'])
                ->orderBy('ten')
                ->get(['id', 'ten', 'ma_vai_tro']);
            $managers = DB::table('admins')
                ->join('vai_tros', 'vai_tros.id', '=', 'admins.vai_tro_id')
                ->where('admins.trang_thai', 1)
                ->whereNull('admins.deleted_at')
                ->whereIn('vai_tros.ma_vai_tro', ['super_admin', 'executive', 'branch_manager', 'sales_manager', 'service_manager'])
                ->orderBy('admins.ho_ten')
                ->get(['admins.id', 'admins.ho_ten', 'vai_tros.ten as ten_chuc_vu']);

            return response()->json([
                'status' => true,
                'data' => [
                    'nhan_vien' => $staff,
                    'vai_tro_nhan_vien' => $roles,
                    'quan_ly_truc_tiep' => $managers,
                ],
            ], 200);
        } catch (Exception $e) {
            Log::error('Lỗi getDataNhanVien: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Lỗi tải thông tin nhân viên.'], 500);
        }
    }

    public function searchNhanVien(Request $request): JsonResponse
    {
        try {
            $key = $request->input('value');
            $data = DB::table('admins')
                ->whereNull('deleted_at')
                ->where(function ($query) use ($key) {
                    $query->where('ho_ten', 'LIKE', "%{$key}%")
                        ->orWhere('email', 'LIKE', "%{$key}%");
                })
                ->select('id', 'ho_ten', 'email', 'so_dien_thoai', 'vai_tro_id', 'trang_thai', 'account_status', 'manager_id', 'start_date')
                ->get();
            return response()->json(['status' => true, 'data' => $data], 200);
        } catch (Exception $e) {
            Log::error('Lỗi searchNhanVien: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Tìm kiếm nhân sự thất bại.'], 500);
        }
    }

    public function storeNhanVien(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ho_ten'        => 'required|string|max:255',
            'email'         => ['required', 'email:rfc', 'max:255', Rule::unique('admins', 'email')],
            'so_dien_thoai' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9\s()-]{8,20}$/'],
            'id_chuc_vu'    => 'required|integer|exists:vai_tros,id',
            'manager_id'    => ['nullable', 'integer', Rule::exists('admins', 'id')->whereNull('deleted_at')],
            'start_date'    => 'required|date',
            'password'      => 'prohibited',
        ]);

        foreach (['users', 'chuyen_gias'] as $table) {
            if (DB::table($table)->where('email', $data['email'])->exists()) {
                return response()->json(['status' => false, 'message' => 'Email đã được sử dụng.'], 422);
            }
        }

        $role = DB::table('vai_tros')->where('id', $data['id_chuc_vu'])->first();
        if (in_array($role->ma_vai_tro, ['customer', 'vip_customer'], true)) {
            return response()->json(['status' => false, 'message' => 'Không thể gán vai trò khách hàng cho nhân viên.'], 422);
        }

        try {
            $id = app(EmployeeAccessService::class)->create($data);
            app(AuditLogService::class)->record(
                (int) $request->user()->id,
                'account_created',
                'nhan_vien',
                $id,
                null,
                ['email' => $data['email'], 'role_id' => (int) $data['id_chuc_vu']],
                null,
                $request->ip(),
                $request->userAgent()
            );
            return response()->json(['status' => true, 'message' => 'Đã tạo tài khoản chờ kích hoạt và gửi liên kết qua email.', 'id' => $id], 201);
        } catch (Exception $e) {
            Log::error('Lỗi storeNhanVien: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Không thể tạo tài khoản hoặc gửi liên kết kích hoạt.'], 500);
        }
    }

    public function resendActivation(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => 'required|integer|exists:admins,id']);

        try {
            app(EmployeeAccessService::class)->resendActivation((int) $data['id']);
            app(AuditLogService::class)->record(
                (int) $request->user()->id,
                'activation_link_resent',
                'nhan_vien',
                (int) $data['id'],
                null,
                ['sent' => true],
                null,
                $request->ip(),
                $request->userAgent()
            );
            return response()->json(['status' => true, 'message' => 'Đã gửi lại liên kết kích hoạt.']);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::error('Lỗi resendActivation: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Không thể gửi liên kết kích hoạt.'], 500);
        }
    }

    public function requestPasswordReset(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => 'required|integer|exists:admins,id']);

        try {
            app(EmployeeAccessService::class)->requestPasswordReset((int) $data['id']);
            app(AuditLogService::class)->record(
                (int) $request->user()->id,
                'password_reset_requested',
                'nhan_vien',
                (int) $data['id'],
                null,
                ['sent' => true],
                null,
                $request->ip(),
                $request->userAgent()
            );
            return response()->json(['status' => true, 'message' => 'Đã gửi liên kết đặt lại mật khẩu.']);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::error('Lỗi requestPasswordReset: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Không thể gửi liên kết đặt lại mật khẩu.'], 500);
        }
    }

    public function destroyNhanVien(Request $request): JsonResponse
    {
        $request->validate(['id' => 'required|integer|exists:admins,id']);

        return response()->json([
            'status' => false,
            'message' => 'Không xóa dữ liệu nhân viên; hãy khóa tài khoản để giữ lại lịch sử và quan hệ nghiệp vụ.',
        ], 409);
    }

    public function updateNhanVien(Request $request): JsonResponse
    {
        $request->validate([
            'id'         => 'required|integer|exists:admins,id',
            'ho_ten'     => 'required|string|max:255',
            'email'      => [
                'required',
                'email:rfc',
                'max:255',
                Rule::unique('admins', 'email')->ignore($request->id),
                function ($attribute, $value, $fail) {
                    foreach (['users', 'chuyen_gias'] as $table) {
                        if (DB::table($table)->where('email', $value)->exists()) {
                            $fail('Email đã được sử dụng.');
                            return;
                        }
                    }
                },
            ],
            'so_dien_thoai' => 'nullable|string|max:20',
            'id_chuc_vu' => 'required|integer|exists:vai_tros,id',
            'manager_id' => ['nullable', 'integer', Rule::exists('admins', 'id')->whereNull('deleted_at')],
            'start_date' => 'nullable|date',
            'ly_do' => 'nullable|string|min:3|max:500',
        ]);
        try {
            $current = DB::table('admins')->where('id', $request->id)->first();
            if ($current->deleted_at) {
                return response()->json(['status' => false, 'message' => 'Không thể cập nhật tài khoản đã được xóa.'], 422);
            }
            if ((int) $current->vai_tro_id !== (int) $request->id_chuc_vu) {
                if (!$request->filled('ly_do')) {
                    return response()->json(['status' => false, 'message' => 'Bắt buộc nhập lý do khi đổi vai trò.'], 422);
                }
                $error = app(AccountService::class)->changeStaffRole((int) $request->id, (int) $request->id_chuc_vu, $request->user(), $request->ly_do, $request->ip(), $request->userAgent());
                if ($error) {
                    return response()->json(['status' => false, 'message' => $error], 422);
                }
            }

            $update = [
                'ho_ten'     => $request->ho_ten,
                'email'      => $request->email,
                'so_dien_thoai' => $request->so_dien_thoai,
                'vai_tro_id' => $request->id_chuc_vu,
                'manager_id' => $request->manager_id,
                'start_date' => $request->start_date,
                'updated_at' => now()
            ];
            DB::table('admins')->where('id', $request->id)->update($update);
            return response()->json(['status' => true, 'message' => 'Cập nhật thông tin nhân viên thành công.'], 200);
        } catch (Exception $e) {
            Log::error('Lỗi updateNhanVien: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Cập nhật tài khoản thất bại.'], 500);
        }
    }

    public function changeStatusNhanVien(Request $request): JsonResponse
    {
        $request->validate(['id' => 'required|integer|exists:admins,id', 'ly_do' => 'required|string|min:3|max:500']);
        try {
            $user = DB::table('admins')->where('id', $request->id)->first();
            $newStatus = ($user->account_status ?? ((int) $user->trang_thai === 1 ? 'active' : 'locked')) === 'active' ? 0 : 1;
            $error = app(AccountService::class)->setActive('nhan_vien', (int) $request->id, $newStatus === 1, $request->user(), $request->ly_do, $request->ip(), $request->userAgent());
            if ($error) {
                return response()->json(['status' => false, 'message' => $error], 422);
            }
            return response()->json(['status' => true, 'message' => 'Đổi trạng thái nhân sự thành công.', 'trang_thai' => $newStatus], 200);
        } catch (Exception $e) {
            Log::error('Lỗi changeStatusNhanVien: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Lỗi nghiệp vụ nhân sự.'], 500);
        }
    }
}
