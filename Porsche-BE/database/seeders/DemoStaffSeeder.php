<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class DemoStaffSeeder extends Seeder
{
    public function run(): void
    {
        $staff = [
            ['name' => 'Nguyễn Văn An', 'email' => 'nguyen.van.an@porsche.vn', 'phone' => '0901000001', 'role' => 'service_advisor'],
            ['name' => 'Trần Thị Bích', 'email' => 'tran.thi.bich@porsche.vn', 'phone' => '0901000002', 'role' => 'sales_manager'],
            ['name' => 'Lê Quốc Cường', 'email' => 'le.quoc.cuong@porsche.vn', 'phone' => '0901000003', 'role' => 'inventory_manager'],
            ['name' => 'Phạm Gia Huy', 'email' => 'pham.gia.huy@porsche.vn', 'phone' => '0901000004', 'role' => 'sales_executive'],
        ];

        foreach ($staff as $member) {
            $roleId = DB::table('vai_tros')->where('ma_vai_tro', $member['role'])->value('id');
            if (!$roleId) {
                throw new RuntimeException("Role {$member['role']} must be seeded before demo staff.");
            }

            DB::table('admins')->insertOrIgnore([
                'ho_ten' => $member['name'],
                'email' => $member['email'],
                'so_dien_thoai' => $member['phone'],
                'password' => Hash::make(env('DEMO_STAFF_PASSWORD') ?: Str::random(64)),
                'trang_thai' => 1,
                'vai_tro_id' => $roleId,
                'is_demo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('admins')->where('email', $member['email'])->update([
                'ho_ten' => $member['name'],
                'so_dien_thoai' => $member['phone'],
                'vai_tro_id' => $roleId,
                'is_demo' => true,
                'updated_at' => now(),
            ]);
        }
    }
}
