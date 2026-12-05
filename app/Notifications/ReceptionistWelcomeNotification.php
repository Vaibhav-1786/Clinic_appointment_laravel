<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Receptionist welcome e-mail (sent by the Doctor's appointment, after commit). Never contains a password. */
class ReceptionistWelcomeNotification extends Notification
{
    public function __construct(
        public readonly string $fullName,
        public readonly string $receptionistCode,
        public readonly string $clinicCode,
        public readonly string $clinicName,
        public readonly string $setupUrl,
        public readonly int $linkValidHours,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('onboarding.receptionist_subject'))
            ->markdown('mail.receptionist-welcome', [
                'fullName' => $this->fullName,
                'receptionistCode' => $this->receptionistCode,
                'clinicCode' => $this->clinicCode,
                'clinicName' => $this->clinicName,
                'loginUrl' => route('login.show', 'receptionist'),
                'setupUrl' => $this->setupUrl,
                'hours' => $this->linkValidHours,
            ]);
    }
}
