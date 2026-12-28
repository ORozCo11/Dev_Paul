<?php

namespace App\Models;

use App\Models\Concerns\HasBarangayNumber;

use App\Models\Concerns\BelongsToBarangay;
use App\Models\Concerns\NormalizesColumns;
use Illuminate\Database\Eloquent\Model;

class Vehicle extends Model
{
    use NormalizesColumns;
    use BelongsToBarangay;
    use HasBarangayNumber;

    protected $primaryKey = 'vehicle_id';

    /** Plates are kept in one shape (trimmed, single spaces, capitals) so "qa 1121-x" and "QA 1121-X" are the same plate. */
    public function setPlateNumberAttribute($value): void
    {
        $this->attributes['plate_number'] = $value === null ? null : mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) $value)));
    }

    protected $fillable = [
        'readiness_invalidated_at',
        'custom_values',
        'criticality',
        'vehicle_name',
        'plate_number',
        'category_id',
        'barangay_id',
        'brand',
        'model',
        'year_model',
        'capacity',
        'acquisition_cost',
        'fuel_type',
        'hull_material',
        'engine_type',
        'vehicle_color',
        'current_location',
        'photo_url',
        'remarks',
        'status',
        'condition',
        'estimated_return_date',
        'archived_at',
        'archived_by',
        // Gap 4 — end-of-life (decommission)
        'decommission_reason',
        'decommissioned_by',
        'decommissioned_at',
        'salvage_completed_at',
        'salvage_completed_by',
        'decommission_status',
        'decommission_proposal_reason',
        'decommission_proposed_by',
        'decommission_proposed_at',
        'decommission_decline_reason',
        'decommission_declined_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $vehicle) {
            if (($vehicle->isDirty('status') && $vehicle->status === 'Under Maintenance')
                || ($vehicle->isDirty('condition') && $vehicle->condition !== 'Good')) {
                $vehicle->readiness_invalidated_at = now();
            }
        });
    }

    protected $casts = [
        'readiness_invalidated_at' => 'datetime',
        'archived_at' => 'datetime',
        'decommissioned_at' => 'datetime',
        // Serialize as a plain Y-m-d string so it binds directly to a
        // native <input type="date"> on the frontend.
        'estimated_return_date' => 'date:Y-m-d',
    ];

    public function category()
    {
        return $this->belongsTo(VehicleCategory::class, 'category_id', 'category_id');
    }

    public function archivedBy()
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function decommissionedBy()
    {
        return $this->belongsTo(User::class, 'decommissioned_by');
    }

    public function schedules()
    {
        return $this->hasMany(VehicleMaintenanceSchedule::class, 'vehicle_id', 'vehicle_id');
    }

    // Admin's per-vehicle override, else the Vehicle Category's default.
    public function effectiveCriticality(): string
    {
        return $this->criticality ?: ($this->category?->default_criticality ?: 'Normal');
    }

    // Notes still current: those written since the vehicle was last confirmed ready.
    public function readinessNotes()
    {
        return $this->hasMany(VehicleReadinessNote::class, 'vehicle_id', 'vehicle_id')->whereNull('cleared_at')->latest('id');
    }

    public function readinessChecks()
    {
        return $this->hasMany(VehicleReadinessCheck::class, 'vehicle_id', 'vehicle_id');
    }

    public function tickets()
    {
        return $this->hasMany(MaintenanceTicket::class, 'vehicle_id', 'vehicle_id');
    }

    public function issueReports()
    {
        return $this->hasMany(VehicleIssueReport::class, 'vehicle_id', 'vehicle_id');
    }

    public function maintenanceRecords()
    {
        return $this->hasMany(VehicleMaintenanceRecord::class, 'vehicle_id', 'vehicle_id');
    }

    public function histories()
    {
        return $this->hasMany(VehicleHistory::class, 'vehicle_id', 'vehicle_id');
    }

    public function documents()
    {
        return $this->hasMany(VehicleDocument::class, 'vehicle_id', 'vehicle_id');
    }

    protected function childTables(): array
    {
        return ['custom_values' => ['table' => 'vehicle_custom_values', 'fk' => 'vehicle_id', 'kind' => 'map', 'key' => 'field_key', 'value' => 'field_value']];
    }

    protected function splitTables(): array
    {
        return [
            'decommission' => ['table' => 'vehicle_decommissions', 'fk' => 'vehicle_id', 'attributes' => [
                'decommission_status' => 'status', 'decommission_reason' => 'reason', 'decommissioned_by' => 'decommissioned_by',
                'decommissioned_at' => 'decommissioned_at', 'decommission_proposal_reason' => 'proposal_reason',
                'decommission_proposed_by' => 'proposed_by', 'decommission_proposed_at' => 'proposed_at',
                'decommission_decline_reason' => 'decline_reason', 'decommission_declined_at' => 'declined_at',
            ]],
        ];
    }

    public function decommission()
    {
        return $this->hasOne(VehicleDecommission::class, 'vehicle_id', 'vehicle_id');
    }

    /** The proposer's name is not stored; it is read from the account that proposed it. */
    public function getDecommissionProposedByNameAttribute(): ?string
    {
        return $this->decommission_proposed_by ? User::find($this->decommission_proposed_by)?->name : null;
    }
}
