<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DoanhThuService
{
    public const TZ = 'Asia/Ho_Chi_Minh';
    public const KY_HOP_LE = [7, 30, 90];

    private const LOAI_TRU = ['huy', 'da_huy_hoan_kho'];
    private const DANG_XU_LY = ['cho_xac_nhan', 'da_xac_nhan', 'dang_giao', 'yeu_cau_huy'];
    public const NGUONG_SAP_HET = 2;

    private const PHI_THANH_TOAN = ['the' => 0.02, 'vi_dien_tu' => 0.01];

    private const PHUONG_THUC = [
        'the' => 'Thẻ tín dụng / ghi nợ',
        'chuyen_khoan' => 'Chuyển khoản ngân hàng',
        'tien_mat_khi_nhan_hang' => 'Tiền mặt khi nhận hàng',
        'vi_dien_tu' => 'Ví điện tử & QR',
    ];

    private const KENH = [
        'website' => 'Website & giỏ hàng',
        'showroom' => 'Showroom trực tiếp',
        'dai_ly' => 'Đại lý ủy quyền',
        'hotline' => 'Hotline & tư vấn',
    ];

    public static function phiGiaoDich(?string $phuongThuc, float $soTien): float
    {
        return round($soTien * (self::PHI_THANH_TOAN[$phuongThuc] ?? 0));
    }

    public static function kyHopLe(mixed $ngay): int
    {
        $ngay = (int) $ngay;

        return in_array($ngay, self::KY_HOP_LE, true) ? $ngay : 30;
    }

    private function khoang(int $ngay): array
    {
        $end = Carbon::now(self::TZ)->endOfDay();
        $start = $end->copy()->subDays($ngay - 1)->startOfDay();

        return [$start, $end, $start->copy()->subDays($ngay), $start->copy()->subSecond()];
    }

    private function utc(Carbon $time): string
    {
        return $time->copy()->setTimezone('UTC')->toDateTimeString();
    }

    private function donTrongKhoang(Carbon $from, Carbon $to): Collection
    {
        return DB::table('don_hangs')
            ->whereBetween('created_at', [$this->utc($from), $this->utc($to)])
            ->get();
    }

    private function vn(mixed $value): ?Carbon
    {
        return $value ? Carbon::parse($value, 'UTC')->setTimezone(self::TZ) : null;
    }

    private function hopLe(Collection $rows): Collection
    {
        return $rows->reject(fn ($o) => in_array($o->trang_thai, self::LOAI_TRU, true));
    }

    private function thucNhanCuaDon(object $o): float
    {
        if ($o->trang_thai_thanh_toan !== 'da_thanh_toan' && (float) $o->so_tien_hoan <= 0) {
            return 0;
        }

        return max(0, (float) $o->thanh_tien - (float) $o->phi_giao_dich - (float) $o->so_tien_hoan);
    }

    private function tomTat(Collection $rows): array
    {
        $valid = $this->hopLe($rows);
        $gross = (float) $valid->sum('thanh_tien');

        return [
            'tong_doanh_thu' => $gross,
            'thuc_nhan' => (float) $valid->sum(fn ($o) => $this->thucNhanCuaDon($o)),
            'tong_don' => $rows->count(),
            'don_thanh_cong' => $rows->where('trang_thai', 'hoan_thanh')->count(),
            'don_dang_xu_ly' => $rows->whereIn('trang_thai', self::DANG_XU_LY)->count(),
            'aov' => $valid->count() ? round($gross / $valid->count()) : 0,
        ];
    }

    private function chenhLech(float|int $hienTai, float|int $kyTruoc): ?float
    {
        return $kyTruoc > 0 ? round((($hienTai - $kyTruoc) / $kyTruoc) * 100, 1) : null;
    }

    private function chiSo(string $key, string $nhan, string $loai, float|int $hienTai, float|int $kyTruoc): array
    {
        return [
            'key' => $key, 'nhan' => $nhan, 'loai' => $loai,
            'gia_tri' => $hienTai, 'chenh_lech' => $this->chenhLech($hienTai, $kyTruoc),
        ];
    }

    private function bieuDo(Collection $valid, Carbon $start, int $ngay): Collection
    {
        $byDay = $valid->groupBy(fn ($o) => $this->vn($o->created_at)->format('Y-m-d'));

        return collect(range(0, $ngay - 1))->map(function ($i) use ($start, $byDay) {
            $day = $start->copy()->addDays($i);
            $rows = $byDay->get($day->format('Y-m-d'), collect());

            return [
                'ngay' => $day->format('Y-m-d'), 'nhan' => $day->format('d/m'),
                'doanh_thu' => (float) $rows->sum('thanh_tien'), 'so_don' => $rows->count(),
            ];
        })->values();
    }

    private function phuongThucThanhToan(Collection $valid): array
    {
        $total = (float) $valid->sum('thanh_tien');
        $items = $valid->groupBy('phuong_thuc_tt')->map(fn ($rows, $key) => [
            'key' => $key,
            'ten' => self::PHUONG_THUC[$key] ?? ucfirst(str_replace('_', ' ', (string) $key)),
            'so_don' => $rows->count(),
            'so_tien' => (float) $rows->sum('thanh_tien'),
            'ty_trong' => $total > 0 ? round($rows->sum('thanh_tien') / $total * 100, 1) : 0,
        ])->sortByDesc('so_tien')->values();

        $paid = $valid->where('trang_thai_thanh_toan', 'da_thanh_toan');

        return [
            'muc' => $items,
            'da_doi_soat' => (float) $paid->sum('thanh_tien'),
            'don_da_doi_soat' => $paid->count(),
            'tong_don' => $valid->count(),
        ];
    }

    private function trangThaiGiaoDich(object $o): string
    {
        if ((float) $o->so_tien_hoan > 0) {
            return 'da_hoan_tien';
        }

        return match ($o->trang_thai_thanh_toan) {
            'da_thanh_toan' => 'da_tat_toan',
            'thanh_toan_that_bai' => 'that_bai',
            default => 'cho_xu_ly',
        };
    }

    private function giaoDichGanDay(): Collection
    {
        return DB::table('don_hangs')
            ->where(function ($q) {
                $q->whereNotIn('trang_thai', self::LOAI_TRU)->orWhere('so_tien_hoan', '>', 0);
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(6)->get()
            ->map(fn ($o) => [
                'id' => $o->id,
                'ma_don' => 'DH-' . str_pad((string) $o->id, 6, '0', STR_PAD_LEFT),
                'thoi_gian' => $this->vn($o->created_at)?->format('d/m/Y H:i'),
                'kenh' => $o->kenh_ban,
                'kenh_ten' => self::KENH[$o->kenh_ban] ?? $o->kenh_ban,
                'tong_tien' => (float) $o->thanh_tien,
                'phi' => (float) $o->phi_giao_dich,
                'thuc_nhan' => $this->trangThaiGiaoDich($o) === 'da_hoan_tien' ? 0 : (float) $o->thanh_tien - (float) $o->phi_giao_dich,
                'trang_thai' => $this->trangThaiGiaoDich($o),
            ]);
    }

    private function canXuLy(): Collection
    {
        $alerts = collect();
        $now = Carbon::now('UTC');

        $quaHan = DB::table('don_hangs')->where('trang_thai', 'cho_xac_nhan')
            ->whereNotIn('trang_thai_thanh_toan', ['cho_thanh_toan', 'thanh_toan_that_bai'])
            ->where('created_at', '<', $now->copy()->subHours(24)->toDateTimeString())->count();
        if ($quaHan) {
            $alerts->push(['muc_do' => 'nguy_cap', 'bieu_tuong' => 'dong_ho', 'tieu_de' => "{$quaHan} đơn chờ xác nhận quá 24 giờ",
                'mo_ta' => 'Xác nhận sớm để không làm chậm lịch giao xe và lắp đặt.', 'hanh_dong' => 'Xem đơn hàng', 'dich_den' => 'orders']);
        }

        $yeuCauHuy = DB::table('don_hangs')->where('trang_thai', 'yeu_cau_huy')->count();
        if ($yeuCauHuy) {
            $alerts->push(['muc_do' => 'nguy_cap', 'bieu_tuong' => 'hoan_tien', 'tieu_de' => "{$yeuCauHuy} yêu cầu hủy đơn chờ duyệt",
                'mo_ta' => 'Duyệt hoặc từ chối để hoàn kho và hoàn tiền kịp thời.', 'hanh_dong' => 'Xem đơn hàng', 'dich_den' => 'orders']);
        }

        $sapHet = DB::table('phu_tungs')->where('so_luong', '<=', self::NGUONG_SAP_HET)->orderBy('so_luong')->orderBy('id')->get();
        if ($sapHet->isNotEmpty()) {
            $first = $sapHet->first();
            $daBan = (int) DB::table('chi_tiet_don_hangs as c')->join('don_hangs as o', 'o.id', '=', 'c.don_hang_id')
                ->where('c.phu_tung_id', $first->id)->whereNotIn('o.trang_thai', self::LOAI_TRU)
                ->where('o.created_at', '>=', $now->copy()->subDays(7)->toDateTimeString())->sum('c.so_luong');
            $them = $sapHet->count() > 1 ? ' và ' . ($sapHet->count() - 1) . ' sản phẩm khác' : '';
            $alerts->push(['muc_do' => 'canh_bao', 'bieu_tuong' => 'kho', 'tieu_de' => "{$first->ten} " . ((int) $first->so_luong === 0 ? 'đã hết hàng' : 'sắp hết') . $them,
                'mo_ta' => "Tồn kho còn {$first->so_luong}, bán {$daBan} trong 7 ngày qua.", 'hanh_dong' => 'Xem sản phẩm', 'dich_den' => 'products']);
        }

        $chuyenKhoan = DB::table('don_hangs')->where('phuong_thuc_tt', 'chuyen_khoan')
            ->whereNotIn('trang_thai', self::LOAI_TRU)->where('trang_thai_thanh_toan', '!=', 'da_thanh_toan')
            ->where('created_at', '<', $now->copy()->subDays(3)->toDateTimeString());
        $soChuyenKhoan = (clone $chuyenKhoan)->count();
        if ($soChuyenKhoan) {
            $tien = number_format((float) (clone $chuyenKhoan)->sum('thanh_tien'), 0, ',', '.');
            $alerts->push(['muc_do' => 'canh_bao', 'bieu_tuong' => 'hoa_don', 'tieu_de' => "{$soChuyenKhoan} đơn chuyển khoản chưa nhận tiền",
                'mo_ta' => "Tổng {$tien} ₫ đã quá 3 ngày chưa đối soát.", 'hanh_dong' => 'Đối soát', 'dich_den' => 'orders']);
        }

        $chuaGan = DB::table('phieu_dat_lichs')->whereNull('id_chuyen_gia')->whereIn('trang_thai', [0, 1])
            ->where('ngay_dat', '>=', Carbon::now(self::TZ)->format('Y-m-d'))->count();
        if ($chuaGan) {
            $alerts->push(['muc_do' => 'thong_tin', 'bieu_tuong' => 'chuyen_gia', 'tieu_de' => "{$chuaGan} lịch hẹn chưa gán chuyên gia",
                'mo_ta' => 'Phân công chuyên gia để giữ đúng lịch lắp đặt với khách.', 'hanh_dong' => 'Phân công', 'dich_den' => 'appointments']);
        }

        return $alerts->values();
    }

    private function hieuQuaKenh(Collection $valid): array
    {
        $total = (float) $valid->sum('thanh_tien');
        $byChannel = $valid->groupBy('kenh_ban');

        return collect(self::KENH)->map(function ($ten, $key) use ($byChannel, $total) {
            $rows = $byChannel->get($key, collect());

            return [
                'key' => $key, 'ten' => $ten, 'so_don' => $rows->count(),
                'doanh_thu' => (float) $rows->sum('thanh_tien'),
                'ty_trong' => $total > 0 ? round($rows->sum('thanh_tien') / $total * 100, 1) : 0,
            ];
        })->values()->all();
    }

    private function banChay(Carbon $start, Carbon $end): Collection
    {
        $base = fn (string $joinTable, string $fkColumn) => DB::table('chi_tiet_don_hangs as c')
            ->join('don_hangs as o', 'o.id', '=', 'c.don_hang_id')
            ->join("{$joinTable} as p", 'p.id', '=', "c.{$fkColumn}")
            ->whereNotIn('o.trang_thai', self::LOAI_TRU)
            ->whereBetween('o.created_at', [$this->utc($start), $this->utc($end)]);

        $cars = $base('san_phams', 'san_pham_id')
            ->groupBy('p.id', 'p.ten', 'p.ten_san_pham', 'p.ma_san_pham')
            ->selectRaw('p.id, COALESCE(p.ten, p.ten_san_pham) as ten, p.ma_san_pham as phu, SUM(c.so_luong) as da_ban, SUM(c.thanh_tien) as doanh_thu')
            ->get()->map(fn ($r) => ['loai' => 'xe', 'ten' => $r->ten, 'mo_ta' => 'Xe mới · ' . $r->phu, 'da_ban' => (int) $r->da_ban, 'doanh_thu' => (float) $r->doanh_thu]);

        $parts = $base('phu_tungs', 'phu_tung_id')
            ->groupBy('p.id', 'p.ten', 'p.hang')
            ->selectRaw('p.id, p.ten as ten, p.hang as phu, SUM(c.so_luong) as da_ban, SUM(c.thanh_tien) as doanh_thu')
            ->get()->map(fn ($r) => ['loai' => 'phu_tung', 'ten' => $r->ten, 'mo_ta' => 'Phụ tùng · ' . $r->phu, 'da_ban' => (int) $r->da_ban, 'doanh_thu' => (float) $r->doanh_thu]);

        return $cars->concat($parts)->sortByDesc('doanh_thu')->take(4)->values();
    }

    public function tongQuan(int $ngay): array
    {
        [$start, $end, $prevStart, $prevEnd] = $this->khoang($ngay);
        $rows = $this->donTrongKhoang($start, $end);
        $prevRows = $this->donTrongKhoang($prevStart, $prevEnd);
        $valid = $this->hopLe($rows);
        $cur = $this->tomTat($rows);
        $prev = $this->tomTat($prevRows);

        $tongKhach = DB::table('users')->where('created_at', '<=', $this->utc($end))->count();
        $tongKhachTruoc = DB::table('users')->where('created_at', '<=', $this->utc($prevEnd))->count();
        $khachMoi = DB::table('users')->whereBetween('created_at', [$this->utc($start), $this->utc($end)])->count();
        $khachMoiTruoc = DB::table('users')->whereBetween('created_at', [$this->utc($prevStart), $this->utc($prevEnd)])->count();

        return [
            'ky' => ['so_ngay' => $ngay, 'tu_ngay' => $start->format('d/m/Y'), 'den_ngay' => $end->format('d/m/Y')],
            'cap_nhat_luc' => Carbon::now(self::TZ)->format('d/m/Y · H:i'),
            'chi_so' => [
                $this->chiSo('tong_doanh_thu', 'Tổng doanh thu', 'tien', $cur['tong_doanh_thu'], $prev['tong_doanh_thu']),
                $this->chiSo('thuc_nhan', 'Doanh thu thực nhận', 'tien', $cur['thuc_nhan'], $prev['thuc_nhan']),
                $this->chiSo('tong_don', 'Tổng đơn hàng', 'so', $cur['tong_don'], $prev['tong_don']),
                $this->chiSo('don_thanh_cong', 'Đơn hàng thành công', 'so', $cur['don_thanh_cong'], $prev['don_thanh_cong']),
                $this->chiSo('don_dang_xu_ly', 'Đơn đang xử lý', 'so', $cur['don_dang_xu_ly'], $prev['don_dang_xu_ly']),
                $this->chiSo('tong_khach', 'Tổng khách hàng', 'so', $tongKhach, $tongKhachTruoc),
                $this->chiSo('khach_moi', 'Khách hàng mới', 'so', $khachMoi, $khachMoiTruoc),
                $this->chiSo('aov', 'AOV trung bình', 'tien', $cur['aov'], $prev['aov']),
            ],
            'doanh_thu_gop' => [
                'tong' => $cur['tong_doanh_thu'], 'thuc_nhan' => $cur['thuc_nhan'],
                'chenh_lech' => $this->chenhLech($cur['tong_doanh_thu'], $prev['tong_doanh_thu']),
                'ty_le_thanh_cong' => $cur['tong_don'] ? round($cur['don_thanh_cong'] / $cur['tong_don'] * 100, 1) : 0,
                'bieu_do' => $this->bieuDo($valid, $start, $ngay),
            ],
            'phuong_thuc_thanh_toan' => $this->phuongThucThanhToan($valid),
            'giao_dich_gan_day' => $this->giaoDichGanDay(),
            'can_xu_ly' => $this->canXuLy(),
            'kenh_ban' => ['tong_don' => $valid->count(), 'muc' => $this->hieuQuaKenh($valid)],
            'ban_chay' => $this->banChay($start, $end),
        ];
    }

    public function xuatCsv(int $ngay): array
    {
        [$start, $end] = $this->khoang($ngay);
        $rows = DB::table('don_hangs as o')->leftJoin('users as u', 'u.id', '=', 'o.users_id')
            ->whereBetween('o.created_at', [$this->utc($start), $this->utc($end)])
            ->orderBy('o.created_at')->orderBy('o.id')
            ->select('o.*', 'u.ho_ten as ten_khach_hang')->get();

        $lines = $rows->map(fn ($o) => [
            'DH-' . str_pad((string) $o->id, 6, '0', STR_PAD_LEFT),
            $this->vn($o->created_at)?->format('d/m/Y H:i'),
            $o->ten_khach_hang ?: $o->ten_nguoi_nhan,
            self::KENH[$o->kenh_ban] ?? $o->kenh_ban,
            self::PHUONG_THUC[$o->phuong_thuc_tt] ?? $o->phuong_thuc_tt,
            (float) $o->thanh_tien, (float) $o->phi_giao_dich, (float) $o->so_tien_hoan,
            $this->thucNhanCuaDon($o), $o->trang_thai, $o->trang_thai_thanh_toan,
        ])->all();

        return [
            ['Mã đơn', 'Ngày tạo', 'Khách hàng', 'Kênh bán', 'Thanh toán', 'Tổng tiền', 'Phí giao dịch', 'Hoàn tiền', 'Thực nhận', 'Trạng thái đơn', 'Trạng thái thanh toán'],
            ...$lines,
        ];
    }
}
