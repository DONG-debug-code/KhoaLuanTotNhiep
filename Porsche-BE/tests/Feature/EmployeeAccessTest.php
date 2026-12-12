<?php

namespace Tests\Feature;

use App\Mail\StaffAccessMail;
use App\Services\EmployeeAccessService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('employee_access_tokens');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('admins');

        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('ho_ten');
            $table->string('email')->unique();
            $table->string('so_dien_thoai');
            $table->string('password');
            $table->unsignedBigInteger('vai_tro_id');
            $table->unsignedBigInteger('manager_id')->nullable();
            $table->date('start_date')->nullable();
            $table->boolean('trang_thai')->default(false);
            $table->string('account_status')->default('pending');
            $table->boolean('is_demo')->default(false);
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->string('purpose', 30);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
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

    public function test_employee_activation_link_sets_password_once_and_stores_only_its_hash(): void
    {
        Mail::fake();
        $service = app(EmployeeAccessService::class);
        $adminId = $service->create([
            'ho_ten' => 'Nguyễn Văn An',
            'email' => 'nguyen.van.an@porsche.vn',
            'so_dien_thoai' => '0901000001',
            'id_chuc_vu' => 4,
            'manager_id' => null,
            'start_date' => '2026-12-01',
        ]);

        $this->assertDatabaseHas('admins', [
            'id' => $adminId,
            'account_status' => 'pending',
            'trang_thai' => 0,
        ]);

        $message = null;
        Mail::assertSent(StaffAccessMail::class, function (StaffAccessMail $mail) use (&$message) {
            $message = $mail;
            return $mail->purpose === 'activation';
        });
        parse_str((string) parse_url($message->actionUrl, PHP_URL_QUERY), $query);
        $token = $query['token'];
        $tokenHash = hash('sha256', $token);

        $this->assertDatabaseHas('employee_access_tokens', [
            'admin_id' => $adminId,
            'purpose' => 'activation',
            'token_hash' => $tokenHash,
        ]);
        $this->assertDatabaseMissing('employee_access_tokens', ['token_hash' => $token]);

        $payload = [
            'token' => $token,
            'purpose' => 'activation',
            'password' => 'Long-Porsche-Password-1',
            'password_confirmation' => 'Long-Porsche-Password-1',
        ];

        $this->postJson('/api/staff/activate', $payload)
            ->assertOk()
            ->assertJsonPath('status', true);
        $this->assertDatabaseHas('admins', [
            'id' => $adminId,
            'account_status' => 'active',
            'trang_thai' => 1,
        ]);
        $this->assertNotNull(DB::table('admins')->where('id', $adminId)->value('activated_at'));
        $this->assertNotNull(DB::table('employee_access_tokens')->where('token_hash', $tokenHash)->value('used_at'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'employee_activated',
            'target_type' => 'nhan_vien',
            'target_id' => $adminId,
        ]);

        $this->postJson('/api/staff/activate', $payload)->assertUnprocessable();
    }

    public function test_expired_employee_activation_link_cannot_be_used(): void
    {
        Mail::fake();
        $adminId = app(EmployeeAccessService::class)->create([
            'ho_ten' => 'Trần Thị Bích',
            'email' => 'tran.thi.bich@porsche.vn',
            'so_dien_thoai' => '0901000002',
            'id_chuc_vu' => 5,
            'manager_id' => null,
            'start_date' => '2026-12-01',
        ]);

        $message = null;
        Mail::assertSent(StaffAccessMail::class, function (StaffAccessMail $mail) use (&$message) {
            $message = $mail;
            return $mail->purpose === 'activation';
        });
        parse_str((string) parse_url($message->actionUrl, PHP_URL_QUERY), $query);
        $token = $query['token'];
        DB::table('employee_access_tokens')->where('admin_id', $adminId)->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/api/staff/activate', [
            'token' => $token,
            'purpose' => 'activation',
            'password' => 'Long-Porsche-Password-2',
            'password_confirmation' => 'Long-Porsche-Password-2',
        ])->assertUnprocessable();
        $this->assertDatabaseHas('admins', ['id' => $adminId, 'account_status' => 'pending']);
    }
}
