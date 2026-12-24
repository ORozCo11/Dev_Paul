<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\MaintenanceTicket;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleConditionCheck;
use App\Models\VehicleHistory;
use App\Models\VehicleIssueReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Ten sample vehicles for Barangay Guadalupe, Cebu City (plates GDP-5001 to GDP-5010), of mixed types and states.
 * Safe to run again: each vehicle is found by its plate number, so nothing is duplicated. Local/testing only.
 *
 *   php artisan db:seed --class=GuadalupeVehiclesSeeder
 */
class GuadalupeVehiclesSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            $this->command?->warn('GuadalupeVehiclesSeeder skipped: local/testing only.');
            return;
        }

        $barangay = Barangay::where('name', 'like', 'Guadalupe%')
            ->whereHas('city', fn ($q) => $q->where('name', 'Cebu City'))->first();
        if (!$barangay) {
            throw new RuntimeException('Barangay Guadalupe (Cebu City) not found; run the geographic seeders first.');
        }
        if (!VehicleCategory::where('category_name', 'Ambulance')->exists()) {
            $this->call(FleetReferenceSeeder::class);
        }
        $admin = User::where('barangay_id', $barangay->id)->where('role', 'Admin')->first();
        $custodian = User::where('barangay_id', $barangay->id)->where('role', 'Custodian')->first();

        // plate, type, name, brand, model, year, capacity, fuel, colour, condition, status, criticality
        $specs = [
            ['GDP-5001', 'Ambulance', 'Guadalupe Ambulance 2', 'Nissan', 'Urvan NV350', 2020, '8 pax', 'Diesel', 'White', 'Good', 'Available', 'Critical'],
            ['GDP-5002', 'Fire Truck', 'Guadalupe Fire Truck 2', 'Hino', 'Ranger Pumper', 2018, '3000 L', 'Diesel', 'Red', 'Good', 'Available', 'Critical'],
            ['GDP-5003', 'Patrol Vehicle', 'Guadalupe Patrol 1', 'Toyota', 'Hilux', 2021, '5 pax', 'Diesel', 'Blue / White', 'Good', 'Available', 'Important'],
            ['GDP-5004', 'Patrol Vehicle', 'Guadalupe Patrol 2', 'Mitsubishi', 'L200', 2019, '5 pax', 'Diesel', 'Blue / White', 'Needs Repair', 'Available', 'Important'],
            ['GDP-5005', 'Rescue Boat', 'Guadalupe Rescue Boat', 'Yamaha', 'Rubber Rescue Craft', 2020, '6 pax', 'Gasoline', 'Orange', 'Good', 'Available', 'Critical'],
            ['GDP-5006', 'Truck', 'Guadalupe Dump Truck', 'Isuzu', 'Forward Dump', 2017, '8 tons', 'Diesel', 'Yellow', 'Good', 'Available', 'Routine'],
            ['GDP-5007', 'Truck', 'Guadalupe Water Tanker', 'Fuso', 'Fighter Tanker', 2016, '6000 L', 'Diesel', 'White', 'Needs Repair', 'Available', 'Important'],
            ['GDP-5008', 'Van', 'Guadalupe Service Van', 'Toyota', 'HiAce GL Grandia', 2022, '12 pax', 'Diesel', 'Silver', 'Good', 'Available', 'Routine'],
            ['GDP-5009', 'Service Vehicle', 'Guadalupe Service Pickup', 'Ford', 'Ranger', 2018, '5 pax', 'Diesel', 'Gray', 'Good', 'Available', 'Routine'],
            ['GDP-5010', 'Service Vehicle', 'Guadalupe Utility Motorcycle', 'Honda', 'XRM 125', 2023, '2 pax', 'Gasoline', 'Black', 'Good', 'Available', 'Routine'],
        ];

        DB::transaction(function () use ($barangay, $admin, $custodian, $specs) {
            foreach ($specs as [$plate, $type, $name, $brand, $model, $year, $capacity, $fuel, $color, $condition, $status, $criticality]) {
                $vehicle = Vehicle::withoutGlobalScopes()->updateOrCreate(['plate_number' => $plate], [
                    'barangay_id' => $barangay->id, 'vehicle_name' => $name,
                    'category_id' => VehicleCategory::where('category_name', $type)->value('category_id'),
                    'brand' => $brand, 'model' => $model, 'year_model' => $year,
                    'capacity' => $capacity, 'vehicle_color' => $color, 'fuel_type' => $fuel,
                    'hull_material' => $type === 'Rescue Boat' ? 'Inflatable' : null,
                    'engine_type' => $type === 'Rescue Boat' ? 'Outboard' : null,
                    'current_location' => 'Guadalupe Barangay Hall',
                    'status' => $status, 'condition' => $condition, 'criticality' => $criticality,
                    'remarks' => 'Sample data: GuadalupeVehiclesSeeder.',
                ]);
                if ($vehicle->wasRecentlyCreated) {
                    VehicleHistory::create([
                        'vehicle_id' => $vehicle->vehicle_id, 'activity_type' => 'Vehicle Added',
                        'description' => 'Sample vehicle registered for the demo.', 'related_table' => 'vehicles',
                        'related_record_id' => (string) $vehicle->vehicle_id, 'updated_by' => $admin?->id,
                    ]);
                }
                // A vehicle that needs repair always has a ticket: the Custodian's inspection found the fault and a
                // proposal is waiting for the Admin. It stays Available until the Admin approves the proposal.
                if ($condition === 'Needs Repair' && $custodian && !MaintenanceTicket::where('vehicle_id', $vehicle->vehicle_id)->exists()) {
                    $summary = $type === 'Truck' ? 'Water tank leaks at the valve' : 'Engine overheats after a short run';
                    $check = VehicleConditionCheck::create([
                        'vehicle_id' => $vehicle->vehicle_id, 'condition_result' => 'Needs Repair',
                        'observations' => 'Sample inspection: '.$summary.'.', 'checked_by' => $custodian->id,
                    ]);
                    $issue = VehicleIssueReport::create([
                        'vehicle_id' => $vehicle->vehicle_id, 'issue_type' => $summary, 'issue_description' => $summary.'. Sample report.',
                        'severity_level' => 'Medium', 'reported_by' => $custodian->id, 'status' => 'Under Review',
                    ]);
                    $ticket = MaintenanceTicket::create([
                        'vehicle_id' => $vehicle->vehicle_id, 'created_by' => $custodian->id, 'assigned_custodian_id' => $custodian->id,
                        'issue_report_id' => $issue->issue_report_id, 'ticket_title' => 'pending', 'ticket_description' => $issue->issue_description,
                        'priority' => 'Medium', 'status' => 'Pending Approval',
                    ]);
                    $ticket->forceFill(['ticket_title' => MaintenanceTicket::composeTitle($ticket->display_number, $vehicle->vehicle_name, $summary)])->save();
                    $check->update(['resulting_ticket_id' => $ticket->ticket_id]);
                    VehicleHistory::create([
                        'vehicle_id' => $vehicle->vehicle_id, 'activity_type' => 'Ticket Proposed',
                        'description' => 'Maintenance proposal submitted for Admin review.', 'related_table' => 'maintenance_tickets',
                        'related_record_id' => (string) $ticket->ticket_id, 'updated_by' => $custodian->id,
                    ]);
                }
            }
        });

        $this->command?->info('Guadalupe vehicles: 10 sample vehicles (GDP-5001 to GDP-5010).');
    }
}
