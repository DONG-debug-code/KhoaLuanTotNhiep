<?php

namespace App\Http\Controllers;

use App\Support\AccountRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DangNhapController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|email', 'password' => 'required|string']);

        $accountTypes = [];
        if (DB::table('admins')->where('email', $request->email)->exists()) {
            $accountTypes[] = AccountRole::ADMIN;
        }
        if (DB::table('chuyen_gias')->where('email', $request->email)->exists()) {
            $accountTypes[] = AccountRole::EXPERT;
        }
        if (DB::table('users')->where('email', $request->email)->exists()) {
            $accountTypes[] = AccountRole::CUSTOMER;
        }
        if (count($accountTypes) !== 1) {
            app(\App\Services\AuditLogService::class)->record(
                null,
                'login_failed',
                'accounts',
                null,
                null,
                ['email' => $request->email, 'result' => count($accountTypes) ? 'ambiguous_account' : 'unknown_account'],
                null,
                $request->ip(),
                $request->userAgent()
            );
            return response()->json(['status' => false, 'message' => 'Thông tin đăng nhập không chính xác.'], 401);
        }

        $accountType = $accountTypes[0];
        $response = match ($accountType) {
            AccountRole::ADMIN => app(AdminController::class)->loginAdmin($request),
            AccountRole::EXPERT => app(ChuyenGiaController::class)->loginChuyenGia($request),
            default => app(KhachHangController::class)->loginKhachHang($request),
        };

        $payload = $response->getData(true);
        if (!empty($payload['status'])) {
            $payload['vai_tro'] = $accountType;
            $payload['loai_tai_khoan'] = $accountType;
            $response->setData($payload);
        }

        return $response;
    }
}
