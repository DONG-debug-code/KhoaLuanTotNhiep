<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('phieu_giam_gias', 'mo_ta')) {
            Schema::table('phieu_giam_gias', function (Blueprint $table) {
                $table->string('mo_ta', 1000)->nullable();
            });
        }
        if (! Schema::hasColumn('phieu_giam_gias', 'cong_khai')) {
            Schema::table('phieu_giam_gias', function (Blueprint $table) {
                $table->boolean('cong_khai')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('phieu_giam_gias', 'cong_khai')) {
            Schema::table('phieu_giam_gias', function (Blueprint $table) {
                $table->dropColumn('cong_khai');
            });
        }
        if (Schema::hasColumn('phieu_giam_gias', 'mo_ta')) {
            Schema::table('phieu_giam_gias', function (Blueprint $table) {
                $table->dropColumn('mo_ta');
            });
        }
    }
};
