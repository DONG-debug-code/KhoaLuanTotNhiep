<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('danh_gia_chat_nhan_viens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cuoc_tro_chuyen_id')->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('nhan_vien_id')->index();
            $table->unsignedTinyInteger('so_sao_nhan_vien');
            $table->text('noi_dung_nhan_vien')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('danh_gia_chat_nhan_viens');
    }
};
