<?php

namespace Tests\Feature;

use App\Services\AccountService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccountServiceInvariantTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['audit_logs', 'nhat_ky_tai_khoans', 'employee_access_tokens', 'personal_access_tokens', 'users', 'chuyen_gias', 'admins', 'vai_tros'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('vai_tros', function (Blueprint $table) {
            $table->id();
            $table->string('ma_vai_tro')->unique();
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten');
            $table->string('email');
            $table->string('password');
            $table->unsignedBigInteger('vai_tro_id');
            $table->boolean('trang_thai')->default(true);
            $table->string('account_status')->default('active');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->boolean('trang_thai')->default(true);
            $table->timestamps();
        });
        Schema::create('chuyen_gias', function (Blueprint $table) {
            $table->id();
            $table->boolean('trang_thai')->default(true);
            $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('tokenable_type');
            $table->unsignedBigInteger('tokenable_id');
            $table->string('name');
            $table->string('token');
            $table->timestamps();
        });
        Schema::create('employee_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->string('purpose');
        });
        Schema::create('nhat_ky_tai_khoans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('loai_tai_khoan');
            $table->unsignedBigInteger('id_tai_khoan');
            $table->string('hanh_dong');
            $table->string('ly_do')->nullable();
            $table->text('du_lieu')->nullable();
            $table->string('ip')->nullable();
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

    private function addRole(string $code): int
    {
        return DB::table('vai_tros')->insertGetId(['ma_vai_tro' => $code]);
    }

    private function addAdmin(int $roleId, string $email): int
    {
        return DB::table('admins')->insertGetId([
            'ho_ten' => $email,
            'email' => $email,
            'password' => 'hash',
            'vai_tro_id' => $roleId,
            'trang_thai' => 1,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_admin_cannot_lock_or_downgrade_themselves(): void
    {
        $superAdminRole = $this->addRole('super_admin');
        $salesManagerRole = $this->addRole('sales_manager');
        $adminId = $this->addAdmin($superAdminRole, 'admin@porsche.vn');
        $actor = (object) ['id' => $adminId];
        $service = app(AccountService::class);

        $this->assertSame(
            'Bạn không thể tự khóa tài khoản của chính mình.',
            $service->setActive('nhan_vien', $adminId, false, $actor, 'test')
        );
        $this->assertSame(
            'Bạn không thể tự thay đổi vai trò của chính mình.',
            $service->changeStaffRole($adminId, $salesManagerRole, $actor, 'test role change')
        );
        $this->assertDatabaseHas('admins', ['id' => $adminId, 'account_status' => 'active']);
    }

    public function test_last_active_super_admin_cannot_be_locked_or_downgraded(): void
    {
        $superAdminRole = $this->addRole('super_admin');
        $executiveRole = $this->addRole('executive');
        $adminId = $this->addAdmin($superAdminRole, 'admin@porsche.vn');
        $actorId = $this->addAdmin($executiveRole, 'executive@porsche.vn');
        $actor = (object) ['id' => $actorId];
        $service = app(AccountService::class);

        $this->assertSame(
            'Không thể khóa quản trị viên cao cấp đang hoạt động cuối cùng.',
            $service->setActive('nhan_vien', $adminId, false, $actor, 'test lock')
        );
        $this->assertSame(
            'Không thể hạ quyền quản trị viên cao cấp đang hoạt động cuối cùng.',
            $service->changeStaffRole($adminId, $executiveRole, $actor, 'test demotion')
        );
        $this->assertDatabaseHas('admins', ['id' => $adminId, 'vai_tro_id' => $superAdminRole, 'account_status' => 'active']);
    }

    public function test_role_change_revokes_all_existing_sessions(): void
    {
        $superAdminRole = $this->addRole('super_admin');
        $salesExecutiveRole = $this->addRole('sales_executive');
        $salesManagerRole = $this->addRole('sales_manager');
        $actorId = $this->addAdmin($superAdminRole, 'admin@porsche.vn');
        $targetId = $this->addAdmin($salesExecutiveRole, 'sales@porsche.vn');
        DB::table('personal_access_tokens')->insert([
            ['tokenable_type' => 'App\\Models\\Admin', 'tokenable_id' => $targetId, 'name' => 'one', 'token' => 'hash-one', 'created_at' => now(), 'updated_at' => now()],
            ['tokenable_type' => 'App\\Models\\Admin', 'tokenable_id' => $targetId, 'name' => 'two', 'token' => 'hash-two', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $error = app(AccountService::class)->changeStaffRole(
            $targetId,
            $salesManagerRole,
            (object) ['id' => $actorId],
            'Promotion approved'
        );

        $this->assertNull($error);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('admins', ['id' => $targetId, 'vai_tro_id' => $salesManagerRole]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actorId,
            'action' => 'doi_vai_tro',
            'target_type' => 'nhan_vien',
            'target_id' => $targetId,
            'reason' => 'Promotion approved',
            'ip' => null,
        ]);
        $entry = DB::table('audit_logs')->where('target_id', $targetId)->first();
        $this->assertSame($salesExecutiveRole, json_decode($entry->old_value, true)['role_id']);
        $this->assertSame($salesManagerRole, json_decode($entry->new_value, true)['role_id']);
    }

    public function test_revoking_all_sessions_records_the_logout_action(): void
    {
        $superAdminRole = $this->addRole('super_admin');
        $salesManagerRole = $this->addRole('sales_manager');
        $actorId = $this->addAdmin($superAdminRole, 'admin@porsche.vn');
        $targetId = $this->addAdmin($salesManagerRole, 'manager@porsche.vn');
        DB::table('personal_access_tokens')->insert([
            ['tokenable_type' => 'App\\Models\\Admin', 'tokenable_id' => $targetId, 'name' => 'one', 'token' => 'one', 'created_at' => now(), 'updated_at' => now()],
            ['tokenable_type' => 'App\\Models\\Admin', 'tokenable_id' => $targetId, 'name' => 'two', 'token' => 'two', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $error = app(AccountService::class)->revokeAllSessions(
            'nhan_vien',
            $targetId,
            (object) ['id' => $actorId],
            '127.0.0.1',
            'Test agent'
        );

        $this->assertNull($error);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $targetId]);
        $this->assertDatabaseHas('nhat_ky_tai_khoans', [
            'admin_id' => $actorId,
            'hanh_dong' => 'dang_xuat_tat_ca_phien',
            'id_tai_khoan' => $targetId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actorId,
            'action' => 'dang_xuat_tat_ca_phien',
            'target_id' => $targetId,
            'reason' => null,
        ]);
    }

    public function test_archiving_staff_account_retains_record_and_revokes_sessions(): void
    {
        $superAdminRole = $this->addRole('super_admin');
        $salesManagerRole = $this->addRole('sales_manager');
        $actorId = $this->addAdmin($superAdminRole, 'admin@porsche.vn');
        $targetId = $this->addAdmin($salesManagerRole, 'manager@porsche.vn');
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => 'App\\Models\\Admin',
            'tokenable_id' => $targetId,
            'name' => 'session',
            'token' => 'target-token',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_access_tokens')->insert([
            'admin_id' => $targetId,
            'purpose' => 'activation',
        ]);

        $error = app(AccountService::class)->archiveStaffAccount(
            $targetId,
            (object) ['id' => $actorId],
            'Nhân sự nghỉ việc',
            '127.0.0.1',
            'Test agent'
        );

        $this->assertNull($error);
        $this->assertDatabaseHas('admins', [
            'id' => $targetId,
            'account_status' => 'locked',
            'trang_thai' => 0,
        ]);
        $this->assertNotNull(DB::table('admins')->where('id', $targetId)->value('deleted_at'));
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $targetId]);
        $this->assertDatabaseMissing('employee_access_tokens', ['admin_id' => $targetId]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actorId,
            'action' => 'tai_khoan_da_xoa',
            'target_type' => 'nhan_vien',
            'target_id' => $targetId,
            'reason' => 'Nhân sự nghỉ việc',
        ]);
    }

    public function test_last_active_super_admin_cannot_be_archived(): void
    {
        $superAdminRole = $this->addRole('super_admin');
        $salesManagerRole = $this->addRole('sales_manager');
        $rootId = $this->addAdmin($superAdminRole, 'root@porsche.vn');
        $actorId = $this->addAdmin($salesManagerRole, 'manager@porsche.vn');

        $error = app(AccountService::class)->archiveStaffAccount(
            $rootId,
            (object) ['id' => $actorId],
            'Thử xóa'
        );

        $this->assertSame('Không thể xóa quản trị viên cao cấp đang hoạt động cuối cùng.', $error);
        $this->assertDatabaseHas('admins', ['id' => $rootId, 'deleted_at' => null, 'account_status' => 'active']);
    }

    public function test_staff_cannot_archive_themselves(): void
    {
        $roleId = $this->addRole('sales_manager');
        $adminId = $this->addAdmin($roleId, 'manager@porsche.vn');

        $error = app(AccountService::class)->archiveStaffAccount(
            $adminId,
            (object) ['id' => $adminId],
            'Thử xóa chính mình'
        );

        $this->assertSame('Bạn không thể xóa tài khoản của chính mình.', $error);
        $this->assertDatabaseHas('admins', ['id' => $adminId, 'deleted_at' => null]);
    }

    public function test_locking_customer_revokes_sessions_and_writes_audit_log(): void
    {
        $this->addRole('super_admin');
        $actorId = $this->addAdmin(1, 'admin@porsche.vn');
        $customerId = DB::table('users')->insertGetId(['trang_thai' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => 'App\\Models\\User',
            'tokenable_id' => $customerId,
            'name' => 'customer-session',
            'token' => 'customer-token',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $error = app(AccountService::class)->setActive(
            'khach_hang',
            $customerId,
            false,
            (object) ['id' => $actorId],
            'Account review',
            '127.0.0.1',
            'Test agent'
        );

        $this->assertNull($error);
        $this->assertDatabaseHas('users', ['id' => $customerId, 'trang_thai' => 0]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $customerId]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actorId,
            'action' => 'khoa',
            'target_type' => 'khach_hang',
            'target_id' => $customerId,
            'reason' => 'Account review',
            'ip' => '127.0.0.1',
        ]);
    }

    public function test_locking_expert_revokes_sessions_and_writes_audit_log(): void
    {
        $this->addRole('super_admin');
        $actorId = $this->addAdmin(1, 'admin@porsche.vn');
        $expertId = DB::table('chuyen_gias')->insertGetId(['trang_thai' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => 'App\\Models\\ChuyenGia',
            'tokenable_id' => $expertId,
            'name' => 'expert-session',
            'token' => 'expert-token',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $error = app(AccountService::class)->setActive(
            'chuyen_gia',
            $expertId,
            false,
            (object) ['id' => $actorId],
            'Account review',
            '127.0.0.1',
            'Test agent'
        );

        $this->assertNull($error);
        $this->assertDatabaseHas('chuyen_gias', ['id' => $expertId, 'trang_thai' => 0]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $expertId]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actorId,
            'action' => 'khoa',
            'target_type' => 'chuyen_gia',
            'target_id' => $expertId,
            'reason' => 'Account review',
            'ip' => '127.0.0.1',
        ]);
    }
}
