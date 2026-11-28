<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('nhat_ky_khos', 'admin_id')) {
            Schema::table('nhat_ky_khos', function (Blueprint $table) {
                $table->unsignedBigInteger('admin_id')->nullable()->index();
            });
        }

        // Phụ tùng đã phát sinh đơn hàng không xóa được nên cần cờ ngừng bán.
        if (!Schema::hasColumn('phu_tungs', 'trang_thai')) {
            Schema::table('phu_tungs', function (Blueprint $table) {
                $table->boolean('trang_thai')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nhat_ky_khos', 'admin_id')) {
            Schema::table('nhat_ky_khos', fn (Blueprint $table) => $table->dropColumn('admin_id'));
        }
        if (Schema::hasColumn('phu_tungs', 'trang_thai')) {
            Schema::table('phu_tungs', fn (Blueprint $table) => $table->dropColumn('trang_thai'));
        }
    }
};
