<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureInventoryAccess;
use App\Services\DoanhThuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Quản lý sản phẩm và tồn kho cho nhân viên kho: xe (san_phams) và phụ tùng (phu_tungs).
 */
class KhoController extends Controller
{
    private const LOAI_TRU = ['huy', 'da_huy_hoan_kho'];
    private const THONG_SO_XE = ['dong_co', 'cong_suat', 'momen_xoan', 'hop_so', 'he_dan_dong', 'tang_toc_0_100', 'van_toc_toi_da'];

    private const NHOM_PHU_TUNG = [
        'hieu_suat' => 'Hiệu năng',
        'he_thong_xa' => 'Hệ thống xả',
        'he_thong_treo' => 'Hệ thống treo',
        'mam_xe' => 'Mâm xe',
        'phanh' => 'Phanh',
        'noi_that' => 'Nội thất',
        'ngoai_that' => 'Ngoại thất',
        'cham_soc_xe' => 'Chăm sóc xe',
    ];

    private const THUOC_TINH = [
        'ten' => 'Tên sản phẩm', 'ma_san_pham' => 'Mã sản phẩm', 'gia' => 'Giá bán', 'gia_khuyen_mai' => 'Giá khuyến mãi',
        'so_luong' => 'Số lượng', 'mau_xe_id' => 'Dòng xe', 'danh_muc_id' => 'Danh mục', 'mo_ta' => 'Mô tả',
        'hang' => 'Hãng', 'loai' => 'Nhóm phụ tùng', 'bao_hanh' => 'Bảo hành', 'anh_file' => 'Ảnh sản phẩm', 'anh' => 'Đường dẫn ảnh',
        'bao_gom' => 'Danh sách bao gồm', 'dong_xe' => 'Dòng xe tương thích', 'loai_giao_dich' => 'Loại giao dịch', 'ly_do' => 'Lý do',
        'dong_co' => 'Động cơ', 'cong_suat' => 'Công suất', 'momen_xoan' => 'Mô-men xoắn', 'hop_so' => 'Hộp số',
        'he_dan_dong' => 'Hệ dẫn động', 'tang_toc_0_100' => 'Tăng tốc 0-100', 'van_toc_toi_da' => 'Vận tốc tối đa',
    ];

    private const THONG_BAO = [
        'required' => ':attribute không được để trống.',
        'unique' => ':attribute đã tồn tại trong hệ thống.',
        'numeric' => ':attribute phải là số.',
        'integer' => ':attribute phải là số nguyên.',
        'min.numeric' => ':attribute không được nhỏ hơn :min.',
        'min.string' => ':attribute quá ngắn.',
        'max.string' => ':attribute không được vượt quá :max ký tự.',
        'max.file' => ':attribute không được lớn hơn :max KB.',
        'image' => ':attribute phải là tệp hình ảnh.',
        'mimes' => ':attribute chỉ hỗ trợ định dạng :values.',
        'exists' => ':attribute không hợp lệ.',
        'in' => ':attribute không hợp lệ.',
        'json' => ':attribute không hợp lệ.',
        'lte' => ':attribute không được lớn hơn giá bán.',
    ];

    private function quyen(Request $request): array
    {
        $user = $request->user();

        return [
            'quan_ly' => EnsureInventoryAccess::allows($user, EnsureInventoryAccess::QUAN_LY),
            'nhap_xuat' => EnsureInventoryAccess::allows($user, EnsureInventoryAccess::NHAP_XUAT),
        ];
    }

    private function kiemTra(Request $request, array $rules)
    {
        return Validator::make($request->all(), $rules, self::THONG_BAO, self::THUOC_TINH);
    }

