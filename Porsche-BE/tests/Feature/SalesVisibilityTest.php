<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\SalesVisibility;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesVisibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['users', 'admins', 'vai_tros'] as $table) {
            Schema::dropIfExists($table);
        }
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
            $table->unsignedBigInteger('vai_tro_id');
            $table->unsignedBigInteger('manager_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->boolean('trang_thai')->default(true);
            $table->string('account_status')->default('active');
            $table->text('totp_secret')->nullable();
            $table->timestamp('totp_enabled_at')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten');
            $table->string('email');
            $table->string('password');
            $table->unsignedBigInteger('vai_tro_id');
            $table->unsignedBigInteger('assigned_to_admin_id')->nullable();
            $table->string('so_dien_thoai')->nullable();
            $table->string('dia_chi')->nullable();
            $table->boolean('trang_thai')->default(true);
            $table->timestamps();
        });
    }

    private function role(string $code): int
    {
        return DB::table('vai_tros')->insertGetId(['ten' => $code, 'ma_vai_tro' => $code]);
    }

    private function admin(int $roleId, string $email, ?int $managerId = null): int
    {
        return DB::table('admins')->insertGetId([
            'ho_ten' => $email,
            'email' => $email,
            'password' => 'hash',
            'vai_tro_id' => $roleId,
            'manager_id' => $managerId,
            'trang_thai' => 1,
            'account_status' => 'active',
            'totp_secret' => 'encrypted-test-secret',
            'totp_enabled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function customer(int $roleId, string $email, ?int $assignedTo): int
    {
        return DB::table('users')->insertGetId([
            'ho_ten' => $email,
            'email' => $email,
            'password' => 'hash',
            'vai_tro_id' => $roleId,
            'assigned_to_admin_id' => $assignedTo,
        ]);
    }

    public function test_sales_manager_sees_team_and_unassigned_customers_but_not_other_teams(): void
    {
        $managerRole = $this->role('sales_manager');
        $executiveRole = $this->role('sales_executive');
        $customerRole = $this->role('customer');
        $managerId = $this->admin($managerRole, 'manager@porsche.vn');
        $reportId = $this->admin($executiveRole, 'report@porsche.vn', $managerId);
        $otherManagerId = $this->admin($managerRole, 'other-manager@porsche.vn');
        $teamCustomer = $this->customer($customerRole, 'team@gmail.com', $reportId);
        $unassignedCustomer = $this->customer($customerRole, 'unassigned@gmail.com', null);
        $otherCustomer = $this->customer($customerRole, 'other@gmail.com', $otherManagerId);

        $ids = app(SalesVisibility::class)->visibleCustomerIds(Admin::findOrFail($managerId));

        $this->assertEqualsCanonicalizing([$teamCustomer, $unassignedCustomer], $ids);
        $this->assertNotContains($otherCustomer, $ids);
    }

    public function test_sales_executive_sees_only_customers_assigned_to_themselves(): void
    {
        $executiveRole = $this->role('sales_executive');
        $customerRole = $this->role('customer');
        $executiveId = $this->admin($executiveRole, 'executive@porsche.vn');
        $assigned = $this->customer($customerRole, 'assigned@gmail.com', $executiveId);
        $unassigned = $this->customer($customerRole, 'unassigned@gmail.com', null);

        $ids = app(SalesVisibility::class)->visibleCustomerIds(Admin::findOrFail($executiveId));

        $this->assertSame([$assigned], $ids);
        $this->assertNotContains($unassigned, $ids);
    }

    public function test_sales_executive_customer_api_returns_only_assigned_customers(): void
    {
        $executiveRole = $this->role('sales_executive');
        $customerRole = $this->role('customer');
        $executiveId = $this->admin($executiveRole, 'executive@porsche.vn');
        $assigned = $this->customer($customerRole, 'assigned@gmail.com', $executiveId);
        $this->customer($customerRole, 'unassigned@gmail.com', null);

        $response = $this->actingAs(Admin::findOrFail($executiveId), 'sanctum')
            ->getJson('/api/admin/khach-hang/data')
            ->assertOk();

        $this->assertSame([$assigned], array_column($response->json('data'), 'id'));
        $this->assertArrayNotHasKey('password', $response->json('data.0'));
    }

    public function test_sales_executive_cannot_open_another_customers_order_detail(): void
    {
        Schema::create('don_hangs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('users_id');
        });

        $executiveRole = $this->role('sales_executive');
        $customerRole = $this->role('customer');
        $executiveId = $this->admin($executiveRole, 'executive@porsche.vn');
        $otherCustomerId = $this->customer($customerRole, 'other@gmail.com', null);
        $orderId = DB::table('don_hangs')->insertGetId(['users_id' => $otherCustomerId]);

        $this->actingAs(Admin::findOrFail($executiveId), 'sanctum')
            ->getJson("/api/admin/don-hang/{$orderId}/chi-tiet")
            ->assertNotFound();
    }
}
