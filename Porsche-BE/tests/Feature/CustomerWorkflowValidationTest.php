<?php

namespace Tests\Feature;

use App\Http\Controllers\ChuyenGiaWorkspaceController;
use App\Http\Controllers\KhachHangController;
use App\Http\Controllers\LaiThuController;
use App\Http\Controllers\PhieuDatLichController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomerWorkflowValidationTest extends TestCase
{
    private array $tables = [
        'phieu_dat_lichs',
        'lich_lam_viecs',
        'khu_vuc_workshops',
        'chuyen_gias',
        'xe_khach_hangs',
        'users',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach ($this->tables as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten');
            $table->string('email')->unique();
            $table->string('so_dien_thoai');
            $table->string('password');
            $table->unsignedBigInteger('vai_tro_id')->default(3);
            $table->boolean('trang_thai')->default(true);
            $table->timestamps();
        });

        Schema::create('chuyen_gias', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten');
            $table->string('email')->nullable();
            $table->string('ma_so_tuner')->nullable();
            $table->string('tinh_trang')->nullable();
            $table->boolean('trang_thai')->default(true);
            $table->timestamps();
        });

        Schema::create('khu_vuc_workshops', function (Blueprint $table) {
            $table->id();
            $table->string('ten_khu_vuc');
            $table->boolean('trang_thai')->default(true);
            $table->timestamps();
        });

        Schema::create('lich_lam_viecs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_chuyen_gia');
            $table->date('ngay_lam_viec');
            $table->string('ca_lam_viec');
            $table->timestamps();
        });

        Schema::create('phieu_dat_lichs', function (Blueprint $table) {
            $table->id();
            $table->string('ma_dat_lich')->unique();
            $table->unsignedBigInteger('id_khach_hang')->nullable();
            $table->unsignedBigInteger('id_chuyen_gia')->nullable();
            $table->unsignedBigInteger('id_khu_vuc_workshop')->nullable();
            $table->string('loai_lich')->nullable();
            $table->string('ten_khach_hang')->nullable();
            $table->string('email')->nullable();
            $table->string('dien_thoai')->nullable();
            $table->string('bien_so_xe')->nullable();
            $table->string('thong_tin_xe')->nullable();
            $table->date('ngay_dat');
            $table->string('gio_dat');
            $table->text('ghi_chu')->nullable();
            $table->unsignedTinyInteger('trang_thai')->default(0);
            $table->timestamps();
        });

        Schema::create('xe_khach_hangs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('ten_xe');
            $table->string('bien_so_xe');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        foreach ($this->tables as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_customer_profile_rejects_invalid_or_duplicate_phone_numbers(): void
    {
        $customerId = $this->createCustomer('0900000001', 'customer@example.com');
        $this->createCustomer('0900000002', 'other@example.com');

        foreach ([
            '09abc12' => 'Số điện thoại không đúng định dạng.',
            '0900000002' => 'Số điện thoại đã được tài khoản khác sử dụng.',
        ] as $phone => $expectedMessage) {
            $request = Request::create('/api/khach-hang/profile/update', 'POST', [
                'ho_ten' => 'Chủ xe',
                'so_dien_thoai' => $phone,
                'dia_chi' => '',
            ]);
            $request->attributes->set('id_khach_hang', $customerId);

            try {
                app(KhachHangController::class)->updateProfile($request);
                $this->fail('Invalid or already-used phone numbers must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('so_dien_thoai', $exception->errors());
                $this->assertSame($expectedMessage, $exception->errors()['so_dien_thoai'][0]);
            }
        }

        $this->assertSame('0900000001', DB::table('users')->where('id', $customerId)->value('so_dien_thoai'));
    }

    public function test_customer_cannot_reuse_current_password_as_new_password(): void
    {
        $passwordHash = Hash::make('111111');
        $customerId = $this->createCustomer('0900000001', 'customer@example.com', $passwordHash);
        $request = Request::create('/api/khach-hang/profile/change-password', 'POST', [
            'old_password' => '111111',
            'password' => '111111',
            'password_confirmation' => '111111',
        ]);
        $request->attributes->set('id_khach_hang', $customerId);

        try {
            app(KhachHangController::class)->changePassword($request);
            $this->fail('The new password must differ from the current password.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('password', $exception->errors());
            $this->assertSame('Mật khẩu mới phải khác mật khẩu hiện tại.', $exception->errors()['password'][0]);
        }

        $this->assertSame($passwordHash, DB::table('users')->where('id', $customerId)->value('password'));
    }

    public function test_test_drive_registration_requires_a_vehicle_model(): void
    {
        $request = Request::create('/api/lai-thu', 'POST', [
            'ho_ten' => 'Lan Anh',
            'so_dien_thoai' => '0123456789',
            'email' => 'lan@example.com',
            'ngay_hen' => now()->addDays(3)->toDateString(),
            'gio_hen' => '15:00',
        ]);

        try {
            app(LaiThuController::class)->dangKy($request);
            $this->fail('Test drive registration must require a vehicle model.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('dong_xe', $exception->errors());
            $this->assertSame('Vui lòng chọn dòng xe quan tâm.', $exception->errors()['dong_xe'][0]);
        }
    }

    public function test_test_drive_registration_rejects_times_outside_showroom_hours(): void
    {
        $request = Request::create('/api/lai-thu', 'POST', [
            'ho_ten' => 'Lan Anh',
            'so_dien_thoai' => '0123456789',
            'email' => 'lan@example.com',
            'dong_xe' => 'Panamera',
            'ngay_hen' => now()->addDays(3)->toDateString(),
            'gio_hen' => '23:00',
        ]);

        try {
            app(LaiThuController::class)->dangKy($request);
            $this->fail('Test drive registration outside showroom hours must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('gio_hen', $exception->errors());
        }
    }

    public function test_tuning_rejects_non_numeric_dyno_values(): void
    {
        $request = Request::create('/api/chuyen-gia/khach-hang-phu-trach/thong-so', 'POST', [
            'khach_key' => 'u1',
            'bien_so_xe' => '51A-123.45',
            'thong_so' => [
                ['hang_muc' => 'Dyno', 'truoc' => '', 'hien_tai' => 'abc'],
            ],
        ]);

        try {
            app(ChuyenGiaWorkspaceController::class)->luuThongSoTuning($request);
            $this->fail('Dyno values must be numeric.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('thong_so.0.hien_tai', $exception->errors());
        }
    }

    public function test_customer_cannot_book_the_same_vehicle_in_an_already_reserved_slot(): void
    {
        $customerId = $this->createCustomer('0900000001', 'customer@example.com');
        $expertA = DB::table('chuyen_gias')->insertGetId([
            'ho_ten' => 'Chuyên gia A',
            'trang_thai' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $expertB = DB::table('chuyen_gias')->insertGetId([
            'ho_ten' => 'Chuyên gia B',
            'trang_thai' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $areaA = DB::table('khu_vuc_workshops')->insertGetId([
            'ten_khu_vuc' => 'Bay A',
            'trang_thai' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $areaB = DB::table('khu_vuc_workshops')->insertGetId([
            'ten_khu_vuc' => 'Bay B',
            'trang_thai' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $bookingDate = now()->addDays(3)->toDateString();
        DB::table('lich_lam_viecs')->insert([
            'id_chuyen_gia' => $expertB,
            'ngay_lam_viec' => $bookingDate,
            'ca_lam_viec' => 'Ca sáng (08:00 - 12:00)',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('phieu_dat_lichs')->insert([
            'ma_dat_lich' => 'PORSCHE-EXISTING',
            'id_khach_hang' => $customerId,
            'id_chuyen_gia' => $expertA,
            'id_khu_vuc_workshop' => $areaA,
            'bien_so_xe' => '51A-123.45',
            'ngay_dat' => $bookingDate,
            'gio_dat' => '09:00:00',
            'trang_thai' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = Request::create('/api/khach-hang/dat-lich-kham', 'POST', [
            'bien_so_xe' => '51a-123.45',
            'ten_xe' => 'Porsche Panamera',
            'ngay_dat' => $bookingDate,
            'gio_dat' => '09:00',
            'id_chuyen_gia' => $expertB,
            'id_khu_vuc_workshop' => $areaB,
        ]);
        $user = (object) [
            'id' => $customerId,
            'ho_ten' => 'Chủ xe',
            'email' => 'customer@example.com',
            'so_dien_thoai' => '0900000001',
        ];
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('id_khach_hang', $customerId);

        $response = app(PhieuDatLichController::class)->datLichKhamBenhNhan($request);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(1, DB::table('phieu_dat_lichs')->count());
    }

    private function createCustomer(string $phone, string $email, ?string $passwordHash = null): int
    {
        return DB::table('users')->insertGetId([
            'ho_ten' => 'Chủ xe',
            'email' => $email,
            'so_dien_thoai' => $phone,
            'password' => $passwordHash ?? Hash::make('secret123'),
            'vai_tro_id' => 3,
            'trang_thai' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
