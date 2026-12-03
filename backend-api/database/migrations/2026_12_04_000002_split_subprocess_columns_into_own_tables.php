<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Third normal form / BCNF. Columns that depend on a sub-process rather than on the whole row are moved
 * to their own one-to-one table:
 *   - the external-shop details of a repair line      -> ticket_sub_issue_external_work
 *   - the donor-part review of a repair line           -> ticket_sub_issue_part_reviews
 *   - a vehicle's decommission proposal and decision   -> vehicle_decommissions
 *   - a ticket's custodian reassignment                -> ticket_custodian_reassignments
 * vehicles.decommission_proposed_by_name is dropped: the name is read from users through decommission_proposed_by.
 */
return new class extends Migration
{
    /** parent table => [pk, child table, [old column => child column], extra user-FK columns] */
    private function groups(): array
    {
        return [
            ['ticket_sub_issues', 'sub_issue_id', 'ticket_sub_issue_external_work', [
                'external_vendor' => 'vendor', 'external_reason' => 'reason', 'external_work_scope' => 'work_scope',
                'external_shop_contact' => 'shop_contact', 'external_shop_address' => 'shop_address',
                'external_sent_by' => 'sent_by', 'external_contact_person' => 'contact_person',
                'external_estimated_cost' => 'estimated_cost', 'external_actual_cost' => 'actual_cost',
                'warranty_until' => 'warranty_until', 'external_sent_at' => 'sent_at', 'external_expected_return' => 'expected_return',
                'external_returned_at' => 'returned_at', 'external_return_notes' => 'return_notes',
                'external_handled_by' => 'handled_by', 'external_received_by' => 'received_by', 'external_tester_id' => 'tester_id',
            ]],
            ['ticket_sub_issues', 'sub_issue_id', 'ticket_sub_issue_part_reviews', [
                'part_missing' => 'part_missing', 'part_needed' => 'part_needed', 'cannibalization_status' => 'status',
                'cannibalization_rejection_reason' => 'rejection_reason', 'cannibalization_reviewed_by' => 'reviewed_by',
                'cannibalization_reviewed_at' => 'reviewed_at', 'cannibalization_issue_report_id' => 'issue_report_id',
            ]],
            ['vehicles', 'vehicle_id', 'vehicle_decommissions', [
                'decommission_status' => 'status', 'decommission_reason' => 'reason', 'decommissioned_by' => 'decommissioned_by',
                'decommissioned_at' => 'decommissioned_at', 'decommission_proposal_reason' => 'proposal_reason',
                'decommission_proposed_by' => 'proposed_by', 'decommission_proposed_at' => 'proposed_at',
                'decommission_decline_reason' => 'decline_reason', 'decommission_declined_at' => 'declined_at',
            ]],
            ['maintenance_tickets', 'ticket_id', 'ticket_custodian_reassignments', [
                'custodian_reassigned_at' => 'reassigned_at', 'custodian_reassign_reason' => 'reason', 'custodian_reassigned_by_name' => 'reassigned_by_name',
            ]],
        ];
    }

    public function up(): void
    {
        Schema::create('ticket_sub_issue_external_work', function (Blueprint $t) {
            $t->unsignedBigInteger('sub_issue_id')->primary();
            $t->string('vendor')->nullable();
            $t->string('reason')->nullable();
            $t->text('work_scope')->nullable();
            $t->string('shop_contact')->nullable();
            $t->string('shop_address')->nullable();
            $t->string('sent_by')->nullable();
            $t->string('contact_person')->nullable();
            $t->decimal('estimated_cost', 12, 2)->nullable();
            $t->decimal('actual_cost', 12, 2)->nullable();
            $t->date('warranty_until')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->date('expected_return')->nullable();
            $t->timestamp('returned_at')->nullable();
            $t->text('return_notes')->nullable();
            $t->unsignedBigInteger('handled_by')->nullable();
            $t->unsignedBigInteger('received_by')->nullable();
            $t->unsignedBigInteger('tester_id')->nullable();
            $t->foreign('sub_issue_id')->references('sub_issue_id')->on('ticket_sub_issues')->cascadeOnDelete();
            $t->foreign('handled_by')->references('id')->on('users')->nullOnDelete();
            $t->foreign('received_by')->references('id')->on('users')->nullOnDelete();
            $t->foreign('tester_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::create('ticket_sub_issue_part_reviews', function (Blueprint $t) {
            $t->unsignedBigInteger('sub_issue_id')->primary();
            $t->string('part_missing')->nullable();
            $t->string('part_needed')->nullable();
            $t->string('status')->nullable();
            $t->text('rejection_reason')->nullable();
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->unsignedBigInteger('issue_report_id')->nullable();
            $t->foreign('sub_issue_id')->references('sub_issue_id')->on('ticket_sub_issues')->cascadeOnDelete();
            $t->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            $t->foreign('issue_report_id')->references('issue_report_id')->on('vehicle_issue_reports')->nullOnDelete();
        });
        Schema::create('vehicle_decommissions', function (Blueprint $t) {
            $t->unsignedBigInteger('vehicle_id')->primary();
            $t->string('status', 20)->nullable();
            $t->text('reason')->nullable();
            $t->unsignedBigInteger('decommissioned_by')->nullable();
            $t->timestamp('decommissioned_at')->nullable();
            $t->text('proposal_reason')->nullable();
            $t->unsignedBigInteger('proposed_by')->nullable();
            $t->timestamp('proposed_at')->nullable();
            $t->text('decline_reason')->nullable();
            $t->timestamp('declined_at')->nullable();
            $t->foreign('vehicle_id')->references('vehicle_id')->on('vehicles')->cascadeOnDelete();
            $t->foreign('decommissioned_by')->references('id')->on('users')->nullOnDelete();
            $t->foreign('proposed_by')->references('id')->on('users')->nullOnDelete();
            $t->index('status');
        });
        Schema::create('ticket_custodian_reassignments', function (Blueprint $t) {
            $t->unsignedBigInteger('ticket_id')->primary();
            $t->timestamp('reassigned_at')->nullable();
            $t->text('reason')->nullable();
            $t->string('reassigned_by_name')->nullable();
            $t->foreign('ticket_id')->references('ticket_id')->on('maintenance_tickets')->cascadeOnDelete();
        });

        $userIds = DB::table('users')->pluck('id')->flip();
        $reportIds = DB::table('vehicle_issue_reports')->pluck('issue_report_id')->flip();
        foreach ($this->groups() as [$parent, $pk, $child, $map]) {
            foreach (DB::table($parent)->select(array_merge([$pk], array_keys($map)))->get() as $row) {
                $values = [];
                foreach ($map as $old => $new) {
                    $v = $row->{$old};
                    if ($v !== null && in_array($new, ['handled_by', 'received_by', 'tester_id', 'reviewed_by', 'decommissioned_by', 'proposed_by'], true) && ! isset($userIds[$v])) {
                        $v = null;
                    }
                    if ($v !== null && $new === 'issue_report_id' && ! isset($reportIds[$v])) {
                        $v = null;
                    }
                    if ($v !== null) {
                        $values[$new] = $v;
                    }
                }
                if ($values) {
                    DB::table($child)->insert([$pk => $row->{$pk}] + $values);
                }
            }
        }

        // The vehicle's decommission_status was indexed in the parent table; the index goes with the column.
        foreach ($this->groups() as [$parent, $pk, $child, $map]) {
            $columns = array_keys($map);
            if ($parent === 'vehicles') {
                $columns[] = 'decommission_proposed_by_name';
            }
            Schema::table($parent, function (Blueprint $t) use ($parent, $columns) {
                foreach ($columns as $column) {
                    if (Schema::hasColumn($parent, $column)) {
                        $this->dropIndexesOn($parent, $column);
                    }
                }
                $t->dropColumn(array_values(array_filter($columns, fn ($c) => Schema::hasColumn($parent, $c))));
            });
        }
    }

    private function dropIndexesOn(string $table, string $column): void
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (in_array($column, $index['columns'], true) && ! $index['primary']) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($index['name']));
            }
        }
        foreach (Schema::getForeignKeys($table) as $fk) {
            if (in_array($column, $fk['columns'], true)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropForeign($fk['name']));
            }
        }
    }

    public function down(): void
    {
        Schema::table('ticket_sub_issues', function (Blueprint $t) {
            $t->string('external_vendor')->nullable();
            $t->string('external_reason')->nullable();
            $t->text('external_work_scope')->nullable();
            $t->string('external_shop_contact')->nullable();
            $t->string('external_shop_address')->nullable();
            $t->string('external_sent_by')->nullable();
            $t->string('external_contact_person')->nullable();
            $t->decimal('external_estimated_cost', 12, 2)->nullable();
            $t->decimal('external_actual_cost', 12, 2)->nullable();
            $t->date('warranty_until')->nullable();
            $t->timestamp('external_sent_at')->nullable();
            $t->date('external_expected_return')->nullable();
            $t->timestamp('external_returned_at')->nullable();
            $t->text('external_return_notes')->nullable();
            $t->unsignedBigInteger('external_handled_by')->nullable();
            $t->unsignedBigInteger('external_received_by')->nullable();
            $t->unsignedBigInteger('external_tester_id')->nullable();
            $t->string('part_missing')->nullable();
            $t->string('part_needed')->nullable();
            $t->string('cannibalization_status')->nullable();
            $t->text('cannibalization_rejection_reason')->nullable();
            $t->unsignedBigInteger('cannibalization_reviewed_by')->nullable();
            $t->timestamp('cannibalization_reviewed_at')->nullable();
            $t->unsignedBigInteger('cannibalization_issue_report_id')->nullable();
        });
        Schema::table('vehicles', function (Blueprint $t) {
            $t->string('decommission_status', 20)->nullable();
            $t->text('decommission_reason')->nullable();
            $t->unsignedBigInteger('decommissioned_by')->nullable();
            $t->timestamp('decommissioned_at')->nullable();
            $t->text('decommission_proposal_reason')->nullable();
            $t->unsignedBigInteger('decommission_proposed_by')->nullable();
            $t->string('decommission_proposed_by_name')->nullable();
            $t->timestamp('decommission_proposed_at')->nullable();
            $t->text('decommission_decline_reason')->nullable();
            $t->timestamp('decommission_declined_at')->nullable();
        });
        Schema::table('maintenance_tickets', function (Blueprint $t) {
            $t->timestamp('custodian_reassigned_at')->nullable();
            $t->text('custodian_reassign_reason')->nullable();
            $t->string('custodian_reassigned_by_name')->nullable();
        });
        foreach ($this->groups() as [$parent, $pk, $child, $map]) {
            foreach (DB::table($child)->get() as $row) {
                $values = [];
                foreach ($map as $old => $new) {
                    $values[$old] = $row->{$new};
                }
                DB::table($parent)->where($pk, $row->{$pk})->update($values);
            }
        }
        foreach (['ticket_custodian_reassignments', 'vehicle_decommissions', 'ticket_sub_issue_part_reviews', 'ticket_sub_issue_external_work'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
