<?php

namespace App\Listeners;

use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Mail\Events\MessageSent;

/** The mail transport accepted a message that carries an X-CC-Delivery header: record it as SENT (accepted), never as "delivered". */
class MarkDeliverySent
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(MessageSent $event): void
    {
        $header = $event->message->getHeaders()->get('X-CC-Delivery');
        $id = $header ? (int) $header->getBodyAsString() : 0;
        if ($id > 0) {
            $this->dispatcher->markSent($id);
        }
    }
}
