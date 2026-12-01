<?php

namespace App\Http\Controllers;

use App\Support\ColleagueDirectory;
use App\Http\Requests\StoreTicketRequest;
use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\Ticket;
use App\Models\TicketRead;
use App\Models\User;
use App\Support\Notifier;
use App\Notifications\TicketAcceptedNotification;
use App\Notifications\TicketApprovedNotification;
use App\Notifications\TicketAssignedNotification;
use App\Notifications\TicketCancelledNotification;
use App\Notifications\TicketStatusUpdatedNotification;
use App\Notifications\TicketUpdatedNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $allStatuses = ['open', 'in_progress', 'pending', 'pending_backend', 'pending_vendor', 'resolved', 'closed', 'cancelled'];

        if ($user->isStaff()) {
            $query = Ticket::where('user_id', $user->id);
            $statusOptions = $allStatuses;
        } elseif ($user->isItSupport()) {
            // The Open Queue of unclaimed tickets lives on the dashboard — this
            // page is the agent's own ticket history: what they're actively
            // working on, plus what they've already resolved or closed.
            $statusOptions = ['in_progress', 'pending', 'pending_backend', 'pending_vendor', 'resolved', 'closed'];
            $query = Ticket::where('assigned_to', $user->id)
                ->whereIn('status', $statusOptions);
        } else { // admin
            $query = Ticket::query();
            $statusOptions = $allStatuses;
        }

        if ($search !== '') {
            $ticketId = null;
            if (preg_match('/^(inc)?0*(\d+)$/i', $search, $matches)) {
                $ticketId = (int) $matches[2];
            }

            $query->where(function ($q) use ($search, $ticketId) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhereHas('creator', fn ($c) => $c->where('name', 'like', "%{$search}%"));

                if ($ticketId !== null) {
                    $q->orWhere('id', $ticketId);
                }
            });
        }

        // Only ever filter by a status/priority value the app actually uses —
        // an unexpected value in the query string is silently ignored rather
        // than producing an empty (and confusing) result set.
        if (in_array($status, $statusOptions, true)) {
            $query->where('status', $status);
        }

        if (in_array($priority, ['low', 'medium', 'high', 'critical'], true)) {
            $query->where('priority', $priority);
        }

        if ($dateFrom !== '' && $this->isValidDate($dateFrom)) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo !== '' && $this->isValidDate($dateTo)) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $tickets = $query->latest()->paginate(10)->withQueryString();

        $filters = compact('search', 'status', 'priority', 'dateFrom', 'dateTo');
        $hasActiveFilters = $search !== '' || $status !== '' || $priority !== '' || $dateFrom !== '' || $dateTo !== '';

        $this->rememberList($request, 'tickets');

        return view('tickets.index', compact('tickets', 'filters', 'hasActiveFilters', 'statusOptions'));
    }

    /** Guards whereDate() against a malformed date_from/date_to query value. */
    private function isValidDate(string $value): bool
    {
        return (bool) \DateTime::createFromFormat('Y-m-d', $value);
    }

    /**
     * Same search/status/priority/date filters as index(), but scoped to
     * every ticket in the system (admin-only reporting, not "my tickets")
     * and returned as one plain collection instead of a paginator — a
     * report should read as a single document, not a paged list.
     */
    private function filteredTicketsForExport(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $query = Ticket::with(['creator', 'assignee']);

        if ($search !== '') {
            $ticketId = null;
            if (preg_match('/^(inc)?0*(\d+)$/i', $search, $matches)) {
                $ticketId = (int) $matches[2];
            }

            $query->where(function ($q) use ($search, $ticketId) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhereHas('creator', fn ($c) => $c->where('name', 'like', "%{$search}%"));

                if ($ticketId !== null) {
                    $q->orWhere('id', $ticketId);
                }
            });
        }

        if (in_array($status, ['open', 'in_progress', 'pending', 'pending_backend', 'pending_vendor', 'resolved', 'closed', 'cancelled'], true)) {
            $query->where('status', $status);
        }

        if (in_array($priority, ['low', 'medium', 'high', 'critical'], true)) {
            $query->where('priority', $priority);
        }

        if ($dateFrom !== '' && $this->isValidDate($dateFrom)) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo !== '' && $this->isValidDate($dateTo)) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        return $query->latest()->get();
    }

    /**
     * A short, human-readable line describing which filters shaped this
     * report, shown under the title on both the PDF and the Excel export
     * so nobody mistakes a filtered report for the full ticket list.
     */
    private function exportFilterSummary(Request $request): string
    {
        $parts = [];

        if ($search = trim((string) $request->query('search', ''))) {
            $parts[] = "Search: \"{$search}\"";
        }
        if ($status = trim((string) $request->query('status', ''))) {
            $parts[] = 'Status: '.Ticket::statusLabel($status);
        }
        if ($priority = trim((string) $request->query('priority', ''))) {
            $parts[] = 'Priority: '.ucfirst($priority);
        }
        if ($dateFrom = trim((string) $request->query('date_from', ''))) {
            $parts[] = 'From: '.$dateFrom;
        }
        if ($dateTo = trim((string) $request->query('date_to', ''))) {
            $parts[] = 'To: '.$dateTo;
        }

        return $parts ? implode(' · ', $parts) : 'All tickets';
    }

    /**
     * Download the current ticket report as a professionally formatted
     * PDF — letterhead, applied filters, and a clean table. Admin only.
     */
    public function exportPdf(Request $request)
    {
        $tickets = $this->filteredTicketsForExport($request);

        $pdf = Pdf::loadView('tickets.export-pdf', [
            'tickets' => $tickets,
            'filterSummary' => $this->exportFilterSummary($request),
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('tickets-report-'.now()->format('Y-m-d').'.pdf');
    }

    /**
     * Download the current ticket report as a polished .xlsx workbook —
     * bold header row, brand color fill, borders, autosized columns, and
     * a frozen header row. Admin only.
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $tickets = $this->filteredTicketsForExport($request);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Tickets');

        $sheet->setCellValue('A1', 'Crest IT Service Desk — Ticket Report');
        $sheet->mergeCells('A1:J1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getFont()->getColor()->setRGB('123F24');

        $sheet->setCellValue('A2', 'Generated '.now()->format('F j, Y g:i A').' · '.$this->exportFilterSummary($request));
        $sheet->mergeCells('A2:J2');
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(9);
        $sheet->getStyle('A2')->getFont()->getColor()->setRGB('6B7280');

        $headers = ['Ticket #', 'Category', 'Subcategory', 'Requester', 'Assigned To', 'Priority', 'Status', 'Created', 'Resolved', 'Closed'];
        $sheet->fromArray($headers, null, 'A4');
        $sheet->getStyle('A4:J4')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A4:J4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1A6B3C');
        $sheet->getStyle('A4:J4')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        $row = 5;
        foreach ($tickets as $ticket) {
            $sheet->setCellValue("A{$row}", $ticket->ticket_number);
            $sheet->setCellValue("B{$row}", $ticket->category);
            $sheet->setCellValue("C{$row}", $ticket->subcategory ?? '—');
            $sheet->setCellValue("D{$row}", $ticket->creator->name ?? '—');
            $sheet->setCellValue("E{$row}", $ticket->assigneeLabel());
            $sheet->setCellValue("F{$row}", ucfirst($ticket->priority));
            $sheet->setCellValue("G{$row}", Ticket::statusLabel($ticket->status));
            $sheet->setCellValue("H{$row}", $ticket->created_at->format('M j, Y g:i A'));
            $sheet->setCellValue("I{$row}", $ticket->resolved_at?->format('M j, Y g:i A') ?? '—');
            $sheet->setCellValue("J{$row}", $ticket->closed_at?->format('M j, Y g:i A') ?? '—');
            $row++;
        }

        $lastRow = $row - 1;

        if ($lastRow >= 5) {
            $sheet->getStyle("A4:J{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('E5E7EB');

            for ($i = 5; $i <= $lastRow; $i++) {
                if ($i % 2 === 0) {
                    $sheet->getStyle("A{$i}:J{$i}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F9FAFB');
                }
            }
        }

        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'] as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->freezePane('A5');

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'tickets-report-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function create()
{
    $colleagues = ColleagueDirectory::for(auth()->user());

    return view('tickets.create', compact('colleagues'));
}

    public function store(StoreTicketRequest $request)
    {
        $data = $request->validated();

        // Tickets are for fixing problems, not for scheduling meetings. If this reads like a request to set up
        // a Zoom (or similar) meeting, send the person back with a notice pointing to the meeting calendar —
        // unless they confirmed it is a real technical problem. (The ticket form shows the same notice live
        // while typing; this is the safety net.)
        if (! $request->boolean('confirm_not_meeting')
            && \App\Models\Meeting::looksLikeMeetingRequest(($data['category'] ?? '').' '.($data['description'] ?? ''))) {
            return back()->withInput()->with('meeting_notice', true);
        }

        $data['user_id'] = $request->user()->id;

        // There's no separate title field anymore — the category the requester
        // picked ("Printer", "Password / Account", etc.) doubles as the ticket
        // title everywhere else in the app (lists, chat, notifications).
        $data['title'] = $data['category'];

        // Several files can be attached. Each is stored once and listed in ticket_attachments;
        // the first also fills the old single-file columns so the paperclip in the ticket list keeps working.
        unset($data['attachments']);
        $storedFiles = [];
        foreach ((array) $request->file('attachments', []) as $file) {
            $storedFiles[] = [
                'path' => $file->store('ticket-attachments', 'public'),
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ];
        }
        if ($storedFiles) {
            $data['attachment_path'] = $storedFiles[0]['path'];
            $data['attachment_name'] = $storedFiles[0]['original_name'];
        }

        // VIP accounts (owner, CEO, president, etc.) always get bumped to critical,
        // regardless of what was selected in the form.
        $wasAutoEscalated = false;
        if ($request->user()->is_vip && $data['priority'] !== 'critical') {
            $data['priority'] = 'critical';
            $wasAutoEscalated = true;
        }

        $ticket = Ticket::create($data);

        if ($storedFiles) {
            $ticket->attachments()->createMany($storedFiles);
        }

        ActivityLog::record(
            'ticket_created',
            $wasAutoEscalated
                ? "Submitted ticket {$ticket->ticket_number}: {$ticket->title} (auto-escalated to Critical — VIP account)"
                : "Submitted ticket {$ticket->ticket_number}: {$ticket->title}",
            ['ticket_id' => $ticket->id, 'auto_escalated' => $wasAutoEscalated]
        );

        // "We received it" to the requester, and a new-ticket alert to the IT team.
        Notifier::ticketCreated($ticket);

        return redirect()->route('tickets.confirmation', $ticket);
    }

    /**
     * A professional "receipt" shown right after submission — the ticket
     * number, what was submitted, and where to go next. Only the requester
     * (or an admin) can view it.
     */
    public function confirmation(Ticket $ticket)
    {
        abort_unless(
            $ticket->user_id === auth()->id() || auth()->user()->isAdmin(),
            403
        );

        return view('tickets.confirmation', compact('ticket'));
    }

    /**
     * The other side of a ticket's 1:1 chat: the creator if you're IT/admin,
     * or the assigned IT staffer if you're the creator. Used to compute
     * "Seen" read receipts.
     */
    private function otherPartyId(Ticket $ticket, int $currentUserId): ?int
    {
        return $ticket->user_id === $currentUserId
            ? $ticket->assigned_to
            : $ticket->user_id;
    }

    public function show(Ticket $ticket)
    {
        $ticket->load('comments.author', 'comments.attachments', 'creator', 'assignee', 'meeting.space', 'meeting.host');

        $currentUserId = auth()->id();
        TicketRead::markRead($ticket->id, $currentUserId);

        $otherPartyId = $this->otherPartyId($ticket, $currentUserId);
        $otherPartyLastReadAt = $otherPartyId
            ? optional(TicketRead::where('ticket_id', $ticket->id)->where('user_id', $otherPartyId)->first())->last_read_at
            : null;

        return view('tickets.show', compact('ticket', 'otherPartyLastReadAt'));
    }

    /**
     * Separation of duties: an IT member who asked for a supply item can't be the one who accepts, is assigned, or
     * resolves that same ticket (resolving takes the stock out). Another IT member or an admin does it.
     */
    private function ownSupplyRequest(Ticket $ticket, \App\Models\User $acting): bool
    {
        return $ticket->category === StoreTicketRequest::SUPPLY_CATEGORY
            && $ticket->user_id === $acting->id
            && ! $acting->isAdmin();
    }

    private function ownSupplyMessage()
    {
        return back()->with('error', 'You requested this item yourself, so another IT member (or an admin) has to hand it over. This keeps every item that leaves stock accounted for.');
    }

    public function accept(Request $request, Ticket $ticket)
    {
        abort_unless($request->user()->isItSupport() || $request->user()->isAdmin(), 403);

        if ($this->ownSupplyRequest($ticket, $request->user())) {
            return $this->ownSupplyMessage();
        }

        // The requester may have withdrawn it while this page was open.
        if ($ticket->isFinished()) {
            return back()->with('error', $ticket->isCancelled()
                ? 'This ticket was cancelled by the requester, so it can no longer be accepted.'
                : 'This ticket is closed and can no longer be accepted.');
        }

        $ticket->update([
            'assigned_to' => $request->user()->id,
            'status' => 'in_progress',
        ]);

        ActivityLog::record(
            'ticket_accepted',
            "Accepted ticket {$ticket->ticket_number}: {$ticket->title}",
            ['ticket_id' => $ticket->id]
        );

        Notifier::send($ticket->creator, new TicketAcceptedNotification($ticket, $request->user()));

        return back()->with('status', 'Ticket accepted.');
    }

    /**
     * Assign a ticket to a specific IT support agent, rather than waiting
     * for someone to self-accept it from the queue.
     *
     * Admins can route any ticket to anyone. IT Support agents can do this
     * too, but only to redistribute work that's genuinely theirs to move:
     * an unclaimed ticket, or one already assigned to them. Handing off a
     * ticket that belongs to a *different* agent still needs an admin, so
     * ownership can't be taken from someone without them knowing.
     */
    public function assign(Request $request, Ticket $ticket)
    {
        $user = $request->user();
        abort_unless($user->isItSupport() || $user->isAdmin(), 403);

        if ($ticket->isFinished()) {
            return back()->with('error', 'This ticket is '.($ticket->isCancelled() ? 'cancelled' : 'closed').' and can no longer be reassigned.');
        }

        if (! $user->isAdmin() && $ticket->assigned_to && $ticket->assigned_to !== $user->id) {
            abort(403, 'Only an admin can reassign a ticket that already belongs to another agent.');
        }

        $validated = $request->validate([
            'assigned_to' => 'required|exists:users,id',
        ], [
            'assigned_to.required' => 'Please choose an IT Support agent to assign this to.',
        ]);

        $agent = User::where('id', $validated['assigned_to'])->where('role', 'it_support')->firstOrFail();

        if ($this->ownSupplyRequest($ticket, $agent)) {
            return back()->with('error', 'That agent requested this item, so someone else has to handle it.');
        }

        $ticket->update([
            'assigned_to' => $agent->id,
            'status' => $ticket->status === 'open' ? 'in_progress' : $ticket->status,
        ]);

        ActivityLog::record(
            'ticket_assigned',
            "Assigned ticket {$ticket->ticket_number} to {$agent->name}",
            ['ticket_id' => $ticket->id, 'assigned_to' => $agent->id]
        );

        // Emails go out after the page is sent, and a delivery problem never turns a
        // successful assignment into an error (see App\Support\Notifier).
        Notifier::send($agent, new TicketAssignedNotification($ticket, $user));
        Notifier::send($ticket->creator, new TicketAcceptedNotification($ticket, $agent));

        return back()->with('status', "Assigned to {$agent->name}.");
    }

    /**
     * Real-time refresh for the ticket page. The browser polls this every few
     * seconds with the fingerprint of each region it is showing; we only send
     * back HTML for the regions that actually changed (status, approval,
     * assignment, solution, comment box), so it stays cheap.
     *
     * GET /tickets/{ticket}/live?h[ticket]=...&h[hint]=...&h[composer]=...
     */
    public function live(Request $request, Ticket $ticket)
    {
        $user = $request->user();

        abort_unless(
            $user->isAdmin() || $user->isItSupport() || $ticket->user_id === $user->id,
            403
        );

        $ticket->load(['creator', 'assignee']);

        $known = (array) $request->query('h', []);

        $regions = [
            'ticket' => [$ticket->liveHash(), 'tickets.partials.live-ticket'],
            'hint' => [$ticket->threadHash(), 'tickets.partials.live-hint'],
            'composer' => [$ticket->threadHash(), 'tickets.partials.live-composer'],
        ];

        $changed = [];
        foreach ($regions as $name => [$hash, $view]) {
            if (($known[$name] ?? null) !== $hash) {
                $changed[$name] = [
                    'hash' => $hash,
                    'html' => view($view, ['ticket' => $ticket])->render(),
                ];
            }
        }

        return response()->json(['regions' => $changed])->header('Cache-Control', 'no-store');
    }

    /**
     * The requester confirms that a Resolved ticket is really fixed. This is
     * the gate IT Support needs before they're allowed to close the ticket.
     */
    public function approve(Request $request, Ticket $ticket)
    {
        // Only the person who raised the ticket can approve its resolution.
        abort_unless($ticket->user_id === $request->user()->id, 403);

        if ($ticket->isClosed()) {
            return back()->with('error', 'This ticket is already closed.');
        }

        if ($ticket->status !== 'resolved') {
            return back()->with('error', 'IT Support has not marked this ticket as resolved yet.');
        }

        if ($ticket->isApproved()) {
            return back()->with('status', 'You already approved this resolution.');
        }

        $ticket->update(['approved_at' => now()]);

        ActivityLog::record(
            'ticket_approved',
            "Approved the resolution of ticket {$ticket->ticket_number}: {$ticket->title}",
            ['ticket_id' => $ticket->id]
        );

        Notifier::send($ticket->assignee, new TicketApprovedNotification($ticket, $request->user()));

        return back()->with('status', 'Thanks! IT Support can now close this ticket.');
    }

    /** Human label for a ticket status. */
    private function statusLabel(string $status): string
    {
        return Ticket::statusLabel($status);
    }

    /**
     * Human label for a priority value — matches the P1–P4 wording used on
     * the ticket form and badges.
     */
    private function priorityLabel(string $priority): string
    {
        return [
            'critical' => 'P1 · Critical',
            'high' => 'P2 · High',
            'medium' => 'P3 · Medium',
            'low' => 'P4 · Low',
        ][$priority] ?? ucfirst($priority);
    }

    /**
     * Correction form for IT Support / Admin — fixes a category, priority or
     * status that was picked by mistake. Closing and assignment keep their own
     * controls on the ticket page (they have workflow rules of their own).
     */
    public function edit(Request $request, Ticket $ticket)
    {
        abort_unless($request->user()->isItSupport() || $request->user()->isAdmin(), 403);

        if ($ticket->isFinished()) {
            return redirect()->route('tickets.show', $ticket)
                ->with('error', 'This ticket is '.($ticket->isCancelled() ? 'cancelled' : 'closed').' and can no longer be edited.');
        }

        $ticket->load('creator', 'assignee');

        return view('tickets.edit', [
            'ticket' => $ticket,
            'categories' => StoreTicketRequest::CATEGORIES,
        ]);
    }

    public function update(Request $request, Ticket $ticket)
    {
        abort_unless($request->user()->isItSupport() || $request->user()->isAdmin(), 403);

        // Enforced here as well as in the UI so a stale page can't edit a closed ticket.
        if ($ticket->isFinished()) {
            return redirect()->route('tickets.show', $ticket)
                ->with('error', 'This ticket is '.($ticket->isCancelled() ? 'cancelled' : 'closed').' and can no longer be edited.');
        }

        $data = $request->validate([
            'category' => 'required|in:'.implode(',', StoreTicketRequest::CATEGORIES),
            'priority' => 'required|in:low,medium,high,critical',
            // Closing needs a solution, so it stays on the ticket page's status form.
            'status' => 'nullable|in:open,in_progress,pending,pending_backend,pending_vendor,resolved',
            // Optional note on why it was corrected — shown in the ticket thread.
            'reason' => 'nullable|string|max:500',
        ], [
            'reason.max' => 'The reason is too long — please keep it under 500 characters.',
        ]);

        $reason = trim((string) ($data['reason'] ?? ''));

        // Editing is a correction tool, so it works whether or not the ticket has been
        // accepted yet. (The status form on the ticket page still needs an assigned agent.)
        $newStatus = $data['status'] ?? $ticket->status;

        // VIP requesters are always Critical (same rule as when the ticket is submitted).
        if ($ticket->creator?->is_vip) {
            $data['priority'] = 'critical';
        }

        $changes = [];
        if ($data['category'] !== $ticket->category) {
            $changes['Category'] = [$ticket->category, $data['category']];
        }
        if ($data['priority'] !== $ticket->priority) {
            $changes['Priority'] = [$this->priorityLabel($ticket->priority), $this->priorityLabel($data['priority'])];
        }

        $statusChanged = $newStatus !== $ticket->status;
        if ($statusChanged) {
            $changes['Status'] = [$this->statusLabel($ticket->status), $this->statusLabel($newStatus)];
        }

        if (empty($changes)) {
            return redirect()->route('tickets.show', $ticket)->with('status', 'No changes were made.');
        }

        $oldStatus = $ticket->status;

        $updates = [
            'category' => $data['category'],
            'priority' => $data['priority'],
            // The category doubles as the ticket title everywhere (see store()).
            'title' => $data['category'],
        ];

        // A sub-category belonged to the old category, so it no longer applies.
        if (isset($changes['Category']) && $ticket->subcategory) {
            $updates['subcategory'] = null;
        }

        if ($statusChanged) {
            $updates['status'] = $newStatus;

            // Same bookkeeping as the status form on the ticket page.
            if ($newStatus === 'resolved') {
                $updates['resolved_at'] = now();
            } elseif (in_array($newStatus, ['open', 'in_progress'])) {
                $updates['resolved_at'] = null;
            }
            if ($newStatus !== 'resolved') {
                $updates['approved_at'] = null;
            }

            $updates += $this->vendorTimestamps($ticket, $oldStatus, $newStatus);
            $updates += $ticket->clockUpdates($oldStatus, $newStatus);
            $updates += $this->syncAssetRepair($ticket, $oldStatus, $newStatus)[0];
        }

        $ticket->update($updates);

        $editor = $request->user();

        ActivityLog::record(
            'ticket_updated',
            "Edited ticket {$ticket->ticket_number}: ".collect($changes)
                ->map(fn ($pair, $field) => "{$field} {$pair[0]} → {$pair[1]}")
                ->implode(', ').($reason !== '' ? " (Reason: {$reason})" : ''),
            ['ticket_id' => $ticket->id, 'changes' => $changes, 'reason' => $reason ?: null]
        );

        // Leave a visible note in the ticket thread so the requester can see what
        // was corrected and why (only when the editor gave a reason).
        if ($reason !== '') {
            $summary = collect($changes)
                ->map(fn ($pair, $field) => "{$field}: {$pair[0]} → {$pair[1]}")
                ->implode("\n");

            $ticket->comments()->create([
                'user_id' => $editor->id,
                'body' => "Ticket details updated\n{$summary}\nReason: {$reason}",
            ]);
        }

        // Let the requester and the assigned agent know, without pinging the editor.
        Notifier::send(
            collect([$ticket->creator, $ticket->assignee])->filter()->reject(fn ($user) => $user->id === $editor->id),
            new TicketUpdatedNotification($ticket, $changes, $editor->name, $reason ?: null)
        );

        return redirect()->route('tickets.show', $ticket)->with('status', 'Ticket details updated.');
    }

    /**
     * Cancel a ticket nobody has accepted yet. Allowed for the requester, and
     * for IT Support / Admin (e.g. duplicates or requests raised in error).
     * Once an agent has accepted it the work is under way, so the requester
     * has to talk to IT through the ticket instead.
     */
    public function cancel(Request $request, Ticket $ticket)
    {
        $user = $request->user();

        abort_unless(
            $ticket->user_id === $user->id || $user->isItSupport() || $user->isAdmin(),
            403
        );

        $data = $request->validate([
            'reason' => 'nullable|string|max:500',
        ], [
            'reason.max' => 'The reason is too long — please keep it under 500 characters.',
        ]);

        $reason = trim((string) ($data['reason'] ?? ''));

        // One conditional UPDATE, so if IT accepts the ticket at the same moment
        // only one of the two wins — an accepted ticket can never be cancelled.
        $cancelled = Ticket::whereKey($ticket->id)
            ->where('status', 'open')
            ->whereNull('assigned_to')
            ->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason !== '' ? $reason : null,
            ]);

        if (! $cancelled) {
            $ticket->refresh();

            return redirect()->route('tickets.show', $ticket)->with('error', match (true) {
                $ticket->isCancelled() => 'This ticket has already been cancelled.',
                $ticket->isFinished() => 'This ticket is closed and can no longer be cancelled.',
                default => 'IT Support has already accepted this ticket, so it can no longer be cancelled. Please use the chat on this ticket to talk to them.',
            });
        }

        $ticket->refresh();

        // A "Meeting Request" ticket takes its meeting with it (frees the Zoom / room slot).
        \App\Support\MeetingTicketSync::ticketCancelled($ticket, $user, $reason !== '' ? $reason : null);

        ActivityLog::record(
            'ticket_cancelled',
            "Cancelled ticket {$ticket->ticket_number}".($reason !== '' ? " (Reason: {$reason})" : ''),
            ['ticket_id' => $ticket->id, 'reason' => $reason ?: null]
        );

        // Leave a note in the thread so the history explains what happened.
        $ticket->comments()->create([
            'user_id' => $user->id,
            'body' => 'Ticket cancelled'.($reason !== '' ? "\nReason: {$reason}" : ''),
        ]);

        // Only tell the requester when somebody else cancelled it for them.
        if ($ticket->user_id !== $user->id) {
            Notifier::send($ticket->creator, new TicketCancelledNotification($ticket, $user->name, $reason ?: null));
        }

        return redirect()->route('tickets.show', $ticket)
            ->with('status', "Ticket {$ticket->ticket_number} has been cancelled.");
    }

    /**
     * When did the ticket go to a vendor, and when did it come back? Stamped automatically whenever the
     * status moves into or out of Awaiting Vendor, however it was changed.
     */
    private function vendorTimestamps(Ticket $ticket, string $oldStatus, string $newStatus): array
    {
        if ($newStatus === 'pending_vendor' && $oldStatus !== 'pending_vendor') {
            return ['vendor_sent_at' => now(), 'vendor_returned_at' => null];
        }

        if ($oldStatus === 'pending_vendor' && $newStatus !== 'pending_vendor' && ! $ticket->vendor_returned_at) {
            return ['vendor_returned_at' => now()];
        }

        return [];
    }

    /**
     * Keeps the device's status in step with the ticket:
     *  - the ticket moves INTO Awaiting Vendor with a device chosen  -> the device becomes "In Repair";
     *  - the ticket moves OUT of Awaiting Vendor (vendor returned, resolved, back In Progress…),
     *    or IT picks a different device                              -> the old device is "Active" again.
     * The system only puts back a device it put In Repair itself (asset_marked_repair), and never touches
     * one that is Pending Disposal, so a manual decision by IT is never overwritten.
     *
     * @param  bool  $explicit  true when the form sent a device choice (null then means "no device")
     * @return array{0: array, 1: string}  [ticket column changes to merge into the update, a note for the flash message]
     */
    private function syncAssetRepair(Ticket $ticket, string $oldStatus, string $newStatus, ?int $chosenAssetId = null, bool $explicit = false): array
    {
        $updates = [];
        $note = '';

        $entering = $newStatus === 'pending_vendor';
        $leaving = $oldStatus === 'pending_vendor' && ! $entering;
        $target = $explicit ? $chosenAssetId : $ticket->asset_id;
        $switching = $entering && $explicit && $target !== $ticket->asset_id;

        // 1) Give the old device back.
        if (($leaving || $switching) && $ticket->asset_marked_repair && $ticket->asset_id) {
            $old = Asset::find($ticket->asset_id);

            if ($old && $old->status === 'in_repair') {
                $old->update(['status' => 'active']);
                ActivityLog::record(
                    'asset_status_changed',
                    "Device {$old->asset_tag} is back in service (ticket {$ticket->ticket_number} is no longer with the vendor)",
                    ['asset_id' => $old->id, 'ticket_id' => $ticket->id, 'from' => 'in_repair', 'to' => 'active']
                );
                $note = " {$old->asset_tag} is Active again.";
            }

            $updates['asset_marked_repair'] = false;
        }

        // 2) Put the chosen device In Repair.
        if ($entering) {
            if ($explicit) {
                $updates['asset_id'] = $target;
            }

            $asset = $target ? Asset::find($target) : null;

            if ($asset && $asset->status === 'active') {
                $asset->update(['status' => 'in_repair']);
                $updates['asset_marked_repair'] = true;
                ActivityLog::record(
                    'asset_status_changed',
                    "Device {$asset->asset_tag} set to In Repair (ticket {$ticket->ticket_number} is with the vendor)",
                    ['asset_id' => $asset->id, 'ticket_id' => $ticket->id, 'from' => 'active', 'to' => 'in_repair']
                );
                $note = " {$asset->asset_tag} is now marked In Repair.";
            }
        }

        return [$updates, $note];
    }

    /** "The vendor sent it back": one click moves the ticket to In Progress and records the return date. */
    public function vendorReturned(Request $request, Ticket $ticket)
    {
        abort_unless($request->user()->isItSupport() || $request->user()->isAdmin(), 403);

        if ($ticket->status !== 'pending_vendor') {
            return back()->with('error', 'This ticket is not awaiting a vendor.');
        }

        [$assetUpdates, $assetNote] = $this->syncAssetRepair($ticket, 'pending_vendor', 'in_progress');

        $ticket->update([
            'status' => 'in_progress',
            'vendor_returned_at' => now(),
            'resolved_at' => null,
            'approved_at' => null,
        ] + $ticket->clockUpdates('pending_vendor', 'in_progress') + $assetUpdates);

        ActivityLog::record(
            'ticket_status_updated',
            "Vendor returned ticket {$ticket->ticket_number}".($ticket->vendor_name ? " ({$ticket->vendor_name})" : '').' — moved back to In Progress',
            ['ticket_id' => $ticket->id, 'from' => 'pending_vendor', 'to' => 'in_progress']
        );

        Notifier::send($ticket->creator, new TicketStatusUpdatedNotification($ticket, 'pending_vendor', 'in_progress'));

        return back()->with('status', 'Marked as returned by the vendor — the ticket is back In Progress.'.$assetNote);
    }

    public function updateStatus(Request $request, Ticket $ticket)
    {
        abort_unless($request->user()->isItSupport() || $request->user()->isAdmin(), 403);

        if ($this->ownSupplyRequest($ticket, $request->user())) {
            return $this->ownSupplyMessage();
        }

        if (is_null($ticket->assigned_to)) {
            return back()->with('error', 'This ticket must be assigned to an IT agent before its status can be changed.');
        }

        // Closed is terminal — once here, nothing about status, assignment,
        // or the solution can change. Enforced here too (not just hidden in
        // the UI) so a stale page or a crafted request can't reopen it.
        if ($ticket->isFinished()) {
            return back()->with('error', 'This ticket is '.($ticket->isCancelled() ? 'cancelled' : 'closed').' and can no longer be updated.');
        }

        // A ticket can only be closed once IT has marked it Resolved.
        // Enforced server-side so it can't be skipped by a stale page or a
        // crafted request. (Confirming the fix with the requester now
        // happens off-platform — a call or message from IT before closing.)
        if ($request->input('status') === 'closed' && ! $ticket->canBeClosed()) {
            return back()->with('error', 'Mark this ticket as Resolved before it can be closed.');
        }

        $request->validate([
            'status' => 'required|in:open,in_progress,pending,pending_backend,pending_vendor,resolved,closed',
            'solution' => ['required_if:status,closed', 'nullable', 'string', 'max:5000'],
            // Awaiting Vendor (stored as pending_vendor) = waiting on a supplier / service provider (e.g. a device under warranty).
            'vendor_name' => ['required_if:status,pending_vendor', 'nullable', 'string', 'max:120'],
            'vendor_reference' => ['nullable', 'string', 'max:80'],
            'vendor_expected_at' => ['nullable', 'date'],
            // The device being repaired, so it can be marked In Repair automatically.
            'asset_id' => ['nullable', 'integer', 'exists:assets,id'],
        ], [
            'solution.required_if' => 'Describe how this was resolved before closing the ticket.',
            'vendor_name.required_if' => 'Tell us which vendor or supplier the ticket is with.',
            'vendor_expected_at.date' => 'Enter the expected date as a valid date.',
        ]);

        $oldStatus = $ticket->status;

        $updates = ['status' => $request->status];

        // Stamp resolved_at the moment a ticket first becomes resolved; clear it
        // if it gets reopened later so the "solved" date always reflects reality.
        if ($request->status === 'resolved' && $oldStatus !== 'resolved') {
            $updates['resolved_at'] = now();
        } elseif (in_array($request->status, ['open', 'in_progress'])) {
            $updates['resolved_at'] = null;
        }

        // Approval only means something for the resolution being approved. If
        // the ticket is reopened (or moved anywhere other than resolved/closed),
        // the requester has to approve again next time it's resolved.
        if (! in_array($request->status, ['resolved', 'closed'])) {
            $updates['approved_at'] = null;
        }

        // Record who has it. The details stay on the ticket afterwards as history.
        if ($request->status === 'pending_vendor') {
            $updates['vendor_name'] = trim((string) $request->vendor_name);
            $updates['vendor_reference'] = filled($request->vendor_reference) ? trim((string) $request->vendor_reference) : null;
            $updates['vendor_expected_at'] = $request->vendor_expected_at ?: null;
        }
        $updates += $this->vendorTimestamps($ticket, $oldStatus, $request->status);
        // Stop / restart the resolution clock when moving into or out of a pending status.
        $updates += $ticket->clockUpdates($oldStatus, $request->status);
        [$assetUpdates, $assetNote] = $this->syncAssetRepair(
            $ticket, $oldStatus, $request->status,
            $request->filled('asset_id') ? (int) $request->asset_id : null,
            $request->has('asset_id') && $request->status === 'pending_vendor'
        );
        $updates += $assetUpdates;

        if ($request->status === 'closed') {
            $updates['solution'] = $request->solution;
            $updates['closed_at'] = now();
            // Closing implies the issue was solved, even if it skipped the
            // "resolved" step — keep resolved_at consistent either way.
            $updates['resolved_at'] = $ticket->resolved_at ?? now();
        }

        $ticket->update($updates);

        ActivityLog::record(
            'ticket_status_updated',
            "Changed ticket {$ticket->ticket_number} status from {$oldStatus} to {$request->status}",
            ['ticket_id' => $ticket->id, 'from' => $oldStatus, 'to' => $request->status]
        );

        if ($oldStatus !== $request->status) {
            Notifier::send($ticket->creator, new TicketStatusUpdatedNotification($ticket, $oldStatus, $request->status));
        }

        return back()->with('status', 'Ticket status updated.'.$assetNote);
    }

    /**
     * Lightweight polling endpoint used by the IT support dashboard / nav bell
     * to check for newly created, unassigned tickets in near real-time.
     *
     * GET /tickets/queue/poll?since_id=123
     */
    public function pollQueue(Request $request)
    {
        abort_unless($request->user()->isItSupport() || $request->user()->isAdmin(), 403);

        $sinceId = (int) $request->query('since_id', 0);

        $newTickets = Ticket::with('creator')
            ->where('status', 'open')
            ->whereNull('assigned_to')
            ->where('id', '>', $sinceId)
            ->orderBy('id')
            ->get()
            ->map(fn (Ticket $ticket) => [
                'id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'title' => $ticket->title,
                'department' => $ticket->department,
                'category' => $ticket->category,
                'subcategory' => $ticket->subcategory,
                'priority' => $ticket->priority,
                'requester' => $ticket->creator->name,
                'requester_is_vip' => (bool) $ticket->creator->is_vip,
                'url' => route('tickets.show', $ticket),
                'created_at' => $ticket->created_at->diffForHumans(),
            ]);

        $unassignedCount = Ticket::where('status', 'open')->whereNull('assigned_to')->count();
        $latestId = Ticket::max('id') ?? $sinceId;

        return response()->json([
            'tickets' => $newTickets,
            'unassigned_count' => $unassignedCount,
            'latest_id' => $latestId,
        ]);
    }

    /**
     * Chat inbox — one thread per ticket, scoped to the same tickets each role
     * already sees on /tickets, ordered by most recent activity so active
     * conversations float to the top.
     */
    /**
     * The other side of a ticket's chat, and the pieces needed to render one
     * row of the Chat inbox: who it's with, the latest message, and whether
     * the current user has already seen that latest message.
     */
    private function chatThreadSummary(Ticket $ticket, $user, ?\Illuminate\Support\Carbon $lastReadAt): array
    {
        $isStaff = $user->isStaff();
        $otherParty = $isStaff ? $ticket->assignee : $ticket->creator;
        $lastMessage = $ticket->comments->first();

        // Unread = the other party's latest message hasn't been seen yet.
        // A thread I sent the last message in is never "unread" for me.
        $unread = $lastMessage
            && $lastMessage->user_id !== $user->id
            && (! $lastReadAt || $lastMessage->created_at->gt($lastReadAt));

        $activityAt = $lastMessage->created_at ?? $ticket->created_at;

        return [
            'ticket_id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'url' => route('tickets.show', $ticket).'#chat',
            'other_party_name' => $isStaff ? ($ticket->assignee->name ?? 'IT Support (unassigned)') : $ticket->creator->name,
            'other_party_initials' => $otherParty
                ? strtoupper(collect(explode(' ', $otherParty->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode(''))
                : null,
            'show_vip_badge' => ! $isStaff && $ticket->creator->is_vip,
            'title' => $ticket->title,
            'status' => $ticket->status,
            'has_messages' => (bool) $lastMessage,
            'last_message_author' => $lastMessage?->author->name,
            'last_message_body' => $lastMessage
                ? (trim((string) $lastMessage->body) !== '' ? \Illuminate\Support\Str::limit($lastMessage->body, 80) : $lastMessage->imageSummary())
                : null,
            'last_activity_at' => $activityAt->toIso8601String(),
            'last_activity_human' => $activityAt->diffForHumans(),
            'unread' => $unread,
        ];
    }

    /** Same ticket scoping chatIndex/chatPoll both need, kept in one place. */
    private function chatTicketsQuery($user)
    {
        if ($user->isStaff()) {
            return Ticket::where('user_id', $user->id)->with(['comments.author', 'comments.attachments', 'assignee']);
        } elseif ($user->isItSupport()) {
            // Same rule as their Tickets page: only tickets *specifically*
            // assigned to this agent — not the whole company's open queue.
            // If David has accepted 3, only those 3 show here for him.
            return Ticket::where('assigned_to', $user->id)->with(['comments.author', 'comments.attachments', 'creator']);
        }

        return Ticket::with(['comments.author', 'comments.attachments', 'creator', 'assignee']); // admin
    }

    /** @return array<int, array> */
    private function buildChatThreads($tickets, $user): array
    {
        $lastReads = TicketRead::where('user_id', $user->id)
            ->whereIn('ticket_id', $tickets->pluck('id'))
            ->pluck('last_read_at', 'ticket_id');

        return $tickets
            ->sortByDesc(fn (Ticket $ticket) => optional($ticket->comments->first())->created_at ?? $ticket->created_at)
            ->values()
            ->map(fn (Ticket $ticket) => $this->chatThreadSummary($ticket, $user, $lastReads->get($ticket->id)))
            ->all();
    }

    public function chatIndex(Request $request)
    {
        $user = $request->user();
        $tickets = $this->chatTicketsQuery($user)->get();
        $threads = $this->buildChatThreads($tickets, $user);

        return view('chat.index', compact('threads'));
    }

    /**
     * Polled every few seconds by the Chat inbox so new messages and
     * read/unread state show up without a page refresh.
     */
    public function chatPoll(Request $request)
    {
        $user = $request->user();
        $tickets = $this->chatTicketsQuery($user)->get();

        return response()->json(['threads' => $this->buildChatThreads($tickets, $user)]);
    }

    public function comment(Request $request, Ticket $ticket)
    {
        abort_if($ticket->isFinished(), 403, 'This ticket is '.($ticket->isCancelled() ? 'cancelled' : 'closed').' — the conversation can no longer be replied to.');

        $user = $request->user();
        if (($user->isItSupport() || $user->isAdmin()) && is_null($ticket->assigned_to)) {
            $message = 'This ticket must be assigned before IT can comment on it. Accept it first.';

            if ($request->wantsJson()) {
                return response()->json(['message' => $message], 403);
            }

            return back()->with('error', $message);
        }

        // When the pictures are bigger than the server accepts in one request, PHP throws the whole form away
        // (no text, no files). Say that plainly instead of "type a message".
        if ($request->all() === [] && ! $request->hasFile('images') && (int) $request->server('CONTENT_LENGTH') > 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'images' => 'The images were too large for this server to receive. Try fewer or smaller images.',
            ]);
        }

        // A comment needs words, pictures, or both. Pictures are screenshots / photos only (no SVG, no
        // documents), at most 4 of up to 10 MB each, so nobody can sneak a script in as an "image".
        $request->validate([
            'body' => 'nullable|string|max:2000',
            'images' => 'nullable|array|max:4',
            'images.*' => 'image|mimes:jpg,jpeg,png,gif,webp|max:10240',
        ], [
            'body.max' => 'Message is too long — please keep it under 2,000 characters.',
            'images.max' => 'You can send up to 4 images at a time.',
            'images.*.image' => 'Only pictures can be attached here (JPG, PNG, GIF or WebP).',
            'images.*.mimes' => 'Only JPG, PNG, GIF or WebP pictures can be attached here.',
            'images.*.max' => 'Each image must be 10 MB or smaller.',
            'images.*.uploaded' => 'An image could not be uploaded — it may be larger than this server allows. Try a smaller one.',
        ]);

        $body = trim((string) $request->input('body', ''));
        $files = array_values(array_filter((array) $request->file('images', [])));

        if ($body === '' && $files === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'body' => 'Please type a message or attach an image before sending.',
            ]);
        }

        $comment = $ticket->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $body,
        ]);

        foreach ($files as $file) {
            $comment->attachments()->create([
                'path' => $file->store('comment-attachments', 'public'),
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
        }

        $comment->load('author', 'attachments');

        // Email the other side (combined if it is a quick back-and-forth).
        Notifier::commentPosted($ticket, $comment, $user);

        ActivityLog::record(
            'ticket_comment_added',
            "Commented on ticket {$ticket->ticket_number}: {$ticket->title}".(count($files) > 0 ? ' (with '.count($files).(count($files) === 1 ? ' image)' : ' images)') : ''),
            ['ticket_id' => $ticket->id]
        );

        if ($request->wantsJson()) {
            return response()->json([
                'comment' => [
                    'id' => $comment->id,
                    'body' => $comment->body,
                    'images' => $comment->imageList(),
                    'author_name' => $comment->author->name,
                    'author_avatar' => $comment->author->avatar_url,
                    'author_id' => $comment->user_id,
                    'is_mine' => true,
                    'created_at_human' => $comment->created_at->diffForHumans(),
                    'created_at' => $comment->created_at->toIso8601String(),
                ],
            ]);
        }

        return back()->with('status', 'Comment added.');
    }

    /**
     * Lightweight polling endpoint for the ticket chat thread — the browser
     * asks every few seconds for anything newer than the last message it has,
     * giving a near real-time feel without needing WebSockets/queue workers.
     *
     * GET /tickets/{ticket}/chat/poll?since_id=123
     */
    public function pollChat(Request $request, Ticket $ticket)
    {
        $user = $request->user();

        abort_unless(
            $user->isAdmin()
                || $ticket->user_id === $user->id
                || $ticket->assigned_to === $user->id
                || ($user->isItSupport() && $ticket->status === 'open'),
            403
        );

        $sinceId = (int) $request->query('since_id', 0);

        // Polling means the user is actively looking at this thread right now.
        TicketRead::markRead($ticket->id, $user->id);

        $otherPartyId = $this->otherPartyId($ticket, $user->id);
        $otherPartyLastReadAt = $otherPartyId
            ? optional(TicketRead::where('ticket_id', $ticket->id)->where('user_id', $otherPartyId)->first())->last_read_at
            : null;

        $messages = $ticket->comments()
            ->with('author', 'attachments')
            ->where('id', '>', $sinceId)
            ->orderBy('id')
            ->get()
            ->map(fn ($comment) => [
                'id' => $comment->id,
                'body' => $comment->body,
                'images' => $comment->imageList(),
                'author_name' => $comment->author->name,
                    'author_avatar' => $comment->author->avatar_url,
                'author_id' => $comment->user_id,
                'is_mine' => $comment->user_id === $user->id,
                'is_it' => $comment->author->role !== 'staff',
                'created_at_human' => $comment->created_at->diffForHumans(),
                'created_at' => $comment->created_at->toIso8601String(),
            ]);

        return response()->json([
            'messages' => $messages,
            'latest_id' => $ticket->comments()->max('id') ?? $sinceId,
            'other_party_last_read_at' => $otherPartyLastReadAt?->toIso8601String(),
        ]);
    }
}
