<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Normalization review: these relationships were plain number columns, so the database did not protect them.
 * Each one becomes a real foreign key. A required column (NOT NULL) is restricted on delete, an optional one is
 * cleared, and a salvage part goes with its vehicle. Columns that already have a key are skipped, and a row whose
 * target no longer exists is cleared first (optional columns only) so the key can be added.
 *
 * Left alone on purpose: ticket_archive_logs.ticket_id / vehicle_id (the archive must outlive them) and the
 * audit-style references activity_logs.affected_record_id and vehicle_histories.related_record_id (they point at
 * different tables depending on the row).
 */
return new class extends Migration
{
    /** table, column, referenced table, referenced column, on delete (cascade | restrict | null) */
    private array $keys = [
        ['salvage_parts', 'vehicle_id', 'vehicles', 'vehicle_id', 'cascade'],
        ['salvage_parts', 'barangay_id', 'barangays', 'id', 'null'],
        ['salvage_parts', 'logged_by', 'users', 'id', 'null'],
        ['cannibalization_records', 'source_vehicle_id', 'vehicles', 'vehicle_id', 'restrict'],
        ['cannibalization_records', 'destination_vehicle_id', 'vehicles', 'vehicle_id', 'null'],
        ['cannibalization_records', 'recorded_by', 'users', 'id', 'restrict'],
        ['cannibalization_records', 'ticket_id', 'maintenance_tickets', 'ticket_id', 'null'],
        ['managed_files', 'barangay_id', 'barangays', 'id', 'null'],
        ['managed_files', 'uploaded_by', 'users', 'id', 'null'],
        ['vehicle_imports', 'barangay_id', 'barangays', 'id', 'null'],
        ['vehicle_maintenance_records', 'ticket_sub_issue_id', 'ticket_sub_issues', 'sub_issue_id', 'null'],
        ['ticket_sub_issue_external_cycles', 'handled_by', 'users', 'id', 'null'],
        ['ticket_sub_issue_external_cycles', 'received_by', 'users', 'id', 'null'],
        ['vehicles', 'salvage_completed_by', 'users', 'id', 'null'],
        ['ticket_sub_issues', 'deferred_by', 'users', 'id', 'null'],
        ['ticket_sub_issues', 'deferred_issue_report_id', 'vehicle_issue_reports', 'issue_report_id', 'null'],
        ['ticket_sub_issues', 'returned_to_admin_by', 'users', 'id', 'null'],
    ];

    public function up(): void
    {
        // MySQL is the real database. SQLite (used only by the automated tests) can add a key to an existing table
        // only by rebuilding it, which drops that table's CHECK rules, so it is skipped there.
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }
        foreach ($this->keys as [$table, $column, $refTable, $refColumn, $onDelete]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column) || $this->hasKey($table, $column)) {
                continue;
            }
            if ($onDelete !== 'restrict') {
                // Optional column: clear any value that points at a row that no longer exists.
                DB::table($table)->whereNotNull($column)
                    ->whereNotIn($column, DB::table($refTable)->select($refColumn))
                    ->update([$column => null]);
            }
            Schema::table($table, function ($blueprint) use ($column, $refTable, $refColumn, $onDelete) {
                $fk = $blueprint->foreign($column)->references($refColumn)->on($refTable);
                match ($onDelete) {
                    'cascade' => $fk->cascadeOnDelete(),
                    'null' => $fk->nullOnDelete(),
                    default => $fk->restrictOnDelete(),
                };
            });
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }
        foreach ($this->keys as [$table, $column]) {
            if (Schema::hasTable($table) && $this->hasKey($table, $column)) {
                Schema::table($table, fn ($blueprint) => $blueprint->dropForeign([$column]));
            }
        }
    }

    private function hasKey(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $key) {
            if (in_array($column, $key['columns'], true)) {
                return true;
            }
        }
        return false;
    }
};
