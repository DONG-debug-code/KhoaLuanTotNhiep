<?php

namespace Database\Seeders;

use App\Services\DoanhThuService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Dữ liệu mẫu 180 ngày cho Trung tâm doanh thu của dashboard quản trị.
 * Chạy lại an toàn: toàn bộ dữ liệu mẫu cũ được xóa trước khi tạo lại.
 */
class DoanhThuDemoSeeder extends Seeder
{
    private const MARKER = '[Dữ liệu mẫu] Trung tâm doanh thu';
    private const DAYS = 180;
    private const SEED = 20261128;
    private const TZ = 'Asia/Ho_Chi_Minh';

    private const HO = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Huỳnh', 'Phan', 'Vũ', 'Võ', 'Đặng', 'Bùi', 'Đỗ'];
    private const DEM = ['Văn', 'Minh', 'Quốc', 'Thanh', 'Hữu', 'Gia', 'Anh', 'Đức', 'Thị', 'Ngọc', 'Khánh'];
    private const TEN = ['An', 'Bảo', 'Cường', 'Dũng', 'Hải', 'Hưng', 'Khoa', 'Long', 'Nam', 'Phúc', 'Quân', 'Sơn', 'Thắng', 'Tuấn', 'Vinh', 'Linh', 'Trang', 'Hà', 'Lan', 'Mai'];
    private const THANH_PHO = ['Đà Nẵng', 'Hà Nội', 'TP. Hồ Chí Minh', 'Hải Phòng', 'Nha Trang', 'Cần Thơ'];

    private const KENH_PHU_TUNG = ['website' => 52, 'showroom' => 26, 'dai_ly' => 14, 'hotline' => 8];
    private const KENH_XE = ['showroom' => 55, 'dai_ly' => 30, 'hotline' => 10, 'website' => 5];

    private const THANH_TOAN_THEO_KENH = [
        'website' => ['the' => 55, 'vi_dien_tu' => 20, 'tien_mat_khi_nhan_hang' => 15, 'chuyen_khoan' => 10],
        'showroom' => ['the' => 35, 'chuyen_khoan' => 35, 'tien_mat_khi_nhan_hang' => 30],
        'dai_ly' => ['chuyen_khoan' => 70, 'the' => 20, 'tien_mat_khi_nhan_hang' => 10],
        'hotline' => ['chuyen_khoan' => 45, 'vi_dien_tu' => 25, 'tien_mat_khi_nhan_hang' => 30],
    ];

    private Carbon $now;

    private function chon(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            if (($roll -= $weight) <= 0) {
                return (string) $key;
            }
        }

