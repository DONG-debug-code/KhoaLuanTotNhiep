<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Services\TotpService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user instanceof Admin || !$this->isTwoFactorRequired($user)) {
            return $next($request);
        }

        if ($user->totp_enabled_at) {
            return $next($request);
        }

        $path = (string) ($request->route()?->uri() ?? '');
        $path = preg_replace('#^(?:api/)?admin/?#', '', $path);
        if (in_array($path, ['profile/data', 'profile/2fa/setup', 'profile/2fa/enable', 'logout', 'check-token'], true)) {
            return $next($request);
        }

        return response()->json([
            'status' => false,
            'code' => 'two_factor_setup_required',
            'message' => 'Vui lòng thiết lập xác thực hai bước trước khi tiếp tục.',
        ], 403);
    }

    private function isTwoFactorRequired(Admin $admin): bool
    {
        return app(TotpService::class)->requiredForRole($admin->vaiTro?->ma_vai_tro);
    }
}
