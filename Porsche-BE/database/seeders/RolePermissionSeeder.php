<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Support\Permissions;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roleIds = DB::table('vai_tros')->pluck('id', 'ma_vai_tro');
        $permissionIds = DB::table('permissions')->pluck('id', 'ma_chuc_nang');
        $roleCodes = Permissions::roleCodes();

        foreach ($roleCodes as $roleCode) {
            if (!isset($roleIds[$roleCode])) {
                continue;
            }

            DB::table('role_permission')->where('vai_tro_id', $roleIds[$roleCode])->delete();

            $rows = [];
            foreach (Permissions::codesForRole($roleCode) as $permissionCode) {
                if (isset($permissionIds[$permissionCode])) {
                    $rows[] = [
                        'vai_tro_id' => $roleIds[$roleCode],
                        'permission_id' => $permissionIds[$permissionCode],
                    ];
                }
            }

            if ($rows !== []) {
                DB::table('role_permission')->insertOrIgnore($rows);
            }
        }
    }
}