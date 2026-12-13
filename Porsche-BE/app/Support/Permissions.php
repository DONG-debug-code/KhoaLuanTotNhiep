<?php

namespace App\Support;

class Permissions
{
    public const MODULES = [
        'dashboard' => 'Tổng quan',
        'customers' => 'Khách hàng',
        'orders' => 'Đơn hàng',
        'invoices' => 'Hóa đơn',
        'inventory' => 'Kho',
        'appointments' => 'Lịch hẹn',
        'test_drives' => 'Lái thử',
        'chat' => 'Chat',
        'staff' => 'Nhân viên',
        'accounts' => 'Quản lý tài khoản',
        'promotions' => 'Khuyến mãi',
    ];

    private const ROLE_PERMISSIONS = [
        'super_admin' => [
            'dashboard' => ['view', 'manage'],
            'customers' => ['view', 'manage', 'assign'],
            'orders' => ['view', 'manage', 'approve_quotes'],
            'invoices' => ['view', 'manage'],
            'inventory' => ['view', 'manage'],
            'appointments' => ['view', 'manage'],
            'test_drives' => ['view', 'manage'],
            'chat' => ['view', 'manage'],
            'staff' => ['view', 'manage'],
            'accounts' => ['view', 'manage'],
            'promotions' => ['view', 'manage'],
        ],
        'sales_manager' => [
            'customers' => ['view_team', 'assign'],
            'orders' => ['view_team', 'approve_quotes'],
            'appointments' => ['view_team'],
            'test_drives' => ['view_team'],
            'chat' => ['view_team'],
        ],
        'sales_executive' => [
            'customers' => ['view_own'],
            'orders' => ['view_own', 'create'],
            'appointments' => ['view_own', 'create'],
            'test_drives' => ['view_own', 'create'],
            'chat' => ['view_own'],
        ],
        'service_advisor' => [
            'customers' => ['view'],
            'orders' => ['view'],
            'appointments' => ['view', 'manage'],
            'chat' => ['view'],
        ],
        'inventory_manager' => [
            'inventory' => ['view', 'manage'],
            'orders' => ['view'],
        ],
        'parts_keeper' => [
            'inventory' => ['view', 'update_stock'],
            'orders' => ['view'],
        ],
        'chief_accountant' => [
            'customers' => ['view'],
            'orders' => ['view'],
            'invoices' => ['view', 'manage'],
        ],
        'cashier' => [
            'customers' => ['view'],
            'orders' => ['view'],
            'invoices' => ['view', 'manage'],
        ],
        'executive' => [
            'dashboard' => ['view'],
            'customers' => ['view'],
            'orders' => ['view'],
            'invoices' => ['view'],
            'inventory' => ['view'],
            'appointments' => ['view'],
            'test_drives' => ['view'],
            'chat' => ['view'],
        ],
        'branch_manager' => [
            'customers' => ['view_branch'],
            'orders' => ['view_branch', 'approve_quotes'],
            'invoices' => ['view'],
            'inventory' => ['view'],
            'appointments' => ['view'],
            'test_drives' => ['view'],
            'chat' => ['view'],
            'staff' => ['view'],
        ],
        'service_manager' => [
            'customers' => ['view'],
            'orders' => ['view'],
            'inventory' => ['view'],
            'appointments' => ['view', 'manage'],
            'chat' => ['view'],
        ],
        'lead_technician' => [
            'orders' => ['view'],
            'inventory' => ['view'],
            'appointments' => ['view', 'manage'],
        ],
        'technician' => [
            'orders' => ['view_own'],
            'appointments' => ['view_own'],
        ],
        'customer_relation' => [
            'customers' => ['view'],
            'appointments' => ['view', 'manage'],
            'test_drives' => ['view'],
            'chat' => ['view', 'manage'],
        ],
        'marketing_manager' => [
            'chat' => ['view', 'manage'],
        ],
        'expert' => [],
        'chuyen_gia' => [],
        'customer' => [],
        'vip_customer' => [],
    ];

    private const LEGACY_PERMISSIONS = [
        'super_admin' => [
            'xem_san_pham', 'tao_san_pham', 'sua_san_pham', 'xoa_san_pham',
            'tao_don_hang', 'xem_don_hang', 'xu_ly_don_hang',
            'quan_ly_user', 'quan_ly_kho', 'quan_ly_bai_viet',
        ],
        'inventory_manager' => [
            'xem_san_pham', 'tao_san_pham', 'sua_san_pham', 'xoa_san_pham', 'quan_ly_kho',
        ],
        'parts_keeper' => ['xem_san_pham', 'quan_ly_kho'],
        'sales_manager' => ['tao_don_hang', 'xem_don_hang', 'xu_ly_don_hang'],
        'sales_executive' => ['tao_don_hang', 'xem_don_hang'],
        'service_advisor' => ['xem_don_hang', 'xu_ly_don_hang'],
        'customer' => ['xem_san_pham', 'tao_don_hang', 'xem_don_hang'],
        'vip_customer' => ['xem_san_pham', 'tao_don_hang', 'xem_don_hang'],
    ];

    public static function forRole(?string $roleCode): array
    {
        return self::ROLE_PERMISSIONS[strtolower((string) $roleCode)] ?? [];
    }

    public static function modulesForRole(?string $roleCode): array
    {
        return array_keys(self::forRole($roleCode));
    }

    public static function allows(?string $roleCode, string $module, string $ability = 'view'): bool
    {
        $rolePermissions = self::forRole($roleCode);

        return in_array($ability, $rolePermissions[$module] ?? [], true);
    }

    public static function codesForRole(string $roleCode): array
    {
        $codes = [];
        foreach (self::forRole($roleCode) as $module => $abilities) {
            foreach ($abilities as $ability) {
                $codes[] = $module . '.' . $ability;
            }
        }

        return array_values(array_unique(array_merge(
            $codes,
            self::LEGACY_PERMISSIONS[$roleCode] ?? []
        )));
    }

    public static function allPermissionCodes(): array
    {
        $codes = [];
        foreach (self::roleCodes() as $roleCode) {
            $codes = array_merge($codes, self::codesForRole($roleCode));
        }

        return array_values(array_unique($codes));
    }

    public static function roleCodes(): array
    {
        return array_keys(self::ROLE_PERMISSIONS);
    }
}
