<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Appointment e-mails (confirmation, rescheduled, cancelled, reminder, waitlist).
 * Deliberately minimal: doctor, clinic, date/time and booking ID only - never the reason for the visit
 * or any clinical detail, because e-mail is not a secure channel.
 */
class AppointmentMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** notification_deliveries.id this message belongs to (Milestone 8). Null for mails sent outside the dispatcher. */
    public ?int $deliveryId = null;

    /** @param list<string> $lines */
    public function __construct(public readonly string $heading, public readonly array $lines)
    {
        $this->afterCommit();
    }

    public function forDelivery(int $deliveryId): static
    {
        $this->deliveryId = $deliveryId;

        return $this;
    }

    /** The delivery id travels in a header so the MessageSent listener can mark exactly this delivery as accepted by the transport. */
    public function headers(): Headers
    {
        return new Headers(text: $this->deliveryId ? ['X-CC-Delivery' => (string) $this->deliveryId] : []);
    }

    /** Called by the queue worker when the job finally fails (transport error, retries exhausted). */
    public function failed(\Throwable $e): void
    {
        if ($this->deliveryId) {
            app(\App\Services\Notifications\NotificationDispatcher::class)->markFailed($this->deliveryId, $e);
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading.' - ClinicConnect');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.appointment');
    }
}
