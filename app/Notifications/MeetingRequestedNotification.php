<?php

namespace App\Notifications;

use App\Models\Meeting;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the host (IT Support / admin) that someone asked for a meeting and it needs a yes or no.
 */
class MeetingRequestedNotification extends AppNotification
{
    public function __construct(public Meeting $meeting, public bool $rescheduled = false) {}

    public function emailType(): string
    {
        return 'meetings';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = $this->meeting->loadMissing(['requester', 'space.branch']);
        $who = $m->requester?->name ?? 'A colleague';

        return $this->brandedMail($notifiable, ($this->rescheduled ? 'Meeting moved: ' : 'Meeting request: ').$m->subject, [
            'heading' => $this->rescheduled ? 'A meeting was moved to a new time' : 'New meeting request',
            'preheader' => "{$who} · {$m->whenLabel()}",
            'paragraphs' => [
                "**{$who}** ".($this->rescheduled ? 'moved their meeting and it needs confirming again.' : 'asked for a meeting. Accept its ticket or confirm it on the calendar.'),
            ],
            'details' => array_filter([
                'Subject' => $m->subject,
                'When' => $m->whenLabel(),
                'Where' => $m->platformLabel(true),
                'Notes' => $m->notes,
            ], fn ($v) => filled($v)),
            'ctaLabel' => 'Review the request',
            'ctaUrl' => route('meetings.index'),
            'accent' => '#b45309',
        ]);
    }

    public function toArray(object $notifiable): array
    {
        $m = $this->meeting->loadMissing(['requester', 'space.branch']);

        return [
            'title' => $this->rescheduled ? 'Meeting moved' : 'New meeting request',
            'message' => ($m->requester?->name ?? 'Someone').' · '.$m->subject.' · '.$m->whenLabel(),
            'meeting_id' => $m->id,
            'url' => route('meetings.index'),
        ];
    }
}
