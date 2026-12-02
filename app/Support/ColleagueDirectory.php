<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The "submit this ticket for a colleague" list. The new-ticket form is shown from two places (the
 * dashboard and /tickets/create), so both build the list here and can never drift apart again.
 */
class ColleagueDirectory
{
    /** @return Collection<int, array{id:int,name:string,username:?string,profile_complete:bool,department:?string,branch:?string}> */
    public static function for(User $user): Collection
    {
        return User::where('role', 'staff')
            ->whereNull('suspended_at')   // people who resigned (or are suspended) cannot be picked
            ->where('id', '!=', $user->id)
            ->with('department')
            ->orderBy('name')
            ->get()
            ->map(fn (User $colleague) => [
                'id' => $colleague->id,
                'name' => $colleague->name,
                'username' => $colleague->username,
                // Department and office are used to route a ticket raised on their behalf. Anything
                // missing is filled from the person submitting (see StoreTicketRequest).
                'profile_complete' => filled($colleague->department?->name) && filled($colleague->branch_name),
                'department' => $colleague->department?->name,
                'branch' => $colleague->branch_name,
            ]);
    }
}
