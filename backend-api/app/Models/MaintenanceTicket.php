<?php

namespace App\Models;

use App\Models\Concerns\HasBarangayNumber;

use App\Models\Concerns\ScopedThroughVehicle;
use App\Models\Concerns\NormalizesColumns;
use Illuminate\Database\Eloquent\Model;

class MaintenanceTicket extends Model
{
    use NormalizesColumns;
    use ScopedThroughVehicle;
    use HasBarangayNumber;

    protected $primaryKey = 'ticket_id';

    // The one place a ticket title is built — always server-side, never typed:
    // "MT-0010 — Fire Truck Uno — Brake Failure".
    public static function composeTitle(int $ticketId, string $vehicleName, string $summary): string
    {
        return sprintf('MT-%04d — %s — %s', $ticketId, $vehicleName, $summary);
    }

    public function originatingSchedule()
    {
        return $this->hasOne(VehicleMaintenanceSchedule::class, 'resulting_ticket_id', 'ticket_id');
    }

    protected $fillable = [
        'correction_reason',
        'correction_requested_at',
        'custodian_reassigned_at',
        'custodian_reassign_reason',
        'custodian_reassigned_by_name',
        'decision_history',
        'decision_revision',
        'vehicle_id',
        'issue_report_id',
        'created_by',
        'ticket_title',
        'fault_category',
        'ticket_description',
        'priority',
        'status',
        'decline_reason',
        'down_since',
        'assigned_custodian_id',
        'assigned_mechanic_id',
        'assigned_at',
        'inspection_notes',
        'inspection_result',
        'inspected_by',
        'inspected_at',
        'closed_by',
        'closed_at',
        'closing_notes',
        'archived_at',
        'returned_to_service',
        'recurrence_count',
        'recurrence_of_ticket_id',
    ];

    protected $casts = [
        'correction_requested_at' => 'datetime',
        'custodian_reassigned_at' => 'datetime',
        'decision_revision' => 'integer',
        'assigned_at'         => 'datetime',
        'down_since'          => 'datetime',
        'inspected_at'        => 'datetime',
        'closed_at'           => 'datetime',
        'stall_reminded_at'   => 'datetime',
        'stall_escalated_at'  => 'datetime',
        'archived_at'         => 'datetime',
        'returned_to_service' => 'boolean',
    ];

    protected $appends = ['progress', 'days_open', 'display_title'];

    // -------------------------------------------------------
    // Relationships
    // -------------------------------------------------------

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id', 'vehicle_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignedCustodian()
    {
        return $this->belongsTo(User::class, 'assigned_custodian_id');
    }

    /** The current workflow assigns one mechanic to the whole ticket. */
    public function assignedMechanic()
    {
        return $this->belongsTo(User::class, 'assigned_mechanic_id');
    }

    public function inspectedBy()
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function archiveLog()
    {
        return $this->hasOne(TicketArchiveLog::class, 'ticket_id', 'ticket_id');
    }

    public function issueReport()
    {
        return $this->belongsTo(VehicleIssueReport::class, 'issue_report_id', 'issue_report_id');
    }

    public function subIssues()
    {
        return $this->hasMany(TicketSubIssue::class, 'ticket_id', 'ticket_id');
    }

    /**
     * #9 — the prior closed ticket this one is a recurrence of, if any.
     */
    public function recurrenceOf()
    {
        return $this->belongsTo(MaintenanceTicket::class, 'recurrence_of_ticket_id', 'ticket_id');
    }

    /**
     * #9 — later tickets that recurred from this one, forming the other
     * direction of the same trail.
     */
    public function recurrences()
    {
        return $this->hasMany(MaintenanceTicket::class, 'recurrence_of_ticket_id', 'ticket_id');
    }

    // -------------------------------------------------------
    // Progress rollup
    // -------------------------------------------------------

