<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInventoryAccess
{
    public const QUAN_LY = ['super_admin', 'inventory_manager'];
    public const NHAP_XUAT = ['super_admin', 'inventory_manager', 'parts_keeper'];

    public static function allows(mixed $user, array $roles): bool
    {
        if (!$user || !method_exists($user, 'hasRole')) {
            return false;
        }

        foreach ($roles as $role) {
            if ($user->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /** @param string $level quan_ly (thêm/sửa/xóa) hoặc nhap_xuat (nhập/xuất/kiểm kê tồn kho) */
    public function handle(Request $request, Closure $next, string $level = 'quan_ly'): Response
    {
        $roles = $level === 'nhap_xuat' ? self::NHAP_XUAT : self::QUAN_LY;

        if (!self::allows($request->user(), $roles)) {
            return response()->json(['status' => false, 'message' => 'Bạn không có quyền quản lý kho và sản phẩm.'], 403);
        }

        return $next($request);
    }
}
