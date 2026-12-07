<?php

use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Admin\AssetController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\MeetingSettingController;
use App\Http\Controllers\Admin\MeetingSpaceController;
use App\Http\Controllers\Admin\PositionController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserEmailController;
use App\Http\Controllers\EmailConfirmationController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ItPolicyController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SupportChatController;
use App\Http\Controllers\TicketController;
use App\Models\ActivityLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

// Makes the system installable on phones and laptops (Add to Home Screen / Install app).
// Built here, not as a static file, so the URLs are always right for wherever the site is hosted.
Route::get('/manifest.webmanifest', function () {
    $icon = fn (string $file, string $size, string $purpose = 'any') => [
        'src' => asset('icons/'.$file), 'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose,
    ];

    return response()->json([
        'id' => url('/'),
        'name' => 'IT Service Management System',
        'short_name' => 'ITSM',
        'description' => 'Submit and track IT tickets, assets and supplies.',
        'start_url' => url('/'),
        'scope' => url('/').'/',
        'display' => 'standalone',
        'orientation' => 'portrait-primary',
        'background_color' => '#ffffff',
        'theme_color' => '#0b3d27',
        'icons' => [
            $icon('icon-192.png', '192x192'),
            $icon('icon-512.png', '512x512'),
            $icon('icon-maskable-512.png', '512x512', 'maskable'),
        ],
        'shortcuts' => [
            ['name' => 'New ticket', 'url' => route('tickets.create'), 'icons' => [$icon('icon-192.png', '192x192')]],
            ['name' => 'Tickets', 'url' => route('tickets.index'), 'icons' => [$icon('icon-192.png', '192x192')]],
        ],
    ], 200, [
        'Content-Type' => 'application/manifest+json',
        'Cache-Control' => 'public, max-age=3600',
    ], JSON_UNESCAPED_SLASHES);
})->name('pwa.manifest');

