<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Validation\Rules\Password;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Position;
use App\Models\Ticket;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    /**
     * Staff / IT Support / VIP are shown as separate tabs rather than one
     * long mixed list, since an admin usually only cares about one group
     * at a time.
     */
    public function index(Request $request)
    {
        $tab = $request->query('tab', 'staff');
        $search = trim((string) $request->query('q', ''));

        $query = User::query();

        if ($tab === 'it_support') {
            $query->where('role', 'it_support');
        } elseif ($tab === 'vip') {
            $query->where('is_vip', true);
        } else {
            $tab = 'staff';
            $query->where('role', 'staff');
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%");
            });
        }

        // Filters beside the search bar: branch office, department, account status.
        $branches = Branch::options();
        $departments = Department::orderBy('name')->get(['id', 'name']);
        $branch = (string) $request->query('branch', '');
        $departmentId = $request->integer('department_id');
        $status = (string) $request->query('status', '');

        if (array_key_exists($branch, $branches)) {
            $query->where('location', $branch);
        } else {
            $branch = '';
        }

        if ($departmentId && $departments->contains('id', $departmentId)) {
            $query->where('department_id', $departmentId);
        } else {
            $departmentId = 0;
        }

        if ($status === 'active') {
            $query->whereNull('suspended_at');
        } elseif ($status === 'suspended') {
            $query->whereNotNull('suspended_at')->whereNull('resigned_at')->whereNull('terminated_at')->whereNull('archived_at');
        } elseif ($status === 'resigned') {
            $query->whereNotNull('resigned_at')->whereNull('terminated_at')->whereNull('archived_at');
        } elseif ($status === 'terminated') {
            $query->whereNotNull('terminated_at')->whereNull('archived_at');
        } elseif ($status === 'archived') {
            $query->whereNotNull('archived_at');
        } else {
            $status = '';
        }

        // "Deleted" (archived) accounts stay out of the normal list; pick Archived in the status filter to see them.
        if ($status !== 'archived') {
            $query->whereNull('archived_at');
        }

        $filters = array_filter([
            'branch' => $branch,
            'department_id' => $departmentId ?: null,
            'status' => $status,
        ]);

        // People who have left (resigned or terminated) sort to the end, so the working list stays clean without hiding anyone.
        $users = $query->with(['department', 'position'])->orderByRaw('(resigned_at IS NOT NULL OR terminated_at IS NOT NULL)')->latest()->paginate(10)->withQueryString();

        $this->rememberList($request, 'users');

        $counts = [
            'staff' => User::where('role', 'staff')->count(),
            'it_support' => User::where('role', 'it_support')->count(),
            'vip' => User::where('is_vip', true)->count(),
        ];

        return view('admin.users.index', compact('users', 'tab', 'counts', 'search', 'branches', 'departments', 'filters'));
    }

    public function create()
    {
        $departments = Department::orderBy('name')->get();
        $positions = Position::orderBy('name')->get();

        return view('admin.users.create', compact('departments', 'positions'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:users,username'],
            'password' => ['required', 'string', Password::defaults()],
            'department_id' => ['required', 'exists:departments,id'],
            'position_id' => ['required', 'exists:positions,id'],
            'role' => ['required', 'in:staff,it_support,admin'],
            'location' => ['required', 'in:'.implode(',', array_keys(Asset::locations()))],
            'approver_id' => ['nullable', \Illuminate\Validation\Rule::exists('users', 'id')->where('is_department_head', true)],
            'is_vip' => ['nullable', 'boolean'],
        ], [
            'username.unique' => 'That username is already taken.',
            'username.alpha_dash' => 'Username can only contain letters, numbers, dashes, and underscores.',
            'password.min' => 'Password must be at least :min characters.',
            'password.mixed' => 'Password needs both uppercase and lowercase letters.',
            'password.numbers' => 'Password needs at least one number.',
            'password.symbols' => 'Password needs at least one symbol (for example ! ? # $).',
            'department_id.required' => 'Choose which department this person belongs to.',
            'position_id.required' => 'Choose this person\'s position.',
            'location.required' => 'Choose which branch this person works out of.',
        ]);

        $user = new User();
        $user->forceFill([
            'first_name' => $validated['first_name'],
            'middle_name' => $validated['middle_name'] ?? null,
            'last_name' => $validated['last_name'],
            'username' => $validated['username'],
            'password' => Hash::make($validated['password']),
            'department_id' => $validated['department_id'],
            'position_id' => $validated['position_id'],
            'role' => $validated['role'],
            'location' => $validated['location'],
            'is_vip' => $request->boolean('is_vip'),
            // Only staff accounts can be department heads (admins can approve anyway).
            'is_department_head' => $validated['role'] === 'staff' && $request->boolean('is_department_head'),
            'approver_id' => $validated['role'] === 'staff' ? ($validated['approver_id'] ?? null) : null,
        ])->save();

        return redirect()->route('admin.users.index', ['tab' => $validated['role'] === 'it_support' ? 'it_support' : 'staff'])
            ->with('status', "Created account for {$user->name}.");
    }

    /**
     * Read-only "profile" page for any user in the system — the polished
     * view an admin opens by clicking a name (or "View") on Manage Users,
     * without needing to go into the edit form just to look someone up.
     * Shows account details, every asset issued to them, and their ticket
     * history — tickets they've submitted, plus tickets they've handled if
     * they're IT Support.
     */
    public function show(User $user)
    {
        $assets = Asset::with('department')
            ->where('user_id', $user->id)
            ->orderBy('type')
            ->orderBy('sequence')
            ->get();

        $submittedTickets = Ticket::where('user_id', $user->id)->latest()->take(10)->get();
        $submittedCounts = [
            'total' => Ticket::where('user_id', $user->id)->count(),
            'open' => Ticket::where('user_id', $user->id)->where('status', 'open')->count(),
            'in_progress' => Ticket::where('user_id', $user->id)->where('status', 'in_progress')->count(),
            'resolved' => Ticket::where('user_id', $user->id)->whereIn('status', ['resolved', 'closed'])->count(),
        ];

        $handledTickets = null;
        $handledCounts = null;

        if ($user->isItSupport()) {
            $handledTickets = Ticket::where('assigned_to', $user->id)->latest()->take(10)->get();
            $handledCounts = [
                'total' => Ticket::where('assigned_to', $user->id)->count(),
                'in_progress' => Ticket::where('assigned_to', $user->id)->where('status', 'in_progress')->count(),
                'resolved' => Ticket::where('assigned_to', $user->id)->whereIn('status', ['resolved', 'closed'])->count(),
            ];
        }

        return view('admin.users.show', compact(
            'user', 'assets', 'submittedTickets', 'submittedCounts', 'handledTickets', 'handledCounts'
        ));
    }

    /**
     * Everything an IT engineer has handled, searchable. This is the team's memory: when a problem comes back,
     * search the engineer who solved something like it and read how it was resolved (the solution note).
     * IT Support and Admin only: opening other people's tickets is already limited to them.
     */
    public function handledTickets(Request $request, User $user)
    {
        $viewer = $request->user();
        abort_unless($viewer->isItSupport() || $viewer->isAdmin(), 403);
        abort_unless(in_array($user->role, ['it_support', 'admin'], true), 404);
        // The directory never exposes admin accounts to IT Support.
        abort_if($user->role === 'admin' && ! $viewer->isAdmin(), 404);

        $groups = [
            'all' => ['label' => 'All', 'statuses' => null],
            'solved' => ['label' => 'Solved', 'statuses' => ['resolved', 'closed']],
            'in_progress' => ['label' => 'In progress', 'statuses' => ['in_progress']],
            'pending' => ['label' => 'Pending', 'statuses' => ['pending', 'pending_backend', 'pending_vendor']],
        ];

        $q = trim((string) $request->query('q', ''));
        $group = (string) $request->query('status', 'all');
        $group = array_key_exists($group, $groups) ? $group : 'all';
        $category = trim((string) $request->query('category', ''));
        $priority = (string) $request->query('priority', '');
        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));
        $sort = $request->query('sort') === 'oldest' ? 'oldest' : 'newest';
        $validDate = fn (string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;

        $base = Ticket::where('assigned_to', $user->id)->where('status', '!=', 'cancelled');

        // Tab counts always reflect the engineer's whole history, not the current search.
        $tabCounts = [];
        foreach ($groups as $key => $g) {
            $count = (clone $base);
            if ($g['statuses']) {
                $count->whereIn('status', $g['statuses']);
            }
            $tabCounts[$key] = $count->count();
        }

        $categoryCounts = (clone $base)->whereNotNull('category')
            ->select('category', DB::raw('count(*) as total'))
            ->groupBy('category')->orderByDesc('total')->pluck('total', 'category');

        $query = (clone $base)->with('creator:id,name');

        if ($groups[$group]['statuses']) {
            $query->whereIn('status', $groups[$group]['statuses']);
        }
        if ($category !== '' && $categoryCounts->has($category)) {
            $query->where('category', $category);
        }
        if (in_array($priority, ['low', 'medium', 'high', 'critical'], true)) {
            $query->where('priority', $priority);
        }
        if ($from !== '' && $validDate($from)) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to !== '' && $validDate($to)) {
            $query->whereDate('created_at', '<=', $to);
        }

        if ($q !== '') {
            $like = '%'.addcslashes($q, '\\%_').'%';
            $ticketId = preg_match('/^(inc)?0*(\d+)$/i', $q, $m) ? (int) $m[2] : null;

            // Every word has to match somewhere, so "printer jam" finds tickets mentioning both.
            $words = array_slice(preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY), 0, 6);
            $query->where(function ($outer) use ($words, $ticketId, $like) {
                $outer->where(function ($all) use ($words) {
                    foreach ($words as $w) {
                        $wl = '%'.addcslashes($w, '\\%_').'%';
                        $all->where(function ($one) use ($wl) {
                            $one->where('title', 'like', $wl)
                                ->orWhere('description', 'like', $wl)
                                ->orWhere('solution', 'like', $wl)
                                ->orWhere('category', 'like', $wl)
                                ->orWhere('subcategory', 'like', $wl)
                                ->orWhere('department', 'like', $wl)
                                ->orWhereHas('creator', fn ($c) => $c->where('name', 'like', $wl))
                                ->orWhereHas('comments', fn ($c) => $c->where('body', 'like', $wl));
                        });
                    }
                });
                if ($ticketId !== null) {
                    $outer->orWhere('id', $ticketId);
                }
            });
        }

        $tickets = $query->orderBy('created_at', $sort === 'oldest' ? 'asc' : 'desc')
            ->paginate(15)->withQueryString();

        $filtersOn = $q !== '' || $category !== '' || $priority !== '' || $from !== '' || $to !== '' || $group !== 'all';

        return view('admin.users.handled-tickets', [
            'user' => $user,
            'tickets' => $tickets,
            'groups' => $groups,
            'tabCounts' => $tabCounts,
            'categoryCounts' => $categoryCounts,
            'q' => $q, 'group' => $group, 'category' => $category, 'priority' => $priority,
            'from' => $from, 'to' => $to, 'sort' => $sort, 'filtersOn' => $filtersOn,
            'backUrl' => $viewer->isAdmin() ? route('admin.users.show', $user) : route('users.directory.show', $user),
        ]);
    }

    public function edit(User $user)
    {
        $assets = Asset::where('user_id', $user->id)->latest()->get();

        // Only departments with a code can be picked, since the code is
        // what makes up the middle segment of the asset tag.
        $assetDepartments = Department::whereNotNull('code')->orderBy('name')->get();

        // Full department list (no code required) — used for the person's
        // own department assignment, separate from the asset-tagging list.
        $departments = Department::orderBy('name')->get();
        $positions = Position::orderBy('name')->get();

        return view('admin.users.edit', compact('user', 'assets', 'assetDepartments', 'departments', 'positions'));
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:users,username,'.$user->id],
            'password' => ['nullable', 'string', Password::defaults()],
            'department_id' => ['required', 'exists:departments,id'],
            'position_id' => ['required', 'exists:positions,id'],
            'role' => ['required', 'in:staff,it_support,admin'],
            'location' => ['required', 'in:'.implode(',', array_keys(Asset::locations()))],
            'approver_id' => ['nullable', \Illuminate\Validation\Rule::exists('users', 'id')->where('is_department_head', true)],
            'is_vip' => ['nullable', 'boolean'],
        ], [
            'username.unique' => 'That username is already taken.',
            'username.alpha_dash' => 'Username can only contain letters, numbers, dashes, and underscores.',
            'password.min' => 'Password must be at least :min characters.',
            'password.mixed' => 'Password needs both uppercase and lowercase letters.',
            'password.numbers' => 'Password needs at least one number.',
            'password.symbols' => 'Password needs at least one symbol (for example ! ? # $).',
            'department_id.required' => 'Choose which department this person belongs to.',
            'position_id.required' => 'Choose this person\'s position.',
            'location.required' => 'Choose which branch this person works out of.',
        ]);

        $fill = [
            'first_name' => $validated['first_name'],
            'middle_name' => $validated['middle_name'] ?? null,
            'last_name' => $validated['last_name'],
            'username' => $validated['username'],
            'department_id' => $validated['department_id'],
            'position_id' => $validated['position_id'],
            'role' => $validated['role'],
            'location' => $validated['location'],
            'is_vip' => $request->boolean('is_vip'),
            // Only staff accounts can be department heads (admins can approve anyway).
            'is_department_head' => $validated['role'] === 'staff' && $request->boolean('is_department_head'),
            'approver_id' => $validated['role'] === 'staff' && (int) ($validated['approver_id'] ?? 0) !== $user->id ? ($validated['approver_id'] ?? null) : null,
        ];

        if (!empty($validated['password'])) {
            $fill['password'] = Hash::make($validated['password']);
        }

        $user->forceFill($fill)->save();

        return redirect()->to($this->usersListUrl($user))
            ->with('status', "Updated {$user->name}.");
    }

    /**
     * Where to send the admin after saving an account: the Manage Users view they
     * came from (same tab, search, filters and page). If the account moved into a
     * different group it falls back to that group's tab so they can still see it.
     */
    private function usersListUrl(User $user): string
    {
        $tab = $user->role === 'it_support' ? 'it_support' : 'staff';
        $fallback = route('admin.users.index', ['tab' => $tab]);

        $remembered = session('list_url.users');
        if (! $remembered) {
            return $fallback;
        }

        parse_str((string) parse_url($remembered, PHP_URL_QUERY), $query);
        $rememberedTab = $query['tab'] ?? 'staff';

        $stillInThatTab = $rememberedTab === 'vip' ? (bool) $user->is_vip : $rememberedTab === $tab;

        return $stillInThatTab ? $remembered : $fallback;
    }

    /**
     * "Delete" archives the account instead of erasing it: it is hidden from the normal list and locked,
     * while tickets, comments, meetings and history stay exactly as they were. Restore brings it back.
     */
    public function destroy(Request $request, User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', "You can't delete your own account while logged in.");
        }

        if ($user->isArchived()) {
            return back()->with('error', "{$user->name} is already archived.");
        }

        if ($user->isAdmin() && User::where('role', 'admin')->whereNull('suspended_at')->count() <= 1) {
            return back()->with('error', "{$user->name} is the only active admin — add another admin before deleting this account.");
        }

        $user->forceFill([
            'archived_at' => now(),
            'suspended_at' => $user->suspended_at ?? now(),
        ])->save();

        \App\Models\ActivityLog::record('user_archived', "Deleted (archived) {$user->name}", ['user_id' => $user->id]);

        return back()->with('status', "Deleted {$user->name}. The account is archived: hidden and locked, with all history kept. Find it under Status → Archived to restore it.");
    }

    /**
     * Suspend an account — blocks future logins and immediately signs the
     * user out if they're already logged in (see EnsureAccountIsActive).
     * Nothing is deleted, so it's reversible from here at any time.
     */
    public function suspend(Request $request, User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', "You can't suspend your own account while logged in.");
        }

        if ($user->isAdmin() && User::where('role', 'admin')->whereNull('suspended_at')->count() <= 1) {
            return back()->with('error', "{$user->name} is the only active admin — add another admin before suspending this account.");
        }

        $user->forceFill(['suspended_at' => now()])->save();

        return back()->with('status', "Suspended {$user->name}. They can no longer sign in.");
    }

    /**
     * Mark someone as resigned. Nothing is deleted: the account, their tickets, comments, meetings
     * and history all stay. The account is locked (they cannot sign in and are signed out on their
     * next request) and they disappear from assignment, announcement and email lists.
     * Optionally their unfinished tickets go back to the IT queue so another engineer can pick them up.
     * Reversible at any time with "Restore".
     */
    public function resign(Request $request, User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', "You can't mark your own account as resigned while logged in.");
        }

        if ($user->isResigned()) {
            return back()->with('error', "{$user->name} is already marked as resigned.");
        }

        if ($user->isAdmin() && User::where('role', 'admin')->whereNull('suspended_at')->count() <= 1) {
            return back()->with('error', "{$user->name} is the only active admin — add another admin before marking this account as resigned.");
        }

        $data = $request->validate([
            'last_day' => ['nullable', 'date', 'before_or_equal:today'],
            'release_tickets' => ['nullable', 'boolean'],
        ], [
            'last_day.date' => 'Please enter a valid last working day.',
            'last_day.before_or_equal' => 'The last working day cannot be in the future.',
        ]);

        $lastDay = filled($data['last_day'] ?? null) ? \Illuminate\Support\Carbon::parse($data['last_day']) : today();
        $released = 0;

        DB::transaction(function () use ($user, $lastDay, $request, &$released) {
            $user->forceFill([
                'resigned_at' => $lastDay->toDateString(),
                'suspended_at' => $user->suspended_at ?? now(),
            ])->save();

            if ($request->boolean('release_tickets')) {
                Ticket::where('assigned_to', $user->id)
                    ->whereNotIn('status', ['resolved', 'closed', 'cancelled'])
                    ->get()
                    ->each(function (Ticket $ticket) use (&$released) {
                        // Back to the open queue (nobody assigned); keeps the resolution clock honest.
                        $ticket->update(array_merge(
                            ['assigned_to' => null, 'status' => 'open'],
                            $ticket->clockUpdates($ticket->status, 'open')
                        ));
                        $released++;
                    });
            }
        });

        \App\Models\ActivityLog::record(
            'user_resigned',
            "Marked {$user->name} as resigned (last working day {$lastDay->format('M j, Y')})".($released ? "; returned {$released} ticket".($released === 1 ? '' : 's').' to the IT queue' : ''),
            ['user_id' => $user->id]
        );

        $message = "Marked {$user->name} as resigned. Their account is locked and all their history is kept.";
        if ($released) {
            $message .= " {$released} open ticket".($released === 1 ? ' was' : 's were').' returned to the IT queue.';
        }

        return back()->with('status', $message);
    }

    /**
     * Terminate: the company ended this person's employment. Same effect as "Resigned" (account locked,
     * removed from assignment/announcement/email lists, history kept), but recorded as a termination
     * with an optional reason. Reversible with "Restore".
     */
    public function terminate(Request $request, User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', "You can't terminate your own account while logged in.");
        }

        if ($user->isTerminated()) {
            return back()->with('error', "{$user->name} is already marked as terminated.");
        }

        if ($user->isAdmin() && User::where('role', 'admin')->whereNull('suspended_at')->count() <= 1) {
            return back()->with('error', "{$user->name} is the only active admin — add another admin before terminating this account.");
        }

        $data = $request->validate([
            'last_day' => ['nullable', 'date', 'before_or_equal:today'],
            'reason' => ['nullable', 'string', 'max:255'],
            'release_tickets' => ['nullable', 'boolean'],
        ], [
            'last_day.date' => 'Please enter a valid termination date.',
            'last_day.before_or_equal' => 'The termination date cannot be in the future.',
        ]);

        $day = filled($data['last_day'] ?? null) ? \Illuminate\Support\Carbon::parse($data['last_day']) : today();
        $released = 0;

        DB::transaction(function () use ($user, $day, $data, $request, &$released) {
            $user->forceFill([
                'terminated_at' => $day->toDateString(),
                'termination_reason' => filled($data['reason'] ?? null) ? trim($data['reason']) : null,
                'suspended_at' => $user->suspended_at ?? now(),
            ])->save();

            if ($request->boolean('release_tickets')) {
                Ticket::where('assigned_to', $user->id)
                    ->whereNotIn('status', ['resolved', 'closed', 'cancelled'])
                    ->get()
                    ->each(function (Ticket $ticket) use (&$released) {
                        $ticket->update(array_merge(
                            ['assigned_to' => null, 'status' => 'open'],
                            $ticket->clockUpdates($ticket->status, 'open')
                        ));
                        $released++;
                    });
            }
        });

        \App\Models\ActivityLog::record(
            'user_terminated',
            "Terminated {$user->name} (effective {$day->format('M j, Y')})".($released ? "; returned {$released} ticket".($released === 1 ? '' : 's').' to the IT queue' : ''),
            ['user_id' => $user->id]
        );

        $message = "Terminated {$user->name}. Their account is locked and all their history is kept.";
        if ($released) {
            $message .= " {$released} open ticket".($released === 1 ? ' was' : 's were').' returned to the IT queue.';
        }

        return back()->with('status', $message);
    }

    /**
     * Reactivate a suspended account, or restore someone who was marked as resigned (for example
     * when they are re-hired).
     */
    public function activate(Request $request, User $user)
    {
        // Restoring an archived account only lifts the archive. If the person had also resigned or been
        // terminated, they stay locked in that state until restored again.
        if ($user->isArchived()) {
            $stillLeft = $user->isResigned() || $user->isTerminated();
            $user->forceFill([
                'archived_at' => null,
                'suspended_at' => $stillLeft ? $user->suspended_at : null,
            ])->save();

            return back()->with('status', $stillLeft
                ? "Restored {$user->name} from the archive. They are still marked as ".($user->isTerminated() ? 'terminated' : 'resigned').', so the account stays locked — restore it again to let them sign in.'
                : "Restored {$user->name} from the archive. Their account is active again and they can sign in.");
        }

        $wasOffboarded = $user->isResigned() || $user->isTerminated();

        $user->forceFill(['suspended_at' => null, 'resigned_at' => null, 'terminated_at' => null, 'termination_reason' => null])->save();

        return back()->with('status', $wasOffboarded
            ? "Restored {$user->name}. Their account is active again and they can sign in."
            : "Reactivated {$user->name}. They can sign in again.");
    }

    public function updateRole(Request $request, User $user)
    {
        $request->validate(['role' => 'required|in:staff,it_support,admin']);

        $user->update(['role' => $request->role]);

        return back()->with('status', "Updated {$user->name}'s role to {$request->role}.");
    }

    public function updateVip(Request $request, User $user)
    {
        $user->forceFill(['is_vip' => ! $user->is_vip])->save();

        $status = $user->is_vip
            ? "{$user->name} is now marked as VIP — their tickets will auto-escalate to Critical."
            : "Removed VIP status from {$user->name}.";

        return back()->with('status', $status);
    }

    /**
     * Read-only staff directory for IT Support. Same underlying data as
     * Manage Users, but with no edit, delete, role, or VIP controls — IT
     * Support can look someone up while working a ticket, nothing more.
     */
    public function directory(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $role = $request->query('role', '');

        // Staff and IT Support accounts show here — Admin accounts are kept
        // out of this read-only directory.
        $query = User::query()->whereIn('role', ['staff', 'it_support'])->whereNull('archived_at');

        if (in_array($role, ['staff', 'it_support'], true)) {
            $query->where('role', $role);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%");
            });
        }

        // Same Branch + Department filters as Admin > Manage Users. Anything that isn't a
        // real branch / department is ignored rather than producing an empty list.
        $branches = Branch::options();
        $departments = Department::orderBy('name')->get(['id', 'name']);
        $branch = (string) $request->query('branch', '');
        $departmentId = $request->integer('department_id');

        if (array_key_exists($branch, $branches)) {
            $query->where('location', $branch);
        } else {
            $branch = '';
        }

        if ($departmentId && $departments->contains('id', $departmentId)) {
            $query->where('department_id', $departmentId);
        } else {
            $departmentId = 0;
        }

        $filters = array_filter([
            'role' => in_array($role, ['staff', 'it_support'], true) ? $role : '',
            'branch' => $branch,
            'department_id' => $departmentId ?: null,
        ]);

        $users = $query->with('department')->orderBy('name')->paginate(15)->withQueryString();

        $this->rememberList($request, 'directory');

        // Asset counts per user, fetched separately so this read-only view
        // doesn't depend on a relationship being defined on the User model.
        $assetCounts = Asset::whereIn('user_id', $users->pluck('id'))
            ->selectRaw('user_id, count(*) as count')
            ->groupBy('user_id')
            ->pluck('count', 'user_id');

        return view('admin.users.directory', compact('users', 'search', 'assetCounts', 'branches', 'departments', 'filters'));
    }

    /**
     * Read-only detail view for IT Support: everything they need while
     * working a ticket for this person — account info, every asset issued
     * to them (with tags), and their recent ticket history.
     */
    public function directoryShow(User $user)
    {
        // Staff and IT Support profiles are viewable from the directory;
        // Admin accounts are not exposed here.
        abort_unless(in_array($user->role, ['staff', 'it_support'], true), 404);

        $assets = Asset::with('department')
            ->where('user_id', $user->id)
            ->orderBy('type')
            ->orderBy('sequence')
            ->get();

        $submittedTickets = Ticket::where('user_id', $user->id)->latest()->take(10)->get();
        $submittedCounts = [
            'total' => Ticket::where('user_id', $user->id)->count(),
            'open' => Ticket::where('user_id', $user->id)->where('status', 'open')->count(),
            'in_progress' => Ticket::where('user_id', $user->id)->where('status', 'in_progress')->count(),
            'resolved' => Ticket::where('user_id', $user->id)->whereIn('status', ['resolved', 'closed'])->count(),
        ];

        // Same split admin's own user-profile page uses: an IT Support
        // account additionally shows what's been assigned to them to work.
        $handledTickets = null;
        $handledCounts = null;

        if ($user->isItSupport()) {
            $handledTickets = Ticket::where('assigned_to', $user->id)->latest()->take(10)->get();
            $handledCounts = [
                'total' => Ticket::where('assigned_to', $user->id)->count(),
                'in_progress' => Ticket::where('assigned_to', $user->id)->where('status', 'in_progress')->count(),
                'resolved' => Ticket::where('assigned_to', $user->id)->whereIn('status', ['resolved', 'closed'])->count(),
            ];
        }

        return view('admin.users.directory-show', compact(
            'user', 'assets', 'submittedTickets', 'submittedCounts', 'handledTickets', 'handledCounts'
        ));
    }

    /**
     * Same tab filter used by index(), reused by every export format so
     * "Export" always reflects whichever tab (Staff / IT Support / VIP)
     * the admin currently has open.
     */
    private function filteredUsers(Request $request)
    {
        $tab = $request->query('tab', 'all');

        $query = User::query();

        if ($tab === 'it_support') {
            $query->where('role', 'it_support');
        } elseif ($tab === 'vip') {
            $query->where('is_vip', true);
        } elseif ($tab === 'staff') {
            $query->where('role', 'staff');
        }
        // 'all' (default for exports) applies no filter.

        return $query->with(['department', 'position'])->orderBy('name')->get();
    }

    /**
     * Download users as a professionally formatted PDF report — letterhead,
     * generated timestamp, and a clean table. Respects the current tab
     * filter via ?tab=staff|it_support|vip (omit for everyone).
     */
    public function exportPdf(Request $request)
    {
        $users = $this->filteredUsers($request);
        $tab = $request->query('tab', 'all');

        $pdf = Pdf::loadView('admin.users.export-pdf', [
            'users' => $users,
            'tab' => $tab,
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait');

        $filename = 'users-'.($tab === 'all' ? 'all' : $tab).'-'.now()->format('Y-m-d').'.pdf';

        return $pdf->download($filename);
    }

    /**
     * Download users as a polished .xlsx workbook — bold header row, brand
     * color fill, borders, autosized columns, and a frozen header so it
     * reads like a real report rather than a raw data dump.
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $users = $this->filteredUsers($request);
        $tab = $request->query('tab', 'all');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Users');

        // Title row
        $sheet->setCellValue('A1', 'Crest IT Service Desk — User Directory');
        $sheet->mergeCells('A1:G1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getFont()->getColor()->setRGB('123F24');

        $sheet->setCellValue('A2', 'Generated '.now()->format('F j, Y g:i A').' · '.($tab === 'all' ? 'All users' : ucfirst(str_replace('_', ' ', $tab))));
        $sheet->mergeCells('A2:G2');
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(9);
        $sheet->getStyle('A2')->getFont()->getColor()->setRGB('6B7280');

        // Header row
        $headers = ['Name', 'Username', 'Department', 'Position', 'Role', 'Branch', 'VIP'];
        $sheet->fromArray($headers, null, 'A4');
        $sheet->getStyle('A4:G4')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A4:G4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1A6B3C');
        $sheet->getStyle('A4:G4')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        // Data rows
        $row = 5;
        foreach ($users as $user) {
            $sheet->setCellValue("A{$row}", $user->name);
            $sheet->setCellValue("B{$row}", $user->username ?? '—');
            $sheet->setCellValue("C{$row}", $user->department->name ?? '—');
            $sheet->setCellValue("D{$row}", $user->position->name ?? '—');
            $sheet->setCellValue("E{$row}", $user->role === 'admin' ? 'System Administrator' : ucfirst(str_replace('_', ' ', $user->role)));
            $sheet->setCellValue("F{$row}", $user->branch_name ?? '—');
            $sheet->setCellValue("G{$row}", $user->is_vip ? 'Yes' : 'No');
            $row++;
        }

        $lastRow = $row - 1;

        // Borders around the whole table
        $sheet->getStyle("A4:G{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('E5E7EB');

        // Zebra striping for readability
        for ($i = 5; $i <= $lastRow; $i++) {
            if ($i % 2 === 0) {
                $sheet->getStyle("A{$i}:G{$i}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F9FAFB');
            }
        }

        // Autosize columns
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Freeze header row so it stays visible while scrolling
        $sheet->freezePane('A5');

        $filename = 'users-'.($tab === 'all' ? 'all' : $tab).'-'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Download every user as a CSV file.
     */
    public function export(Request $request): StreamedResponse
    {
        $tab = $request->query('tab', 'all');
        $filename = 'users-'.($tab === 'all' ? 'all' : $tab).'-'.now()->format('Y-m-d').'.csv';

        $callback = function () use ($request) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Name', 'Username', 'Department', 'Position', 'Role', 'Branch', 'VIP']);

            foreach ($this->filteredUsers($request) as $user) {
                fputcsv($handle, [
                    $user->name,
                    $user->username ?? '',
                    $user->department->name ?? '',
                    $user->position->name ?? '',
                    $user->role,
                    $user->branch_name ?? '',
                    $user->is_vip ? 'Yes' : 'No',
                ]);
            }

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Bulk-create users from an uploaded CSV or Excel (.xlsx) file. Expected
     * columns (with header row): First Name, Last Name, Username, Department,
     * Position (Role, Branch and VIP optional). New accounts get a random
     * temporary password — set a real one for each person afterwards from
     * Admin > Users > Edit.
     */
    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls'],
        ], [
            'file.required' => 'Please choose a file to import.',
            'file.mimes' => 'The file must be a CSV or Excel (.xlsx) file.',
        ]);

        $path = $request->file('file')->getRealPath();
        $extension = strtolower($request->file('file')->getClientOriginalExtension());

        $rows = in_array($extension, ['xlsx', 'xls'])
            ? $this->readExcelRows($path)
            : $this->readCsvRows($path);

        if (empty($rows)) {
            return back()->with('error', 'The file appears to be empty or missing a header row.');
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows));

        $created = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            // Pad/truncate so array_combine never fails on a short row.
            $row = array_pad(array_slice($row, 0, count($header)), count($header), '');
            $row = array_combine($header, $row);

            // Accept either separate "First Name"/"Last Name" columns
            // (matching our export format) or a single legacy "Name" column
            // split on the first space, so older files still import fine.
            $firstName = $this->cleanImportedText((string) ($row['first name'] ?? ''));
            $lastName = $this->cleanImportedText((string) ($row['last name'] ?? ''));
            if ($firstName === '' && $lastName === '') {
                $legacyName = $this->cleanImportedText((string) ($row['name'] ?? ''));
                if ($legacyName !== '') {
                    $parts = explode(' ', $legacyName, 2);
                    $firstName = $parts[0];
                    $lastName = $parts[1] ?? '';
                }
            }

            $username = $this->cleanImportedText((string) ($row['username'] ?? ''), false);
            $role = strtolower(trim((string) ($row['role'] ?? 'staff')));
            $isVip = in_array(strtolower(trim((string) ($row['vip'] ?? 'no'))), ['yes', 'true', '1']);

            // Accept either the short code (CEB) or full name (Cebu) in the
            // Branch column, matching whatever format the sheet was exported
            // with or typed in by hand.
            $branchInput = trim((string) ($row['branch'] ?? ''));
            $location = null;
            if ($branchInput !== '') {
                $upper = strtoupper($branchInput);
                if (array_key_exists($upper, Asset::locations())) {
                    $location = $upper;
                } else {
                    $match = array_search($branchInput, Asset::locations(), true)
                        ?: array_search(ucfirst(strtolower($branchInput)), Asset::locations(), true);
                    $location = $match ?: null;
                }
            }

            // Match the Department column by name, case-insensitively.
            $departmentInput = trim((string) ($row['department'] ?? ''));
            $departmentId = $departmentInput !== ''
                ? Department::whereRaw('LOWER(name) = ?', [strtolower($departmentInput)])->value('id')
                : null;

            // Match the Position column by name, case-insensitively.
            $positionInput = trim((string) ($row['position'] ?? ''));
            $positionId = $positionInput !== ''
                ? Position::whereRaw('LOWER(name) = ?', [strtolower($positionInput)])->value('id')
                : null;

            if (
                $firstName === '' || $lastName === ''
                || $username === '' || $departmentId === null || $positionId === null
                || User::where('username', $username)->exists()
            ) {
                $skipped++;
                continue;
            }

            if (!in_array($role, ['staff', 'it_support', 'admin'])) {
                $role = 'staff';
            }

            $user = new User();
            $user->forceFill([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'username' => $username,
                'password' => Hash::make(str()->random(12)),
                'department_id' => $departmentId,
                'position_id' => $positionId,
                'role' => $role,
                'location' => $location,
                'is_vip' => $isVip,
            ])->save();

            $created++;
        }

        return back()->with('status', "Imported {$created} user(s)." . ($skipped > 0 ? " Skipped {$skipped} (missing/duplicate data — check First Name, Last Name, Username, Department, and Position for each skipped row)." : ''));
    }

    /**
     * Read a CSV file into a plain array of rows (first row is the header,
     * left untouched here — normalized by the caller).
     */
    /**
     * Normalizes one imported cell's text.
     *
     * Spreadsheet programs (Excel, Google Sheets) commonly prepend a cell's
     * value with a guard character — a leading apostrophe to force "text"
     * formatting, or a leading +, -, =, @ left over from CSV formula-injection
     * protection applied when the sheet was last exported/saved. Left as-is,
     * that guard character becomes part of the imported name ("+Juan Dela
     * Cruz" instead of "Juan Dela Cruz"). $allowSpaces controls whether
     * internal whitespace is collapsed — names keep single spaces between
     * words, but a username should never contain one.
     */
    private function cleanImportedText(string $value, bool $allowSpaces = true): string
    {
        // Strip a UTF-8 byte-order mark some spreadsheet exports leave on
        // the first cell of the first column.
        $value = preg_replace('/^\x{FEFF}/u', '', $value) ?? $value;

        $value = trim($value);

        // Repeatedly strip leading guard characters — a cell can carry more
        // than one, e.g. "'+Juan" — plus any whitespace that was between
        // them and the real text.
        $value = preg_replace('/^[\'"+\-=@]+\s*/u', '', $value) ?? $value;

        $value = trim($value);

        return $allowSpaces ? preg_replace('/\s+/u', ' ', $value) : preg_replace('/\s+/u', '', $value);
    }

    private function readCsvRows(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'r');

        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Read an Excel (.xlsx/.xls) file's first sheet into the same plain
     * array-of-rows shape as readCsvRows(), so both formats can be
     * processed identically afterward.
     */
    private function readExcelRows(string $path): array
    {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();

        return $sheet->toArray(null, true, true, false);
    }
}
