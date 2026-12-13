<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Support\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminModulePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user instanceof Admin) {
            return response()->json(['status' => false, 'message' => 'Chỉ tài khoản nhân viên được phép truy cập.'], 403);
        }

        $path = (string) ($request->route()?->uri() ?? '');
        $path = preg_replace('#^(?:api/)?admin/?#', '', $path);
        if ($this->isPersonalRoute($path)) {
            return $next($request);
        }

        [$module, $abilities] = $this->moduleFor($path, $request->method());
        if (!$module) {
            return response()->json(['status' => false, 'message' => 'API quản trị chưa được cấp quyền cho vai trò này.'], 403);
        }

        $roleCode = $user->vaiTro?->ma_vai_tro;
        foreach ($abilities as $ability) {
            if (Permissions::allows($roleCode, $module, $ability)) {
                return $next($request);
            }
        }

        return response()->json(['status' => false, 'message' => 'Bạn không có quyền truy cập chức năng này.'], 403);
    }

    private function isPersonalRoute(string $path): bool
    {
        return str_starts_with($path, 'profile/')
            || in_array($path, ['logout', 'check-token'], true);
    }

    /** @return array{0: string|null, 1: array<int, string>} */
    private function moduleFor(string $path, string $method): array
    {
        $read = strtoupper($method) === 'GET';
        $rules = [
            'workspace/tai-khoan' => ['accounts', $read ? ['view'] : ['manage']],
            'tai-khoan/nhat-ky' => ['accounts', ['view']],
            'tai-khoan/' => ['accounts', ['manage']],
            'nhan-vien/search' => ['staff', ['view']],
            'nhan-vien/' => ['staff', $read ? ['view'] : ['manage']],
            'workspace/nhan-vien' => ['staff', ['view']],
            'chuc-vu/search' => ['accounts', ['view']],
            'chuc-vu/' => ['accounts', $read ? ['view'] : ['manage']],
            'chuc-nang/search' => ['accounts', ['view']],
            'chuc-nang/' => ['accounts', $read ? ['view'] : ['manage']],
            'phan-quyen/search' => ['accounts', ['view']],
            'phan-quyen/' => ['accounts', $read ? ['view'] : ['manage']],
            'khach-hang/phan-lead' => ['customers', ['assign']],
            'khach-hang/xuat-excel' => ['customers', ['view', 'view_team', 'view_own', 'view_branch']],
            'khach-hang/search' => ['customers', ['view', 'view_team', 'view_own', 'view_branch']],
            'khach-hang/chi-tiet-lich-su-do/' => ['customers', ['view', 'view_team', 'view_own', 'view_branch']],
            'khach-hang/' => ['customers', $read ? ['view', 'view_team', 'view_own', 'view_branch'] : ['manage']],
            'xe-khach-hang/' => ['customers', $read ? ['view', 'view_team', 'view_own', 'view_branch'] : ['manage']],
            'workspace/xe-khach-hang' => ['customers', ['view', 'view_team', 'view_own', 'view_branch']],
            'ho-so-xe/tim-kiem' => ['customers', ['view', 'view_team', 'view_own', 'view_branch']],
            'ho-so-xe/' => ['customers', $read ? ['view', 'view_team', 'view_own'] : ['manage']],
            'workspace/khach-hang' => ['customers', ['view', 'view_team', 'view_own', 'view_branch']],
            'don-hang/{id}/pdf' => ['invoices', ['view']],
            'don-hang/' => ['orders', $read ? ['view', 'view_team', 'view_own', 'view_branch'] : ['manage', 'manage_own', 'approve_quotes']],
            'workspace/don-hang' => ['orders', ['view', 'view_team', 'view_own', 'view_branch']],
            'hoa-don/' => ['invoices', $read ? ['view'] : ['manage']],
            'workspace/hoa-don' => ['invoices', ['view']],
            'hoa-don/chi-tiet' => ['invoices', ['view']],
            'lich-hen/tim-kiem' => ['appointments', ['view', 'view_team', 'view_own', 'view_branch']],
            'lich-hen/' => ['appointments', $read ? ['view', 'view_team', 'view_own', 'view_branch'] : ['manage', 'manage_own']],
            'workspace/lich-hen' => ['appointments', ['view', 'view_team', 'view_own', 'view_branch']],
            'workspace/khu-vuc' => ['appointments', ['view', 'view_team', 'view_branch']],
            'kiem-tra-phieu-dat-lich' => ['appointments', ['view', 'manage']],
            'lai-thu/' => ['test_drives', $read ? ['view', 'view_team', 'view_own'] : ['manage', 'manage_own']],
            'workspace/lai-thu' => ['test_drives', ['view', 'view_team', 'view_own']],
            'chat/' => ['chat', $read ? ['view', 'view_team', 'view_own'] : ['manage', 'manage_own']],
            'workspace/chat' => ['chat', ['view', 'view_team', 'view_own']],
            'workspace/khuyen-mai' => ['promotions', ['view']],
            'workspace/kho' => ['inventory', $read ? ['view'] : ['manage', 'update_stock']],
            'workspace/san-pham' => ['inventory', ['view']],
            'products' => ['inventory', $read ? ['view'] : ['manage']],
            'phu-tung/' => ['inventory', $read ? ['view'] : ['manage']],
            'hang-phu-tung/' => ['inventory', $read ? ['view'] : ['manage']],
            'khu-vuc-workshop/' => ['inventory', $read ? ['view'] : ['manage']],
            'khu-vuc/' => ['appointments', $read ? ['view', 'view_team', 'view_branch'] : ['manage']],
            'chuyen-gia/' => ['staff', $read ? ['view'] : ['manage']],
            'lich-lam-viec' => ['staff', $read ? ['view'] : ['manage']],
            'workspace/lich-lam-viec' => ['staff', ['view']],
            'lich-lam-viec-chuyen-gia/' => ['staff', $read ? ['view'] : ['manage']],
            'workspace/chuyen-gia' => ['appointments', ['view', 'view_team', 'view_own']],
            'nhan-vien' => ['staff', ['view']],
            'dashboard/' => ['dashboard', ['view']],
            'workspace/dashboard' => ['dashboard', ['view']],
            'workspace/doanh-thu' => ['dashboard', ['view']],
            'thong-ke/' => ['dashboard', ['view']],
            'slide/' => ['dashboard', $read ? ['view'] : ['manage']],
            'chuong-trinh-sale/' => ['orders', $read ? ['view_team'] : ['manage_team', 'approve_quotes']],
            'khuyen-mai/' => ['promotions', $read ? ['view'] : ['manage']],
            'goi-do-xe/' => ['orders', ['manage', 'approve_quotes']],
        ];

        foreach ($rules as $prefix => $rule) {
            if ($path === rtrim($prefix, '/') || str_starts_with($path, $prefix)) {
                return $rule;
            }
        }

        return [null, []];
    }
}
