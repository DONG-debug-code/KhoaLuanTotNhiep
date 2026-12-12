<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Services\AuditLogService;
use App\Services\TotpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class AdminTwoFactorController extends Controller
{
    public function setup(Request $request, TotpService $totp): JsonResponse
    {
        $admin = $request->user();
        if (!$admin instanceof Admin || !$totp->requiredForRole($admin->vaiTro?->ma_vai_tro)) {
            return response()->json(['status' => false, 'message' => 'Vai trò này không yêu cầu xác thực hai bước.'], 403);
        }
        if ($admin->totp_enabled_at) {
            return response()->json(['status' => false, 'message' => 'Xác thực hai bước đã được bật.'], 409);
        }

        $secret = $totp->generateSecret();
        DB::table('admins')->where('id', $admin->id)->update([
            'totp_secret' => Crypt::encryptString($secret),
            'updated_at' => now(),
        ]);

        return response()->json([
            'status' => true,
            'data' => [
                'secret' => $secret,
                'otpauth_uri' => $totp->provisioningUri($admin->email, $secret),
            ],
        ]);
    }

    public function enable(Request $request, TotpService $totp): JsonResponse
    {
        $data = $request->validate(['code' => 'required|string|size:6|regex:/^\d{6}$/']);
        $admin = $request->user();
        if (!$admin instanceof Admin || !$totp->requiredForRole($admin->vaiTro?->ma_vai_tro)) {
            return response()->json(['status' => false, 'message' => 'Vai trò này không yêu cầu xác thực hai bước.'], 403);
        }
        if ($admin->totp_enabled_at || !$admin->totp_secret) {
            return response()->json(['status' => false, 'message' => 'Hãy tạo mã thiết lập mới trước khi xác nhận.'], 409);
        }

        $secret = Crypt::decryptString($admin->totp_secret);
        if (!$totp->verify($secret, $data['code'])) {
            return response()->json(['status' => false, 'message' => 'Mã xác thực không chính xác hoặc đã hết hạn.'], 422);
        }

        DB::table('admins')->where('id', $admin->id)->update([
            'totp_enabled_at' => now(),
            'updated_at' => now(),
        ]);
        app(AuditLogService::class)->record(
            (int) $admin->id,
            'two_factor_enabled',
            'nhan_vien',
            (int) $admin->id,
            ['enabled' => false],
            ['enabled' => true],
            null,
            $request->ip(),
            $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Đã bật xác thực hai bước.']);
    }
}