        return (string) array_key_first($weights);
    }

    private function xacSuat(int $percent): bool
    {
        return mt_rand(1, 100) <= $percent;
    }

    private function utc(Carbon $time): string
    {
        return $time->copy()->setTimezone('UTC')->toDateTimeString();
    }

    public function run(): void
    {
        mt_srand(self::SEED);
        $this->now = Carbon::now(self::TZ);

        $parts = DB::table('phu_tungs')->get(['id', 'gia'])->all();
        $cars = DB::table('san_phams')->where('gia', '<', 10000000000)->get(['id', 'gia'])->all();
        if (!$parts || !$cars) {
            $this->command?->warn('Thiếu dữ liệu xe hoặc phụ tùng, bỏ qua DoanhThuDemoSeeder.');

            return;
        }

        DB::transaction(function () use ($parts, $cars) {
            $this->xoaDuLieuCu();
            $customers = $this->taoKhachHang();
            $count = 0;

            for ($age = self::DAYS - 1; $age >= 0; $age--) {
                $day = $this->now->copy()->startOfDay()->subDays($age);
                $growth = 0.6 + 0.4 * ((self::DAYS - $age) / self::DAYS);
                $weekend = $day->isWeekend() ? 1.25 : 1.0;
                $orders = max(1, (int) round(3.6 * $growth * $weekend + mt_rand(-10, 10) / 10));

                for ($i = 0; $i < $orders; $i++) {
                    $createdAt = $day->copy()->setTime(mt_rand(8, 21), mt_rand(0, 59), mt_rand(0, 59));
                    if ($createdAt->gt($this->now)) {
                        $createdAt = $this->now->copy()->subMinutes(mt_rand(5, 240))->max($day);
                    }
                    $this->taoDonHang($createdAt, $customers, $parts, $cars);
                    $count++;
                }
            }

            $this->command?->info("Đã tạo {$count} đơn hàng mẫu cho Trung tâm doanh thu.");
        });
    }

    private function xoaDuLieuCu(): void
    {
        DB::table('hoa_dons')->where('ma_hoa_don', 'like', 'HD-DEMO-%')->delete();
        DB::table('don_hangs')->where('ghi_chu_don_hang', self::MARKER)->delete();
        DB::table('users')->where('email', 'like', 'khach.demo%@example.com')->delete();
    }

    private function taoKhachHang(): array
    {
        $password = Hash::make(Str::random(24));
        $roleId = (int) (DB::table('vai_tros')->where('ma_vai_tro', 'customer')->value('id') ?: 17);
        $users = [];

        for ($n = 1; $n <= 36; $n++) {
            $name = self::HO[array_rand(self::HO)] . ' ' . self::DEM[array_rand(self::DEM)] . ' ' . self::TEN[array_rand(self::TEN)];
            $age = $n <= 14 ? mt_rand(0, 29) : ($n <= 24 ? mt_rand(30, 59) : mt_rand(60, self::DAYS - 1));
            $joined = $this->now->copy()->subDays($age)->setTime(mt_rand(8, 21), mt_rand(0, 59));
            $row = [
                'ho_ten' => $name,
                'email' => sprintf('khach.demo%02d@example.com', $n),
                'so_dien_thoai' => '09' . mt_rand(10000000, 99999999),
                'password' => $password,
                'dia_chi' => 'Số ' . mt_rand(1, 200) . ' Đường ' . self::TEN[array_rand(self::TEN)] . ', ' . self::THANH_PHO[array_rand(self::THANH_PHO)],
                'trang_thai' => 1,
                'vai_tro_id' => $roleId,
                'diem_tich_luy' => 0,
                'created_at' => $this->utc($joined),
                'updated_at' => $this->utc($joined),
            ];
            $users[] = $row + ['id' => DB::table('users')->insertGetId($row), 'joined' => $joined];
        }

        return $users;
    }

    private function taoDonHang(Carbon $createdAt, array $customers, array $parts, array $cars): void
    {
        $isCar = $this->xacSuat(3);
        $channel = $this->chon($isCar ? self::KENH_XE : self::KENH_PHU_TUNG);
        $method = $this->chon($isCar && $channel !== 'website'
            ? ['chuyen_khoan' => 70, 'the' => 20, 'tien_mat_khi_nhan_hang' => 10]
            : self::THANH_TOAN_THEO_KENH[$channel]);

        $lines = $isCar ? [$this->dong($cars[array_rand($cars)], 'san_pham_id', 1)] : $this->dongPhuTung($parts);
        $subtotal = array_sum(array_column($lines, 'thanh_tien'));
        $discount = $this->xacSuat(10) ? round($subtotal * 0.03 / 100000) * 100000 : 0;
        $total = $subtotal - $discount;

        $eligible = array_values(array_filter($customers, fn ($c) => $c['joined']->lte($createdAt)));
        $customer = $eligible ? $eligible[array_rand($eligible)] : $customers[0];

        $ageDays = $createdAt->diffInHours($this->now) / 24;
        $online = in_array($method, ['the', 'vi_dien_tu'], true);
        [$status, $payment, $refund] = $this->trangThai($ageDays, $method, $online);

        $at = fn (float $minHours, float $maxHours) => $createdAt->copy()->addMinutes((int) (mt_rand((int) ($minHours * 60), (int) ($maxHours * 60))))->min($this->now);
        $timeline = ['xac_nhan_luc' => null, 'giao_hang_luc' => null, 'hoan_thanh_luc' => null, 'thanh_toan_luc' => null];
        if ($status !== 'cho_xac_nhan' && $payment !== 'thanh_toan_that_bai') {
            $timeline['xac_nhan_luc'] = $at(1, 20);
        }
        if (in_array($status, ['dang_giao', 'hoan_thanh'], true)) {
            $timeline['giao_hang_luc'] = $at(24, 72);
        }
        if ($status === 'hoan_thanh') {
            $timeline['hoan_thanh_luc'] = $at(72, 144);
        }
        if ($payment === 'da_thanh_toan') {
            $timeline['thanh_toan_luc'] = $online ? $at(0.03, 0.5) : ($timeline['hoan_thanh_luc'] ?? $at(1, 48));
        }

        $paid = $payment === 'da_thanh_toan';
        $orderId = DB::table('don_hangs')->insertGetId([
            'users_id' => $customer['id'],
            'tong_tien' => $subtotal,
            'giam_gia' => $discount,
            'thanh_tien' => $total,
            'trang_thai' => $status,
            'trang_thai_thanh_toan' => $payment,
            'phuong_thuc_tt' => $method,
            'phuong_thuc_nhan' => $channel === 'website' && $this->xacSuat(40) ? 'giao_tan_noi' : 'nhan_tai_showroom',
            'phi_van_chuyen' => 0,
            'ten_nguoi_nhan' => $customer['ho_ten'],
            'email_nguoi_nhan' => $customer['email'],
            'so_dien_thoai_nguoi_nhan' => $customer['so_dien_thoai'],
            'dia_chi_nguoi_nhan' => $customer['dia_chi'],
            'ghi_chu_don_hang' => self::MARKER,
            'kenh_ban' => $channel,
            'phi_giao_dich' => $paid ? DoanhThuService::phiGiaoDich($method, $total) : 0,
            'so_tien_hoan' => $refund ? $total : 0,
            'hoan_tien_luc' => $refund ? $at(24, 72) : null,
            'ngay_tao' => $this->utc($createdAt),
            'created_at' => $this->utc($createdAt),
            'updated_at' => $this->utc($this->now),
            'xac_nhan_luc' => $timeline['xac_nhan_luc'] ? $this->utc($timeline['xac_nhan_luc']) : null,
            'giao_hang_luc' => $timeline['giao_hang_luc'] ? $this->utc($timeline['giao_hang_luc']) : null,
            'hoan_thanh_luc' => $timeline['hoan_thanh_luc'] ? $this->utc($timeline['hoan_thanh_luc']) : null,
            'thanh_toan_luc' => $timeline['thanh_toan_luc'] ? $this->utc($timeline['thanh_toan_luc']) : null,
        ]);

        foreach ($lines as $line) {
            DB::table('chi_tiet_don_hangs')->insert($line + [
                'don_hang_id' => $orderId, 'created_at' => $this->utc($createdAt), 'updated_at' => $this->utc($createdAt),
            ]);
        }

        if ($online) {
            DB::table('vnpay_payments')->insert([
                'don_hang_id' => $orderId,
                'txn_ref' => 'DEMO' . $orderId . strtoupper(Str::random(6)),
                'amount' => (int) $total,
                'status' => $paid ? 'paid' : ($payment === 'cho_thanh_toan' ? 'pending' : 'cancelled'),
                'bank_code' => $paid ? ($method === 'vi_dien_tu' ? 'VNPAYQR' : ['NCB', 'VCB', 'TCB', 'MBB', 'ACB'][mt_rand(0, 4)]) : null,
                'paid_at' => $paid ? $this->utc($timeline['thanh_toan_luc']) : null,
                'created_at' => $this->utc($createdAt), 'updated_at' => $this->utc($createdAt),
            ]);
        }

        if ($status === 'hoan_thanh') {
            DB::table('hoa_dons')->insert([
                'ma_hoa_don' => 'HD-DEMO-' . $orderId,
                'don_hang_id' => $orderId,
                'users_id' => $customer['id'],
                'tong_tien' => $total,
                'trang_thai_tt' => $payment,
                'ngay_xuat' => $this->utc($timeline['hoan_thanh_luc']),
                'created_at' => $this->utc($timeline['hoan_thanh_luc']), 'updated_at' => $this->utc($timeline['hoan_thanh_luc']),
            ]);
        }
    }

    private function dong(object $product, string $column, int $qty): array
    {
        $price = (float) $product->gia;

        return [
            'san_pham_id' => $column === 'san_pham_id' ? $product->id : null,
            'phu_tung_id' => $column === 'phu_tung_id' ? $product->id : null,
            'so_luong' => $qty, 'don_gia' => $price, 'thanh_tien' => $price * $qty,
        ];
    }

    private function dongPhuTung(array $parts): array
    {
        $weights = [];
        foreach ($parts as $index => $part) {
            $weights[$index] = $part->gia < 100000000 ? 5 : ($part->gia < 300000000 ? 3 : 1);
        }

        $picked = [];
        for ($n = $this->xacSuat(25) ? 2 : 1; $n > 0; $n--) {
            $index = (int) $this->chon(array_diff_key($weights, $picked));
            $picked[$index] = true;
        }

        return array_map(function ($index) use ($parts) {
            $part = $parts[$index];
            $qty = $part->gia < 100000000 && $this->xacSuat(20) ? mt_rand(2, 3) : 1;

            return $this->dong($part, 'phu_tung_id', $qty);
        }, array_keys($picked));
    }

    /** @return array{0: string, 1: string, 2: bool} trạng thái đơn, trạng thái thanh toán, đã hoàn tiền */
    private function trangThai(float $ageDays, string $method, bool $online): array
    {
        $payFallback = fn (bool $paid) => match (true) {
            $method === 'tien_mat_khi_nhan_hang' => 'thanh_toan_khi_nhan_hang',
            $paid => 'da_thanh_toan',
            default => $online ? 'cho_thanh_toan' : 'chua_thanh_toan',
        };

        if ($ageDays >= 1 && $this->xacSuat(6)) {
            $wasPaid = $method !== 'tien_mat_khi_nhan_hang' && $this->xacSuat(70);
            if ($wasPaid) {
                return ['da_huy_hoan_kho', 'da_thanh_toan', true];
            }

            return ['da_huy_hoan_kho', $online ? 'thanh_toan_that_bai' : 'chua_thanh_toan', false];
        }

        if ($ageDays > 6) {
            $status = $this->xacSuat(96) ? 'hoan_thanh' : 'dang_giao';
        } elseif ($ageDays > 2) {
            $status = $this->chon(['hoan_thanh' => 70, 'dang_giao' => 22, 'da_xac_nhan' => 8]);
        } elseif ($ageDays > 1) {
            $status = $this->chon(['cho_xac_nhan' => 15, 'da_xac_nhan' => 45, 'dang_giao' => 40]);
        } else {
            $status = $this->chon(['cho_xac_nhan' => 60, 'da_xac_nhan' => 40]);
        }

        if ($status === 'hoan_thanh') {
            return [$status, 'da_thanh_toan', false];
        }
        if ($online && $ageDays < 1 && $this->xacSuat(20)) {
            return ['cho_xac_nhan', 'cho_thanh_toan', false];
        }

        return [$status, $payFallback($this->xacSuat($online ? 90 : 65)), false];
    }
}
