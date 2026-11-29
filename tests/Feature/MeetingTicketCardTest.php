<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Meeting;
use App\Models\MeetingSpace;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The person who booked a meeting finds everything on their ticket: when, where, the Join button, the calendar file.
 */
class MeetingTicketCardTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'location' => 'CEB', 'department_id' => Department::first()->id]);
    }

    private function booked(User $staff, array $meeting = []): Meeting
    {
        $ticket = Ticket::create([
            'user_id' => $staff->id, 'department' => 'Accounting', 'location' => 'Cebu Office', 'category' => 'Meeting Request',
            'title' => 'Meeting Request', 'priority' => 'medium', 'status' => 'open', 'description' => 'Zoom',
        ]);

        return Meeting::create($meeting + [
            'user_id' => $staff->id, 'ticket_id' => $ticket->id, 'space_id' => MeetingSpace::where('type', 'zoom')->first()->id,
            'subject' => 'Quarterly review', 'platform' => 'zoom', 'status' => 'confirmed',
            'starts_at' => now()->addDay()->setTime(10, 0), 'ends_at' => now()->addDay()->setTime(11, 0),
        ]);
    }

    public function test_the_requester_sees_a_join_button_on_the_ticket(): void
    {
        $staff = $this->user('staff');
        $meeting = $this->booked($staff, ['join_url' => 'https://zoom.us/j/12345']);

        $this->actingAs($staff)->get(route('tickets.show', $meeting->ticket))->assertOk()
            ->assertSee('Quarterly review')->assertSee('Join Zoom meeting')->assertSee('https://zoom.us/j/12345')
            ->assertSee(route('meetings.ics', $meeting), false)
            ->assertDontSee('Add the Zoom link');           // staff cannot edit the link
    }

    public function test_without_a_link_the_requester_is_told_what_happens_next(): void
    {
        $staff = $this->user('staff');
        $meeting = $this->booked($staff);

        $this->actingAs($staff)->get(route('tickets.show', $meeting->ticket))->assertOk()
            ->assertSee('The Zoom link is coming')->assertDontSee('Join Zoom meeting');
    }

    public function test_a_pending_meeting_says_it_is_waiting_for_it(): void
    {
        $staff = $this->user('staff');
        $meeting = $this->booked($staff, ['status' => 'pending']);

        $this->actingAs($staff)->get(route('tickets.show', $meeting->ticket))->assertOk()->assertSee('Waiting for IT to confirm');
    }

    public function test_it_can_add_the_link_from_the_ticket_and_it_is_posted_in_the_thread(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $it = $this->user('it_support');
        $meeting = $this->booked($this->user('staff'));

        $this->actingAs($it)->get(route('tickets.show', $meeting->ticket))->assertOk()->assertSee('Add the Zoom link');

        $this->actingAs($it)->from(route('tickets.show', $meeting->ticket))
            ->patch(route('meetings.decide', $meeting), ['action' => 'link', 'join_url' => 'https://zoom.us/j/999'])
            ->assertRedirect(route('tickets.show', $meeting->ticket));

        $this->assertSame('https://zoom.us/j/999', $meeting->fresh()->join_url);
        $this->assertStringContainsString('https://zoom.us/j/999', $meeting->ticket->comments()->first()->body);
        \Illuminate\Support\Facades\Notification::assertSentTo($meeting->requester, \App\Notifications\MeetingUpdatedNotification::class);
    }

    public function test_the_calendar_file_is_only_for_the_owner_and_it(): void
    {
        $staff = $this->user('staff');
        $meeting = $this->booked($staff, ['join_url' => 'https://zoom.us/j/12345']);

        $this->actingAs($staff)->get(route('meetings.ics', $meeting))->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->assertSee('SUMMARY:Quarterly review', false);
        $this->actingAs($this->user('it_support'))->get(route('meetings.ics', $meeting))->assertOk();
        $this->actingAs($this->user('staff'))->get(route('meetings.ics', $meeting))->assertForbidden();
    }

    public function test_the_email_button_joins_the_call_and_the_bell_opens_the_ticket(): void
    {
        $staff = $this->user('staff');
        $meeting = $this->booked($staff, ['join_url' => 'https://zoom.us/j/12345'])->load(['requester', 'host', 'space', 'ticket']);
        $n = new \App\Notifications\MeetingUpdatedNotification($meeting, 'confirmed', 'IT Support');

        $this->assertSame(route('tickets.show', $meeting->ticket), $n->toArray($staff)['url']);
        $this->assertStringContainsString('Join Zoom meeting', $n->toMail($staff)->viewData['ctaLabel']);
        $this->assertSame('https://zoom.us/j/12345', $n->toMail($staff)->viewData['ctaUrl']);
    }
}
