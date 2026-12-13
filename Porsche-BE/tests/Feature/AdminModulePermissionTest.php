<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Http\Middleware\EnsureAdminModulePermission;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class AdminModulePermissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('danh_gia_chat_nhan_viens');
        Schema::dropIfExists('admins');
        Schema::dropIfExists('vai_tros');
        Schema::create('vai_tros', function (Blueprint $table) {
            $table->id();
            $table->string('ten')->default('');
            $table->string('ma_vai_tro')->unique();
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten');
            $table->string('email');
            $table->string('password');
            $table->string('so_dien_thoai')->nullable();
            $table->unsignedBigInteger('vai_tro_id');
            $table->unsignedBigInteger('manager_id')->nullable();
            $table->date('start_date')->nullable();
            $table->boolean('trang_thai')->default(true);
            $table->string('account_status')->default('active');
            $table->timestamp('deleted_at')->nullable();
            $table->text('totp_secret')->nullable();
            $table->timestamp('totp_enabled_at')->nullable();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('danh_gia_chat_nhan_viens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cuoc_tro_chuyen_id')->unique();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('nhan_vien_id');
            $table->unsignedTinyInteger('so_sao_nhan_vien');
            $table->text('noi_dung_nhan_vien')->nullable();
            $table->timestamps();
        });
    }

    public function test_inventory_manager_gets_403_from_invoice_module(): void
    {
        $roleId = DB::table('vai_tros')->insertGetId([
            'ten' => 'Quản lý Kho & Phụ tùng',
            'ma_vai_tro' => 'inventory_manager',
        ]);
        $adminId = DB::table('admins')->insertGetId([
            'ho_ten' => 'Lê Quốc Cường',
            'email' => 'le.quoc.cuong@porsche.vn',
            'password' => 'hash',
            'vai_tro_id' => $roleId,
            'trang_thai' => 1,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(Admin::findOrFail($adminId), 'sanctum')
            ->getJson('/api/admin/workspace/hoa-don')
            ->assertForbidden();
    }

    public function test_every_protected_admin_route_has_an_explicit_module_mapping(): void
    {
        $middleware = new EnsureAdminModulePermission();
        $moduleFor = new \ReflectionMethod($middleware, 'moduleFor');
        $moduleFor->setAccessible(true);
        $isPersonalRoute = new \ReflectionMethod($middleware, 'isPersonalRoute');
        $isPersonalRoute->setAccessible(true);

        foreach (Route::getRoutes() as $route) {
            if (!in_array('admin.module', $route->gatherMiddleware(), true)) {
                continue;
            }

            $path = preg_replace('#^(?:api/)?admin/?#', '', $route->uri());
            if ($isPersonalRoute->invoke($middleware, $path)) {
                continue;
            }

            foreach ($route->methods() as $method) {
                $mapping = $moduleFor->invoke($middleware, $path, $method);
                $this->assertNotNull($mapping[0], "{$method} {$route->uri()} has no permission module mapping.");
            }
        }
    }

    public function test_super_admin_can_read_filtered_audit_logs(): void
    {
        $roleId = DB::table('vai_tros')->insertGetId([
            'ten' => 'Super Admin',
            'ma_vai_tro' => 'super_admin',
        ]);
        $adminId = DB::table('admins')->insertGetId([
            'ho_ten' => 'Admin',
            'email' => 'admin@porsche.vn',
            'password' => 'hash',
            'vai_tro_id' => $roleId,
            'trang_thai' => 1,
            'account_status' => 'active',
            'totp_secret' => 'encrypted-test-secret',
            'totp_enabled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('audit_logs')->insert([
            ['actor_id' => $adminId, 'action' => 'login_failed', 'target_type' => 'admins', 'target_id' => $adminId, 'created_at' => now()],
            ['actor_id' => $adminId, 'action' => 'login_succeeded', 'target_type' => 'admins', 'target_id' => $adminId, 'created_at' => now()],
        ]);

        $this->actingAs(Admin::findOrFail($adminId), 'sanctum')
            ->getJson('/api/admin/tai-khoan/nhat-ky?actor_id=' . $adminId . '&action=login_failed')
            ->assertOk()
            ->assertJsonPath('data.logs.0.action', 'login_failed')
            ->assertJsonPath('data.pagination.total', 1);
    }

    public function test_customer_data_role_must_enable_two_factor_before_using_admin_apis(): void
    {
        $roleId = DB::table('vai_tros')->insertGetId([
            'ten' => 'Sales Executive',
            'ma_vai_tro' => 'sales_executive',
        ]);
        $adminId = DB::table('admins')->insertGetId([
            'ho_ten' => 'Sales Executive',
            'email' => 'sales@porsche.vn',
            'password' => 'hash',
            'vai_tro_id' => $roleId,
            'trang_thai' => 1,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('admins')->where('id', $adminId)->update(['totp_secret' => null, 'totp_enabled_at' => null]);

        $this->actingAs(Admin::findOrFail($adminId), 'sanctum')
            ->getJson('/api/admin/khach-hang/data')
            ->assertForbidden()
            ->assertJsonPath('code', 'two_factor_setup_required');

        $this->actingAs(Admin::findOrFail($adminId), 'sanctum')
            ->getJson('/api/admin/profile/data')
            ->assertOk()
            ->assertJsonPath('data.two_factor_required', true)
            ->assertJsonPath('data.two_factor_enabled', false);
    }

    public function test_super_admin_can_start_totp_enrollment_without_exposing_stored_secret(): void
    {
        $roleId = DB::table('vai_tros')->insertGetId([
            'ten' => 'Super Admin',
            'ma_vai_tro' => 'super_admin',
        ]);
        $adminId = DB::table('admins')->insertGetId([
            'ho_ten' => 'Admin',
            'email' => 'admin@porsche.vn',
            'password' => 'hash',
            'vai_tro_id' => $roleId,
            'trang_thai' => 1,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs(Admin::findOrFail($adminId), 'sanctum')
            ->postJson('/api/admin/profile/2fa/setup')
            ->assertOk();
        $secret = $response->json('data.secret');
        $storedSecret = DB::table('admins')->where('id', $adminId)->value('totp_secret');

        $this->assertNotEmpty($secret);
        $this->assertNotSame($secret, $storedSecret);
        $this->assertSame($secret, Crypt::decryptString($storedSecret));
    }

    public function test_only_super_admin_can_access_promotion_management(): void
    {
        $roleId = DB::table('vai_tros')->insertGetId([
            'ten' => 'Sales Manager',
            'ma_vai_tro' => 'sales_manager',
        ]);
        $adminId = DB::table('admins')->insertGetId([
            'ho_ten' => 'Sales Manager',
            'email' => 'manager@example.test',
            'password' => 'hash',
            'vai_tro_id' => $roleId,
            'trang_thai' => 1,
            'account_status' => 'active',
            'totp_secret' => 'encrypted-test-secret',
            'totp_enabled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(Admin::findOrFail($adminId), 'sanctum')
            ->getJson('/api/admin/workspace/khuyen-mai')
            ->assertForbidden();

        $this->actingAs(Admin::findOrFail($adminId), 'sanctum')
            ->getJson('/api/admin/workspace/nhan-vien/999/danh-gia')
            ->assertForbidden();
    }

    public function test_staff_profiles_filter_confirmed_order_counts_by_date(): void
    {
        Schema::create('don_hangs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('xac_nhan_boi')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        $superRoleId = DB::table('vai_tros')->insertGetId(['ten' => 'Super Admin', 'ma_vai_tro' => 'super_admin']);
        $executiveRoleId = DB::table('vai_tros')->insertGetId(['ten' => 'Sales Executive', 'ma_vai_tro' => 'sales_executive']);
        $adminId = DB::table('admins')->insertGetId([
            'ho_ten' => 'Admin',
            'email' => 'admin@porsche.vn',
            'password' => 'hash',
            'vai_tro_id' => $superRoleId,
            'totp_secret' => 'encrypted-test-secret',
            'totp_enabled_at' => now(),
            'trang_thai' => 1,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $staffId = DB::table('admins')->insertGetId([
            'ho_ten' => 'Sales',
            'email' => 'sales@porsche.vn',
            'password' => 'hash',
            'vai_tro_id' => $executiveRoleId,
            'manager_id' => $adminId,
            'start_date' => '2025-01-01',
            'trang_thai' => 1,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('don_hangs')->insert([
            ['xac_nhan_boi' => $staffId, 'created_at' => '2026-02-10 10:00:00'],
            ['xac_nhan_boi' => $staffId, 'created_at' => '2026-03-10 10:00:00'],
        ]);
        DB::table('danh_gia_chat_nhan_viens')->insert([
            ['cuoc_tro_chuyen_id' => 101, 'user_id' => 1, 'nhan_vien_id' => $staffId, 'so_sao_nhan_vien' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['cuoc_tro_chuyen_id' => 102, 'user_id' => 2, 'nhan_vien_id' => $staffId, 'so_sao_nhan_vien' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs(Admin::findOrFail($adminId), 'sanctum')
            ->getJson('/api/admin/workspace/nhan-vien?from=2026-02-01&to=2026-02-28')
            ->assertOk()
            ->assertJsonPath('data.nhan_vien.1.so_don_xac_nhan', 1)
            ->assertJsonPath('data.nhan_vien.1.start_date', '2025-01-01')
            ->assertJsonPath('data.nhan_vien.1.diem_danh_gia', 4)
            ->assertJsonPath('data.nhan_vien.1.so_danh_gia', 2);
    }

    public function test_super_admin_can_view_paginated_employee_chat_reviews(): void
    {
        $superAdminRoleId = DB::table('vai_tros')->insertGetId([
            'ten' => 'Super Admin',
            'ma_vai_tro' => 'super_admin',
        ]);
        $staffRoleId = DB::table('vai_tros')->insertGetId([
            'ten' => 'Sales Executive',
            'ma_vai_tro' => 'executive',
        ]);
        $adminId = DB::table('admins')->insertGetId([
            'ho_ten' => 'Super Admin',
            'email' => 'admin@example.test',
            'password' => 'hash',
            'vai_tro_id' => $superAdminRoleId,
            'trang_thai' => 1,
            'account_status' => 'active',
            'totp_secret' => 'encrypted-test-secret',
            'totp_enabled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $staffId = DB::table('admins')->insertGetId([
            'ho_ten' => 'Nguyễn Văn An',
            'email' => 'an@example.test',
            'password' => 'hash',
            'vai_tro_id' => $staffRoleId,
            'trang_thai' => 1,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('danh_gia_chat_nhan_viens')->insert([
            'cuoc_tro_chuyen_id' => 501,
            'user_id' => 1,
            'nhan_vien_id' => $staffId,
            'so_sao_nhan_vien' => 5,
            'noi_dung_nhan_vien' => 'Tư vấn rất tận tình.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(Admin::findOrFail($adminId), 'sanctum')
            ->getJson("/api/admin/workspace/nhan-vien/{$staffId}/danh-gia")
            ->assertOk()
            ->assertJsonPath('data.nhan_vien.ho_ten', 'Nguyễn Văn An')
            ->assertJsonPath('data.reviews.data.0.so_sao_nhan_vien', 5)
            ->assertJsonPath('data.reviews.data.0.noi_dung_nhan_vien', 'Tư vấn rất tận tình.')
            ->assertJsonPath('data.reviews.total', 1);
    }
}
