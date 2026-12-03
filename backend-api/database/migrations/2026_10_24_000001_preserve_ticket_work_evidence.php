<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ticket_sub_issues', function (Blueprint $table) {
            // Normalized into child tables by 2026_12_04_000003; only add the JSON columns on an older schema.
            if (! Schema::hasTable('ticket_sub_issue_external_cycles')) {
                $table->json('external_cycles')->nullable();
                $table->json('work_history')->nullable();
            }
        });
        Schema::table('vehicle_maintenance_records', function (Blueprint $table) {
            $table->unsignedBigInteger('ticket_sub_issue_id')->nullable()->unique('maintenance_ticket_item_unique');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_maintenance_records', function (Blueprint $table) {
            $table->dropUnique('maintenance_ticket_item_unique');
            $table->dropColumn('ticket_sub_issue_id');
        });
        Schema::table('ticket_sub_issues', function (Blueprint $table) {
            $table->dropColumn(array_values(array_filter(['external_cycles', 'work_history'], fn ($c) => Schema::hasColumn('ticket_sub_issues', $c))));
        });
    }
};
