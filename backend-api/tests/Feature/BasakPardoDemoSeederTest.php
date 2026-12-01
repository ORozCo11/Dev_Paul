<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\City;
use App\Models\Province;
use Database\Seeders\BasakPardoDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BasakPardoDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_a_full_demo_barangay_and_is_safe_to_run_twice(): void
    {
        $province = Province::create(['name' => 'Cebu', 'code' => '070220000']);
        $city = City::create(['name' => 'Cebu City', 'province_id' => $province->id]);
        $barangay = Barangay::create(['name' => 'Basak Pardo', 'city_id' => $city->id]);

        $this->seed(BasakPardoDemoSeeder::class);

        $this->assertSame(5, DB::table('users')->where('barangay_id', $barangay->id)->count());
        $vehicles = DB::table('vehicles')->where('barangay_id', $barangay->id)->pluck('vehicle_id');
        $this->assertCount(5, $vehicles);
        $statuses = DB::table('maintenance_tickets')->whereIn('vehicle_id', $vehicles)->pluck('status')->sort()->values()->all();
        $this->assertSame(['Active', 'Cancelled', 'Closed', 'Closed', 'Closed', 'Declined', 'For Verification', 'Pending Approval'], $statuses);
        $this->assertSame(7, DB::table('vehicle_maintenance_schedules')->whereIn('vehicle_id', $vehicles)->count());
        $this->assertSame(2, DB::table('vehicle_maintenance_schedules')->whereIn('vehicle_id', $vehicles)->where('status', 'Completed')->whereNotNull('resulting_ticket_id')->count());
        $this->assertSame('Decommissioned', DB::table('vehicles')->where('plate_number', 'BP-AM-03')->value('status'));
        $this->assertSame(1, DB::table('salvage_parts')->where('barangay_id', $barangay->id)->count());

        $this->seed(BasakPardoDemoSeeder::class);
        $this->assertSame(5, DB::table('vehicles')->where('barangay_id', $barangay->id)->count());
    }
}
