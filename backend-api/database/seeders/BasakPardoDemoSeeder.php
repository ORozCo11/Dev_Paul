<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\MaintenanceTicket;
use App\Models\Notification;
use App\Models\SalvagePart;
use App\Models\TicketSubIssue;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleConditionCheck;
use App\Models\VehicleHistory;
use App\Models\VehicleIssueReport;
use App\Models\VehicleMaintenanceSchedule;
use App\Models\VehicleReadinessCheck;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * A second demo barangay (Basak Pardo, Cebu City) with an Admin, two Custodians, two Maintenance
 * Personnel and a fleet that shows every state: tickets in each stage, schedules that are pending,
 * upcoming, overdue and completed (each completed one linked to its closed ticket), a decommissioned
 * vehicle with a salvage part, condition and readiness checks.
 *
 * Local/testing only. Safe to run again: it does nothing when the barangay already has its Admin.
 *   php artisan db:seed --class=BasakPardoDemoSeeder
 */
class BasakPardoDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            $this->command?->warn('BasakPardoDemoSeeder skipped: local/testing only.');
            return;
        }

        $barangay = Barangay::where('name', 'Basak Pardo')->whereHas('city', fn ($q) => $q->where('name', 'Cebu City'))->first();
        if (!$barangay) {
            $this->command?->warn('Basak Pardo (Cebu City) is not loaded; run the geography seeders first.');
            return;
        }
        if (User::where('barangay_id', $barangay->id)->where('email', 'admin.basakpardo@barangay.gov')->exists()) {
            $this->command?->info('Basak Pardo demo already present; nothing changed.');
            return;
        }

        $this->call(FleetReferenceSeeder::class);

        DB::transaction(function () use ($barangay) {
            $make = fn (string $email, string $name, string $role, string $password, string $phone) => User::create([
                'name' => $name, 'email' => $email, 'password' => Hash::make($password), 'role' => $role, 'roles' => [$role],
                'barangay_id' => $barangay->id, 'city_id' => $barangay->city_id, 'phone' => $phone,
                'address' => 'Basak Pardo, Cebu City, Cebu', 'is_active' => true, 'approved_at' => now(),
            ]);
            $admin = $make('admin.basakpardo@barangay.gov', 'Basak Pardo Admin', 'Admin', 'admin123', '09170000001');
            $c1 = $make('custodian.basakpardo@barangay.gov', 'Custodian Ana', 'Custodian', 'custodian123', '09170000002');
            $c2 = $make('custodian2.basakpardo@barangay.gov', 'Custodian Ben', 'Custodian', 'custodian123', '09170000003');
            $m1 = $make('maintenance.basakpardo@barangay.gov', 'Mechanic Carlo', 'Maintenance Personnel', 'maintenance123', '09170000004');
            $m2 = $make('maintenance2.basakpardo@barangay.gov', 'Mechanic Dina', 'Maintenance Personnel', 'maintenance123', '09170000005');

            $cat = fn (string $name) => VehicleCategory::where('category_name', $name)->value('category_id');
            $mk = function (string $plate, string $name, string $category, string $brand, string $model, int $year, string $photo) use ($barangay, $cat) {
                return Vehicle::withoutGlobalScopes()->create([
                    'barangay_id' => $barangay->id, 'plate_number' => $plate, 'vehicle_name' => $name, 'category_id' => $cat($category),
                    'brand' => $brand, 'model' => $model, 'year_model' => $year, 'capacity' => '8 pax', 'vehicle_color' => 'White / Red',
                    'fuel_type' => 'Diesel', 'current_location' => 'Basak Pardo Barangay Hall', 'status' => 'Available', 'condition' => 'Good',
                    'criticality' => 'Critical', 'remarks' => 'Demo vehicle (BasakPardoDemoSeeder).',
                    'photo_url' => rtrim(config('app.url'), '/').'/mockups/vehicles/'.$photo,
                ]);
            };
            $v1 = $mk('BP-FT-01', 'Basak Pumper 1', 'Fire Truck', 'Pierce', 'Enforcer Pumper', 2018, 'firetruck-01-pierce-pumper.jpg');
            $v2 = $mk('BP-FT-02', 'Basak Ladder 2', 'Fire Truck', 'Pierce', 'Aerial Ladder', 2020, 'firetruck-03-ladder-28.jpg');
            $v3 = $mk('BP-AM-01', 'Basak Ambulance 1', 'Ambulance', 'Toyota', 'HiAce EMS', 2023, 'ambulance-01-hiace-carryboy.jpg');
            $v4 = $mk('BP-AM-02', 'Basak Ambulance 2', 'Ambulance', 'Ford', 'E-450 Rescue', 2020, 'ambulance-03-ford-eseries.jpg');
            $v5 = $mk('BP-AM-03', 'Old Ambulance', 'Ambulance', 'Mercedes-Benz', 'Sprinter', 2008, 'ambulance-02-sprinter.jpg');
            foreach ([$v1, $v2, $v3, $v4, $v5] as $v) {
                $this->history($v, 'Vehicle Added', 'Demo vehicle registered.', 'vehicles', $v->vehicle_id, $admin);
            }

            // ---- tickets in every stage
            $active = $this->ticket($v1, $c1, 'Active', 'Water pump pressure drops during testing', 'High', 3);
            $active->update(['assigned_mechanic_id' => $m1->id, 'assigned_at' => now()->subDay(), 'down_since' => now()->subDay()]);
            $this->line($active, 'Replace leaking pump seal', 'Pump Repair', 'Under Repair', $admin, $m1);
            $this->notice($m1, 'Maintenance Assigned to You', 'Repair the fire truck pump seal.', 'mechanic_assigned', ['ticket_id' => $active->ticket_id]);

            $verify = $this->ticket($v3, $c1, 'For Verification', 'Emergency warning lights intermittent', 'High', 3);
            $verify->update(['assigned_mechanic_id' => $m1->id, 'assigned_at' => now()->subDays(2), 'down_since' => now()->subDays(2)]);
            $line = $this->line($verify, 'Replace lightbar relay and test wiring', 'Electrical Repair', 'For Inspection', $admin, $m1);
            $line->update(['repair_logs' => 'Replaced relay and secured wiring; ready for Custodian testing.', 'parts_used' => 'Lightbar relay - 1 pc', 'maintenance_cost' => 850, 'repair_started_at' => now()->subDay()->toDateString(), 'repair_completed_at' => now()->toDateString()]);
            $this->notice($c1, 'Repair Ready for Verification', 'Test the ambulance warning lights and record your verdict.', 'repairs_completed', ['ticket_id' => $verify->ticket_id]);

            $pending = $this->ticket($v4, $c2, 'Pending Approval', 'Air conditioning loses cooling', 'Medium', 2);
            $pl = $this->line($pending, 'Diagnose refrigerant leak at the shop', 'Air Conditioning Repair', 'Open', $admin);
            $pl->update(['repair_type' => 'external', 'external_reason' => 'Needs specialized shop equipment (e.g. alignment, A/C recovery, dyno)', 'external_work_scope' => 'Leak-test the A/C circuit and give an estimate.', 'external_vendor' => 'Cebu Auto Aircon', 'external_estimated_cost' => 3500]);
            $this->notice($admin, 'Maintenance Ticket Proposed', 'Review the ambulance external-shop proposal.', 'ticket_proposed', ['ticket_id' => $pending->ticket_id]);

            $declined = $this->ticket($v2, $c1, 'Declined', 'Repaint request', 'Low', 9, false);
            $declined->forceFill(['decline_reason' => 'Cosmetic only; not a readiness issue.'])->save();
            $this->ticket($v2, $c1, 'Cancelled', 'Duplicate report: siren volume', 'Low', 6, false);
            $closedOil = $this->closed($v2, $c1, $m2, $admin, 'Preventive Maintenance - Oil Change', 20);
            $closedTyre = $this->closed($v4, $c2, $m2, $admin, 'Preventive Maintenance - Tire Rotation', 28);
            $this->closed($v2, $c1, $m1, $admin, 'Brake pads replaced', 14);

            // ---- schedules: pending, upcoming, overdue, completed (with their ticket), cancelled
            $this->schedule($v3, 'Electrical Inspection', 4, 'Pending Approval', $c1, $m2);
            $this->schedule($v2, 'Preventive Maintenance', 5, 'Scheduled', $c1, $m2, 3);
            $this->schedule($v4, 'Preventive Maintenance', -3, 'Scheduled', $c2, $m1);
            $this->schedule($v1, 'Pump Repair', -1, 'Scheduled', $c1, $m1, null, $active);
            $this->schedule($v2, 'Oil Change', -20, 'Completed', $c1, $m2, null, $closedOil);
            $this->schedule($v4, 'Tire Rotation', -28, 'Completed', $c2, $m2, null, $closedTyre);
            $this->schedule($v3, 'Tire Rotation', 10, 'Cancelled', $c1, $m1);

            // ---- a retired vehicle with a salvage part
            $v5->forceFill(['status' => 'Decommissioned', 'condition' => 'Needs Repair', 'decommissioned_at' => now()->subDays(12), 'decommissioned_by' => $admin->id, 'decommission_reason' => 'Frame cracked; uneconomical to repair.'])->save();
            $this->history($v5, 'Decommissioned', 'Frame cracked; uneconomical to repair.', 'vehicles', $v5->vehicle_id, $admin);
            SalvagePart::create(['barangay_id' => $barangay->id, 'vehicle_id' => $v5->vehicle_id, 'part_name' => 'Alternator', 'category' => 'Electrical', 'part_condition' => 'Good', 'quantity' => 2, 'quantity_available' => 2, 'storage_location' => 'Shelf A', 'logged_by' => $m1->id]);

            // ---- condition and readiness checks for the vehicles that are in service
            foreach ([$v1, $v2, $v3, $v4] as $v) {
                $v->refresh();
                VehicleConditionCheck::create(['vehicle_id' => $v->vehicle_id, 'condition_result' => $v->condition, 'observations' => 'Demo inspection: '.$v->condition.'.', 'checked_by' => $c1->id]);
            }
            foreach ([$v2] as $v) {
                VehicleReadinessCheck::create(['vehicle_id' => $v->vehicle_id, 'checked_by' => $c1->id, 'checklist' => array_map(fn ($i) => ['item' => $i, 'passed' => true], ['Fuel sufficient', 'Engine starts', 'Water tank filled', 'Pump operates', 'Hoses checked', 'Lights and siren operate']), 'all_passed' => true, 'notes' => 'Demo readiness check.', 'checked_at' => now()]);
            }
        });

        $this->command?->info('Basak Pardo demo ready. Sign in: admin.basakpardo@barangay.gov / admin123 (Custodian custodian.basakpardo@barangay.gov / custodian123, Mechanic maintenance.basakpardo@barangay.gov / maintenance123).');
    }

    /** A proposal or job on a vehicle. $live moves the vehicle to Needs Repair; finished/declined history leaves it alone. */
    private function ticket(Vehicle $vehicle, User $custodian, string $status, string $summary, string $priority, int $daysAgo, bool $live = true): MaintenanceTicket
    {
        $issue = VehicleIssueReport::create([
            'vehicle_id' => $vehicle->vehicle_id, 'issue_type' => $summary, 'issue_description' => $summary.'. Demo report.',
            'severity_level' => $priority, 'reported_by' => $custodian->id,
            'status' => $live ? ($status === 'Pending Approval' ? 'Under Review' : 'In Maintenance') : 'Resolved',
        ]);
        $issue->forceFill(['created_at' => now()->subDays($daysAgo + 1)])->save();
        $ticket = MaintenanceTicket::create([
            'vehicle_id' => $vehicle->vehicle_id, 'created_by' => $custodian->id, 'assigned_custodian_id' => $custodian->id,
            'issue_report_id' => $issue->issue_report_id, 'ticket_title' => 'pending', 'ticket_description' => $issue->issue_description,
            'priority' => $priority, 'status' => $status,
        ]);
        $ticket->forceFill([
            'ticket_title' => MaintenanceTicket::composeTitle($ticket->display_number, $vehicle->vehicle_name, $summary),
            'created_at' => now()->subDays($daysAgo),
        ])->save();
        if ($live) {
            $vehicle->update([
                'status' => $status === 'Pending Approval' ? 'Available' : 'Under Maintenance', 'condition' => 'Needs Repair',
                'estimated_return_date' => $status === 'Pending Approval' ? null : now()->addDays(2)->toDateString(),
            ]);
            $this->history($vehicle, 'Issue Reported', $summary, 'vehicle_issue_reports', $issue->issue_report_id, $custodian);
        }
        return $ticket;
    }

    /** A finished, verified ticket with its work item Done. */
    private function closed(Vehicle $vehicle, User $custodian, User $mechanic, User $admin, string $summary, int $daysAgo): MaintenanceTicket
    {
        $ticket = $this->ticket($vehicle, $custodian, 'Closed', $summary, 'Low', $daysAgo, false);
        $ticket->forceFill(['assigned_mechanic_id' => $mechanic->id, 'closed_by' => $custodian->id, 'closed_at' => now()->subDays($daysAgo - 1)])->save();
        $line = $this->line($ticket, 'Scheduled Maintenance', 'Preventive Maintenance', 'Done', $admin, $mechanic);
        $line->update(['repair_logs' => 'Service completed and tested.', 'maintenance_cost' => 600, 'repair_started_at' => now()->subDays($daysAgo)->toDateString(), 'repair_completed_at' => now()->subDays($daysAgo)->toDateString()]);
        return $ticket;
    }

    private function line(MaintenanceTicket $ticket, string $title, string $type, string $status, User $admin, ?User $mechanic = null): TicketSubIssue
    {
        $line = TicketSubIssue::create([
            'ticket_id' => $ticket->ticket_id, 'issue_report_id' => $ticket->issue_report_id, 'created_by' => $ticket->created_by,
            'title' => $title, 'maintenance_type' => $type, 'repair_type' => 'in_house', 'status' => $status,
            'assigned_mechanic_id' => $mechanic?->id, 'mechanic_assigned_by' => $mechanic ? $admin->id : null,
            'mechanic_assigned_at' => $mechanic ? now()->subDay() : null,
        ]);
        $line->forceFill(['created_at' => $ticket->created_at])->save();
        return $line;
    }

    private function schedule(Vehicle $vehicle, string $type, int $days, string $status, User $custodian, User $mechanic, ?int $recurrence = null, ?MaintenanceTicket $ticket = null): VehicleMaintenanceSchedule
    {
        return VehicleMaintenanceSchedule::create([
            'vehicle_id' => $vehicle->vehicle_id, 'maintenance_type' => $type,
            'scheduled_date' => now('Asia/Manila')->addDays($days)->toDateString(), 'scheduled_time' => '09:00:00',
            'service_location' => $vehicle->current_location, 'status' => $status, 'created_by' => $custodian->id,
            'assigned_to' => $mechanic->id, 'recurrence_months' => $recurrence,
            'notes' => 'Demo '.strtolower($status).' service.', 'resulting_ticket_id' => $ticket?->ticket_id, 'due_notified_at' => $ticket ? now()->subDay() : null,
        ]);
    }

    private function notice(User $user, string $title, string $message, string $type, array $links): void
    {
        Notification::create($links + ['user_id' => $user->id, 'title' => $title, 'message' => $message, 'type' => $type]);
    }

    private function history(Vehicle $vehicle, string $type, string $description, string $table, int $id, User $user): void
    {
        VehicleHistory::create([
            'vehicle_id' => $vehicle->vehicle_id, 'activity_type' => $type, 'description' => $description,
            'related_table' => $table, 'related_record_id' => (string) $id, 'updated_by' => $user->id,
        ]);
    }
}
