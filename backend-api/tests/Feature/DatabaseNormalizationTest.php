<?php

namespace Tests\Feature;

use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleHub;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The repeating groups and sub-process columns live in their own tables (1NF to BCNF), while the models
 * keep reading and writing them under the old attribute names.
 */
class DatabaseNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_old_repeating_group_and_sub_process_columns_are_gone_from_their_parent_tables(): void
    {
        $gone = [
            'vehicles' => ['custom_values', 'decommission_status', 'decommission_proposed_by_name', 'decommission_reason'],
            'ticket_sub_issues' => ['prior_mechanic_ids', 'external_cycles', 'work_history', 'attachment_files', 'functional_test', 'external_vendor', 'cannibalization_status'],
            'maintenance_tickets' => ['decision_history', 'custodian_reassigned_at'],
            'vehicle_hubs' => ['match_names'],
            'vehicle_readiness_checks' => ['checklist'],
            'vehicle_type_fields' => ['options'],
            'cannibalization_records' => ['evidence_urls'],
        ];
        foreach ($gone as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column} should have moved to its own table");
            }
        }
    }

    private function vehicle(string $plate, array $extra = []): Vehicle
    {
        $category = VehicleCategory::firstOrCreate(['category_name' => 'Truck'], ['description' => 't']);

        return Vehicle::create(['vehicle_name' => 'Unit', 'plate_number' => $plate, 'category_id' => $category->category_id, 'brand' => 'Isuzu', 'model' => 'N', 'year_model' => 2005, 'capacity' => '2', 'vehicle_color' => 'Red', 'current_location' => 'Depot'] + $extra);
    }

    public function test_a_map_and_a_list_round_trip_through_their_child_tables(): void
    {
        $vehicle = $this->vehicle('NRM 001', ['custom_values' => ['tank_capacity' => '4000', 'pump' => 'Rear']]);
        $this->assertSame(2, DB::table('vehicle_custom_values')->where('vehicle_id', $vehicle->vehicle_id)->count());
        $this->assertSame(['tank_capacity' => '4000', 'pump' => 'Rear'], Vehicle::find($vehicle->vehicle_id)->custom_values);

        $vehicle->update(['custom_values' => ['pump' => 'Front']]);
        $this->assertSame(['pump' => 'Front'], $vehicle->fresh()->custom_values);
        $this->assertSame(1, DB::table('vehicle_custom_values')->count());

        $hub = VehicleHub::create(['name' => 'Hall', 'label' => 'Hall', 'hub_key' => 'hall', 'lat' => 10.3, 'lng' => 123.9, 'match_names' => ['hall', 'barangay hall']]);
        $this->assertSame(['hall', 'barangay hall'], VehicleHub::find($hub->hub_id)->match_names);
        $this->assertSame(2, DB::table('vehicle_hub_aliases')->where('hub_id', $hub->hub_id)->count());
    }

    public function test_split_columns_are_stored_in_the_one_to_one_table_and_read_back_under_their_old_names(): void
    {
        $vehicle = $this->vehicle('NRM 002');
        $vehicle->update(['decommission_status' => 'Proposed', 'decommission_proposal_reason' => 'Engine seized']);

        $this->assertSame('Proposed', DB::table('vehicle_decommissions')->where('vehicle_id', $vehicle->vehicle_id)->value('status'));
        $fresh = Vehicle::find($vehicle->vehicle_id);
        $this->assertSame('Proposed', $fresh->decommission_status);
        $this->assertSame('Engine seized', $fresh->decommission_proposal_reason);
        $this->assertTrue(Vehicle::whereHas('decommission', fn ($d) => $d->where('status', 'Proposed'))->whereKey($vehicle->vehicle_id)->exists());

        $vehicle->delete();
        $this->assertSame(0, DB::table('vehicle_decommissions')->count(), 'the child row follows its parent');
    }
}
