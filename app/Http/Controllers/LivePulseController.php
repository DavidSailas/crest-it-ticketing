<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use Illuminate\Http\Request;

/**
 * A tiny "has anything changed?" check that open list pages ask every few seconds.
 * It returns a short signature, never the data itself, so it is very cheap. When the
 * signature differs from the one the browser holds, the browser reloads just the list.
 */
class LivePulseController extends Controller
{
    /** Same visibility rules as TicketController@index, so nobody is told about tickets they can't see. */
    public function tickets(Request $request)
    {
        $user = $request->user();

        if ($user->isStaff()) {
            $query = Ticket::query()->where('user_id', $user->id);
        } elseif ($user->isItSupport()) {
            $query = Ticket::query()->where('assigned_to', $user->id)
                ->whereIn('status', ['in_progress', 'pending', 'pending_backend', 'pending_vendor', 'resolved', 'closed']);
        } else {
            $query = Ticket::query();
        }

        $row = $query->selectRaw('COUNT(*) as c, MAX(id) as i, MAX(updated_at) as m')->first();
        $sig = md5(($row->c ?? 0).'|'.($row->i ?? 0).'|'.($row->m ?? ''));

        $known = (string) $request->query('sig', '');

        // First check from a freshly loaded page: just hand over the baseline.
        return response()->json([
            'sig' => $sig,
            'changed' => $known !== '' && $known !== $sig,
        ])->header('Cache-Control', 'no-store');
    }
}
