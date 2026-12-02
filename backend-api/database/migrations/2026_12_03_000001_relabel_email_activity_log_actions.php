<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Entries that sent an e-mail were recorded as "Edit"; label them for what they did.
        DB::table('activity_logs')->where('module', 'Super Admin')->where('action', 'Edit')->where(function ($q) {
            $q->where('details', 'like', 'Emailed %')
                ->orWhere('details', 'like', 'Sent new temporary credentials%')
                ->orWhere('details', 'like', 'Sent a test email%')
                ->orWhere('details', 'like', '%and sent new temporary credentials%');
        })->update(['action' => 'Sent email']);
    }

    public function down(): void
    {
        DB::table('activity_logs')->where('action', 'Sent email')->update(['action' => 'Edit']);
    }
};
