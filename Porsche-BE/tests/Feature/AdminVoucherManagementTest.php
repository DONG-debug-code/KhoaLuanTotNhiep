<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminVoucherController;
use App\Models\Admin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminVoucherManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['audit_logs', 'user_vouchers', 'lich_su_su_dung_phieus', 'phieu_giam_gias'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('phieu_giam_gias', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('loai');
            $table->integer('gia_tri');
            $table->decimal('gia_tri_don_hang_toi_thieu', 15, 2)->default(0);
            $table->decimal('giam_toi_da', 15, 2)->nullable();
            $table->decimal('gia_san_pham_toi_da', 15, 2)->nullable();
            $table->unsignedSmallInteger('gioi_han_moi_khach')->nullable();
            $table->integer('so_luong')->default(0);
            $table->timestamp('ngay_bat_dau')->nullable();
            $table->timestamp('ngay_ket_thuc')->nullable();
            $table->boolean('trang_thai')->default(true);
            $table->string('nhom')->nullable();
            $table->string('mo_ta', 1000)->nullable();
            $table->boolean('cong_khai')->default(false);
            $table->timestamps();
        });
        Schema::create('user_vouchers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('phieu_id');
        });
        Schema::create('lich_su_su_dung_phieus', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('phieu_id');
            $table->string('trang_thai')->default('da_su_dung');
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

    protected function tearDown(): void
    {
        foreach (['audit_logs', 'user_vouchers', 'lich_su_su_dung_phieus', 'phieu_giam_gias'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_admin_can_create_update_and_deactivate_a_public_promotion(): void
    {
        $controller = app(AdminVoucherController::class);
        $created = $controller->store($this->adminRequest([
            'code' => 'summer10',
            'loai' => 'phan_tram',
            'gia_tri' => 10,
            'gia_tri_don_hang_toi_thieu' => 1000000,
            'giam_toi_da' => 500000,
            'so_luong' => 20,
            'mo_ta' => 'Ưu đãi mùa hè',
        ]));

        $this->assertSame(201, $created->getStatusCode());
        $voucherId = (int) $created->getData()->id;
        $this->assertSame('SUMMER10', DB::table('phieu_giam_gias')->where('id', $voucherId)->value('code'));
        $this->assertSame(1, (int) DB::table('phieu_giam_gias')->where('id', $voucherId)->value('cong_khai'));

        $updated = $controller->update($this->adminRequest([
            'id' => $voucherId,
            'code' => 'summer10',
            'loai' => 'phan_tram',
            'gia_tri' => 15,
            'gia_tri_don_hang_toi_thieu' => 2000000,
            'giam_toi_da' => 600000,
            'so_luong' => 25,
            'trang_thai' => true,
            'cong_khai' => true,
        ]));
        $this->assertSame(200, $updated->getStatusCode());
        $this->assertSame(15, (int) DB::table('phieu_giam_gias')->where('id', $voucherId)->value('gia_tri'));

        $controller->changeStatus($this->adminRequest(['id' => $voucherId, 'trang_thai' => false]));
        $this->assertSame(0, (int) DB::table('phieu_giam_gias')->where('id', $voucherId)->value('trang_thai'));
        $this->assertSame(3, DB::table('audit_logs')->count());
    }

    public function test_admin_cannot_delete_a_voucher_that_has_been_assigned_or_used(): void
    {
        $id = DB::table('phieu_giam_gias')->insertGetId([
            'code' => 'LOCKED',
            'loai' => 'tien_mat',
            'gia_tri' => 100000,
            'so_luong' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_vouchers')->insert(['user_id' => 10, 'phieu_id' => $id]);

        $response = app(AdminVoucherController::class)->destroy($this->adminRequest([]), $id);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertDatabaseHas('phieu_giam_gias', ['id' => $id]);
    }

    private function adminRequest(array $payload): Request
    {
        $admin = new Admin;
        $admin->id = 4;
        $request = Request::create('/test', 'POST', $payload);
        $request->setUserResolver(fn () => $admin);

        return $request;
    }
}
