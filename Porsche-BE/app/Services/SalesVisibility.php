<?php

namespace App\Services;

use App\Models\Admin;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SalesVisibility
{
    public function visibleCustomerIds(Admin $staff): ?array
    {
        $roleCode = $staff->vaiTro?->ma_vai_tro;
        if ($roleCode === 'sales_executive') {
            return DB::table('users')
                ->join('vai_tros', 'vai_tros.id', '=', 'users.vai_tro_id')
                ->whereIn('vai_tros.ma_vai_tro', ['customer', 'vip_customer'])
                ->where('users.assigned_to_admin_id', $staff->id)
                ->pluck('users.id')
                ->all();
        }
        if ($roleCode !== 'sales_manager') {
            return null;
        }

        $teamIds = DB::table('admins')
            ->where('manager_id', $staff->id)
            ->pluck('id')
            ->push($staff->id)
            ->unique()
            ->values()
            ->all();

        return DB::table('users')
            ->join('vai_tros', 'vai_tros.id', '=', 'users.vai_tro_id')
            ->whereIn('vai_tros.ma_vai_tro', ['customer', 'vip_customer'])
            ->where(function (Builder $query) use ($teamIds) {
                $query->whereNull('users.assigned_to_admin_id')
                    ->orWhereIn('users.assigned_to_admin_id', $teamIds);
            })
            ->pluck('users.id')
            ->all();
    }

    public function assignableStaff(Admin $manager): Collection
    {
        return DB::table('admins')
            ->join('vai_tros', 'vai_tros.id', '=', 'admins.vai_tro_id')
            ->where(function (Builder $query) use ($manager) {
                $query->where('admins.id', $manager->id)
                    ->orWhere(function (Builder $report) use ($manager) {
                        $report->where('admins.manager_id', $manager->id)
                            ->where('vai_tros.ma_vai_tro', 'sales_executive');
                    });
            })
            ->where('admins.account_status', 'active')
            ->where('admins.trang_thai', 1)
            ->whereNull('admins.deleted_at')
            ->orderBy('admins.ho_ten')
            ->get(['admins.id', 'admins.ho_ten', 'vai_tros.ten as ten_chuc_vu']);
    }
}
