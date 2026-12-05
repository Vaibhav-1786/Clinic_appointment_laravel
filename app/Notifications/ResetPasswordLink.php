<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordLink extends Notification
{
    public function __construct(private readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $email = $notifiable->routeNotificationFor('mail');
        $url = route('password.reset', ['token' => $this->token, 'email' => $email]);

        return (new MailMessage)
            ->subject('Reset your ClinicConnect password')
            ->line('We received a request to reset the password for your ClinicConnect account.')
            ->action('Reset password', $url)
            ->line('This link expires in '.config('auth.passwords.users.expire').' minutes and can be used once.')
            ->line('If you did not request this, you can ignore this e-mail.');
    }
}
