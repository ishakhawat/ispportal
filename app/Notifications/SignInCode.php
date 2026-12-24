<?php

namespace App\Notifications;

use App\Support\OneTimeCode;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The code a customer signs in to My account with, when they typed their email. */
class SignInCode extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $code, private readonly string $company) {}

    /**
     * @return list<string>
     */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':code is your sign-in code', ['code' => $this->code]))
            ->markdown('mail.sign-in-code', [
                'code' => $this->code,
                'company' => $this->company,
                'minutes' => OneTimeCode::MINUTES,
            ]);
    }
}
