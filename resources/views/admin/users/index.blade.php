<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Manage Users</h2>
            <div class="flex gap-2" x-data="{ showExport: false }">
                <div class="relative">
                    <button @click="showExport = !showExport" @click.outside="showExport = false"
                            class="btn btn-secondary">
                        Export
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.25"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                    </button>
                    <div x-show="showExport" x-cloak x-transition
                         class="absolute right-0 mt-1.5 w-44 bg-white rounded-lg shadow-lg border border-gray-100 py-1 z-20">
                        <a href="{{ route('admin.users.export.pdf', ['tab' => $tab]) }}" class="flex items-center gap-2 px-3.5 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <svg class="w-4 h-4 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                            Export as PDF
                        </a>
                        <a href="{{ route('admin.users.export.excel', ['tab' => $tab]) }}" class="flex items-center gap-2 px-3.5 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <svg class="w-4 h-4 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                            Export as Excel
                        </a>
                        <a href="{{ route('admin.users.export', ['tab' => $tab]) }}" class="flex items-center gap-2 px-3.5 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <svg class="w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                            Export as CSV
                        </a>
                    </div>
                </div>
                <form id="import-form" method="POST" action="{{ route('admin.users.import') }}" enctype="multipart/form-data">
                    @csrf
                    <label class="btn btn-secondary">
                        Import CSV/Excel
                        <input type="file" name="file" accept=".csv,.xlsx,.xls" class="hidden" onchange="if (this.files.length) this.form.submit()">
                    </label>
                </form>
                @php $noEmailCount = \App\Models\User::whereNull('suspended_at')->where(fn ($q) => $q->whereNull('email')->orWhere('email', ''))->count(); @endphp
                <a href="{{ route('admin.users.emails') }}" class="btn btn-secondary">
                    Email addresses
                    @if($noEmailCount > 0)
                        <span class="inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-full bg-amber-500 px-1.5 text-[10px] font-semibold text-white" title="{{ $noEmailCount }} without an email">{{ $noEmailCount }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.users.create') }}" class="btn btn-primary">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.25"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                    Add User
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8 um-page mx-auto px-4 sm:px-6 lg:px-8">
        @if(session('status'))
            <div class="mb-4 p-3 bg-green-50 text-green-800 text-sm rounded-lg border border-green-100">{{ session('status') }}</div>
        @endif
        @if(session('error'))
            <div class="mb-4 p-3 bg-red-50 text-red-800 text-sm rounded-lg border border-red-100">{{ session('error') }}</div>
        @endif
        @if(session('import_problems'))
            <div class="mb-4 p-3 bg-amber-50 text-amber-900 text-sm rounded-lg border border-amber-200">
                <p class="font-medium mb-1">{{ session('import_problem_total') }} row(s) were skipped:</p>
                <ul class="list-disc pl-5 space-y-0.5 text-xs">
                    @foreach(session('import_problems') as $problem)
                        <li>{{ $problem }}</li>
                    @endforeach
                </ul>
                @if(session('import_problem_total') > count(session('import_problems')))
                    <p class="text-xs mt-1">…and {{ session('import_problem_total') - count(session('import_problems')) }} more.</p>
                @endif
            </div>
        @endif

        {{-- Tabs --}}
        <div class="flex gap-1 mb-5 border-b border-gray-200">
            @foreach([
                ['key' => 'staff', 'label' => 'Staff', 'count' => $counts['staff']],
                ['key' => 'it_support', 'label' => 'IT Support', 'count' => $counts['it_support']],
                ['key' => 'vip', 'label' => 'VIP', 'count' => $counts['vip']],
            ] as $t)
                <a href="{{ route('admin.users.index', array_merge(['tab' => $t['key'], 'q' => $search ?: null], $filters)) }}" data-follow-filters
                   class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px transition {{ $tab === $t['key'] ? 'border-green-700 text-green-700' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                    {{ $t['label'] }}
                    <span class="ml-1 px-1.5 py-0.5 rounded-full text-xs {{ $tab === $t['key'] ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $t['count'] }}</span>
                </a>
            @endforeach
        </div>

        {{-- Report bar: shown on the Staff and IT Support tabs --}}
        @if(in_array($tab, ['staff', 'it_support']))
            @php $reportTeam = $tab === 'staff' ? 'staff' : 'engineers'; @endphp
            <div class="mb-5 flex flex-wrap items-end justify-between gap-3 rounded-xl border border-gray-100 bg-white px-4 py-3 shadow-sm"
                 x-data="{ range: 'this_month',
                           excel: '{{ route('admin.reports.team.export', ['team' => $reportTeam, 'format' => 'excel']) }}',
                           pdf: '{{ route('admin.reports.team.export', ['team' => $reportTeam, 'format' => 'pdf']) }}' }">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0" style="background-color:#e8f3ec; color:#1a6b3c;">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125L7.5 8.25l4 4 5.5-6 4 4.5" /></svg>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-gray-700">{{ $tab === 'staff' ? 'Staff report' : 'IT Engineer report' }}</p>
                        <p class="text-xs text-gray-400">{{ $tab === 'staff' ? 'Tickets submitted, still open and resolved per staff member' : 'Assigned, resolved and current workload per IT engineer' }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-end gap-2">
                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 mb-1">Period</label>
                        <select x-model="range" class="rounded-lg border-gray-300 text-sm focus:border-green-700 focus:ring-green-700">
                            <option value="this_month">This month</option>
                            <option value="last_month">Last month</option>
                            <option value="last_30">Last 30 days</option>
                            <option value="last_90">Last 90 days</option>
                            <option value="this_year">This year</option>
                            <option value="all_time">All time</option>
                        </select>
                    </div>
                    <a :href="excel + '?range=' + range" class="btn btn-secondary">Excel</a>
                    <a :href="pdf + '?range=' + range" class="btn btn-primary">PDF</a>
                    <a href="{{ route('admin.reports.index') }}#{{ $reportTeam }}-report" class="px-2 py-2 text-sm text-green-700 hover:underline">View on Reports</a>
                </div>
            </div>
        @endif

        <details class="um-hint">
            <summary>How to import users from a file</summary>
            <p>CSV or Excel (.xlsx) import expects columns: <span class="font-mono">First Name, Last Name, Username, Department, Position, Role, Branch, VIP</span> (Role: staff / it_support / admin. Branch: Cebu / Manila / Cagayan de Oro / Davao, or CEB / MNL / CDO / DVO. Department and Position must each match an existing name exactly). New accounts get a random temporary password.</p>
        </details>

        {{-- Search + filters --}}
        <form method="GET" action="{{ route('admin.users.index') }}" data-live-filter class="bg-white rounded-xl border border-gray-200 shadow-sm p-3.5 mb-5 flex flex-col lg:flex-row gap-3"
              x-data="{ filters: {{ count($filters) ? 'true' : 'false' }} }">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="flex flex-1 items-center gap-2">
            <div class="relative min-w-0 flex-1">
                <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" /></svg>
                <input type="text" name="q" value="{{ $search }}" placeholder="Search by name or username" autocomplete="off"
                       class="w-full rounded-lg border-gray-300 text-sm pl-9 focus:border-green-700 focus:ring-green-700">
            </div>
                {{-- Phones: the dropdowns tuck away behind this button so the list stays in view. --}}
                <button type="button" @click="filters = ! filters" :aria-expanded="filters" aria-controls="user-filter-fields"
                        class="btn btn-secondary shrink-0 sm:hidden" :class="filters ? 'border-green-700 bg-green-50 text-green-800' : ''">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4.5h18M6 12h12m-9 7.5h6" /></svg>
                    Filters
                    @if(count($filters) > 0)<span class="inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-full bg-green-700 px-1.5 text-[11px] font-semibold text-white">{{ count($filters) }}</span>@endif
                </button>
            </div>
            <div id="user-filter-fields" class="hidden grid-cols-1 gap-3 sm:grid sm:grid-cols-3 lg:flex" :class="filters && 'max-sm:!grid'">
                <select name="branch" aria-label="Filter by branch office" class="rounded-lg border-gray-300 text-sm focus:border-green-700 focus:ring-green-700 lg:w-40">
                    <option value="">All branches</option>
                    @foreach($branches as $code => $label)
                        <option value="{{ $code }}" @selected(($filters['branch'] ?? '') === (string) $code)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="department_id" aria-label="Filter by department" class="rounded-lg border-gray-300 text-sm focus:border-green-700 focus:ring-green-700 lg:w-44">
                    <option value="">All departments</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}" @selected((int) ($filters['department_id'] ?? 0) === $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
                <select name="status" aria-label="Filter by account status" class="rounded-lg border-gray-300 text-sm focus:border-green-700 focus:ring-green-700 lg:w-36">
                    <option value="">All statuses</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                    <option value="suspended" @selected(($filters['status'] ?? '') === 'suspended')>Suspended</option>
                    <option value="resigned" @selected(($filters['status'] ?? '') === 'resigned')>Resigned</option>
                    <option value="terminated" @selected(($filters['status'] ?? '') === 'terminated')>Terminated</option>
                    <option value="archived" @selected(($filters['status'] ?? '') === 'archived')>Archived (deleted)</option>
                </select>
            </div>
            <div class="flex gap-2 shrink-0">
                <a href="{{ route('admin.users.index', ['tab' => $tab]) }}" data-live-clear
                   @if($search === '' && ! count($filters)) style="display:none" @endif
                   class="btn btn-secondary btn-sm">Clear</a>
            </div>
        </form>

        <div id="users-results" data-live-list data-live-scroll>
        @if($search !== '' || count($filters))
            <p class="text-sm text-gray-500 mb-3 px-1">
                Showing <span class="font-semibold text-gray-700">{{ number_format($users->total()) }}</span> matching user{{ $users->total() === 1 ? '' : 's' }}
            </p>
        @endif


        {{-- Name carries the folded columns on narrow screens; wider screens progressively
             reveal Username/Department/Position/Role/Branch. Nothing ever needs to
             scroll horizontally. --}}
        {{-- Phones: one card per person --}}
        <div class="space-y-3 md:hidden">
            @forelse($users as $user)
                <x-m-card :href="route('admin.users.show', $user)" :label="'View '.$user->name" actions-class="grid grid-cols-2">
                    <x-slot name="lead"><x-avatar :user="$user" size="md" /></x-slot>
                    <x-slot name="title">{{ $user->name }}</x-slot>
                    <x-slot name="sub">
                        <span class="break-all">{{ $user->username ?? '—' }}</span>
                        <span class="mt-1.5 flex flex-wrap items-center gap-1.5">
                            <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium capitalize text-gray-600">{{ str_replace('_', ' ', $user->role) }}</span>
                            <x-user-status-badge :user="$user" size="sm" />
                            @if($user->is_vip)
                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-200">★ VIP</span>
                            @endif
                        </span>
                    </x-slot>

                    <x-m-meta label="Department">{{ $user->department->name ?? '—' }}</x-m-meta>
                    <x-m-meta label="Position">{{ $user->position->name ?? '—' }}</x-m-meta>
                    <x-m-meta label="Branch">{{ $user->branch_name ?? '—' }}</x-m-meta>
                    <x-m-meta label="Username">{{ $user->username ?? '—' }}</x-m-meta>

                    <x-slot name="actions">
                        <a href="{{ route('admin.users.show', $user) }}" class="btn btn-secondary btn-sm">View</a>
                        <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-soft btn-sm">Edit</a>
                        @if($user->id !== auth()->id())
                            @if($user->isSuspended())
                                <form method="POST" action="{{ route('admin.users.activate', $user) }}" class="contents">
                                    @csrf @method('PATCH')
                                    <button class="btn btn-soft btn-sm">{{ $user->isOffboarded() ? 'Restore' : 'Activate' }}</button>
                                </form>
                            @else
                                <x-confirm-action-modal
                                    id="suspend-user-m-{{ $user->id }}"
                                    action="{{ route('admin.users.suspend', $user) }}"
                                    method="PATCH"
                                    tone="warning"
                                    title="Suspend this account?"
                                    message="{{ $user->name }} won't be able to sign in until an admin reactivates the account. Nothing is deleted, and this can be reversed at any time."
                                    confirm-label="Suspend"
                                    confirm-class="bg-amber-500 hover:bg-amber-600"
                                    trigger-label="Suspend"
                                    trigger-class="btn btn-sm bg-amber-50 text-amber-700 hover:bg-amber-100"
                                />
                                <x-resign-user-modal :user="$user" id="resign-user-m-{{ $user->id }}" trigger-label="Resigned" trigger-class="btn btn-sm bg-gray-100 text-gray-700 hover:bg-gray-200" />
                                <x-terminate-user-modal :user="$user" id="terminate-user-m-{{ $user->id }}" trigger-label="Terminate" trigger-class="btn btn-sm bg-red-50 text-red-700 hover:bg-red-100" />
                            @endif
                        @endif
                        <x-confirm-action-modal
                            id="delete-user-m-{{ $user->id }}"
                            action="{{ route('admin.users.destroy', $user) }}"
                            title="Delete this account?"
                            message="Delete {{ $user->name }}? The account is archived, not erased: it is locked and hidden from this list, all tickets and history are kept, and you can restore it from Status → Archived."
                            confirm-label="Delete Account"
                            trigger-label="Delete"
                            trigger-class="btn btn-danger btn-sm"
                        />
                    </x-slot>
                </x-m-card>
            @empty
                <div class="rounded-xl border border-gray-200 bg-white px-6 py-12 text-center text-sm text-gray-400 shadow-sm">
                    @if($search !== '')
                        No users match "<span class="font-medium text-gray-600">{{ $search }}</span>" in this group.
                    @else
                        No users in this group yet.
                    @endif
                </div>
            @endforelse
        </div>

        {{-- Tablets and up: the table --}}
        <div class="um-card hidden md:block">
            <table class="um-table">
                <thead>
                    <tr>
                        <th class="um-th-user">User</th>
                        <th class="hidden lg:table-cell">Department</th>
                        <th class="hidden md:table-cell">Role</th>
                        <th class="hidden xl:table-cell">Branch</th>
                        <th class="hidden sm:table-cell">Status</th>
                        <th class="um-th-actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        @php
                            $roleLabel = ['staff' => 'Staff', 'it_support' => 'IT Support', 'admin' => 'Admin'][$user->role] ?? ucwords(str_replace('_', ' ', $user->role));
                            $roleKey = in_array($user->role, ['staff', 'it_support', 'admin'], true) ? $user->role : 'other';
                        @endphp
                        <tr class="um-row {{ $user->isSuspended() ? 'um-row--off' : '' }}">
                            <td class="um-td-user">
                                <div class="um-user">
                                    <x-avatar :user="$user" size="md" />
                                    <div class="um-user__text">
                                        <div class="um-user__name">
                                            <a href="{{ route('admin.users.show', $user) }}">{{ $user->name }}</a>
                                            @if($user->is_vip)<x-vip-badge size="compact" />@endif
                                            @if($user->id === auth()->id())<span class="um-you">You</span>@endif
                                        </div>
                                        <p class="um-user__sub">{{ $user->username ?? '—' }}</p>
                                        {{-- Folds in whatever is hidden at this width --}}
                                        <p class="um-user__fold lg:hidden">
                                            {{ $user->department->name ?? '—' }}<span class="xl:hidden"> · {{ $user->branch_name ?? '—' }}</span><span class="md:hidden"> · {{ $roleLabel }}</span>
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden lg:table-cell">
                                <p class="um-cell-main">{{ $user->department->name ?? '—' }}</p>
                                <p class="um-cell-sub">{{ $user->position->name ?? '—' }}</p>
                            </td>
                            <td class="hidden md:table-cell"><span class="um-role um-role--{{ $roleKey }}">{{ $roleLabel }}</span></td>
                            <td class="hidden xl:table-cell"><span class="um-cell-main">{{ $user->branch_name ?? '—' }}</span></td>
                            <td class="hidden sm:table-cell">
                                <x-user-status-badge :user="$user" />
                                @if($user->isResigned())
                                    <p class="um-cell-sub um-left">Left {{ $user->resigned_at->format('M j, Y') }}</p>
                                @elseif($user->isTerminated())
                                    <p class="um-cell-sub um-left">Terminated {{ $user->terminated_at->format('M j, Y') }}</p>
                                @endif
                            </td>
                            <td class="um-td-actions">
                                <div class="um-menu" x-data="{ open: false, up: false }"
                                     @keydown.escape.window="open = false" @click.outside="open = false" @open-modal.window="open = false">
                                    <button type="button" class="um-kebab" aria-haspopup="menu" :aria-expanded="open" aria-label="Actions for {{ $user->name }}"
                                            @click="up = ($el.getBoundingClientRect().bottom + 320 > window.innerHeight); open = ! open">
                                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="12" cy="19" r="1.7"/></svg>
                                    </button>
                                    <div class="um-panel" :class="up && 'um-panel--up'" x-show="open" x-cloak x-transition.opacity.duration.100ms role="menu">
                                        <a role="menuitem" href="{{ route('admin.users.show', $user) }}" class="um-item um-i-view">View profile</a>
                                        <a role="menuitem" href="{{ route('admin.users.edit', $user) }}" class="um-item um-i-edit">Edit details</a>
                                        <form method="POST" action="{{ route('admin.users.vip', $user) }}">
                                            @csrf @method('PATCH')
                                            <button type="submit" role="menuitem" class="um-item um-i-vip">{{ $user->is_vip ? 'Remove VIP' : 'Make VIP' }}</button>
                                        </form>

                                        @if($user->id !== auth()->id())
                                            <div class="um-sep" role="separator"></div>
                                            @if($user->isSuspended())
                                                <form method="POST" action="{{ route('admin.users.activate', $user) }}">
                                                    @csrf @method('PATCH')
                                                    <button type="submit" role="menuitem" class="um-item um-i-restore">{{ $user->isOffboarded() ? 'Restore account' : 'Reactivate account' }}</button>
                                                </form>
                                            @else
                                                <x-confirm-action-modal
                                                    id="suspend-user-{{ $user->id }}"
                                                    action="{{ route('admin.users.suspend', $user) }}"
                                                    method="PATCH"
                                                    tone="warning"
                                                    title="Suspend this account?"
                                                    message="{{ $user->name }} won't be able to sign in until an admin reactivates the account. Nothing is deleted, and this can be reversed at any time."
                                                    confirm-label="Suspend"
                                                    confirm-class="bg-amber-500 hover:bg-amber-600"
                                                    trigger-label="Suspend account"
                                                    trigger-class="um-item um-i-suspend"
                                                />
                                                <x-resign-user-modal :user="$user" id="resign-user-{{ $user->id }}" trigger-label="Mark as resigned" trigger-class="um-item um-i-resign" />
                                                <x-terminate-user-modal :user="$user" id="terminate-user-{{ $user->id }}" trigger-label="Terminate" trigger-class="um-item um-i-terminate um-item--danger" />
                                            @endif
                                            <div class="um-sep" role="separator"></div>
                                            <x-confirm-action-modal
                                                id="delete-user-{{ $user->id }}"
                                                action="{{ route('admin.users.destroy', $user) }}"
                                                title="Delete this account?"
                                                message="Delete {{ $user->name }}? The account is archived, not erased: it is locked and hidden from this list, all tickets and history are kept, and you can restore it from Status → Archived."
                                                confirm-label="Delete Account"
                                                trigger-label="Delete account"
                                                trigger-class="um-item um-i-delete um-item--danger"
                                            />
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="um-empty">
                            @if($search !== '')
                                No users match "<span>{{ $search }}</span>" in this group.
                            @else
                                No users in this group yet.
                            @endif
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4 bg-white border border-gray-200 rounded-xl px-4 py-3.5">{{ $users->links() }}</div>
        </div>
    </div>
</x-app-layout>
