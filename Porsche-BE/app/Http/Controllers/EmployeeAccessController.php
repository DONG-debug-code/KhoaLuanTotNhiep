<?php

namespace App\Http\Controllers;

use App\Services\EmployeeAccessService;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeAccessController extends Controller
{
    public function __construct(private readonly EmployeeAccessService $access)
    {
    }

    public function complete(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => 'required|string|min:32|max:128',
            'purpose' => 'required|string|in:activation,password_reset',
            'password' => 'required|string|min:10|max:255|confirmed',
        ]);

        $adminId = $this->access->complete($data['token'], $data['purpose'], $data['password']);
        app(AuditLogService::class)->record(
            null,
            $data['purpose'] === 'activation' ? 'employee_activated' : 'password_reset_completed',
            'nhan_vien',
            $adminId,
            null,
            ['completed' => true],
            null,
            $request->ip(),
            $request->userAgent()
        );

        return response()->json([
            'status' => true,
            'message' => $data['purpose'] === 'activation'
                ? 'Tài khoản đã được kích hoạt. Bạn có thể đăng nhập.'
                : 'Mật khẩu đã được cập nhật. Hãy đăng nhập lại.',
        ]);
    }
}
