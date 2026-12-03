<?php

namespace App\Models;

use App\Models\Concerns\ScopedThroughVehicle;
use App\Models\Concerns\NormalizesColumns;
use Illuminate\Database\Eloquent\Model;

/**
 * One root cause / line item under a MaintenanceTicket's Main Issue,
 * e.g. "Low coolant level" under the "Overheating" ticket. Runs its own
 * copy of the assign -> repair -> verify -> confirm pipeline, independent
 * of every other sub-issue on the same ticket.
 */
class TicketSubIssue extends Model
{
    use NormalizesColumns;
    use ScopedThroughVehicle;

    protected $primaryKey = 'sub_issue_id';

    protected static function vehicleRelationPath(): string
    {
        // Reaches Vehicle through its parent ticket, not directly.
        return 'ticket.vehicle';
    }

    protected $fillable = [
        'on_hold_reason',
        'on_hold_since',
        'on_hold_until',
        'mechanic_tested_at',
        'mechanic_tested_by',
        'mechanic_test_notes',
        'no_repair_needed',
        'external_cycles',
        'work_history',
        'ticket_id',
        'issue_report_id',
        'created_by',
        'title',
        'status',
        'assigned_mechanic_id',
        // Every mechanic who ever held assigned_mechanic_id on this sub-issue
        // before the current one — closes a self-verification gap for a
        // mechanic reassigned away mid-repair (see the 2026_10_10 migration).
        'prior_mechanic_ids',
        // A Custodian's proposed mechanic, before an Admin has approved the
        // ticket — see the 2026_09_28_000002 migration's docblock.
        'suggested_mechanic_id',
        'maintenance_type',
        // How this sub-issue's repair was/will be carried out — in_house,
        // cannibalized, or external. Set at ticket creation when already
        // known, or at the Log Repairs step once a mechanic starts the work.
        'repair_type',
        'source_vehicle_id',
        'part_missing',
        'part_needed',
        'part_quantity',
        'part_condition',
        'cannibal_reason',
        'part_installed_at',
        'external_sent_at',
        'external_returned_at',
        'external_return_notes',
        'external_actual_cost',
        // Only meaningful when repair_type is 'external' — which shop did
        // the work, and how long the repair is warrantied for.
        'external_vendor',
        'external_reason',
        'external_work_scope',
        'external_shop_contact',
        'external_sent_by',
        'external_contact_person',
        'external_shop_address',
        'external_expected_return',
        'external_handled_by',
        'external_received_by',
        'external_estimated_cost',
        'warranty_until',
        'work_order_notes',
        'mechanic_assigned_at',
        'reassigned_at',
        'reassign_reason',
        'reassigned_by_name',
        'mechanic_assigned_by',
        'repair_logs',
        'parts_used',
        'attachment_url',
        'attachment_files',
        'repair_started_at',
        'repair_completed_at',
        'maintenance_cost',
        'verification_verdict',
        'verification_notes',
        'verified_by',
        'verified_at',
        'verification_assigned_to',
        // Problem 2 — functional test ("UAT") recorded at the verify gate
        'functional_test',
        'test_attested',
        'confirmation_verdict',
        'confirmation_notes',
        'confirmed_by',
        'confirmed_at',
        'reopened_by',
        'reopened_at',
        // Problem 1 — "Deferred" outcome (a recorded decision not to fix now)
        'deferred_reason',
        'deferred_by',
        'deferred_at',
        'deferred_issue_report_id',
        // VMS-IMPROVEMENT-PLAN.md Phase A3 — an Admin's sign-off gate for a
        // cannibalized repair, before it's allowed on to Custodian
        // verification. Null for in_house/external repairs entirely.
        'cannibalization_status',
        'cannibalization_rejection_reason',
        'cannibalization_reviewed_by',
        'cannibalization_reviewed_at',
        'cannibalization_issue_report_id',
        // Returned to the Admin by the mechanic, with a reason (cleared when the item is reassigned).
        'returned_to_admin_at',
        'returned_to_admin_by',
        'returned_to_admin_reason',
        // The Maintenance Personnel who tests an external-shop job when it returns.
        'external_tester_id',
    ];

