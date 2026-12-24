<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\City;
use App\Models\MaintenanceTicket;
use App\Models\Province;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A service cannot be scheduled on a vehicle that still has an open ticket. */
class ScheduleOpenTicketRuleTest extends TestCase
{
    use RefreshDatabase;

    private User $custodian;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $province = Province::create(['code' => 'TST', 'name' => 'Test Province']);
        $city = City::create(['province_id' => $province->id, 'code' => 'TSTC', 'name' => 'Test City']);
        $barangayId = Barangay::create(['name' => 'Test Barangay', 'city_id' => $city->id])->id;
        $this->custodian = User::factory()->create(['role' => 'Custodian', 'roles' => ['Custodian'], 'barangay_id' => $barangayId]);
        $category = VehicleCategory::create(['category_name' => 'Ambulance ' . uniqid(), 'description' => 'x']);
        $this->vehicle = Vehicle::create([
            'vehicle_name' => 'Test Ambulance', 'plate_number' => 'SOT-000001', 'category_id' => $category->category_id,
            'brand' => 'Toyota', 'model' => 'HiAce', 'year_model' => 2022, 'capacity' => '1000 kg',
            'vehicle_color' => 'White', 'current_location' => 'Main Depot', 'barangay_id' => $barangayId,
        ]);
        Sanctum::actingAs($this->custodian, ['*']);
    }

    private function ticket(string $status): MaintenanceTicket
    {
        return MaintenanceTicket::create([
            'vehicle_id' => $this->vehicle->vehicle_id, 'created_by' => $this->custodian->id,
            'ticket_title' => 'T', 'ticket_description' => 'x', 'priority' => 'Low',
            'status' => $status, 'assigned_custodian_id' => $this->custodian->id,
        ]);
    }

    private function book()
    {
        return $this->postJson('/api/maintenance-schedules', [
            'vehicle_id' => $this->vehicle->vehicle_id, 'maintenance_type' => 'Oil Change', 'scheduled_date' => '2030-08-01',
        ]);
    }

    private function blockReason(): ?string
    {
        $row = collect($this->getJson('/api/lookups')->assertOk()->json('vehicles'))->firstWhere('vehicle_id', $this->vehicle->vehicle_id);

        return $row['schedule_block_reason'] ?? null;
    }

    #[Test]
    public function a_vehicle_with_a_proposal_or_active_ticket_cannot_be_scheduled(): void
    {
        $ticket = $this->ticket('Pending Approval');
        $this->assertSame('Has an open ticket', $this->blockReason());
        $this->book()->assertUnprocessable();

        $ticket->update(['status' => 'Active']);
        $this->book()->assertUnprocessable();
    }

    #[Test]
    public function a_vehicle_with_no_open_ticket_can_be_scheduled_and_declined_or_closed_tickets_do_not_block(): void
    {
        $this->assertNull($this->blockReason());
        $this->ticket('Declined');
        $this->ticket('Closed');
        $this->assertNull($this->blockReason());
        $this->book()->assertCreated();
    }
}
