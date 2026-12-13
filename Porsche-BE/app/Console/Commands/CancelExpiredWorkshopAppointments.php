<?php

namespace App\Console\Commands;

use App\Mail\LichHenMail;
use App\Mail\LaiThuMail;
use App\Services\LichHenThongBaoService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class CancelExpiredWorkshopAppointments extends Command
{
    private const OVERDUE_GRACE_HOURS = 2;
    private const TZ = 'Asia/Ho_Chi_Minh';

    protected $signature = 'workshop:cancel-expired-appointments';

    protected $description = 'Cancel unpaid workshop appointments after the reservation hold expires.';

    public function handle(): int
    {
        $cancelled = 0;
        $expiredBefore = now()->subMinutes(30);

        DB::table('phieu_dat_lichs')
            ->where('trang_thai', 0)
            ->where('created_at', '<=', $expiredBefore)
            ->orderBy('id')
            ->chunkById(100, function ($appointments) use (&$cancelled) {
                foreach ($appointments as $appointment) {
                    $didCancel = DB::transaction(function () use ($appointment) {
                        $lockedAppointment = DB::table('phieu_dat_lichs')
                            ->where('id', $appointment->id)
                            ->lockForUpdate()
                            ->first();

                        if (! $lockedAppointment || (int) $lockedAppointment->trang_thai !== 0) {
                            return false;
                        }

                        DB::table('phieu_dat_lichs')
                            ->where('id', $lockedAppointment->id)
                            ->update(['trang_thai' => 3, 'updated_at' => now()]);

                        return true;
                    });

                    if (! $didCancel) {
                        continue;
                    }
                    $cancelled++;
                    app(LichHenThongBaoService::class)->notifyQuietly(
                        $appointment,
                        'tu_dong_huy',
                        'Lịch hẹn đã tự động hủy do hết thời gian giữ chỗ. Bạn có thể đặt lại lịch hoặc nhắn tin cho nhân viên để được hỗ trợ.',
                        null,
                        null,
                        null,
                        false
                    );

                    try {
                        Mail::to($appointment->email)->queue(
                            new LichHenMail($appointment, 'Lịch hẹn Workshop đã tự động hủy do hết thời gian giữ chỗ.')
                        );
                    } catch (\Throwable $e) {
                        Log::error('Không thể gửi email thông báo tự hủy lịch Workshop.', [
                            'appointment_id' => $appointment->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        $overdue = $this->cancelOverdueAppointments();
        $overdueTestDrives = $this->cancelOverdueTestDrives();

        $this->info("Đã tự động hủy {$cancelled} lịch giữ chỗ hết hạn, {$overdue} lịch Workshop và {$overdueTestDrives} lịch lái thử quá giờ hẹn.");

        return self::SUCCESS;
    }

    /**
     * Hủy lịch đã qua giờ hẹn mà xe chưa được tiếp nhận vào xưởng (chưa xác nhận hoặc vẫn ở giai đoạn chờ nhận xe).
     */
    private function cancelOverdueAppointments(): int
    {
        $deadline = Carbon::now(self::TZ)->subHours(self::OVERDUE_GRACE_HOURS);
        $hasStage = Schema::hasColumn('phieu_dat_lichs', 'giai_doan');
        $cancelled = 0;

        $query = DB::table('phieu_dat_lichs')
            ->whereIn('trang_thai', [0, 1])
            ->whereDate('ngay_dat', '<=', $deadline->toDateString());

        if ($hasStage) {
            $query->where(function ($q) {
                $q->where('trang_thai', 0)
                    ->orWhereNull('giai_doan')
                    ->orWhere('giai_doan', 'cho_nhan_xe');
            });
        }

        $query->orderBy('id')->chunkById(100, function ($appointments) use (&$cancelled, $deadline) {
            foreach ($appointments as $appointment) {
                if (Carbon::parse($appointment->ngay_dat . ' ' . $appointment->gio_dat, self::TZ)->gt($deadline)) {
                    continue;
                }

                $didCancel = DB::table('phieu_dat_lichs')
                    ->where('id', $appointment->id)
                    ->whereIn('trang_thai', [0, 1])
                    ->update(['trang_thai' => 3, 'updated_at' => now()]) > 0;

                if (! $didCancel) {
                    continue;
                }
                $cancelled++;
                app(LichHenThongBaoService::class)->notifyQuietly(
                    $appointment,
                    'tu_dong_huy',
                    'Lịch hẹn đã tự động hủy do quá giờ hẹn mà xe chưa được tiếp nhận. Bạn có thể đặt lại lịch hoặc nhắn tin cho nhân viên để được hỗ trợ.',
                    null,
                    null,
                    null,
                    false
                );

                try {
                    Mail::to($appointment->email)->queue(
                        new LichHenMail($appointment, 'Lịch hẹn Workshop đã tự động hủy do quá giờ hẹn.')
                    );
                } catch (\Throwable $e) {
                    Log::error('Không thể gửi email thông báo hủy lịch quá hạn.', [
                        'appointment_id' => $appointment->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        });

        return $cancelled;
    }

    private function cancelOverdueTestDrives(): int
    {
        if (! Schema::hasTable('dang_ky_lai_thus')) {
            return 0;
        }

        $deadline = Carbon::now(self::TZ)->subHours(self::OVERDUE_GRACE_HOURS);
        $cancelled = 0;

        DB::table('dang_ky_lai_thus')
            ->whereIn('trang_thai', [0, 1])
            ->whereDate('ngay_hen', '<=', $deadline->toDateString())
            ->orderBy('id')
            ->chunkById(100, function ($registrations) use (&$cancelled, $deadline) {
                foreach ($registrations as $registration) {
                    if (Carbon::parse($registration->ngay_hen.' '.$registration->gio_hen, self::TZ)->gt($deadline)) {
                        continue;
                    }

                    $didCancel = DB::transaction(function () use ($registration) {
                        $locked = DB::table('dang_ky_lai_thus')
                            ->where('id', $registration->id)
                            ->lockForUpdate()
                            ->first();

                        if (! $locked || ! in_array((int) $locked->trang_thai, [0, 1], true)) {
                            return false;
                        }

                        DB::table('dang_ky_lai_thus')->where('id', $locked->id)->update([
                            'trang_thai' => 3,
                            'updated_at' => now(),
                        ]);

                        return true;
                    });

                    if (! $didCancel) {
                        continue;
                    }

                    $cancelled++;
                    try {
                        Mail::to($registration->email)->queue(new LaiThuMail(
                            $registration,
                            'Lịch lái thử đã tự động hủy do quá giờ hẹn',
                            'Lịch lái thử đã quá giờ hẹn hơn 2 giờ và được tự động hủy. Vui lòng đăng ký lịch mới hoặc liên hệ showroom để được hỗ trợ.'
                        ));
                    } catch (\Throwable $e) {
                        Log::error('Không thể gửi email thông báo tự hủy lịch lái thử.', [
                            'registration_id' => $registration->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $cancelled;
    }
}