    /**
     * A hold only makes sense while the item is Under Repair with someone on
     * it. Moving on (inspection, done, returned, reassigned) clears it.
     */
    protected static function booted(): void
    {
        static::saving(function (self $item) {
            if ($item->on_hold_since && ($item->status !== 'Under Repair'
                || $item->isDirty('assigned_mechanic_id')
                || $item->isDirty('external_tester_id'))) {
                $item->on_hold_reason = null;
                $item->on_hold_since = null;
                $item->on_hold_until = null;
            }
        });
    }

    protected $casts = [
        'mechanic_assigned_at' => 'datetime',
        'reassigned_at' => 'datetime',
        'mechanic_tested_at' => 'datetime',
        'no_repair_needed' => 'boolean',
        'verified_at'          => 'datetime',
        'confirmed_at'         => 'datetime',
        'warranty_until'       => 'date',
        'part_installed_at'    => 'date:Y-m-d',
        'external_sent_at'     => 'datetime',
        'external_returned_at' => 'datetime',
        'deferred_at'          => 'datetime',
        'cannibalization_reviewed_at' => 'datetime',
        'returned_to_admin_at' => 'datetime',
        'maintenance_cost'     => 'decimal:2',
        'external_estimated_cost' => 'decimal:2',
        'test_attested'        => 'boolean',
    ];

    public function ticket()
    {
        return $this->belongsTo(MaintenanceTicket::class, 'ticket_id', 'ticket_id');
    }

