<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Support\Permissions;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (Permissions::allPermissionCodes() as $code) {
            DB::table('permissions')->insertOrIgnore([
                'ten_chuc_nang' => $this->labelFor($code),
                'ma_chuc_nang' => $code,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('permissions')->where('ma_chuc_nang', $code)->update([
                'ten_chuc_nang' => $this->labelFor($code),
                'updated_at' => now(),
            ]);
        }
    }

    private function labelFor(string $code): string
    {
        $labels = [
            'xem_san_pham' => 'Xem sản phẩm',
            'tao_san_pham' => 'Tạo sản phẩm',
            'sua_san_pham' => 'Sửa sản phẩm',
            'xoa_san_pham' => 'Xóa sản phẩm',
            'tao_don_hang' => 'Tạo đơn hàng',
            'xem_don_hang' => 'Xem đơn hàng',
            'xu_ly_don_hang' => 'Xử lý đơn hàng',
            'quan_ly_user' => 'Quản lý người dùng',
            'quan_ly_kho' => 'Quản lý kho',
            'quan_ly_bai_viet' => 'Quản lý bài viết',
        ];

        return $labels[$code] ?? str_replace('.', ' - ', $code);
    }
}