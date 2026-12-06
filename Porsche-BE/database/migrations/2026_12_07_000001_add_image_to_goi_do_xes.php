<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('goi_do_xes') && !Schema::hasColumn('goi_do_xes', 'anh')) {
            Schema::table('goi_do_xes', function (Blueprint $table) {
                $table->string('anh')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('goi_do_xes') && Schema::hasColumn('goi_do_xes', 'anh')) {
            Schema::table('goi_do_xes', function (Blueprint $table) {
                $table->dropColumn('anh');
            });
        }
    }
};
