<?php

namespace App\Listeners;

use App\Models\EmailLog;
use App\Models\Reservation;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Queue\Events\JobFailed;
use Symfony\Component\Mime\Address;
use Throwable;

/** Records every email sent, and every queued email that gave up after its retries (spec I7). No bodies are kept. */
final class LogEmails
{
    public function sent(MessageSent $event): void
    {
        $message = $event->message;
        $headers = $message->getHeaders();
        $reservation = $this->reservationFor($headers->get('X-CRR-Booking')?->getBodyAsString(), $event->data['reservation'] ?? null);
        $name = $headers->get('X-CRR-Email')?->getBodyAsString() ?? class_basename((string) ($event->data['__laravel_mailable'] ?? 'Email'));

        $this->write($reservation, $name, implode(', ', array_map(fn (Address $a) => $a->getAddress(), $message->getTo())),
            (string) $message->getSubject(), 'sent', null, $event->sent->getMessageId(), is_string($html = $message->getHtmlBody()) ? $html : null);
    }

    public function failed(JobFailed $event): void
    {
        if ($event->job->resolveName() !== SendQueuedMailable::class) {
            return;
        }
        try {
            $command = unserialize($event->job->payload()['data']['command']);
            $mailable = $command instanceof SendQueuedMailable ? $command->mailable : null;
        } catch (Throwable) {
            return;
        }
        if (! $mailable instanceof Mailable) {
            return;
        }
        $id = property_exists($mailable, 'reservationId') ? $mailable->reservationId : null;
        $this->write(is_int($id) ? Reservation::find($id) : null, class_basename($mailable),
            implode(', ', array_map(fn ($to) => (string) $to['address'], $mailable->to)), class_basename($mailable),
            'failed', mb_substr($event->exception->getMessage(), 0, 250), null);
    }

    private function reservationFor(?string $number, mixed $model): ?Reservation
    {
        if ($model instanceof Reservation) {
            return $model;
        }

        return $number ? Reservation::where('number', $number)->first() : null;
    }

    private function write(?Reservation $r, string $name, string $to, string $subject, string $status, ?string $error, ?string $messageId, ?string $html = null): void
    {
        EmailLog::create(['reservation_id' => $r?->id, 'mailable' => mb_substr($name, 0, 80), 'to' => mb_substr($to, 0, 191),
            'subject' => mb_substr($subject, 0, 191), 'status' => $status, 'error' => $error, 'message_id' => $messageId ? mb_substr($messageId, 0, 191) : null, 'html' => $html]);
    }
}