    public function issueReport()
    {
        return $this->belongsTo(VehicleIssueReport::class, 'issue_report_id', 'issue_report_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignedMechanic()
    {
        return $this->belongsTo(User::class, 'assigned_mechanic_id');
    }

    public function suggestedMechanic()
    {
        return $this->belongsTo(User::class, 'suggested_mechanic_id');
    }

    public function sourceVehicle()
    {
        return $this->belongsTo(Vehicle::class, 'source_vehicle_id', 'vehicle_id');
    }

    public function donorParts()
    {
        return $this->hasMany(DonorPart::class, 'sub_issue_id', 'sub_issue_id')->orderBy('part_id');
    }

    public function externalHandler()
    {
        return $this->belongsTo(User::class, 'external_handled_by');
    }

    public function externalReceiver()
    {
        return $this->belongsTo(User::class, 'external_received_by');
    }

    public function mechanicAssignedBy()
    {
        return $this->belongsTo(User::class, 'mechanic_assigned_by');
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function verificationAssignedTo()
    {
        return $this->belongsTo(User::class, 'verification_assigned_to');
    }

    public function confirmedBy()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function reopenedBy()
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function deferredBy()
    {
        return $this->belongsTo(User::class, 'deferred_by');
    }

    public function returnedToAdminBy()
    {
        return $this->belongsTo(User::class, 'returned_to_admin_by');
    }

    public function externalTester()
    {
        return $this->belongsTo(User::class, 'external_tester_id');
    }

    public function cannibalizationReviewedBy()
    {
        return $this->belongsTo(User::class, 'cannibalization_reviewed_by');
    }

    public function cannibalizationIssueReport()
    {
        return $this->belongsTo(VehicleIssueReport::class, 'cannibalization_issue_report_id', 'issue_report_id');
    }

    /**
     * A sub-issue is "resolved" when it has reached a terminal state —
     * either genuinely fixed (Done) or a recorded decision not to fix it
     * now (Deferred). Ticket closing keys off this, not off Done alone.
     */
    public function isResolved(): bool
    {
        return in_array($this->status, ['Done', 'Deferred'], true);
    }

    protected function childTables(): array
    {
        return [
            'prior_mechanic_ids' => ['table' => 'ticket_sub_issue_prior_mechanics', 'fk' => 'sub_issue_id', 'kind' => 'scalar', 'value' => 'mechanic_id', 'cast' => 'int'],
            'functional_test' => ['table' => 'ticket_sub_issue_functional_tests', 'fk' => 'sub_issue_id', 'kind' => 'rows', 'columns' => ['item', 'passed'], 'casts' => ['passed' => 'bool']],
            'attachment_files' => ['table' => 'ticket_sub_issue_attachments', 'fk' => 'sub_issue_id', 'kind' => 'rows', 'columns' => ['url', 'name', 'size', 'added_by', 'added_at'], 'casts' => ['size' => 'int']],
            'external_cycles' => ['table' => 'ticket_sub_issue_external_cycles', 'fk' => 'sub_issue_id', 'kind' => 'rows', 'columns' => [
                'external_vendor' => 'vendor', 'external_reason' => 'reason', 'external_work_scope' => 'work_scope', 'external_sent_at' => 'sent_at',
                'external_returned_at' => 'returned_at', 'external_return_notes' => 'return_notes', 'external_actual_cost' => 'actual_cost',
                'external_handled_by' => 'handled_by', 'external_received_by' => 'received_by', 'warranty_until' => 'warranty_until', 'verification_notes' => 'verification_notes',
            ]],
            'work_history' => [
                'table' => 'ticket_sub_issue_events', 'fk' => 'sub_issue_id', 'kind' => 'rows',
                'columns' => ['event' => 'event', 'user_id' => 'user_id', 'at' => 'occurred_at'],
                'casts' => ['user_id' => 'int'],
                'prepare' => fn ($row) => array_merge($row, ['occurred_at' => date('Y-m-d H:i:s', strtotime($row['occurred_at'] ?? 'now'))]),
                'derive' => fn ($item, $row, $names) => ['event' => $item['event'], 'user_id' => $item['user_id'], 'name' => $names[$row->user_id] ?? '', 'at' => \Illuminate\Support\Carbon::parse($row->occurred_at)->toIso8601String(), 'details' => $item['details']],
                'nested' => ['details' => ['table' => 'ticket_sub_issue_event_details', 'fk' => 'event_id', 'kind' => 'map', 'key' => 'detail_key', 'value' => 'detail_value', 'json' => true]],
            ],
        ];
    }

    protected function splitTables(): array
    {
        return [
            'external_work' => ['table' => 'ticket_sub_issue_external_work', 'fk' => 'sub_issue_id', 'attributes' => [
                'external_vendor' => 'vendor', 'external_reason' => 'reason', 'external_work_scope' => 'work_scope',
                'external_shop_contact' => 'shop_contact', 'external_shop_address' => 'shop_address',
                'external_sent_by' => 'sent_by', 'external_contact_person' => 'contact_person',
                'external_estimated_cost' => 'estimated_cost', 'external_actual_cost' => 'actual_cost',
                'warranty_until' => 'warranty_until', 'external_sent_at' => 'sent_at', 'external_expected_return' => 'expected_return',
                'external_returned_at' => 'returned_at', 'external_return_notes' => 'return_notes',
                'external_handled_by' => 'handled_by', 'external_received_by' => 'received_by', 'external_tester_id' => 'tester_id',
            ]],
            'part_review' => ['table' => 'ticket_sub_issue_part_reviews', 'fk' => 'sub_issue_id', 'attributes' => [
                'part_missing' => 'part_missing', 'part_needed' => 'part_needed', 'cannibalization_status' => 'status',
                'cannibalization_rejection_reason' => 'rejection_reason', 'cannibalization_reviewed_by' => 'reviewed_by',
                'cannibalization_reviewed_at' => 'reviewed_at', 'cannibalization_issue_report_id' => 'issue_report_id',
            ]],
        ];
    }

    public function externalWork()
    {
        return $this->hasOne(TicketSubIssueExternalWork::class, 'sub_issue_id', 'sub_issue_id');
    }

    public function partReview()
    {
        return $this->hasOne(TicketSubIssuePartReview::class, 'sub_issue_id', 'sub_issue_id');
    }
}
