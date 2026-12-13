<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminVoucherController extends Controller
{
    public function index(): JsonResponse
    {
        $vouchers = DB::table('phieu_giam_gias as v')
            ->leftJoinSub(
                DB::table('lich_su_su_dung_phieus')
                    ->select('phieu_id')
                    ->selectRaw("COUNT(CASE WHEN trang_thai = 'da_su_dung' THEN 1 END) as so_lan_da_dung, COUNT(*) as so_lan_lich_su")
                    ->groupBy('phieu_id'),
                'usage',
                'usage.phieu_id',
                '=',
                'v.id'
            )
            ->leftJoinSub(
                DB::table('user_vouchers')
                    ->select('phieu_id')
                    ->selectRaw('COUNT(*) as so_lan_da_cap')
                    ->groupBy('phieu_id'),
                'assignments',
                'assignments.phieu_id',
                '=',
                'v.id'
            )
            ->orderByDesc('v.id')
            ->get([
                'v.*',
                DB::raw('COALESCE(usage.so_lan_da_dung, 0) as so_lan_da_dung'),
                DB::raw('COALESCE(usage.so_lan_lich_su, 0) as so_lan_lich_su'),
                DB::raw('COALESCE(assignments.so_lan_da_cap, 0) as so_lan_da_cap'),
            ]);

        return response()->json(['status' => true, 'data' => $vouchers]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateVoucher($request);
        $data['code'] = strtoupper(trim($data['code']));
        $data['trang_thai'] = $data['trang_thai'] ?? true;
        $data['cong_khai'] = true;
        $data['nhom'] = null;
        $data['created_at'] = now();
        $data['updated_at'] = now();

        $id = DB::table('phieu_giam_gias')->insertGetId($data);
        app(AuditLogService::class)->record(
            (int) $request->user()->id,
            'promotion_created',
            'phieu_giam_gias',
            $id,
            null,
            $this->auditValues($data),
            null,
            $request->ip(),
            $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Đã tạo mã khuyến mãi.', 'id' => $id], 201);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $this->validateVoucher($request, (int) $request->input('id'));
        $id = (int) $data['id'];
        unset($data['id']);
        $data['code'] = strtoupper(trim($data['code']));

        $voucher = DB::table('phieu_giam_gias')->where('id', $id)->first();
        $usedCount = DB::table('lich_su_su_dung_phieus')->where('phieu_id', $id)->where('trang_thai', 'da_su_dung')->count();
        if ((int) $data['so_luong'] < $usedCount) {
            return response()->json(['status' => false, 'message' => 'Giới hạn lượt dùng không thể thấp hơn số lượt đã sử dụng.'], 422);
        }
        if ($usedCount > 0 && $data['code'] !== $voucher->code) {
            return response()->json(['status' => false, 'message' => 'Không thể đổi mã sau khi đã phát sinh lượt sử dụng.'], 422);
        }

        $old = $this->auditValues((array) $voucher);
        $data['updated_at'] = now();
        DB::table('phieu_giam_gias')->where('id', $id)->update($data);
        app(AuditLogService::class)->record(
            (int) $request->user()->id,
            'promotion_updated',
            'phieu_giam_gias',
            $id,
            $old,
            $this->auditValues($data),
            null,
            $request->ip(),
            $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Đã cập nhật mã khuyến mãi.']);
    }

    public function changeStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => 'required|integer|exists:phieu_giam_gias,id',
            'trang_thai' => 'required|boolean',
        ]);
        $voucher = DB::table('phieu_giam_gias')->where('id', $data['id'])->first();
        DB::table('phieu_giam_gias')->where('id', $data['id'])->update([
            'trang_thai' => $data['trang_thai'],
            'updated_at' => now(),
        ]);
        app(AuditLogService::class)->record(
            (int) $request->user()->id,
            'promotion_status_changed',
            'phieu_giam_gias',
            (int) $data['id'],
            ['trang_thai' => (bool) $voucher->trang_thai],
            ['trang_thai' => (bool) $data['trang_thai']],
            null,
            $request->ip(),
            $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Đã cập nhật trạng thái mã khuyến mãi.']);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $voucher = DB::table('phieu_giam_gias')->where('id', $id)->first();
        if (! $voucher) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy mã khuyến mãi.'], 404);
        }

        if (DB::table('lich_su_su_dung_phieus')->where('phieu_id', $id)->exists()
            || DB::table('user_vouchers')->where('phieu_id', $id)->exists()) {
            return response()->json(['status' => false, 'message' => 'Mã đã được sử dụng hoặc cấp cho khách; hãy khóa mã thay vì xóa để giữ lịch sử.'], 409);
        }

        DB::table('phieu_giam_gias')->where('id', $id)->delete();
        app(AuditLogService::class)->record(
            (int) $request->user()->id,
            'promotion_deleted',
            'phieu_giam_gias',
            $id,
            $this->auditValues((array) $voucher),
            null,
            null,
            $request->ip(),
            $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Đã xóa mã khuyến mãi.']);
    }

    private function validateVoucher(Request $request, ?int $ignoreId = null): array
    {
        if ($request->filled('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }

        $data = $request->validate([
            'id' => [$ignoreId ? 'required' : 'prohibited', 'integer'],
            'code' => ['required', 'string', 'max:100', Rule::unique('phieu_giam_gias', 'code')->ignore($ignoreId)],
            'loai' => 'required|in:phan_tram,tien_mat',
            'gia_tri' => 'required|integer|min:1',
            'gia_tri_don_hang_toi_thieu' => 'required|numeric|min:0',
            'giam_toi_da' => 'nullable|numeric|min:0',
            'gia_san_pham_toi_da' => 'nullable|numeric|min:0',
            'gioi_han_moi_khach' => 'nullable|integer|min:1|max:65535',
            'so_luong' => 'required|integer|min:1',
            'ngay_bat_dau' => 'nullable|date',
            'ngay_ket_thuc' => 'nullable|date|after:ngay_bat_dau',
            'mo_ta' => 'nullable|string|max:1000',
            'trang_thai' => 'sometimes|boolean',
            'cong_khai' => 'sometimes|boolean',
        ]);

        if ($data['loai'] === 'phan_tram' && (int) $data['gia_tri'] > 100) {
            throw ValidationException::withMessages(['gia_tri' => 'Mức giảm theo phần trăm không được vượt quá 100%.']);
        }

        if ($data['loai'] !== 'phan_tram' && isset($data['giam_toi_da'])) {
            throw ValidationException::withMessages(['giam_toi_da' => 'Mức giảm tối đa chỉ áp dụng cho mã giảm theo phần trăm.']);
        }

        return $data;
    }

    private function auditValues(array $values): array
    {
        return collect($values)->only([
            'code', 'loai', 'gia_tri', 'gia_tri_don_hang_toi_thieu', 'giam_toi_da',
            'gia_san_pham_toi_da', 'gioi_han_moi_khach', 'so_luong', 'ngay_bat_dau',
            'ngay_ket_thuc', 'trang_thai', 'mo_ta',
            'cong_khai',
        ])->all();
    }
}
