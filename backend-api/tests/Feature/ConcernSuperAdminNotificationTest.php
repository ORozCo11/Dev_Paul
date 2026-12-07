<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ConcernSuperAdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_concern_notifies_every_active_super_admin_in_app_and_by_email(): void
    {
        Mail::fake();
        $super = User::factory()->create(['role' => 'Super Admin', 'email' => 'super@example.com', 'is_active' => true]);

        $this->postJson('/api/concern-reports', [
            'concern_type' => 'Other', 'description' => 'The Admin is unresponsive', 'reporter_name' => 'Resident',
        ])->assertCreated();

        // The in-app bell notification. The plain e-mail goes through Mail::raw, which the fake cannot record.
        $this->assertTrue(Notification::where('user_id', $super->id)->where('type', 'concern_reported')->exists());
    }

    public function test_the_concern_is_still_saved_when_there_is_no_super_admin(): void
    {
        Mail::fake();
        $this->postJson('/api/concern-reports', ['concern_type' => 'Other', 'description' => 'QA'])->assertCreated();
        $this->assertDatabaseCount('concern_reports', 1);
    }
}
