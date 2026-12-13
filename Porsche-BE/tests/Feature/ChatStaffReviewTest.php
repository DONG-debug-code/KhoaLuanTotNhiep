<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ChatStaffReviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['danh_gia_chat_nhan_viens', 'danh_gia_chuyen_gias', 'tin_nhans', 'cuoc_tro_chuyens', 'phieu_dat_lichs', 'chuyen_gias', 'admins', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten')->nullable();
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten')->nullable();
        });
        Schema::create('chuyen_gias', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten');
        });
        Schema::create('phieu_dat_lichs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_khach_hang')->nullable();
            $table->unsignedBigInteger('id_chuyen_gia')->nullable();
            $table->unsignedTinyInteger('trang_thai')->default(0);
        });
        (require database_path('migrations/2026_11_18_000004_create_chat_and_appointment_history_tables.php'))->up();
        Schema::create('danh_gia_chuyen_gias', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_chuyen_gia')->index();
            $table->unsignedBigInteger('id_khach_hang')->nullable();
            $table->string('ten_khach_hang')->nullable();
            $table->unsignedTinyInteger('so_sao');
            $table->text('noi_dung')->nullable();
            $table->unsignedBigInteger('id_phieu_dat_lich')->nullable()->unique();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_13_000002_create_chat_staff_reviews_table.php'))->up();
    }

    protected function tearDown(): void
    {
        foreach (['danh_gia_chat_nhan_viens', 'danh_gia_chuyen_gias', 'lich_su_phieu_dat_lichs', 'tin_nhans', 'cuoc_tro_chuyens', 'phieu_dat_lichs', 'chuyen_gias', 'admins', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_customer_can_review_assigned_staff_and_completed_expert_once_after_chat_ends(): void
    {
        DB::table('users')->insert(['id' => 1, 'ho_ten' => 'Khách A']);
        DB::table('admins')->insert(['id' => 5, 'ho_ten' => 'Nhân viên B']);
        DB::table('chuyen_gias')->insert(['id' => 7, 'ho_ten' => 'Chuyên gia C']);
        $appointmentId = DB::table('phieu_dat_lichs')->insertGetId([
            'id_khach_hang' => 1,
            'id_chuyen_gia' => 7,
            'trang_thai' => 2,
        ]);
        $conversationId = DB::table('cuoc_tro_chuyens')->insertGetId([
            'user_id' => 1,
            'nhan_vien_id' => 5,
            'id_phieu_dat_lich' => $appointmentId,
            'trang_thai' => 'dong',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->customer(1), 'sanctum')
            ->postJson("/api/khach-hang/chat/{$conversationId}/danh-gia", [
                'so_sao_nhan_vien' => 5,
                'noi_dung_nhan_vien' => '<b>Hỗ trợ tốt</b>',
                'so_sao_chuyen_gia' => 4,
                'noi_dung_chuyen_gia' => 'Tư vấn rõ ràng',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Cảm ơn bạn đã gửi đánh giá.');

        $this->assertSame('Hỗ trợ tốt', DB::table('danh_gia_chat_nhan_viens')->value('noi_dung_nhan_vien'));
        $this->assertSame(5, (int) DB::table('danh_gia_chat_nhan_viens')->value('so_sao_nhan_vien'));
        $this->assertSame(4, (int) DB::table('danh_gia_chuyen_gias')->value('so_sao'));
        $this->assertSame($appointmentId, (int) DB::table('danh_gia_chuyen_gias')->value('id_phieu_dat_lich'));

        $this->getJson("/api/khach-hang/chat/{$conversationId}/tin-nhan")
            ->assertOk()
            ->assertJsonPath('data.cuoc_tro_chuyen.danh_gia.so_sao_nhan_vien', 5)
            ->assertJsonPath('data.cuoc_tro_chuyen.diem_danh_gia_nhan_vien', 5);
        $this->getJson('/api/danh-gia/chuyen_gia/7')
            ->assertOk()
            ->assertJsonPath('data.trung_binh', 4);

        $this->postJson("/api/khach-hang/chat/{$conversationId}/danh-gia", ['so_sao_nhan_vien' => 5])
            ->assertStatus(409);
    }

    public function test_customer_cannot_review_a_chat_before_it_is_closed_or_review_an_unfinished_expert_visit(): void
    {
        DB::table('users')->insert(['id' => 1, 'ho_ten' => 'Khách A']);
        DB::table('admins')->insert(['id' => 5, 'ho_ten' => 'Nhân viên B']);
        $appointmentId = DB::table('phieu_dat_lichs')->insertGetId([
            'id_khach_hang' => 1,
            'id_chuyen_gia' => null,
            'trang_thai' => 1,
        ]);
        $conversationId = DB::table('cuoc_tro_chuyens')->insertGetId([
            'user_id' => 1,
            'nhan_vien_id' => 5,
            'id_phieu_dat_lich' => $appointmentId,
            'trang_thai' => 'dang',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->customer(1), 'sanctum')
            ->postJson("/api/khach-hang/chat/{$conversationId}/danh-gia", ['so_sao_nhan_vien' => 5])
            ->assertStatus(422);
        $this->assertSame(0, DB::table('danh_gia_chat_nhan_viens')->count());
    }

    private function customer(int $id): User
    {
        $user = new User;
        $user->id = $id;

        return $user;
    }
}
