<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AccountService
{
    public const TYPES = ['khach_hang', 'nhan_vien', 'chuyen_gia'];

    private const TABLES = ['khach_hang' => 'users', 'nhan_vien' => 'admins', 'chuyen_gia' => 'chuyen_gias'];
    private const TOKEN_TYPES = [
        'khach_hang' => 'App\\Models\\User',
        'nhan_vien' => 'App\\Models\\Admin',
        'chuyen_gia' => 'App\\Models\\ChuyenGia',
    ];
    private const CUSTOMER_ROLES = ['customer', 'vip_customer'];
    private const ROOT_ROLES = ['super_admin', 'executive'];

    public function setActive(string $type, int $id, bool $active, ?object $actor, ?string $reason = null, ?string $ip = null, ?string $userAgent = null): ?string
    {
        return DB::transaction(function () use ($type, $id, $active, $actor, $reason, $ip, $userAgent) {
            $this->lockSuperAdminRole();
            $account = DB::table(self::TABLES[$type])->where('id', $id)->lockForUpdate()->first();
            if (!$account) {
                return 'Không tìm thấy tài khoản.';
            }
            if ($type === 'nhan_vien' && $account->deleted_at) {
                return 'Tài khoản nhân viên đã được xóa khỏi danh sách quản lý.';
            }

            $status = $type === 'nhan_vien'
                ? ($account->account_status ?? ((int) $account->trang_thai === 1 ? 'active' : 'locked'))
                : ((int) $account->trang_thai === 1 ? 'active' : 'locked');
            if ($status === 'pending') {
                return 'Tài khoản chưa kích hoạt; hãy gửi lại liên kết kích hoạt.';
            }
            if ($status === ($active ? 'active' : 'locked')) {
                return null;
            }

            if (!$active && $type === 'nhan_vien') {
                if ($actor && (int) $actor->id === $id) {
                    return 'Bạn không thể tự khóa tài khoản của chính mình.';
                }
                if ($this->isSuperAdmin($account) && $this->activeSuperAdmins() <= 1) {
                    return 'Không thể khóa quản trị viên cao cấp đang hoạt động cuối cùng.';
                }
            }

            $updates = ['trang_thai' => $active ? 1 : 0, 'updated_at' => now()];
            if ($type === 'nhan_vien') {
                $updates['account_status'] = $active ? 'active' : 'locked';
            }
            DB::table(self::TABLES[$type])->where('id', $id)->update($updates);

            if (!$active) {
                $this->revokeTokens($type, $id);
            }
            $newStatus = $active ? 'active' : 'locked';
            $this->log(
                $actor,
                $type,
                $id,
                $active ? 'mo_khoa' : 'khoa',
                $reason,
                ['status' => $status],
                ['status' => $newStatus],
                $ip,
                $userAgent
            );

            return null;
        });
    }

    public function changeStaffRole(int $adminId, int $roleId, ?object $actor, string $reason, ?string $ip = null, ?string $userAgent = null): ?string
    {
        return DB::transaction(function () use ($adminId, $roleId, $actor, $reason, $ip, $userAgent) {
            $this->lockSuperAdminRole();
            $account = DB::table('admins')->where('id', $adminId)->lockForUpdate()->first();
            $role = DB::table('vai_tros')->where('id', $roleId)->first();
            if (!$account || !$role) {
                return 'Không tìm thấy nhân viên hoặc vai trò.';
            }
            if ($account->deleted_at) {
                return 'Không thể đổi vai trò của tài khoản đã được xóa.';
            }
            if (in_array($role->ma_vai_tro, self::CUSTOMER_ROLES, true)) {
                return 'Không thể gán vai trò khách hàng cho nhân viên.';
            }
            if ((int) $account->vai_tro_id === $roleId) {
                return null;
            }
            if ($actor && (int) $actor->id === $adminId) {
                return 'Bạn không thể tự thay đổi vai trò của chính mình.';
            }

            $oldRole = DB::table('vai_tros')->where('id', $account->vai_tro_id)->first();
            $isSuperAdmin = $oldRole?->ma_vai_tro === 'super_admin';
            $isActive = ($account->account_status ?? 'active') === 'active' && (int) $account->trang_thai === 1;
            if ($isActive && $isSuperAdmin && $role->ma_vai_tro !== 'super_admin' && $this->activeSuperAdmins() <= 1) {
                return 'Không thể hạ quyền quản trị viên cao cấp đang hoạt động cuối cùng.';
            }

            DB::table('admins')->where('id', $adminId)->update(['vai_tro_id' => $roleId, 'updated_at' => now()]);
            $this->revokeTokens('nhan_vien', $adminId);
            $this->log(
                $actor,
                'nhan_vien',
                $adminId,
                'doi_vai_tro',
                $reason,
                ['role_id' => (int) $account->vai_tro_id, 'role_code' => $oldRole?->ma_vai_tro],
                ['role_id' => (int) $role->id, 'role_code' => $role->ma_vai_tro],
                $ip,
                $userAgent
            );

            return null;
        });
    }

    public function archiveStaffAccount(int $adminId, ?object $actor, string $reason, ?string $ip = null, ?string $userAgent = null): ?string
    {
        return DB::transaction(function () use ($adminId, $actor, $reason, $ip, $userAgent) {
            $this->lockSuperAdminRole();
            $account = DB::table('admins')->where('id', $adminId)->lockForUpdate()->first();
            if (!$account) {
                return 'Không tìm thấy nhân viên.';
            }
            if ($account->deleted_at) {
                return 'Tài khoản này đã được xóa khỏi danh sách quản lý.';
            }
            if ($actor && (int) $actor->id === $adminId) {
                return 'Bạn không thể xóa tài khoản của chính mình.';
            }
            if ($this->isSuperAdmin($account)
                && ($account->account_status ?? 'active') === 'active'
                && (int) $account->trang_thai === 1
                && $this->activeSuperAdmins() <= 1) {
                return 'Không thể xóa quản trị viên cao cấp đang hoạt động cuối cùng.';
            }

            $archivedAt = now();
            $oldStatus = $account->account_status ?? ((int) $account->trang_thai === 1 ? 'active' : 'locked');
            DB::table('admins')->where('id', $adminId)->update([
                'trang_thai' => 0,
                'account_status' => 'locked',
                'deleted_at' => $archivedAt,
                'updated_at' => $archivedAt,
            ]);
            $this->revokeTokens('nhan_vien', $adminId);
            DB::table('employee_access_tokens')->where('admin_id', $adminId)->delete();
            $this->log(
                $actor,
                'nhan_vien',
                $adminId,
                'tai_khoan_da_xoa',
                $reason,
                ['status' => $oldStatus, 'deleted_at' => null],
                ['status' => 'archived', 'deleted_at' => $archivedAt->toISOString()],
                $ip,
                $userAgent
            );

            return null;
        });
    }

    public function revokeAllSessions(string $type, int $id, ?object $actor, ?string $ip = null, ?string $userAgent = null): ?string
    {
        return DB::transaction(function () use ($type, $id, $actor, $ip, $userAgent) {
            $account = DB::table(self::TABLES[$type])->where('id', $id)->lockForUpdate()->first();
            if (!$account) {
                return 'Không tìm thấy tài khoản.';
            }

            $sessionCount = DB::table('personal_access_tokens')
                ->where('tokenable_type', self::TOKEN_TYPES[$type])
                ->where('tokenable_id', $id)
                ->count();
            $this->revokeTokens($type, $id);
            $this->log(
                $actor,
                $type,
                $id,
                'dang_xuat_tat_ca_phien',
                null,
                ['active_sessions' => $sessionCount],
                ['active_sessions' => 0],
                $ip,
                $userAgent
            );

            return null;
        });
    }

    private function lockSuperAdminRole(): void
    {
        DB::table('vai_tros')->where('ma_vai_tro', 'super_admin')->lockForUpdate()->first();
    }

    private function isSuperAdmin(object $admin): bool
    {
        return DB::table('vai_tros')->where('id', $admin->vai_tro_id)->value('ma_vai_tro') === 'super_admin';
    }

    private function activeSuperAdmins(): int
    {
        return DB::table('admins')
            ->join('vai_tros', 'vai_tros.id', '=', 'admins.vai_tro_id')
            ->where('vai_tros.ma_vai_tro', 'super_admin')
            ->where('admins.trang_thai', 1)
            ->where('admins.account_status', 'active')
            ->whereNull('admins.deleted_at')
            ->lockForUpdate()
            ->count();
    }

    private function revokeTokens(string $type, int $id): void
    {
        DB::table('personal_access_tokens')
            ->where('tokenable_type', self::TOKEN_TYPES[$type])
            ->where('tokenable_id', $id)
            ->delete();
    }

    private function log(
        ?object $actor,
        string $type,
        int $id,
        string $action,
        ?string $reason,
        ?array $oldValue,
        ?array $newValue,
        ?string $ip,
        ?string $userAgent
    ): void
    {
        DB::table('nhat_ky_tai_khoans')->insert([
            'admin_id' => $actor?->id,
            'loai_tai_khoan' => $type,
            'id_tai_khoan' => $id,
            'hanh_dong' => $action,
            'ly_do' => $reason,
            'du_lieu' => $newValue ? json_encode($newValue, JSON_UNESCAPED_UNICODE) : null,
            'ip' => $ip,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(AuditLogService::class)->record(
            $actor?->id,
            $action,
            $type,
            $id,
            $oldValue,
            $newValue,
            $reason,
            $ip,
            $userAgent
        );
    }
}