    /**
     * "X/N sub-issues Done" — the ticket-level progress counter shown
     * in the UI, e.g. Overheating [2/3]. `deferred` is broken out so the
     * UI can show, e.g., "2 Done · 1 Deferred" rather than hiding the
     * fact that a line item was closed without being fixed.
     */
    public function getProgressAttribute(): array
    {
        $total    = $this->subIssues->count();
        $done     = $this->subIssues->where('status', 'Done')->count();
        $deferred = $this->subIssues->where('status', 'Deferred')->count();

        return ['done' => $done, 'deferred' => $deferred, 'total' => $total];
    }

    /**
     * How long the ticket has been open, in whole days — the "aging"
     * signal that answers "how long has this been sitting?". Measured up
     * to now while live, or up to when it ended once Closed/Cancelled.
     */
    /**
     * The ticket title without the sub-issue summary it was generated with
     * ("MT-0002 — BARKO — asda" → "MT-0002 — BARKO"). The stored title keeps
     * the summary because duplicate/recurrence checks match on it; screens
     * show this instead since sub-issues are listed on their own.
     */
    public function getDisplayTitleAttribute(): ?string
    {
        $title = $this->ticket_title;
        if (is_string($title) && preg_match('/^(MT-\d+ — .+?) — .+$/u', $title, $m)) {
            return $m[1];
        }

        return $title;
    }

    public function getDaysOpenAttribute(): ?int
    {
        if (!$this->created_at) {
            return null;
        }

        $end = in_array($this->status, ['Closed', 'Cancelled'], true)
            ? ($this->closed_at ?? $this->updated_at ?? now())
            : now();

        return (int) $this->created_at->diffInDays($end);
    }

    /**
     * A ticket is eligible to Close when every sub-issue is *resolved* —
     * i.e. Done (fixed) OR Deferred (a recorded decision not to fix now).
     * A ticket with zero sub-issues (a "No Issues" inspection) is also
     * eligible — there was nothing to fix.
     */
    public function isEligibleToClose(): bool
    {
        return $this->subIssues->every(fn (TicketSubIssue $s) => $s->isResolved());
    }

    /**
     * Sub-issues that are neither Done nor Deferred — the ones a
     * decision-close would have to defer before the ticket can close.
     */
    public function unresolvedSubIssues()
    {
        return $this->subIssues->reject(fn (TicketSubIssue $s) => $s->isResolved());
    }

    protected function childTables(): array
    {
        return ['decision_history' => [
            'table' => 'ticket_decisions', 'fk' => 'ticket_id', 'kind' => 'rows',
            'columns' => ['event' => 'event', 'user_id' => 'user_id', 'at' => 'decided_at'],
            'casts' => ['user_id' => 'int'],
            'prepare' => fn ($row) => array_merge($row, ['decided_at' => date('Y-m-d H:i:s', strtotime($row['decided_at'] ?? 'now'))]),
            'derive' => fn ($item, $row, $names) => ['event' => $item['event'], 'user_id' => $item['user_id'], 'name' => $names[$row->user_id] ?? '', 'at' => \Illuminate\Support\Carbon::parse($row->decided_at)->toIso8601String(), 'details' => $item['details']],
            'nested' => ['details' => ['table' => 'ticket_decision_details', 'fk' => 'decision_id', 'kind' => 'map', 'key' => 'detail_key', 'value' => 'detail_value', 'json' => true]],
        ]];
    }

    protected function splitTables(): array
    {
        return [
            'custodian_reassignment' => ['table' => 'ticket_custodian_reassignments', 'fk' => 'ticket_id', 'attributes' => [
                'custodian_reassigned_at' => 'reassigned_at', 'custodian_reassign_reason' => 'reason', 'custodian_reassigned_by_name' => 'reassigned_by_name',
            ]],
        ];
    }

    public function custodianReassignment()
    {
        return $this->hasOne(TicketCustodianReassignment::class, 'ticket_id', 'ticket_id');
    }
}
