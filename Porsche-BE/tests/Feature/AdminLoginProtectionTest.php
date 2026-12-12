<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminLoginProtectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['audit_logs', 'personal_access_tokens', 'users', 'chuyen_gias', 'admins', 'vai_tros'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('vai_tros', function (Blueprint $table) {
            $table->id();
            $table->string('ma_vai_tro');
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten');
            $table->string('email')->unique();
            $table->string('password');
            $table->unsignedBigInteger('vai_tro_id');
            $table->boolean('trang_thai')->default(true);
            $table->string('account_status')->default('active');
            $table->unsignedTinyInteger('failed_login_attempts')->default(0);
            $table->timestamp('login_locked_until')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->text('totp_secret')->nullable();
            $table->timestamp('totp_enabled_at')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
        });
        Schema::create('chuyen_gias', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('tokenable_type');
            $table->unsignedBigInteger('tokenable_id');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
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
    }

    private function createAdmin(string $role, string $email): int
    {
        $roleId = DB::table('vai_tros')->insertGetId(['ma_vai_tro' => $role]);

        return DB::table('admins')->insertGetId([
            'ho_ten' => 'Admin',
            'email' => $email,
            'password' => Hash::make('A-Long-Password-123'),
            'vai_tro_id' => $roleId,
            'trang_thai' => 1,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_fifth_consecutive_bad_password_temporarily_locks_admin_login(): void
    {
        $this->createAdmin('sales_manager', 'sales@porsche.vn');

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->postJson('/api/admin/login', ['email' => 'sales@porsche.vn', 'password' => 'wrong'])
                ->assertUnauthorized();
        }
        $this->postJson('/api/admin/login', ['email' => 'sales@porsche.vn', 'password' => 'wrong'])
            ->assertStatus(423);

        $this->assertDatabaseHas('admins', [
            'email' => 'sales@porsche.vn',
            'failed_login_attempts' => 5,
        ]);
        $this->assertNotNull(DB::table('admins')->where('email', 'sales@porsche.vn')->value('login_locked_until'));
        $this->assertSame(5, DB::table('audit_logs')->where('action', 'login_failed')->count());
    }

    public function test_employee_with_regular_email_can_use_shared_login(): void
    {
        $adminId = $this->createAdmin('sales_manager', 'employee@gmail.com');

        $this->postJson('/api/dang-nhap', [
            'email' => 'employee@gmail.com',
            'password' => 'A-Long-Password-123',
        ])->assertOk()
            ->assertJsonPath('vai_tro', 'admin')
            ->assertJsonPath('loai_tai_khoan', 'admin');

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => 'App\\Models\\Admin',
            'tokenable_id' => $adminId,
        ]);
    }

    public function test_super_admin_can_create_more_than_two_concurrent_sessions(): void
    {
        $adminId = $this->createAdmin('super_admin', 'admin@porsche.vn');
        foreach (['first', 'second'] as $token) {
            DB::table('personal_access_tokens')->insert([
                'tokenable_type' => 'App\\Models\\Admin',
                'tokenable_id' => $adminId,
                'name' => $token,
                'token' => hash('sha256', $token),
                'abilities' => '["*"]',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->postJson('/api/admin/login', ['email' => 'admin@porsche.vn', 'password' => 'A-Long-Password-123'])
            ->assertOk()
            ->assertJsonPath('status', true);
        $this->assertDatabaseCount('personal_access_tokens', 3);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'login_succeeded',
            'target_id' => $adminId,
        ]);
    }

    public function test_enabled_two_factor_is_required_before_login_returns_an_access_token(): void
    {
        $adminId = $this->createAdmin('super_admin', 'admin@porsche.vn');
        DB::table('admins')->where('id', $adminId)->update([
            'totp_secret' => Crypt::encryptString('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'),
            'totp_enabled_at' => now(),
        ]);

        $this->postJson('/api/admin/login', [
            'email' => 'admin@porsche.vn',
            'password' => 'A-Long-Password-123',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'two_factor_code_required')
            ->assertJsonMissingPath('access_token');

        $this->postJson('/api/admin/login', [
            'email' => 'admin@porsche.vn',
            'password' => 'A-Long-Password-123',
            'totp_code' => 'invalid',
        ])->assertUnauthorized()
            ->assertJsonMissingPath('access_token');
    }

    public function test_super_admin_can_skip_two_factor_when_development_setting_is_disabled(): void
    {
        config(['admin.two_factor_required' => false]);
        $adminId = $this->createAdmin('super_admin', 'admin@porsche.vn');
        DB::table('admins')->where('id', $adminId)->update([
            'totp_secret' => Crypt::encryptString('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'),
            'totp_enabled_at' => now(),
        ]);

        $this->postJson('/api/admin/login', [
            'email' => 'admin@porsche.vn',
            'password' => 'A-Long-Password-123',
        ])->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonMissingPath('two_factor_code_required');
    }

    public function test_login_endpoint_is_rate_limited_and_password_reset_routes_are_throttled(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->postJson('/api/admin/login', [
            'email' => 'unknown@porsche.vn',
            'password' => 'wrong',
        ])->assertUnauthorized();
        }
        $this->postJson('/api/admin/login', [
        'email' => 'unknown@porsche.vn',
        'password' => 'wrong',
        ])->assertStatus(429);

        $resetRoute = collect(Route::getRoutes())->first(
        fn ($route) => $route->uri() === 'api/admin/nhan-vien/password-reset'
        );
        $this->assertNotNull($resetRoute);
        $this->assertContains('throttle:5,1', $resetRoute->gatherMiddleware());
    }
}