    private function loi(string $message, int $code = 422): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message], $code);
    }

    private function danhSachJson(?string $value): array
    {
        $decoded = $value ? json_decode($value, true) : [];

        return is_array($decoded) ? array_values(array_filter(array_map('trim', array_map('strval', $decoded)))) : [];
    }

    private function luuAnh(Request $request, string $folder): ?string
    {
        if ($request->hasFile('anh_file')) {
            return $request->file('anh_file')->store($folder, 'public');
        }

        return $request->filled('anh') ? trim((string) $request->input('anh')) : null;
    }

    private function lienQuan(string $loai, int $id): bool
    {
        if ($loai === 'xe') {
            return DB::table('chi_tiet_don_hangs')->where('san_pham_id', $id)->exists()
                || DB::table('chi_tiet_goi_do_xes')->where('san_pham_id', $id)->exists()
                || DB::table('chi_tiet_san_pham_sales')->where('san_pham_id', $id)->exists();
        }

        return DB::table('chi_tiet_don_hangs')->where('phu_tung_id', $id)->exists()
            || DB::table('chi_tiet_ban_dos')->where('phu_tung_id', $id)->exists();
    }

    public function index(Request $request): JsonResponse
    {
        $images = DB::table('anh_san_phams')->orderByDesc('la_anh_chinh')->orderBy('id')->get()->unique('san_pham_id')->keyBy('san_pham_id');
        $danhMuc = DB::table('danh_mucs')->orderBy('id')->get(['id', 'ten']);
        $mauXe = DB::table('mau_xes as m')->join('hang_xes as h', 'h.id', '=', 'm.hang_xe_id')
            ->orderBy('h.ten')->orderBy('m.ten')->get(['m.id', DB::raw("IF(LOCATE(h.ten, m.ten) = 1, m.ten, CONCAT(h.ten, ' ', m.ten)) as ten")]);

        $lines = DB::table('chi_tiet_don_hangs as c')->join('don_hangs as o', 'o.id', '=', 'c.don_hang_id')
            ->whereNotIn('o.trang_thai', self::LOAI_TRU)
            ->selectRaw('c.san_pham_id, c.phu_tung_id, SUM(c.so_luong) as da_ban')
            ->groupBy('c.san_pham_id', 'c.phu_tung_id')->get();
        $banXe = $lines->whereNotNull('san_pham_id')->pluck('da_ban', 'san_pham_id');
        $banPhuTung = $lines->whereNotNull('phu_tung_id')->pluck('da_ban', 'phu_tung_id');

        $xeLienQuan = DB::table('chi_tiet_don_hangs')->whereNotNull('san_pham_id')->pluck('san_pham_id')
            ->merge(DB::table('chi_tiet_goi_do_xes')->pluck('san_pham_id'))
            ->merge(DB::table('chi_tiet_san_pham_sales')->pluck('san_pham_id'))->flip();
        $phuTungLienQuan = DB::table('chi_tiet_don_hangs')->whereNotNull('phu_tung_id')->pluck('phu_tung_id')
            ->merge(DB::table('chi_tiet_ban_dos')->pluck('phu_tung_id'))->flip();

        $cars = DB::table('san_phams as p')
            ->leftJoin('danh_mucs as d', 'd.id', '=', 'p.danh_muc_id')
            ->leftJoin('mau_xes as m', 'm.id', '=', 'p.mau_xe_id')
            ->leftJoin('hang_xes as h', 'h.id', '=', 'm.hang_xe_id')
            ->orderByDesc('p.id')
            ->get(['p.*', 'd.ten as ten_danh_muc', DB::raw("IF(LOCATE(h.ten, m.ten) = 1, m.ten, CONCAT(h.ten, ' ', m.ten)) as ten_mau_xe")])
            ->map(fn ($p) => [
                'loai' => 'xe', 'id' => $p->id, 'ten' => $p->ten ?: $p->ten_san_pham,
                'ma' => $p->ma_san_pham, 'gia' => (float) $p->gia, 'gia_khuyen_mai' => $p->gia_khuyen_mai !== null ? (float) $p->gia_khuyen_mai : null,
                'ton_kho' => (int) $p->so_luong, 'trang_thai' => (int) $p->trang_thai,
                'nhom' => $p->ten_mau_xe ?: ($p->ten_danh_muc ?: 'Xe'), 'mo_ta' => $p->mo_ta,
                'anh' => $images->get($p->id)->duong_dan ?? null,
                'mau_xe_id' => $p->mau_xe_id, 'danh_muc_id' => $p->danh_muc_id,
                'thong_so' => collect(self::THONG_SO_XE)->mapWithKeys(fn ($key) => [$key => $p->{$key}])->all(),
                'da_ban' => (int) ($banXe[$p->id] ?? 0), 'co_giao_dich' => $xeLienQuan->has($p->id),
            ]);

        $parts = DB::table('phu_tungs')->orderByDesc('id')->get()->map(fn ($p) => [
            'loai' => 'phu_tung', 'id' => $p->id, 'ten' => $p->ten, 'ma' => $p->hang,
            'gia' => (float) $p->gia, 'gia_khuyen_mai' => null, 'ton_kho' => (int) $p->so_luong, 'trang_thai' => (int) $p->trang_thai,
            'nhom' => self::NHOM_PHU_TUNG[$p->loai] ?? $p->loai, 'nhom_key' => $p->loai, 'hang' => $p->hang, 'mo_ta' => $p->mo_ta,
            'bao_gom' => $this->danhSachJson($p->bao_gom), 'dong_xe' => $this->danhSachJson($p->dong_xe), 'bao_hanh' => (int) $p->bao_hanh,
            'anh' => $p->anh, 'da_ban' => (int) ($banPhuTung[$p->id] ?? 0), 'co_giao_dich' => $phuTungLienQuan->has($p->id),
        ]);

        return response()->json(['status' => true, 'data' => [
            'quyen' => $this->quyen($request),
            'nguong_sap_het' => DoanhThuService::NGUONG_SAP_HET,
            'danh_muc' => $danhMuc,
            'mau_xe' => $mauXe,
            'nhom_phu_tung' => collect(self::NHOM_PHU_TUNG)->map(fn ($label, $key) => ['key' => $key, 'ten' => $label])->values(),
            'items' => $cars->concat($parts)->values(),
        ]]);
    }

    public function store(Request $request, string $loai): JsonResponse
    {
        return $loai === 'xe' ? $this->taoXe($request) : $this->taoPhuTung($request);
    }

    public function update(Request $request, string $loai, int $id): JsonResponse
    {
        return $loai === 'xe' ? $this->suaXe($request, $id) : $this->suaPhuTung($request, $id);
    }

    private function quyTacXe(?int $id = null): array
    {
        $rules = [
            'ten' => 'required|string|max:255|unique:san_phams,ten' . ($id ? ",{$id}" : ''),
            'ma_san_pham' => 'nullable|string|max:100|unique:san_phams,ma_san_pham' . ($id ? ",{$id}" : ''),
            'gia' => 'required|numeric|min:0',
            'gia_khuyen_mai' => 'nullable|numeric|min:0|lte:gia',
            'mau_xe_id' => 'required|integer|exists:mau_xes,id',
            'danh_muc_id' => 'nullable|integer|exists:danh_mucs,id',
            'mo_ta' => 'nullable|string|max:5000',
            'trang_thai' => 'nullable|boolean',
            'anh_file' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
            'anh' => 'nullable|string|max:255',
        ];
        foreach (self::THONG_SO_XE as $field) {
            $rules[$field] = 'nullable|string|max:255';
        }

        return $rules;
    }

    private function duLieuXe(array $data): array
    {
        $row = [
            'ten' => $data['ten'], 'ten_san_pham' => $data['ten'],
            'gia' => $data['gia'], 'gia_khuyen_mai' => $data['gia_khuyen_mai'] ?? null,
            'mau_xe_id' => $data['mau_xe_id'], 'danh_muc_id' => $data['danh_muc_id'] ?? null,
            'mo_ta' => $data['mo_ta'] ?? null, 'trang_thai' => (int) ($data['trang_thai'] ?? 1),
        ];
        foreach (self::THONG_SO_XE as $field) {
            $row[$field] = $data[$field] ?? null;
        }

        return $row;
    }

    private function slugDuyNhat(string $base, ?int $ignoreId = null): string
    {
        $slug = Str::slug($base) ?: 'san-pham';
        $candidate = $slug;
        for ($i = 2; DB::table('san_phams')->where('slug', $candidate)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists(); $i++) {
            $candidate = "{$slug}-{$i}";
        }

        return $candidate;
    }

    private function maSanPham(?string $ma, string $ten, ?int $ignoreId = null): string
    {
        $code = $ma ? trim($ma) : 'POR-' . strtoupper(Str::slug($ten));
        $candidate = $code;
        for ($i = 2; DB::table('san_phams')->where('ma_san_pham', $candidate)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists(); $i++) {
            $candidate = "{$code}-{$i}";
        }

        return $candidate;
    }

    private function ghiNhatKy(Request $request, string $loai, int $id, string $loaiGiaoDich, int $soLuong, string $lyDo): void
    {
        DB::table('nhat_ky_khos')->insert([
            'admin_id' => $request->user()->id,
            'san_pham_id' => $loai === 'xe' ? $id : null,
            'phu_tung_id' => $loai === 'phu-tung' ? $id : null,
            'loai' => $loaiGiaoDich, 'so_luong' => $soLuong, 'ly_do' => $lyDo,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function dongBoAnhXe(int $id, ?string $path): void
    {
        if (!$path) {
            return;
        }
        $main = DB::table('anh_san_phams')->where('san_pham_id', $id)->orderByDesc('la_anh_chinh')->orderBy('id')->first();
        if ($main) {
            DB::table('anh_san_phams')->where('id', $main->id)->update(['duong_dan' => $path, 'la_anh_chinh' => 1, 'updated_at' => now()]);
        } else {
            DB::table('anh_san_phams')->insert(['san_pham_id' => $id, 'duong_dan' => $path, 'la_anh_chinh' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function taoXe(Request $request): JsonResponse
    {
        $validator = $this->kiemTra($request, $this->quyTacXe() + ['so_luong' => 'required|integer|min:0']);
        if ($validator->fails()) {
            return $this->loi($validator->errors()->first());
        }

        $data = $validator->validated();
        $path = $this->luuAnh($request, 'products');

        try {
            $id = DB::transaction(function () use ($request, $data, $path) {
                $id = DB::table('san_phams')->insertGetId($this->duLieuXe($data) + [
                    'slug' => $this->slugDuyNhat($data['ten']),
                    'ma_san_pham' => $this->maSanPham($data['ma_san_pham'] ?? null, $data['ten']),
                    'loai_san_pham' => 'xe_nguyen_chiec',
                    'so_luong' => (int) $data['so_luong'], 'so_luong_kho' => (int) $data['so_luong'],
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->dongBoAnhXe($id, $path);
                if ((int) $data['so_luong'] > 0) {
                    $this->ghiNhatKy($request, 'xe', $id, 'nhap', (int) $data['so_luong'], 'Khởi tạo sản phẩm và tồn kho ban đầu');
                }

                return $id;
            });

            return response()->json(['status' => true, 'message' => 'Đã thêm xe mới vào kho.', 'data' => ['id' => $id]], 201);
        } catch (Throwable $e) {
            Log::error('Lỗi thêm xe', ['error' => $e->getMessage()]);

            return $this->loi('Không thể thêm xe lúc này.', 500);
        }
    }

    private function suaXe(Request $request, int $id): JsonResponse
    {
        if (!DB::table('san_phams')->where('id', $id)->exists()) {
            return $this->loi('Sản phẩm không tồn tại.', 404);
        }
        $validator = $this->kiemTra($request, $this->quyTacXe($id));
        if ($validator->fails()) {
            return $this->loi($validator->errors()->first());
        }

        $data = $validator->validated();
        $path = $this->luuAnh($request, 'products');

        try {
            DB::transaction(function () use ($id, $data, $path) {
                DB::table('san_phams')->where('id', $id)->update($this->duLieuXe($data) + [
                    'slug' => $this->slugDuyNhat($data['ten'], $id),
                    'ma_san_pham' => $this->maSanPham($data['ma_san_pham'] ?? null, $data['ten'], $id),
                    'updated_at' => now(),
                ]);
                $this->dongBoAnhXe($id, $path);
            });

            return response()->json(['status' => true, 'message' => 'Đã cập nhật thông tin xe.']);
        } catch (Throwable $e) {
            Log::error('Lỗi sửa xe', ['id' => $id, 'error' => $e->getMessage()]);

            return $this->loi('Không thể cập nhật xe lúc này.', 500);
        }
    }

    private function quyTacPhuTung(?int $id = null): array
    {
        return [
            'ten' => 'required|string|max:255|unique:phu_tungs,ten' . ($id ? ",{$id}" : ''),
            'hang' => 'required|string|max:255',
            'gia' => 'required|numeric|min:0',
            'loai' => 'required|string|in:' . implode(',', array_keys(self::NHOM_PHU_TUNG)),
            'mo_ta' => 'nullable|string|max:5000',
            'bao_gom' => 'nullable|json',
            'dong_xe' => 'nullable|json',
            'bao_hanh' => 'nullable|integer|min:0',
            'trang_thai' => 'nullable|boolean',
            'anh_file' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
            'anh' => 'nullable|string|max:255',
        ];
    }

    private function duLieuPhuTung(array $data): array
    {
        return [
            'ten' => $data['ten'], 'hang' => $data['hang'], 'gia' => $data['gia'], 'loai' => $data['loai'],
            'mo_ta' => $data['mo_ta'] ?? null,
            'bao_gom' => json_encode($this->danhSachJson($data['bao_gom'] ?? null), JSON_UNESCAPED_UNICODE),
            'dong_xe' => json_encode($this->danhSachJson($data['dong_xe'] ?? null), JSON_UNESCAPED_UNICODE),
            'bao_hanh' => (int) ($data['bao_hanh'] ?? 0), 'trang_thai' => (int) ($data['trang_thai'] ?? 1),
        ];
    }

    private function taoPhuTung(Request $request): JsonResponse
    {
        $validator = $this->kiemTra($request, $this->quyTacPhuTung() + ['so_luong' => 'required|integer|min:0']);
        if ($validator->fails()) {
            return $this->loi($validator->errors()->first());
        }

        $data = $validator->validated();
        $path = $this->luuAnh($request, 'phutung');

        try {
            $id = DB::transaction(function () use ($request, $data, $path) {
                $id = DB::table('phu_tungs')->insertGetId($this->duLieuPhuTung($data) + [
                    'so_luong' => (int) $data['so_luong'], 'anh' => $path, 'danh_gia' => 0, 'da_ban' => 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                if ((int) $data['so_luong'] > 0) {
                    $this->ghiNhatKy($request, 'phu-tung', $id, 'nhap', (int) $data['so_luong'], 'Khởi tạo sản phẩm và tồn kho ban đầu');
                }

                return $id;
            });

            return response()->json(['status' => true, 'message' => 'Đã thêm phụ tùng mới vào kho.', 'data' => ['id' => $id]], 201);
        } catch (Throwable $e) {
            Log::error('Lỗi thêm phụ tùng', ['error' => $e->getMessage()]);

            return $this->loi('Không thể thêm phụ tùng lúc này.', 500);
        }
    }

    private function suaPhuTung(Request $request, int $id): JsonResponse
    {
        if (!DB::table('phu_tungs')->where('id', $id)->exists()) {
            return $this->loi('Phụ tùng không tồn tại.', 404);
        }
        $validator = $this->kiemTra($request, $this->quyTacPhuTung($id));
        if ($validator->fails()) {
            return $this->loi($validator->errors()->first());
        }

        $data = $validator->validated();
        $path = $this->luuAnh($request, 'phutung');
        $row = $this->duLieuPhuTung($data) + ['updated_at' => now()];
        if ($path) {
            $row['anh'] = $path;
        }

        try {
            DB::table('phu_tungs')->where('id', $id)->update($row);

            return response()->json(['status' => true, 'message' => 'Đã cập nhật thông tin phụ tùng.']);
        } catch (Throwable $e) {
            Log::error('Lỗi sửa phụ tùng', ['id' => $id, 'error' => $e->getMessage()]);

            return $this->loi('Không thể cập nhật phụ tùng lúc này.', 500);
        }
    }

    public function destroy(string $loai, int $id): JsonResponse
    {
        $table = $loai === 'xe' ? 'san_phams' : 'phu_tungs';
        if (!DB::table($table)->where('id', $id)->exists()) {
            return $this->loi('Sản phẩm không tồn tại.', 404);
        }
        if ($this->lienQuan($loai, $id)) {
            return $this->loi('Sản phẩm đã phát sinh đơn hàng hoặc gói liên quan nên không thể xóa. Hãy chuyển sang "Ngừng bán".', 409);
        }

        try {
            DB::transaction(function () use ($loai, $table, $id) {
                if ($loai === 'xe') {
                    DB::table('anh_san_phams')->where('san_pham_id', $id)->delete();
                } else {
                    DB::table('nhat_ky_khos')->where('phu_tung_id', $id)->delete();
                }
                DB::table($table)->where('id', $id)->delete();
            });

            return response()->json(['status' => true, 'message' => 'Đã xóa sản phẩm khỏi hệ thống.']);
        } catch (Throwable $e) {
            Log::error('Lỗi xóa sản phẩm', ['loai' => $loai, 'id' => $id, 'error' => $e->getMessage()]);

            return $this->loi('Sản phẩm còn dữ liệu liên quan nên không thể xóa. Hãy chuyển sang "Ngừng bán".', 409);
        }
    }

    public function dieuChinh(Request $request, string $loai, int $id): JsonResponse
    {
        if ($loai === 'xe' && !$this->quyen($request)['quan_ly']) {
            return $this->loi('Chỉ quản lý kho mới điều chỉnh tồn kho xe.', 403);
        }

        $validator = $this->kiemTra($request, [
            'loai_giao_dich' => 'required|in:nhap,xuat,kiem_ke',
            'so_luong' => 'required|integer|min:' . ($request->input('loai_giao_dich') === 'kiem_ke' ? 0 : 1),
            'ly_do' => 'nullable|string|max:255',
        ]);
        if ($validator->fails()) {
            return $this->loi($validator->errors()->first());
        }
        $data = $validator->validated();
        $table = $loai === 'xe' ? 'san_phams' : 'phu_tungs';

        try {
            $result = DB::transaction(function () use ($request, $loai, $table, $id, $data) {
                $product = DB::table($table)->where('id', $id)->lockForUpdate()->first();
                if (!$product) {
                    return ['loi' => 'Sản phẩm không tồn tại.', 'ma' => 404];
                }

                $current = (int) $product->so_luong;
                $qty = (int) $data['so_luong'];
                $new = match ($data['loai_giao_dich']) {
                    'nhap' => $current + $qty,
                    'xuat' => $current - $qty,
                    default => $qty,
                };
                if ($new < 0) {
                    return ['loi' => "Tồn kho hiện chỉ còn {$current}, không đủ để xuất {$qty}.", 'ma' => 422];
                }
                if ($new === $current) {
                    return ['loi' => 'Số lượng kiểm kê trùng với tồn kho hiện tại.', 'ma' => 422];
                }

                DB::table($table)->where('id', $id)->update(
                    ($loai === 'xe' ? ['so_luong' => $new, 'so_luong_kho' => $new] : ['so_luong' => $new]) + ['updated_at' => now()]
                );

                $delta = abs($new - $current);
                $label = ['nhap' => 'Nhập kho', 'xuat' => 'Xuất kho', 'kiem_ke' => 'Kiểm kê'][$data['loai_giao_dich']];
                $reason = trim((string) ($data['ly_do'] ?? ''));
                $this->ghiNhatKy($request, $loai, $id, $new > $current ? 'nhap' : 'xuat', $delta, $reason !== '' ? "{$label}: {$reason}" : $label);

                return ['cu' => $current, 'moi' => $new];
            });

            if (isset($result['loi'])) {
                return $this->loi($result['loi'], $result['ma']);
            }

            return response()->json(['status' => true, 'message' => "Tồn kho đã cập nhật: {$result['cu']} → {$result['moi']}.", 'data' => $result]);
        } catch (Throwable $e) {
            Log::error('Lỗi điều chỉnh tồn kho', ['loai' => $loai, 'id' => $id, 'error' => $e->getMessage()]);

            return $this->loi('Không thể điều chỉnh tồn kho lúc này.', 500);
        }
    }

    public function lichSu(string $loai, int $id): JsonResponse
    {
        $column = $loai === 'xe' ? 'san_pham_id' : 'phu_tung_id';
        $rows = DB::table('nhat_ky_khos as n')
            ->leftJoin('admins as a', 'a.id', '=', 'n.admin_id')
            ->leftJoin('users as u', 'u.id', '=', 'n.user_id')
            ->where("n.{$column}", $id)
            ->orderByDesc('n.created_at')->orderByDesc('n.id')->limit(50)
            ->get(['n.id', 'n.loai', 'n.so_luong', 'n.ly_do', 'n.created_at', DB::raw('COALESCE(a.ho_ten, u.ho_ten) as nguoi_thuc_hien')]);

        return response()->json(['status' => true, 'data' => $rows]);
    }
}
