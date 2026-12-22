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
            ->greeting($this->code)
            ->line(__('Type this code to sign in to My account at :company.', ['company' => $this->company]))
            ->line(__('It works for :minutes minutes. Never share it with anyone.', ['minutes' => OneTimeCode::MINUTES]))
            ->line(__('Did you not ask for it? Then you can ignore this email.'))
            ->salutation($this->company);
    }
}
