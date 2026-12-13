<?php

namespace Tests\Feature;

use App\Mail\LaiThuMail;
use App\Mail\LichHenMail;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AppointmentAutomationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('dang_ky_lai_thus');
        Schema::dropIfExists('phieu_dat_lichs');
        Schema::create('phieu_dat_lichs', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->date('ngay_dat');
            $table->string('gio_dat', 5);
            $table->unsignedTinyInteger('trang_thai')->default(0);
            $table->string('giai_doan')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamps();
        });
        Schema::create('dang_ky_lai_thus', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->date('ngay_hen');
            $table->string('gio_hen', 5);
            $table->unsignedTinyInteger('trang_thai')->default(0);
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamps();
        });

        Carbon::setTestNow(Carbon::parse('2026-12-13 12:00:00', 'Asia/Ho_Chi_Minh'));
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('dang_ky_lai_thus');
        Schema::dropIfExists('phieu_dat_lichs');
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_reminder_command_queues_email_for_both_workshop_and_test_drive(): void
    {
        Mail::fake();
        DB::table('phieu_dat_lichs')->insert([
            'email' => 'workshop@example.test',
            'ngay_dat' => '2026-12-14',
            'gio_dat' => '08:00',
            'trang_thai' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('dang_ky_lai_thus')->insert([
            'email' => 'drive@example.test',
            'ngay_hen' => '2026-12-14',
            'gio_hen' => '08:00',
            'trang_thai' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('workshop:remind-upcoming-appointments')->assertExitCode(0);

        Mail::assertQueued(LichHenMail::class, 1);
        Mail::assertQueued(LaiThuMail::class, 1);
        $this->assertNotNull(DB::table('phieu_dat_lichs')->value('reminder_sent_at'));
        $this->assertNotNull(DB::table('dang_ky_lai_thus')->value('reminder_sent_at'));
    }

    public function test_overdue_test_drives_are_cancelled_once_after_two_hour_grace_period(): void
    {
        Mail::fake();
        DB::table('dang_ky_lai_thus')->insert([
            ['email' => 'pending@example.test', 'ngay_hen' => '2026-12-13', 'gio_hen' => '08:00', 'trang_thai' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['email' => 'confirmed@example.test', 'ngay_hen' => '2026-12-13', 'gio_hen' => '09:00', 'trang_thai' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['email' => 'future@example.test', 'ngay_hen' => '2026-12-13', 'gio_hen' => '11:00', 'trang_thai' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['email' => 'completed@example.test', 'ngay_hen' => '2026-12-13', 'gio_hen' => '08:00', 'trang_thai' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->artisan('workshop:cancel-expired-appointments')->assertExitCode(0);

        $this->assertSame([3, 3, 1, 2], DB::table('dang_ky_lai_thus')->orderBy('id')->pluck('trang_thai')->all());
        Mail::assertQueued(LaiThuMail::class, 2);

        $this->artisan('workshop:cancel-expired-appointments')->assertExitCode(0);
        Mail::assertQueued(LaiThuMail::class, 2);
    }
}
