<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('don_hangs', function (Blueprint $table) {
            if (!Schema::hasColumn('don_hangs', 'kenh_ban')) {
                // website, showroom, dai_ly, hotline
                $table->string('kenh_ban', 30)->default('website')->index();
            }
            if (!Schema::hasColumn('don_hangs', 'phi_giao_dich')) {
                $table->decimal('phi_giao_dich', 15, 2)->default(0);
            }
            if (!Schema::hasColumn('don_hangs', 'so_tien_hoan')) {
                $table->decimal('so_tien_hoan', 15, 2)->default(0);
            }
            if (!Schema::hasColumn('don_hangs', 'hoan_tien_luc')) {
                $table->timestamp('hoan_tien_luc')->nullable();
            }
        });

        // Đơn thẻ đã thanh toán trước đây chưa lưu phí cổng thanh toán.
        DB::table('don_hangs')
            ->where('phuong_thuc_tt', 'the')
            ->where('trang_thai_thanh_toan', 'da_thanh_toan')
            ->where('phi_giao_dich', 0)
            ->update(['phi_giao_dich' => DB::raw('ROUND(thanh_tien * 0.02)')]);
    }

    public function down(): void
    {
        Schema::table('don_hangs', function (Blueprint $table) {
            foreach (['kenh_ban', 'phi_giao_dich', 'so_tien_hoan', 'hoan_tien_luc'] as $column) {
                if (Schema::hasColumn('don_hangs', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
