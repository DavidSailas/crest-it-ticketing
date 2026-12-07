<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Request;

class ActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'action',
        'description',
        'properties',
        'ip_address',
    ];

    protected $casts = [
        'properties' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Quick helper to write a log entry.
     *
     * Usage: ActivityLog::record('ticket_created', 'Submitted ticket #123', ['ticket_id' => $ticket->id]);
     * Defaults to the currently authenticated user, but a user id can be passed explicitly
     * (useful for login events where you have the user object from the auth event).
     */
    public static function record(string $action, string $description, array $properties = [], ?int $userId = null): self
    {
        return static::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'description' => $description,
            'properties' => $properties,
            'ip_address' => Request::ip(),
        ]);
    }

    /**
     * Icon name (for the profile activity feed) based on the action type.
     */
    public function getIconAttribute(): string
    {
        return match (true) {
            str_starts_with($this->action, 'login') => 'login',
            str_starts_with($this->action, 'logout') => 'logout',
            str_starts_with($this->action, 'ticket_created') => 'plus',
            str_starts_with($this->action, 'ticket_accepted') => 'check',
            str_starts_with($this->action, 'ticket_approved') => 'check',
            str_starts_with($this->action, 'ticket_status') => 'refresh',
            str_starts_with($this->action, 'ticket_comment') => 'chat',
            str_starts_with($this->action, 'ticket_assigned') => 'user-plus',
            default => 'dot',
        };
    }

    /**
     * Which group this entry belongs to, for the colour and icon in the activity feed and for the filter chips.
     * One of: tickets, signins, meetings, supplies, account.
     */
    public function getCategoryAttribute(): string
    {
        return match (true) {
            str_starts_with($this->action, 'ticket') => 'tickets',
            str_starts_with($this->action, 'login'), str_starts_with($this->action, 'logout') => 'signins',
            str_starts_with($this->action, 'meeting') => 'meetings',
            str_starts_with($this->action, 'supply') => 'supplies',
            default => 'account',
        };
    }

    /** Icon key + colour tone for this entry (the feed view draws the icon). */
    public function getVisualAttribute(): array
    {
        return match (true) {
            $this->action === 'login' => ['login', 'green'],
            $this->action === 'login_failed' => ['alert', 'red'],
            $this->action === 'logout' => ['logout', 'slate'],
            $this->action === 'ticket_created' => ['ticket', 'blue'],
            in_array($this->action, ['ticket_accepted', 'ticket_approved'], true) => ['check', 'green'],
            str_starts_with($this->action, 'ticket_status') => ['refresh', 'blue'],
            str_starts_with($this->action, 'ticket_assigned') => ['assign', 'blue'],
            str_starts_with($this->action, 'ticket_comment') => ['chat', 'amber'],
            str_starts_with($this->action, 'ticket') => ['ticket', 'blue'],
            $this->action === 'meeting_cancelled' => ['calendar', 'red'],
            str_starts_with($this->action, 'meeting') => ['calendar', 'purple'],
            $this->action === 'supply_deleted' => ['box', 'red'],
            str_starts_with($this->action, 'supply') => ['box', 'amber'],
            in_array($this->action, ['user_terminated', 'user_archived'], true) => ['ban', 'red'],
            default => ['user', 'slate'],
        };
    }

    /**
     * The description, made easier to scan: ticket numbers become links/badges and status words become small chips.
     * Everything is escaped first, so it is safe to print with {!! !!}.
     */
    public function getFormattedDescriptionAttribute(): \Illuminate\Support\HtmlString
    {
        $text = e((string) $this->description);
        $ticketId = $this->properties['ticket_id'] ?? null;

        $text = preg_replace_callback('/\b(INC\d{3,})\b/', function ($m) use ($ticketId) {
            if ($ticketId) {
                return '<a href="'.e(route('tickets.show', $ticketId)).'" class="al-ref">'.$m[1].'</a>';
            }

            return '<span class="al-ref">'.$m[1].'</span>';
        }, $text);

        if (str_starts_with($this->action, 'ticket_status')) {
            $text = preg_replace_callback('/\b(from|to) ([a-z]+(?:_[a-z]+)*)\b/', function ($m) {
                $label = ucfirst(str_replace('_', ' ', $m[2]));

                return $m[1].' <span class="al-chip al-chip--'.e($m[2]).'">'.e($label).'</span>';
            }, $text);
        }

        return new \Illuminate\Support\HtmlString($text);
    }
}
