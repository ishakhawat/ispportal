<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffInvitation extends Notification
{
    public function __construct(private readonly string $token, private readonly string $company) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
        $minutes = config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject(__('You have been added to :company', ['company' => $this->company]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('An account has been created for you at :company. Choose a password to sign in.', ['company' => $this->company]))
            ->action(__('Choose password'), $url)
            ->line(__('This link works for :minutes minutes. After that, use "Forgot password" on the sign-in page.', ['minutes' => $minutes]))
            ->line(__('You will be asked to turn on two-factor sign-in the first time you sign in.'));
    }
}
