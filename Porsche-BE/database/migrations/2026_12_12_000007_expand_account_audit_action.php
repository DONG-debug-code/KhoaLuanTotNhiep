<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nhat_ky_tai_khoans', function (Blueprint $table) {
            $table->string('hanh_dong', 80)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('nhat_ky_tai_khoans')->whereRaw('length(hanh_dong) > 20')->exists()) {
            throw new \RuntimeException('Cannot shrink hanh_dong while audit records contain actions longer than 20 characters.');
        }

        Schema::table('nhat_ky_tai_khoans', function (Blueprint $table) {
            $table->string('hanh_dong', 20)->change();
        });
    }
};
