<?php

namespace Tests\Feature;

use App\Http\Controllers\KhachHangController;
use App\Http\Controllers\DonHangController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CustomerVoucherTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['thong_so_tuning_xes', 'xe_khach_hangs', 'user_vouchers', 'lich_su_su_dung_phieus', 'phieu_giam_gias', 'chuyen_gias', 'admins', 'users', 'vai_tros'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('vai_tros', function (Blueprint $table) {
            $table->id();
            $table->string('ma_vai_tro');
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten');
            $table->string('email')->unique();
            $table->string('so_dien_thoai');
            $table->string('password');
            $table->unsignedBigInteger('vai_tro_id');
            $table->boolean('trang_thai');
            $table->string('ma_kich_hoat')->nullable();
            $table->string('avatar')->nullable();
            $table->text('dia_chi')->nullable();
            $table->timestamps();
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
        });
        Schema::create('chuyen_gias', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
        });

        Schema::create('xe_khach_hangs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('ten_xe');
            $table->string('bien_so_xe');
            $table->string('dong_xe')->nullable();
            $table->unsignedInteger('nam_san_xuat')->nullable();
            $table->string('mau_sac')->nullable();
            $table->string('so_khung')->nullable();
            $table->unsignedInteger('so_km')->nullable();
            $table->string('ghi_chu')->nullable();
            $table->timestamps();
        });

        Schema::create('thong_so_tuning_xes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_chuyen_gia');
            $table->string('khach_key', 60);
            $table->string('bien_so_xe', 30)->default('');
            $table->string('hang_muc', 60);
            $table->string('gia_tri_truoc')->nullable();
            $table->string('gia_tri_hien_tai')->nullable();
            $table->timestamps();
        });

        Schema::create('phieu_giam_gias', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('loai');
            $table->integer('gia_tri');
            $table->decimal('gia_tri_don_hang_toi_thieu', 15, 2)->default(0);
            $table->decimal('giam_toi_da', 15, 2)->nullable();
            $table->integer('so_luong')->default(0);
            $table->timestamp('ngay_bat_dau')->nullable();
            $table->timestamp('ngay_ket_thuc')->nullable();
            $table->boolean('trang_thai')->default(true);
            $table->timestamps();
        });

        Schema::create('lich_su_su_dung_phieus', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('phieu_id');
            $table->string('trang_thai');
        });

        $migration = require database_path('migrations/2026_10_24_000001_create_user_vouchers_table.php');
        $migration->up();
        (require database_path('migrations/2026_11_18_000002_add_voucher_scope_and_expiry.php'))->up();
        (require database_path('migrations/2026_12_13_000001_add_description_to_discount_vouchers.php'))->up();

        DB::table('vai_tros')->insert(['ma_vai_tro' => 'customer']);
    }

    protected function tearDown(): void
    {
        foreach (['thong_so_tuning_xes', 'xe_khach_hangs', 'user_vouchers', 'lich_su_su_dung_phieus', 'phieu_giam_gias', 'chuyen_gias', 'admins', 'users', 'vai_tros'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_registration_emails_and_assigns_only_active_available_vouchers(): void
    {
        DB::table('phieu_giam_gias')->insert([
            [
                'code' => 'WELCOME10',
                'loai' => 'phan_tram',
                'gia_tri' => 10,
                'gia_tri_don_hang_toi_thieu' => 0,
                'so_luong' => 5,
                'ngay_bat_dau' => now()->subDay(),
                'ngay_ket_thuc' => now()->addDay(),
                'trang_thai' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'EXPIRED10',
                'loai' => 'phan_tram',
                'gia_tri' => 10,
                'gia_tri_don_hang_toi_thieu' => 0,
                'so_luong' => 5,
                'ngay_bat_dau' => now()->subDays(2),
                'ngay_ket_thuc' => now()->subDay(),
                'trang_thai' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        Mail::shouldReceive('send')
            ->once()
            ->with('emails.kich_hoat', Mockery::on(function (array $data): bool {
                $this->assertSame(['CHAOMUNG5', 'WELCOME10'], $data['vouchers']->pluck('code')->all());
                $html = view('emails.kich_hoat', $data)->render();
                $this->assertStringContainsString('WELCOME10', $html);
                $this->assertStringContainsString(now()->addDays(30)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y'), $html);

                return true;
            }), Mockery::type('Closure'));

        $response = $this->postJson('/api/khach-hang/register', [
            'ho_ten' => 'Khách thử nghiệm',
            'email' => 'voucher@example.com',
            'so_dien_thoai' => '0900000000',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertCreated();
        $this->assertSame(2, DB::table('user_vouchers')->count());

        $welcome = DB::table('user_vouchers')
            ->join('phieu_giam_gias', 'phieu_giam_gias.id', '=', 'user_vouchers.phieu_id')
            ->where('phieu_giam_gias.code', 'CHAOMUNG5')
            ->first();
        $this->assertSame(5, (int) $welcome->gia_tri);
        $this->assertNull($welcome->gia_san_pham_toi_da);
        $this->assertSame(now()->addDays(30)->toDateString(), substr((string) $welcome->het_han_luc, 0, 10));

        $userId = DB::table('users')->where('email', 'voucher@example.com')->value('id');
        $request = Request::create('/api/khach-hang/profile/data', 'GET');
        $request->attributes->set('id_khach_hang', $userId);
        $profile = app(KhachHangController::class)->getProfile($request)->getData(true);

        $codes = collect($profile['data']['vouchers'])->pluck('code')->all();
        $this->assertEqualsCanonicalizing(['CHAOMUNG5', 'WELCOME10'], $codes);
        $profileWelcome = collect($profile['data']['vouchers'])->firstWhere('code', 'CHAOMUNG5');
        $this->assertSame(now()->addDays(30)->toDateString(), substr((string) $profileWelcome['ngay_ket_thuc'], 0, 10));
        $this->assertNotEmpty($profile['data']['profile']['created_at']);
    }

    public function test_customer_profile_includes_latest_tuning_specs_for_owned_vehicle_only(): void
    {
        $userId = DB::table('users')->insertGetId([
            'ho_ten' => 'Chủ xe',
            'email' => 'owner@example.com',
            'so_dien_thoai' => '0900000001',
            'password' => 'secret',
            'vai_tro_id' => 3,
            'trang_thai' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('xe_khach_hangs')->insert([
            'user_id' => $userId,
            'ten_xe' => '911 Carrera',
            'bien_so_xe' => '51A-123.45',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('thong_so_tuning_xes')->insert([
            [
                'id_chuyen_gia' => 4,
                'khach_key' => 'u' . $userId,
                'bien_so_xe' => '51a-123.45',
                'hang_muc' => 'Công suất',
                'gia_tri_truoc' => '385 PS',
                'gia_tri_hien_tai' => '420 PS',
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ],
            [
                'id_chuyen_gia' => 5,
                'khach_key' => 'u' . $userId,
                'bien_so_xe' => '51A-123.45',
                'hang_muc' => 'Công suất',
                'gia_tri_truoc' => '385 PS',
                'gia_tri_hien_tai' => '430 PS',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_chuyen_gia' => 4,
                'khach_key' => 'u999',
                'bien_so_xe' => '51A-123.45',
                'hang_muc' => 'ECU',
                'gia_tri_truoc' => 'Stock',
                'gia_tri_hien_tai' => 'Stage 2',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $request = Request::create('/api/khach-hang/profile/data', 'GET');
        $request->attributes->set('id_khach_hang', $userId);
        $profile = app(KhachHangController::class)->getProfile($request)->getData(true);
        $vehicle = $profile['data']['garage'][0];

        $this->assertSame('51A-123.45', $vehicle['bien_so_xe']);
        $this->assertCount(1, $vehicle['thong_so_tuning']);
        $this->assertSame('Công suất', $vehicle['thong_so_tuning'][0]['hang_muc']);
        $this->assertSame('430 PS', $vehicle['thong_so_tuning'][0]['hien_tai']);
    }

    public function test_public_admin_promotion_can_be_used_without_private_voucher_assignment(): void
    {
        DB::table('phieu_giam_gias')->insert([
            'code' => 'PUBLIC10',
            'loai' => 'phan_tram',
            'gia_tri' => 10,
            'gia_tri_don_hang_toi_thieu' => 0,
            'so_luong' => 5,
            'trang_thai' => true,
            'cong_khai' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $method = new \ReflectionMethod(DonHangController::class, 'calculateVoucherDiscount');
        $method->setAccessible(true);
        [$voucher, $discount, $error] = $method->invoke(app(DonHangController::class), 'PUBLIC10', 1000000, false, 7, null);

        $this->assertSame('PUBLIC10', $voucher->code);
        $this->assertSame(100000.0, $discount);
        $this->assertNull($error);

        $request = Request::create('/api/khach-hang/vouchers', 'GET');
        $request->attributes->set('id_khach_hang', 7);
        $listed = app(KhachHangController::class)->getMyVouchers($request)->getData(true);
        $this->assertContains('PUBLIC10', collect($listed['data'])->pluck('code')->all());
    }
}
