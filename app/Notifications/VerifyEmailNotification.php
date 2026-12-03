<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

final class VerifyEmailNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expiresIn = (int) config('auth.verification.expire', 60);

        return (new MailMessage)
            ->subject('Verify your email address')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('Thanks for signing up for '.config('app.name').'.')
            ->line('Confirm your email address by clicking the button below.')
            ->action('Verify email address', URL::route('email.verify', ['token' => $this->token]))
            ->line("This link expires in {$expiresIn} minutes and can only be used once.")
            ->line('If you did not create this account, no further action is needed.');
    }
}
