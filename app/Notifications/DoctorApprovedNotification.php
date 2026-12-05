<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent after the admin approval has been COMMITTED. Deliberately not queued: the one-time link must never be
 * serialised into the jobs table. Never contains a password; $setupUrl is null when an existing account was reused.
 */
class DoctorApprovedNotification extends Notification
{
    public function __construct(
        public readonly string $fullName,
        public readonly string $doctorCode,
        public readonly string $clinicCode,
        public readonly string $clinicName,
        public readonly ?string $setupUrl,
        public readonly int $linkValidHours,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('onboarding.doctor_subject'))
            ->markdown('mail.doctor-approved', [
                'fullName' => $this->fullName,
                'doctorCode' => $this->doctorCode,
                'clinicCode' => $this->clinicCode,
                'clinicName' => $this->clinicName,
                'loginUrl' => route('login.show', 'doctor'),
                'setupUrl' => $this->setupUrl,
                'hours' => $this->linkValidHours,
                'forgotUrl' => route('password.request'),
            ]);
    }
}
