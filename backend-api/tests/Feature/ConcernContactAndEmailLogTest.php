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

    public function test_a_reporter_with_an_email_gets_an_automatic_acknowledgement(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->postJson('/api/concern-reports', ['concern_type' => 'Other', 'description' => 'QA', 'reporter_contact' => 'resident@example.com'])->assertCreated();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ConcernReplyMail::class, fn ($m) => $m->hasTo('resident@example.com'));
        $this->assertNotNull(ConcernReport::first()->acknowledged_email_at);

        $this->postJson('/api/concern-reports', ['concern_type' => 'Other', 'description' => 'QA', 'reporter_contact' => '09171234567'])->assertCreated();
        \Illuminate\Support\Facades\Mail::assertSentCount(1);
    }

    public function test_a_mail_failure_does_not_lose_the_concern(): void
    {
        \Illuminate\Support\Facades\Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        $this->postJson('/api/concern-reports', ['concern_type' => 'Other', 'description' => 'QA', 'reporter_contact' => 'resident@example.com'])->assertCreated();
        $this->assertSame(1, ConcernReport::count());
        $this->assertNull(ConcernReport::first()->acknowledged_email_at);
    }
}
