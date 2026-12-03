<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * First / fourth normal form for the repair line: four JSON columns of ticket_sub_issues
 * (functional test checklist, photo attachments, work history, earlier external-shop cycles)
 * become child tables with one atomic value per column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_sub_issue_functional_tests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sub_issue_id');
            $t->string('item');
            $t->boolean('passed')->default(false);
            $t->foreign('sub_issue_id')->references('sub_issue_id')->on('ticket_sub_issues')->cascadeOnDelete();
        });
        Schema::create('ticket_sub_issue_attachments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sub_issue_id');
            $t->text('url');
            $t->string('name')->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->string('added_by')->nullable();
            $t->string('added_at', 40)->nullable();
            $t->foreign('sub_issue_id')->references('sub_issue_id')->on('ticket_sub_issues')->cascadeOnDelete();
        });
        Schema::create('ticket_sub_issue_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sub_issue_id');
            $t->string('event');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->dateTime('occurred_at');
            $t->foreign('sub_issue_id')->references('sub_issue_id')->on('ticket_sub_issues')->cascadeOnDelete();
            $t->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::create('ticket_sub_issue_event_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('event_id');
            $t->string('detail_key');
            $t->text('detail_value')->nullable();
            $t->foreign('event_id')->references('id')->on('ticket_sub_issue_events')->cascadeOnDelete();
        });
        Schema::create('ticket_sub_issue_external_cycles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sub_issue_id');
            $t->string('vendor')->nullable();
            $t->string('reason')->nullable();
            $t->text('work_scope')->nullable();
            $t->string('sent_at', 40)->nullable();
            $t->string('returned_at', 40)->nullable();
            $t->text('return_notes')->nullable();
            $t->decimal('actual_cost', 12, 2)->nullable();
            $t->unsignedBigInteger('handled_by')->nullable();
            $t->unsignedBigInteger('received_by')->nullable();
            $t->string('warranty_until', 40)->nullable();
            $t->text('verification_notes')->nullable();
            $t->foreign('sub_issue_id')->references('sub_issue_id')->on('ticket_sub_issues')->cascadeOnDelete();
        });

        $json = fn ($v) => is_string($v) ? (json_decode($v, true) ?: []) : (array) $v;
        $users = DB::table('users')->pluck('id')->flip();
        $when = fn ($v) => date('Y-m-d H:i:s', strtotime($v ?? 'now'));

        foreach (DB::table('ticket_sub_issues')->get(['sub_issue_id', 'functional_test', 'attachment_files', 'work_history', 'external_cycles']) as $r) {
            foreach ($json($r->functional_test) as $i) {
                DB::table('ticket_sub_issue_functional_tests')->insert(['sub_issue_id' => $r->sub_issue_id, 'item' => (string) ($i['item'] ?? ''), 'passed' => (bool) ($i['passed'] ?? false)]);
            }
            foreach ($json($r->attachment_files) as $a) {
                DB::table('ticket_sub_issue_attachments')->insert(['sub_issue_id' => $r->sub_issue_id, 'url' => (string) ($a['url'] ?? ''), 'name' => $a['name'] ?? null, 'size' => $a['size'] ?? null, 'added_by' => $a['added_by'] ?? null, 'added_at' => $a['added_at'] ?? null]);
            }
            foreach ($json($r->work_history) as $e) {
                $uid = isset($e['user_id'], $users[$e['user_id']]) ? $e['user_id'] : null;
                $id = DB::table('ticket_sub_issue_events')->insertGetId(['sub_issue_id' => $r->sub_issue_id, 'event' => (string) ($e['event'] ?? ''), 'user_id' => $uid, 'occurred_at' => $when($e['at'] ?? null)]);
                foreach ((array) ($e['details'] ?? []) as $k => $v) {
                    DB::table('ticket_sub_issue_event_details')->insert(['event_id' => $id, 'detail_key' => (string) $k, 'detail_value' => json_encode($v)]);
                }
            }
            foreach ($json($r->external_cycles) as $c) {
                DB::table('ticket_sub_issue_external_cycles')->insert([
                    'sub_issue_id' => $r->sub_issue_id, 'vendor' => $c['external_vendor'] ?? null, 'reason' => $c['external_reason'] ?? null,
                    'work_scope' => $c['external_work_scope'] ?? null, 'sent_at' => $c['external_sent_at'] ?? null, 'returned_at' => $c['external_returned_at'] ?? null,
                    'return_notes' => $c['external_return_notes'] ?? null, 'actual_cost' => $c['external_actual_cost'] ?? null,
                    'handled_by' => isset($c['external_handled_by'], $users[$c['external_handled_by']]) ? $c['external_handled_by'] : null,
                    'received_by' => isset($c['external_received_by'], $users[$c['external_received_by']]) ? $c['external_received_by'] : null,
                    'warranty_until' => $c['warranty_until'] ?? null, 'verification_notes' => $c['verification_notes'] ?? null,
                ]);
            }
        }

        Schema::table('ticket_sub_issues', fn (Blueprint $t) => $t->dropColumn(['functional_test', 'attachment_files', 'work_history', 'external_cycles']));
    }

    public function down(): void
    {
        Schema::table('ticket_sub_issues', function (Blueprint $t) {
            $t->json('functional_test')->nullable();
            $t->json('attachment_files')->nullable();
            $t->json('work_history')->nullable();
            $t->json('external_cycles')->nullable();
        });
        $append = function ($id, string $col, callable $change) {
            $cur = json_decode(DB::table('ticket_sub_issues')->where('sub_issue_id', $id)->value($col) ?? 'null', true) ?? [];
            DB::table('ticket_sub_issues')->where('sub_issue_id', $id)->update([$col => json_encode($change($cur))]);
        };
        foreach (DB::table('ticket_sub_issue_functional_tests')->get() as $r) {
            $append($r->sub_issue_id, 'functional_test', fn ($c) => [...$c, ['item' => $r->item, 'passed' => (bool) $r->passed]]);
        }
        foreach (DB::table('ticket_sub_issue_attachments')->get() as $r) {
            $append($r->sub_issue_id, 'attachment_files', fn ($c) => [...$c, ['url' => $r->url, 'name' => $r->name, 'size' => $r->size, 'added_by' => $r->added_by, 'added_at' => $r->added_at]]);
        }
        foreach (DB::table('ticket_sub_issue_events')->get() as $e) {
            $details = DB::table('ticket_sub_issue_event_details')->where('event_id', $e->id)->pluck('detail_value', 'detail_key')->map(fn ($v) => json_decode($v, true))->all();
            $name = $e->user_id ? DB::table('users')->where('id', $e->user_id)->value('name') : null;
            $append($e->sub_issue_id, 'work_history', fn ($c) => [...$c, ['event' => $e->event, 'user_id' => $e->user_id, 'name' => $name, 'at' => date('c', strtotime($e->occurred_at)), 'details' => $details]]);
        }
        foreach (DB::table('ticket_sub_issue_external_cycles')->get() as $r) {
            $append($r->sub_issue_id, 'external_cycles', fn ($c) => [...$c, ['external_vendor' => $r->vendor, 'external_reason' => $r->reason, 'external_work_scope' => $r->work_scope, 'external_sent_at' => $r->sent_at, 'external_returned_at' => $r->returned_at, 'external_return_notes' => $r->return_notes, 'external_actual_cost' => $r->actual_cost, 'external_handled_by' => $r->handled_by, 'external_received_by' => $r->received_by, 'warranty_until' => $r->warranty_until, 'verification_notes' => $r->verification_notes]]);
        }
        foreach (['ticket_sub_issue_external_cycles', 'ticket_sub_issue_event_details', 'ticket_sub_issue_events', 'ticket_sub_issue_attachments', 'ticket_sub_issue_functional_tests'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
