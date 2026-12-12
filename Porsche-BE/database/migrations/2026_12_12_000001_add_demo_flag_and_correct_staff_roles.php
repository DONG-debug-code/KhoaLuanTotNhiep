<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admins') && !Schema::hasColumn('admins', 'is_demo')) {
            Schema::table('admins', function (Blueprint $table) {
                $table->boolean('is_demo')->default(false);
            });
        }

        $staff = [
            'advisor@staff.vn' => [
                'email' => 'nguyen.van.an@porsche.vn',
                'ho_ten' => 'Nguyễn Văn An',
                'so_dien_thoai' => '0901000001',
                'role' => 'service_advisor',
            ],
            'sales@staff.vn' => [
                'email' => 'tran.thi.bich@porsche.vn',
                'ho_ten' => 'Trần Thị Bích',
                'so_dien_thoai' => '0901000002',
                'role' => 'sales_manager',
            ],
            'kho@staff.vn' => [
                'email' => 'le.quoc.cuong@porsche.vn',
                'ho_ten' => 'Lê Quốc Cường',
                'so_dien_thoai' => '0901000003',
                'role' => 'inventory_manager',
            ],
        ];

        foreach ($staff as $oldEmail => $member) {
            $roleId = DB::table('vai_tros')->where('ma_vai_tro', $member['role'])->value('id');
            $target = DB::table('admins')->where('email', $member['email'])->first();
            $source = DB::table('admins')->where('email', $oldEmail)->first();
            $account = $target ?? $source;

            if (!$account) {
                continue;
            }

            DB::table('admins')->where('id', $account->id)->update([
                'email' => $member['email'],
                'ho_ten' => $member['ho_ten'],
                'so_dien_thoai' => $member['so_dien_thoai'],
                'vai_tro_id' => $roleId ?? $account->vai_tro_id,
                'is_demo' => true,
                'updated_at' => now(),
            ]);

            if ($source && $target && $source->id !== $target->id) {
                DB::table('admins')->where('id', $source->id)->update(['is_demo' => true]);
            }
        }
    }

    public function down(): void
    {
        // Keep account data and the demo marker when rolling back.
    }
};
