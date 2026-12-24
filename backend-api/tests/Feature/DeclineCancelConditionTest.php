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

/** "Needs Repair" must never be left behind with no open ticket after a decline or cancel. */
class DeclineCancelConditionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $custodian;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $province = Province::create(['code' => 'TST', 'name' => 'Test Province']);
        $city = City::create(['province_id' => $province->id, 'code' => 'TSTC', 'name' => 'Test City']);
        $b = Barangay::create(['name' => 'Test Barangay', 'city_id' => $city->id])->id;
        $this->admin = User::factory()->create(['role' => 'Admin', 'roles' => ['Admin'], 'barangay_id' => $b]);
        $this->custodian = User::factory()->create(['role' => 'Custodian', 'roles' => ['Custodian'], 'barangay_id' => $b]);
        $category = VehicleCategory::create(['category_name' => 'Ambulance ' . uniqid(), 'description' => 'x']);
        $this->vehicle = Vehicle::create([
            'vehicle_name' => 'Test Ambulance', 'plate_number' => 'DCC-000001', 'category_id' => $category->category_id,
            'brand' => 'Toyota', 'model' => 'HiAce', 'year_model' => 2022, 'capacity' => '1000 kg',
            'vehicle_color' => 'White', 'current_location' => 'Main Depot', 'barangay_id' => $b,
            'condition' => 'Needs Repair',
        ]);
        Sanctum::actingAs($this->admin, ['*']);
    }

    private function ticket(string $status): MaintenanceTicket
    {
        return MaintenanceTicket::create([
            'vehicle_id' => $this->vehicle->vehicle_id, 'created_by' => $this->custodian->id,
            'ticket_title' => 'T', 'ticket_description' => 'x', 'priority' => 'Low',
            'status' => $status, 'assigned_custodian_id' => $this->custodian->id,
        ]);
    }

    #[Test]
    public function declining_the_only_ticket_resets_condition_to_good(): void
    {
        $t = $this->ticket('Pending Approval');
        $this->putJson("/api/tickets/{$t->ticket_id}/decline", ['decline_reason' => 'Not needed'])->assertOk();
        $this->assertSame('Good', $this->vehicle->fresh()->condition);
    }

    #[Test]
    public function declining_keeps_needs_repair_when_another_ticket_is_open(): void
    {
        $this->ticket('Open');
        $t = $this->ticket('Pending Approval');
        $this->putJson("/api/tickets/{$t->ticket_id}/decline", ['decline_reason' => 'Duplicate'])->assertOk();
        $this->assertSame('Needs Repair', $this->vehicle->fresh()->condition);
    }

    #[Test]
    public function cancelling_the_only_ticket_resets_condition_to_good(): void
    {
        $t = $this->ticket('Open');
        $this->putJson("/api/tickets/{$t->ticket_id}/cancel", ['closing_notes' => 'Not needed'])->assertOk();
        $this->assertSame('Good', $this->vehicle->fresh()->condition);
    }
}
