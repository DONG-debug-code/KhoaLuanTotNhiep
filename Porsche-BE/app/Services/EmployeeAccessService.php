<?php

namespace App\Services;

use App\Mail\StaffAccessMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmployeeAccessService
{
    public function create(array $data): int
    {
        $adminId = DB::table('admins')->insertGetId([
            'ho_ten' => $data['ho_ten'],
            'email' => $data['email'],
            'so_dien_thoai' => $data['so_dien_thoai'],
            'password' => Hash::make(Str::random(64)),
            'vai_tro_id' => $data['id_chuc_vu'],
            'manager_id' => $data['manager_id'] ?? null,
            'start_date' => $data['start_date'],
            'trang_thai' => 0,
            'account_status' => 'pending',
            'is_demo' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->sendLink($adminId, 'activation');

        return $adminId;
    }

    public function resendActivation(int $adminId): void
    {
        $this->sendLink($adminId, 'activation');
    }

    public function requestPasswordReset(int $adminId): void
    {
        $this->sendLink($adminId, 'password_reset');
    }

    public function complete(string $token, string $purpose, string $password): int
    {
        if (!in_array($purpose, ['activation', 'password_reset'], true)) {
            throw ValidationException::withMessages(['token' => 'Liên kết không hợp lệ hoặc đã hết hạn.']);
        }

        return DB::transaction(function () use ($token, $purpose, $password) {
            $record = DB::table('employee_access_tokens')
                ->where('token_hash', hash('sha256', $token))
                ->where('purpose', $purpose)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (!$record) {
                throw ValidationException::withMessages(['token' => 'Liên kết không hợp lệ, đã dùng hoặc đã hết hạn.']);
            }

            $admin = DB::table('admins')->where('id', $record->admin_id)->lockForUpdate()->first();
            if (!$admin) {
                throw ValidationException::withMessages(['token' => 'Tài khoản không còn tồn tại.']);
            }
            if ($admin->deleted_at) {
                throw ValidationException::withMessages(['token' => 'Tài khoản nhân viên đã được xóa khỏi danh sách quản lý.']);
            }

            if ($purpose === 'activation' && $admin->account_status !== 'pending') {
                throw ValidationException::withMessages(['token' => 'Tài khoản này không còn chờ kích hoạt.']);
            }
            if ($purpose === 'password_reset' && $admin->account_status === 'pending') {
                throw ValidationException::withMessages(['token' => 'Tài khoản chưa được kích hoạt.']);
            }

            $updates = [
                'password' => Hash::make($password),
                'updated_at' => now(),
            ];
            if ($purpose === 'activation') {
                $updates['account_status'] = 'active';
                $updates['activated_at'] = now();
                $updates['trang_thai'] = 1;
            }

            DB::table('admins')->where('id', $admin->id)->update($updates);
            DB::table('employee_access_tokens')->where('id', $record->id)->update([
                'used_at' => now(),
                'updated_at' => now(),
            ]);

            if ($purpose === 'password_reset') {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', 'App\\Models\\Admin')
                    ->where('tokenable_id', $admin->id)
                    ->delete();
            }

            return (int) $admin->id;
        });
    }

    private function sendLink(int $adminId, string $purpose): void
    {
        $admin = DB::table('admins')->where('id', $adminId)->first();
        if (!$admin) {
            throw ValidationException::withMessages(['id' => 'Không tìm thấy tài khoản nhân viên.']);
        }
        if ($admin->deleted_at) {
            throw ValidationException::withMessages(['id' => 'Tài khoản nhân viên đã được xóa khỏi danh sách quản lý.']);
        }

        if ($purpose === 'activation' && $admin->account_status !== 'pending') {
            throw ValidationException::withMessages(['id' => 'Tài khoản không ở trạng thái chờ kích hoạt.']);
        }
        if ($purpose === 'password_reset' && $admin->account_status === 'pending') {
            throw ValidationException::withMessages(['id' => 'Tài khoản chưa được kích hoạt.']);
        }

        $token = Str::random(64);
        DB::transaction(function () use ($adminId, $purpose, $token) {
            DB::table('employee_access_tokens')
                ->where('admin_id', $adminId)
                ->where('purpose', $purpose)
                ->delete();

            DB::table('employee_access_tokens')->insert([
                'admin_id' => $adminId,
                'purpose' => $purpose,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(24),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $frontendUrl = rtrim((string) config('services.frontend_url'), '/');
        $url = $frontendUrl . '/kich-hoat-nhan-vien?token=' . rawurlencode($token)
            . '&purpose=' . rawurlencode($purpose);

        Mail::to($admin->email)->send(new StaffAccessMail($admin->ho_ten, $url, $purpose));
    }
}
