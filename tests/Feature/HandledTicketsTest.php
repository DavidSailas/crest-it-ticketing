<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An IT engineer's full ticket history is searchable, so the team can see how a problem was solved before.
 */
class HandledTicketsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'location' => 'CEB', 'department_id' => Department::first()->id]);
    }

    private function ticket(User $requester, ?User $engineer, string $title, ?string $solution = null, string $status = 'closed'): Ticket
    {
        return Ticket::create([
            'user_id' => $requester->id, 'assigned_to' => $engineer?->id, 'department' => 'Accounting', 'location' => 'Cebu Office',
            'category' => 'Printer', 'title' => $title, 'priority' => 'medium', 'status' => $status,
            'description' => 'It stopped working', 'solution' => $solution, 'resolved_at' => $solution ? now() : null,
        ]);
    }

    public function test_it_can_browse_everything_an_engineer_handled_and_read_the_solutions(): void
    {
        $viewer = $this->user('it_support');
        $engineer = $this->user('it_support');
        $other = $this->user('it_support');
        $staff = $this->user('staff');

        $this->ticket($staff, $engineer, 'Printer jams on page two', 'Cleaned the rollers and replaced the pickup tray.');
        $this->ticket($staff, $other, 'Someone else handled this');

        $this->actingAs($viewer)->get(route('users.directory.tickets', $engineer))->assertOk()
            ->assertSee('Printer jams on page two')
            ->assertSee('Cleaned the rollers')
            ->assertDontSee('Someone else handled this');
    }

    public function test_the_search_looks_in_the_solution_and_every_word_must_match(): void
    {
        $viewer = $this->user('it_support');
        $engineer = $this->user('it_support');
        $staff = $this->user('staff');

        $this->ticket($staff, $engineer, 'Cannot print', 'Reinstalled the Canon driver');
        $this->ticket($staff, $engineer, 'Screen flickers', 'Replaced the HDMI cable');

        $this->actingAs($viewer)->get(route('users.directory.tickets', ['user' => $engineer, 'q' => 'canon driver']))->assertOk()
            ->assertSee('Cannot print')->assertDontSee('Screen flickers');

        $this->actingAs($viewer)->get(route('users.directory.tickets', ['user' => $engineer, 'q' => 'canon hdmi']))->assertOk()
            ->assertSee('No tickets match');
    }

    public function test_staff_cannot_open_the_history_and_only_see_counts_on_the_profile(): void
    {
        $engineer = $this->user('it_support');
        $staff = $this->user('staff');
        $this->ticket($staff, $engineer, 'A private request', 'Secret fix');

        $this->actingAs($staff)->get(route('users.directory.tickets', $engineer))->assertForbidden();
        $this->actingAs($staff)->get(route('users.directory.show', $engineer))->assertOk()->assertDontSee('A private request');
    }

    public function test_it_support_cannot_look_up_an_admin_account(): void
    {
        $this->actingAs($this->user('it_support'))->get(route('users.directory.tickets', $this->user('admin')))->assertNotFound();
        $this->actingAs($this->user('admin'))->get(route('users.directory.tickets', $this->user('admin')))->assertOk();
    }

    public function test_a_staff_account_has_no_handled_history(): void
    {
        $this->actingAs($this->user('admin'))->get(route('users.directory.tickets', $this->user('staff')))->assertNotFound();
    }
}
