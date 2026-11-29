<?php

namespace App\Notifications;

use App\Models\Meeting;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * An update on a meeting that goes to the OTHER person:
 *   confirmed / declined / rescheduled  -> to the requester (when IT or an admin did it)
 *   cancelled                           -> to whoever did not cancel it
 */
class MeetingUpdatedNotification extends AppNotification
{
    public const EVENTS = [
        'confirmed' => ['Meeting confirmed', 'Your meeting is confirmed', '#1a6b3c'],
        'declined' => ['Meeting declined', 'Your meeting could not be scheduled', '#b91c1c'],
        'cancelled' => ['Meeting cancelled', 'A meeting was cancelled', '#6b7280'],
        'rescheduled' => ['Meeting moved', 'Your meeting was moved', '#1d4ed8'],
        'link' => ['Zoom link added', 'Your Zoom link is ready', '#2563eb'],
    ];

    public function __construct(
        public Meeting $meeting,
        public string $event,
        public string $by,
        public ?string $note = null,
    ) {}

    public function emailType(): string
    {
        return 'meetings';
    }

    private function copy(): array
    {
        return self::EVENTS[$this->event] ?? ['Meeting update', 'Meeting update', '#1a6b3c'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$subject, $heading, $accent] = $this->copy();
        $m = $this->meeting;
        $m->loadMissing('space.branch');

        $line = match ($this->event) {
            'confirmed' => "**{$this->by}** confirmed your meeting.",
            'declined' => "**{$this->by}** was not able to take this meeting. You are welcome to book another time.",
            'rescheduled' => "**{$this->by}** moved the meeting to a new time.",
            'link' => "**{$this->by}** added the Zoom link for your meeting.",
            default => "**{$this->by}** cancelled this meeting.",
        };

        $details = array_filter([
            'Subject' => $m->subject,
            'When' => $m->whenLabel(),
            'Where' => $m->platformLabel(true),
            'Zoom link' => in_array($this->event, ['confirmed', 'rescheduled', 'link'], true) ? $m->join_url : null,
            'Note' => $this->note,
        ], fn ($v) => filled($v));

        $m->loadMissing('ticket');
        $hasLink = filled($m->join_url) && in_array($this->event, ['confirmed', 'rescheduled', 'link'], true);
        $ticketUrl = $m->ticket ? route('tickets.show', $m->ticket) : route('meetings.index');

        return $this->brandedMail($notifiable, "{$subject}: {$m->subject}", [
            'heading' => $heading,
            'preheader' => "{$m->subject} · {$m->whenLabel()}",
            'paragraphs' => [$line],
            'details' => $details,
            // The big button does the useful thing: join the call when there is a link, otherwise open the ticket.
            'ctaLabel' => $hasLink ? 'Join Zoom meeting' : 'View meeting details',
            'ctaUrl' => $hasLink ? $m->join_url : $ticketUrl,
            'outro' => $hasLink ? 'You can also find this link, and add the meeting to your calendar, on your ticket.' : null,
            'accent' => $accent,
        ]);
    }

    public function toArray(object $notifiable): array
    {
        [$subject] = $this->copy();

        return [
            'title' => $subject,
            'message' => "{$this->by} · {$this->meeting->subject} · {$this->meeting->whenLabel()}".($this->note ? " — {$this->note}" : ''),
            'meeting_id' => $this->meeting->id,
            // The bell opens the ticket, where the link, time and actions are together.
            'url' => $this->meeting->ticket ? route('tickets.show', $this->meeting->ticket) : route('meetings.index'),
        ];
    }
}
