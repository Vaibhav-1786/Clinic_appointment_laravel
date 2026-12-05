<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Contains ONLY a single-use link: never the ID itself, a password or any other personal data. */
class IdRecoveryMail extends Mailable
{
    public function __construct(public readonly string $purpose, public readonly string $url, public readonly int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('recovery.mail_subject_'.$this->purpose));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.id-recovery');
    }
}