// Open apps ask this every minute or so. It is a fingerprint of the views and compiled assets, so when you deploy a
// new version the fingerprint changes and public/js/app-update.js refreshes the app by itself (no reinstall, no
// "please refresh" message to employees). It exposes nothing private: just a hash. Cached for 30 s to stay cheap.
Route::get('/app-version', function () {
    $version = \Illuminate\Support\Facades\Cache::remember('app-version', 30, function () {
        $parts = [];
        foreach (['resources/views', 'public/build', 'public/css', 'public/js'] as $dir) {
            $path = base_path($dir);
            if (! is_dir($path)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($files as $file) {
                if ($file->isFile()) {
                    $parts[] = $file->getPathname().':'.$file->getMTime().':'.$file->getSize();
                }
            }
        }
        sort($parts);

        return md5(implode('|', $parts));
    });

    return response()->json(['v' => $version])->header('Cache-Control', 'no-store');
})->middleware('throttle:60,1')->name('app.version');

// The "Confirm my email" button in the email. Signed, so it can't be forged, and it works even when the
// person isn't logged in on that device.
Route::get('/email/confirm/{user}/{hash}', [EmailConfirmationController::class, 'confirm'])
    ->middleware(['signed', 'throttle:20,1'])
    ->name('email.confirm');

// Activity log hooks — these fire on every login/logout regardless of which
// controller handles auth (works out of the box with Breeze's default auth).
Event::listen(function (Login $event) {
    ActivityLog::record('login', 'Logged in', [], $event->user->id);
});

Event::listen(function (Logout $event) {
    if ($event->user) {
        ActivityLog::record('logout', 'Logged out', [], $event->user->id);
    }
});

Event::listen(function (Failed $event) {
    if ($event->user) {
        ActivityLog::record('login_failed', 'Failed login attempt', [], $event->user->id);
    }
});

Route::middleware(['auth', 'account.active', 'track.seen'])->group(function () {
    // Dashboard — different view per role, resolved inside the controller
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/live', [DashboardController::class, 'live'])->name('dashboard.live');

    // Profile (from Breeze)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/notifications', [ProfileController::class, 'updateNotifications'])->name('profile.notifications.update');
    Route::post('/profile/email/resend', [ProfileController::class, 'resendEmailConfirmation'])->middleware('throttle:5,1')->name('profile.email.resend');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Profile picture
    Route::patch('/profile/avatar', [AvatarController::class, 'update'])->name('profile.avatar.update');
    Route::delete('/profile/avatar', [AvatarController::class, 'destroy'])->name('profile.avatar.destroy');

    // Meetings — book a time slot on the calendar instead of raising a ticket
    Route::get('/meetings', [MeetingController::class, 'index'])->name('meetings.index');
    Route::get('/meetings/slots', [MeetingController::class, 'slots'])->name('meetings.slots');
    Route::post('/meetings', [MeetingController::class, 'store'])->name('meetings.store');
    Route::get('/meetings/{meeting}/calendar.ics', [MeetingController::class, 'ics'])->name('meetings.ics');
    Route::patch('/meetings/{meeting}/reschedule', [MeetingController::class, 'reschedule'])->name('meetings.reschedule');
    Route::patch('/meetings/{meeting}/cancel', [MeetingController::class, 'cancel'])->name('meetings.cancel');
    Route::patch('/meetings/{meeting}/finish', [MeetingController::class, 'finish'])->name('meetings.finish');
    Route::patch('/meetings/{meeting}/decide', [MeetingController::class, 'decide'])->name('meetings.decide');

    // Tickets — available to all logged-in roles, scoped inside the controller
    Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::get('/tickets/{ticket}/confirmation', [TicketController::class, 'confirmation'])->name('tickets.confirmation');
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::get('/tickets/{ticket}/live', [TicketController::class, 'live'])->name('tickets.live');
    // Cheap "anything new?" check that lets the ticket lists refresh themselves.
    Route::get('/live/tickets', [\App\Http\Controllers\LivePulseController::class, 'tickets'])->name('live.tickets');
    Route::post('/tickets/{ticket}/approve', [TicketController::class, 'approve'])->name('tickets.approve');
    Route::post('/tickets/{ticket}/comment', [TicketController::class, 'comment'])->name('tickets.comment');
    // Cancel an unaccepted ticket — the requester, IT Support or Admin (checked in the controller).
    Route::post('/tickets/{ticket}/cancel', [TicketController::class, 'cancel'])->name('tickets.cancel');
    Route::get('/tickets/{ticket}/chat/poll', [TicketController::class, 'pollChat'])->name('tickets.chat.poll');

    // Chat Support — staff's own thread with the whole IT Support team.
    Route::get('/support-chat', [SupportChatController::class, 'show'])->name('support-chat.show');
    Route::post('/support-chat', [SupportChatController::class, 'send'])->name('support-chat.send');
    Route::get('/support-chat/poll', [SupportChatController::class, 'poll'])->name('support-chat.poll');

    // Chat — one thread per ticket (the same comment thread shown on the ticket
    // page), listed here as an inbox scoped to the same tickets each role can
    // already see via /tickets.
    Route::get('/chat', [TicketController::class, 'chatIndex'])->name('chat.index');
    Route::get('/chat/poll', [TicketController::class, 'chatPoll'])->name('chat.poll');

    // Company IT Policy — Staff, IT Support and Admin can all read and
    // download it.
    Route::middleware('role:staff,it_support,admin')->group(function () {
        Route::get('/it-policy', [ItPolicyController::class, 'show'])->name('it-policy.show');
        Route::get('/it-policy/download', [ItPolicyController::class, 'download'])->name('it-policy.download');
    });

    // Announcements — currently SWITCHED OFF (config/features.php, FEATURE_ANNOUNCEMENTS). All the code is kept
    // so it can be turned back on later. Every signed-in role can read them (the pop-up and the dashboard banner
    // come from here); only Admin posts them (see below).
    if (config('features.announcements')) {
        Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('/announcements/poll', [AnnouncementController::class, 'poll'])->name('announcements.poll');
        Route::post('/announcements/read', [AnnouncementController::class, 'markRead'])->name('announcements.read');
    }

    // Notifications bell — available to every role
    Route::get('/notifications/poll', [NotificationController::class, 'poll'])->name('notifications.poll');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    // IT Support + Admin only
    Route::middleware('role:it_support,admin')->group(function () {
        Route::post('/tickets/{ticket}/accept', [TicketController::class, 'accept'])->name('tickets.accept');
        Route::patch('/tickets/{ticket}/status', [TicketController::class, 'updateStatus'])->name('tickets.status');
        Route::patch('/tickets/{ticket}/vendor-returned', [TicketController::class, 'vendorReturned'])->name('tickets.vendor-returned');
        // Correct a ticket's category / priority / status (IT Support + Admin).
        Route::get('/tickets/{ticket}/edit', [TicketController::class, 'edit'])->name('tickets.edit');
        Route::put('/tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
        Route::patch('/tickets/{ticket}/assign', [TicketController::class, 'assign'])->name('tickets.assign');
        Route::get('/tickets/queue/poll', [TicketController::class, 'pollQueue'])->name('tickets.queue.poll');

        // Asset inventory — IT Support can add new assets here too
        // (the list itself is viewable by Staff as well, see below).
        // Edit/delete stay admin-only below.
        Route::get('/assets/create', [AssetController::class, 'create'])->name('assets.create');
        // Live "is this tag free?" check used by the New/Edit Asset forms (returns JSON).
        Route::get('/assets/tag-check', [AssetController::class, 'checkTag'])->name('assets.tag-check');
        // Standalone "New Asset" page — owner is optional here (an asset can
        // sit unassigned in inventory), so user_id travels in the request
        // body instead of the URL.
        Route::post('/assets', [AssetController::class, 'store'])->name('assets.store');
        // Kept for the "Assign Asset" form on a specific user's edit page,
        // where the owner is already known from the URL.
        Route::post('/admin/users/{user}/assets', [AssetController::class, 'store'])->name('admin.users.assets.store');

        // Editing is shared with Admin — IT Support handles day-to-day upkeep
        // (reassigning, notes, status). Deleting an asset stays admin-only,
        // in the admin-only group further down.
        Route::get('/assets/{asset}/edit', [AssetController::class, 'edit'])->name('assets.edit');
        Route::put('/assets/{asset}', [AssetController::class, 'update'])->name('assets.update');

        // Chat Support inbox — every staff conversation, with unread counts.
        Route::get('/support-chat-inbox', [SupportChatController::class, 'inbox'])->name('support-chat.inbox');
        Route::get('/support-chat-inbox/poll', [SupportChatController::class, 'inboxPoll'])->name('support-chat.inbox.poll');
        Route::get('/support-chat/{user}', [SupportChatController::class, 'showFor'])->name('support-chat.show.user');
        Route::post('/support-chat/{user}', [SupportChatController::class, 'sendFor'])->name('support-chat.send.user');
        Route::get('/support-chat/{user}/poll', [SupportChatController::class, 'pollFor'])->name('support-chat.poll.user');
    });

    // Asset inventory list — read-only for Staff. Staff, IT Support and Admin
    // can all view it; create/edit/delete/export stay with IT Support/Admin
    // (the view hides those controls, and their routes reject Staff).
    Route::middleware('role:staff,it_support,admin')->group(function () {
        Route::get('/assets', [AssetController::class, 'index'])->name('assets.index');
    });

    // Read-only staff directory — Staff can look up a coworker's account
    // and see what's assigned to them; IT Support/Admin use it while
    // working a ticket. Nobody can edit or delete an account from here.
    Route::middleware('role:staff,it_support,admin')->group(function () {
        Route::get('/users-directory', [UserController::class, 'directory'])->name('users.directory');
        Route::get('/users-directory/{user}', [UserController::class, 'directoryShow'])->name('users.directory.show');
    });

    // An IT engineer's full ticket history, searchable ("how did he resolve this last time?").
    // IT Support and Admin only: they are the ones who can open other people's tickets.
    Route::middleware('role:it_support,admin')->group(function () {
        Route::get('/users-directory/{user}/tickets', [UserController::class, 'handledTickets'])->name('users.directory.tickets');
    });

    // Reports — the same management report for everyone who signs in
    // (Staff, IT Support, Admin), with its PDF / Excel exports. Kept under the
    // /admin/reports URL and admin.reports.* names so every link keeps working.
    Route::middleware('role:staff,it_support,admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export/pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf');
        Route::get('/reports/{team}/export/{format}', [ReportController::class, 'exportTeam'])
            ->where('team', 'engineers|staff')->where('format', 'excel|pdf')
            ->name('reports.team.export');
    });

    // Admin only
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/emails', [UserEmailController::class, 'index'])->name('users.emails');
        Route::post('/users/emails', [UserEmailController::class, 'update'])->name('users.emails.update');
        Route::post('/users/{user}/email/resend', [UserEmailController::class, 'resend'])->middleware('throttle:10,1')->name('users.emails.resend');
        Route::get('/users/export', [UserController::class, 'export'])->name('users.export');
        Route::get('/users/export/pdf', [UserController::class, 'exportPdf'])->name('users.export.pdf');
        Route::get('/users/export/excel', [UserController::class, 'exportExcel'])->name('users.export.excel');
        Route::post('/users/import', [UserController::class, 'import'])->name('users.import');
        // Read-only profile page — click a name (or "View") on Manage Users
        // to see the full picture: account details, assigned assets, and
        // ticket history, without leaving the admin section to edit it.
        Route::get('/users/{user}/view', [UserController::class, 'show'])->name('users.show');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::patch('/users/{user}/role', [UserController::class, 'updateRole'])->name('users.role');
        Route::patch('/users/{user}/vip', [UserController::class, 'updateVip'])->name('users.vip');
        Route::patch('/users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
        Route::patch('/users/{user}/resign', [UserController::class, 'resign'])->name('users.resign');
        Route::patch('/users/{user}/terminate', [UserController::class, 'terminate'])->name('users.terminate');
        Route::patch('/users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');

        // Deleting an asset stays admin-only. (Edit/update moved up to the
        // IT Support + Admin group above — everything else about assets is
        // shared between the two roles.)
        Route::delete('/assets/{asset}', [AssetController::class, 'destroy'])->name('assets.destroy');

        // Reporting — admin-only PDF/Excel exports for tickets and assets.
        // Each respects whatever search/filter the admin currently has
        // applied on that index page (see filteredTicketsForExport /
        // filteredAssetsForExport), so "Export" always reflects the report
        // being looked at rather than dumping the entire table.
        Route::get('/tickets/export/pdf', [TicketController::class, 'exportPdf'])->name('tickets.export.pdf');
        Route::get('/tickets/export/excel', [TicketController::class, 'exportExcel'])->name('tickets.export.excel');
        Route::get('/assets/export/pdf', [AssetController::class, 'exportPdf'])->name('assets.export.pdf');
        Route::get('/assets/export/excel', [AssetController::class, 'exportExcel'])->name('assets.export.excel');

        // Announcements — post / schedule / edit what staff see on sign-in. SWITCHED OFF for now (see above).
        if (config('features.announcements')) {
            Route::get('/announcements', [AdminAnnouncementController::class, 'index'])->name('announcements.index');
            Route::get('/announcements/create', [AdminAnnouncementController::class, 'create'])->name('announcements.create');
            Route::post('/announcements', [AdminAnnouncementController::class, 'store'])->name('announcements.store');
            Route::get('/announcements/{announcement}/edit', [AdminAnnouncementController::class, 'edit'])->name('announcements.edit');
            Route::put('/announcements/{announcement}', [AdminAnnouncementController::class, 'update'])->name('announcements.update');
            Route::patch('/announcements/{announcement}/publish', [AdminAnnouncementController::class, 'toggle'])->name('announcements.toggle');
            Route::delete('/announcements/{announcement}', [AdminAnnouncementController::class, 'destroy'])->name('announcements.destroy');
        }

        Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
        Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
        Route::put('/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
        Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');

        // Meeting spaces — Zoom and the rooms staff can book (add a room here, it appears on the calendar)
        Route::get('/meeting-spaces', [MeetingSpaceController::class, 'index'])->name('meeting-spaces.index');
        Route::post('/meeting-spaces', [MeetingSpaceController::class, 'store'])->name('meeting-spaces.store');
        Route::put('/meeting-spaces/{meetingSpace}', [MeetingSpaceController::class, 'update'])->name('meeting-spaces.update');
        Route::patch('/meeting-spaces/{meetingSpace}/toggle', [MeetingSpaceController::class, 'toggle'])->name('meeting-spaces.toggle');
        Route::delete('/meeting-spaces/{meetingSpace}', [MeetingSpaceController::class, 'destroy'])->name('meeting-spaces.destroy');

        // Meeting hours — working days, office hours, overtime window, break, notice, meeting lengths
        Route::get('/meeting-settings', [MeetingSettingController::class, 'edit'])->name('meeting-settings.edit');
        Route::put('/meeting-settings', [MeetingSettingController::class, 'update'])->name('meeting-settings.update');
        Route::delete('/meeting-settings', [MeetingSettingController::class, 'reset'])->name('meeting-settings.reset');

        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

        Route::get('/positions', [PositionController::class, 'index'])->name('positions.index');
        Route::post('/positions', [PositionController::class, 'store'])->name('positions.store');
        Route::put('/positions/{position}', [PositionController::class, 'update'])->name('positions.update');
        Route::delete('/positions/{position}', [PositionController::class, 'destroy'])->name('positions.destroy');
    });
});

require __DIR__.'/supplies.php';
require __DIR__.'/auth.php';
