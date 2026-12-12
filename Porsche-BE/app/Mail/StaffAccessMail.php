<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class StaffAccessMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $hoTen,
        public readonly string $actionUrl,
        public readonly string $purpose
    ) {
    }

    public function build(): self
    {
        $isActivation = $this->purpose === 'activation';

        return $this->subject($isActivation ? 'Kích hoạt tài khoản nhân viên Porsche' : 'Đặt lại mật khẩu tài khoản Porsche')
            ->view('emails.staff_access');
    }
}
