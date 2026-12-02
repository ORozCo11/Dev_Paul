<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ConcernReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConcernContactAndEmailLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_must_be_an_email_or_a_philippine_mobile_number(): void
    {
        foreach (['abc', '12345', '0812345678', 'name@', '09123'] as $bad) {
            $this->postJson('/api/concern-reports', ['concern_type' => 'Other', 'description' => 'QA', 'reporter_contact' => $bad])->assertUnprocessable()->assertJsonValidationErrors('reporter_contact');
        }
        foreach (['', 'resident@example.com', '09171234567', '0917 123 4567', '+639171234567'] as $good) {
            $this->postJson('/api/concern-reports', ['concern_type' => 'Other', 'description' => 'QA', 'reporter_contact' => $good])->assertCreated();
        }
    }

    public function test_emailing_a_reporter_is_logged_as_sent_email(): void
    {
        $admin = User::factory()->create(['role' => 'Super Admin']);
        Sanctum::actingAs($admin);
        $report = ConcernReport::create(['concern_type' => 'Other', 'description' => 'Help', 'status' => 'Open', 'reporter_contact' => 'resident@example.com']);
        $this->postJson("/api/superadmin/concern-reports/{$report->id}/email", ['subject' => 'Hello', 'message' => 'We received your report.', 'kind' => 'acknowledge'])->assertOk();
        $this->assertTrue(ActivityLog::where('action', 'Sent email')->where('details', 'like', 'Emailed the reporter%')->exists());
    }

    public function test_one_person_cannot_be_admin_of_two_barangays(): void
    {
        $super = User::factory()->create(['role' => 'Super Admin']);
        Sanctum::actingAs($super);
        $province = \App\Models\Province::create(['code' => 'DP', 'name' => 'DP Province']);
        $city = \App\Models\City::create(['code' => 'DP-C', 'name' => 'DP City', 'province_id' => $province->id]);
        $a = \App\Models\Barangay::create(['name' => 'Adlaon', 'city_id' => $city->id, 'psgc_code' => '9999900011']);
        $b = \App\Models\Barangay::create(['name' => 'Bonbon', 'city_id' => $city->id, 'psgc_code' => '9999900012']);
        $this->postJson("/api/superadmin/barangays/{$a->id}/admin", ['name' => 'Precious Dignos', 'email' => 'p1@example.test'])->assertCreated();
        $this->postJson("/api/superadmin/barangays/{$b->id}/admin", ['name' => ' precious dignos ', 'email' => 'p2@example.test'])->assertUnprocessable();
    }
}
