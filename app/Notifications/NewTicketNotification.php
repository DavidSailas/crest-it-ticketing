<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * Alerts IT Support (and admins who opted in) that a new ticket is waiting.
 */
class NewTicketNotification extends AppNotification
{
    public function __construct(public Ticket $ticket) {}

    public function emailType(): string
    {
        return 'new_tickets';
    }

    // Admins don't get these unless they switched them on, so the bell stays quiet for them too.
    public function via(object $notifiable): array
    {
        // The shared team inbox is a plain address, not a user: email only.
        if ($notifiable instanceof AnonymousNotifiable) {
            return ['mail'];
        }

        if (! $notifiable->wantsAlert('new_tickets')) {
            return [];
        }

        $channels = parent::via($notifiable);

        // With a shared team inbox, that inbox is where new tickets are emailed. A person's own address only
        // gets a second copy when they switched "new tickets" email on themselves, and never when their
        // address IS the team inbox (that is the duplicate you would see in Outlook).
        $inbox = strtolower(trim((string) config('company.team_inbox')));
        if ($inbox !== '') {
            $chose = ($notifiable->email_preferences['new_tickets'] ?? false) === true
                || ($notifiable->email_preferences['new_tickets'] ?? null) === 1;
            $sameAddress = strtolower(trim((string) $notifiable->email)) === $inbox;

            if (! $chose || $sameAddress) {
                $channels = array_values(array_diff($channels, ['mail']));
            }
        }

        return $channels;
    }

    private function isUrgent(): bool
    {
        return in_array($this->ticket->priority, ['critical', 'high'], true);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->ticket->loadMissing('creator');
        $by = $this->ticket->creator?->name ?? 'A user';
        $urgent = $this->ticket->priority === 'critical' ? 'URGENT · ' : '';

        $mail = $this->brandedMail($notifiable, "{$urgent}New ticket {$this->ticket->ticket_number}: {$this->ticket->title}", [
            'heading' => $this->ticket->priority === 'critical' ? 'New CRITICAL ticket' : 'New ticket waiting',
            'preheader' => "{$by} submitted {$this->ticket->ticket_number}: {$this->ticket->title}",
            'paragraphs' => ["**{$by}** submitted a new ticket".($this->ticket->location ? " from {$this->ticket->location}." : '.')],
            'ticket' => $this->ticketCard($this->ticket),
            'quote' => Str::limit((string) $this->ticket->description, 400),
            'quoteBy' => 'What they wrote',
            'ctaLabel' => 'Open the ticket',
            'ctaUrl' => route('tickets.show', $this->ticket),
            'outro' => 'Open it and press Accept to take it.',
            'accent' => $this->isUrgent() ? '#dc2626' : '#1a6b3c',
        ]);

        // A fixed header so a mail rule (Outlook or cPanel) can file every new ticket without relying on the subject text.
        return $mail->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('X-ITSM-Event', 'new-ticket'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->ticket->priority === 'critical' ? 'New CRITICAL ticket' : 'New ticket submitted',
            'message' => "{$this->ticket->ticket_number}: {$this->ticket->title}".($this->ticket->creator ? " — {$this->ticket->creator->name}" : ''),
            'ticket_id' => $this->ticket->id,
            'url' => route('tickets.show', $this->ticket),
        ];
    }
}
