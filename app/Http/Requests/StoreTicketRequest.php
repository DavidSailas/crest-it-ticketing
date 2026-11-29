<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\User;

class StoreTicketRequest extends FormRequest
{
    /**
     * The fixed "what do you need help with?" categories shown on the ticket
     * form — the single source of truth for both the dropdown and validation.
     */
    public const CATEGORIES = [
        'Computer / Laptop',
        'Internet / Network',
        'Email / Microsoft 365',
        'Password / Account',
        'Printer',
        'Mobile Device',
        'Software / Application',
        'Security',
        'Phone / Communication',
        'Hardware / Office Equipment',
        'Access Request',
        'Other',
        // Created by the IT Supplies "Request" button, never picked on the ticket form.
        // Listed here so IT Support can still edit these tickets and reports include them.
        'IT Supplies Request',
        // Created by the Meetings calendar when someone books Zoom or a room; never picked on the ticket form.
        'Meeting Request',
    ];

    public const SUPPLY_CATEGORY = 'IT Supplies Request';

    /**
     * Any authenticated user can submit a ticket — role/ownership scoping
     * happens elsewhere (index/show), not on creation.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Department and branch are no longer picked on the form — they're
     * pulled straight from a profile (set by an admin) so the request is
     * always tied to a real department/office and can't be misreported or
     * tampered with client-side.
     *
     * When this ticket is raised on behalf of a colleague picked from the
     * directory, we route using THEIR department/office (that's whose desk
     * IT actually needs to go to) instead of the submitter's own — so a
     * staff member or IT Support agent can raise it even if their own
     * profile happens to be incomplete. If no colleague was selected (self,
     * or a free-typed name), we fall back to the submitter's own profile.
     */
    protected function prepareForValidation(): void
    {
        $submitter = $this->user();

        $target = $submitter;

        if (filled($this->input('on_behalf_of_user_id'))) {
            $colleague = User::find($this->input('on_behalf_of_user_id'));
            if ($colleague) {
                $target = $colleague;
            }
        }

        $department = $target?->department?->name;
        $location = $target?->location ? trim($target->branch_name.' Office') : null;

        // Raised for a colleague whose profile is incomplete? Fill each missing part from the
        // submitter's own profile, so the ticket still goes through instead of being refused.
        if ($target && $submitter && $target->isNot($submitter)) {
            $department = $department ?: $submitter->department?->name;
            $location = $location ?: ($submitter->location ? trim($submitter->branch_name.' Office') : null);
        }

        $this->merge([
            'department' => $department,
            'location' => $location,
        ]);
    }

    public function rules(): array
    {
        return [
            'department' => 'required|exists:departments,name',
            'location' => 'required|string',
            'description' => 'required|string',
            'category' => 'required|in:'.implode(',', self::CATEGORIES),
            'priority' => 'required|in:low,medium,high,critical',
            // Non-VIP staff must explicitly confirm a Critical ticket is a
            // widespread outage (multiple people / a whole department),
            // not just "I personally can't work" — that's High. VIP accounts
            // skip this since their tickets are always auto-set to Critical
            // regardless of what's submitted.
            'confirms_multiple_affected' => [
                function (string $attribute, $value, \Closure $fail) {
                    $isCriticalFromNonVip = ! $this->user()->is_vip && $this->input('priority') === 'critical';

                    if ($isCriticalFromNonVip && ! $value) {
                        $fail('Critical is reserved for outages affecting multiple people or a department — please confirm this, or choose High if it only affects you.');
                    }
                },
            ],
            'on_behalf_of_user_id' => 'nullable|exists:users,id',
            'on_behalf_of_name' => 'nullable|string|max:255',
            // Up to 5 files per ticket, each up to 10 MB (screenshots, PDF, Word, Excel or ZIP).
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => 'file|max:10240|mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,zip',
        ];
    }

    public function messages(): array
    {
        $forColleague = filled($this->input('on_behalf_of_user_id'));

        return [
            'attachments.max' => 'You can attach up to 5 files to one ticket.',
            'attachments.*.max' => 'Each file must be 10 MB or smaller.',
            'attachments.*.mimes' => 'Only JPG, PNG, GIF, WebP, PDF, Word, Excel or ZIP files can be attached.',
            'attachments.*.uploaded' => 'A file could not be uploaded — it may be larger than this server allows. Try fewer or smaller files.',
            'department.required' => $forColleague
                ? "Neither that colleague's profile nor yours has a department set, so this ticket can't be routed. Please ask an administrator to update a profile."
                : "Your account doesn't have a department set yet. Please ask an administrator to update your profile before submitting a ticket.",
            'department.exists' => $forColleague
                ? "That colleague's department could not be matched — please ask an administrator to check their profile."
                : "Your profile's department could not be matched — please ask an administrator to check it.",
            'location.required' => $forColleague
                ? "Neither that colleague's profile nor yours has a branch/office set, so this ticket can't be routed. Please ask an administrator to update a profile."
                : "Your account doesn't have a branch/office set yet. Please ask an administrator to update your profile before submitting a ticket.",
        ];
    }
}

