<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            if (!Schema::hasColumn('admins', 'manager_id')) {
                $table->foreignId('manager_id')->nullable()->constrained('admins')->nullOnDelete();
            }
            if (!Schema::hasColumn('admins', 'start_date')) {
                $table->date('start_date')->nullable();
            }
            if (!Schema::hasColumn('admins', 'account_status')) {
                $table->string('account_status', 20)->default('active');
            }
            if (!Schema::hasColumn('admins', 'activated_at')) {
                $table->timestamp('activated_at')->nullable();
            }
        });

        if (Schema::hasColumn('admins', 'trang_thai')) {
            DB::table('admins')->where('trang_thai', 0)->update(['account_status' => 'locked']);
        }

        Schema::create('employee_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->string('purpose', 30);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['admin_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_access_tokens');
        Schema::table('admins', function (Blueprint $table) {
            if (Schema::hasColumn('admins', 'manager_id')) {
                $table->dropConstrainedForeignId('manager_id');
            }
            foreach (['start_date', 'account_status', 'activated_at'] as $column) {
                if (Schema::hasColumn('admins', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
