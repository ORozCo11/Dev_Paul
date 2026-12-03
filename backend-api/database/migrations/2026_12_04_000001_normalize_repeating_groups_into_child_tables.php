<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * First and fourth normal form. Seven JSON columns held repeating groups (lists of mechanics,
 * hub aliases, evidence links, checklist items, decision events, custom field values, dropdown
 * options). Each becomes its own table keyed to its parent, so every column holds one atomic value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_sub_issue_prior_mechanics', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sub_issue_id');
            $t->unsignedBigInteger('mechanic_id');
            $t->timestamp('created_at')->nullable();
            $t->foreign('sub_issue_id')->references('sub_issue_id')->on('ticket_sub_issues')->cascadeOnDelete();
            $t->foreign('mechanic_id')->references('id')->on('users')->cascadeOnDelete();
            $t->unique(['sub_issue_id', 'mechanic_id']);
        });
        Schema::create('vehicle_hub_aliases', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('hub_id');
            $t->string('alias');
            $t->foreign('hub_id')->references('hub_id')->on('vehicle_hubs')->cascadeOnDelete();
            $t->unique(['hub_id', 'alias']);
        });
        Schema::create('cannibalization_evidence', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('cannibalization_id');
            $t->text('url');
            $t->foreign('cannibalization_id')->references('cannibalization_id')->on('cannibalization_records')->cascadeOnDelete();
        });
        Schema::create('readiness_check_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('readiness_check_id');
            $t->string('item');
            $t->boolean('passed')->default(true);
            $t->foreign('readiness_check_id')->references('readiness_check_id')->on('vehicle_readiness_checks')->cascadeOnDelete();
        });
        Schema::create('ticket_decisions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ticket_id');
            $t->string('event');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->dateTime('decided_at');
            $t->foreign('ticket_id')->references('ticket_id')->on('maintenance_tickets')->cascadeOnDelete();
            $t->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::create('ticket_decision_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('decision_id');
            $t->string('detail_key');
            $t->text('detail_value')->nullable();
            $t->foreign('decision_id')->references('id')->on('ticket_decisions')->cascadeOnDelete();
        });
        Schema::create('vehicle_custom_values', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('vehicle_id');
            $t->string('field_key');
            $t->string('field_value', 255)->nullable();
            $t->foreign('vehicle_id')->references('vehicle_id')->on('vehicles')->cascadeOnDelete();
            $t->unique(['vehicle_id', 'field_key']);
        });
        Schema::create('vehicle_type_field_options', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('field_id');
            $t->string('option_value', 100);
            $t->foreign('field_id')->references('field_id')->on('vehicle_type_fields')->cascadeOnDelete();
        });

        $json = fn ($v) => is_string($v) ? (json_decode($v, true) ?: []) : (array) $v;

        foreach (DB::table('ticket_sub_issues')->whereNotNull('prior_mechanic_ids')->get(['sub_issue_id', 'prior_mechanic_ids']) as $r) {
            foreach (array_unique(array_filter($json($r->prior_mechanic_ids))) as $id) {
                if (DB::table('users')->where('id', $id)->exists()) {
                    DB::table('ticket_sub_issue_prior_mechanics')->insert(['sub_issue_id' => $r->sub_issue_id, 'mechanic_id' => $id]);
                }
            }
        }
        foreach (DB::table('vehicle_hubs')->whereNotNull('match_names')->get(['hub_id', 'match_names']) as $r) {
            foreach (array_unique($json($r->match_names)) as $alias) {
                DB::table('vehicle_hub_aliases')->insert(['hub_id' => $r->hub_id, 'alias' => (string) $alias]);
            }
        }
        foreach (DB::table('cannibalization_records')->whereNotNull('evidence_urls')->get(['cannibalization_id', 'evidence_urls']) as $r) {
            foreach ($json($r->evidence_urls) as $url) {
                DB::table('cannibalization_evidence')->insert(['cannibalization_id' => $r->cannibalization_id, 'url' => (string) $url]);
            }
        }
        foreach (DB::table('vehicle_readiness_checks')->whereNotNull('checklist')->get(['readiness_check_id', 'checklist']) as $r) {
            foreach ($json($r->checklist) as $item) {
                DB::table('readiness_check_items')->insert(['readiness_check_id' => $r->readiness_check_id, 'item' => (string) ($item['item'] ?? ''), 'passed' => (bool) ($item['passed'] ?? false)]);
            }
        }
        foreach (DB::table('maintenance_tickets')->whereNotNull('decision_history')->get(['ticket_id', 'decision_history']) as $r) {
            foreach ($json($r->decision_history) as $e) {
                $uid = isset($e['user_id']) && DB::table('users')->where('id', $e['user_id'])->exists() ? $e['user_id'] : null;
                $id = DB::table('ticket_decisions')->insertGetId(['ticket_id' => $r->ticket_id, 'event' => (string) ($e['event'] ?? ''), 'user_id' => $uid, 'decided_at' => date('Y-m-d H:i:s', strtotime($e['at'] ?? 'now'))]);
                foreach ((array) ($e['details'] ?? []) as $k => $v) {
                    DB::table('ticket_decision_details')->insert(['decision_id' => $id, 'detail_key' => (string) $k, 'detail_value' => json_encode($v)]);
                }
            }
        }
        foreach (DB::table('vehicles')->whereNotNull('custom_values')->get(['vehicle_id', 'custom_values']) as $r) {
            foreach ($json($r->custom_values) as $k => $v) {
                if ($v !== null) {
                    DB::table('vehicle_custom_values')->insert(['vehicle_id' => $r->vehicle_id, 'field_key' => (string) $k, 'field_value' => (string) $v]);
                }
            }
        }
        foreach (DB::table('vehicle_type_fields')->whereNotNull('options')->get(['field_id', 'options']) as $r) {
            foreach ($json($r->options) as $opt) {
                DB::table('vehicle_type_field_options')->insert(['field_id' => $r->field_id, 'option_value' => (string) $opt]);
            }
        }

        Schema::table('ticket_sub_issues', fn (Blueprint $t) => $t->dropColumn('prior_mechanic_ids'));
        Schema::table('vehicle_hubs', fn (Blueprint $t) => $t->dropColumn('match_names'));
        Schema::table('cannibalization_records', fn (Blueprint $t) => $t->dropColumn('evidence_urls'));
        Schema::table('vehicle_readiness_checks', fn (Blueprint $t) => $t->dropColumn('checklist'));
        Schema::table('maintenance_tickets', fn (Blueprint $t) => $t->dropColumn('decision_history'));
        Schema::table('vehicles', fn (Blueprint $t) => $t->dropColumn('custom_values'));
        Schema::table('vehicle_type_fields', fn (Blueprint $t) => $t->dropColumn('options'));
    }

    public function down(): void
    {
        Schema::table('ticket_sub_issues', fn (Blueprint $t) => $t->json('prior_mechanic_ids')->nullable());
        Schema::table('vehicle_hubs', fn (Blueprint $t) => $t->json('match_names')->nullable());
        Schema::table('cannibalization_records', fn (Blueprint $t) => $t->json('evidence_urls')->nullable());
        Schema::table('vehicle_readiness_checks', fn (Blueprint $t) => $t->json('checklist')->nullable());
        Schema::table('maintenance_tickets', fn (Blueprint $t) => $t->json('decision_history')->nullable());
        Schema::table('vehicles', fn (Blueprint $t) => $t->json('custom_values')->nullable());
        Schema::table('vehicle_type_fields', fn (Blueprint $t) => $t->json('options')->nullable());

        $append = function (string $table, string $pk, $id, string $col, callable $change) {
            $cur = json_decode(DB::table($table)->where($pk, $id)->value($col) ?? 'null', true) ?? [];
            DB::table($table)->where($pk, $id)->update([$col => json_encode($change($cur))]);
        };
        foreach (DB::table('ticket_sub_issue_prior_mechanics')->get() as $r) {
            $append('ticket_sub_issues', 'sub_issue_id', $r->sub_issue_id, 'prior_mechanic_ids', fn ($c) => [...$c, $r->mechanic_id]);
        }
        foreach (DB::table('vehicle_hub_aliases')->get() as $r) {
            $append('vehicle_hubs', 'hub_id', $r->hub_id, 'match_names', fn ($c) => [...$c, $r->alias]);
        }
        foreach (DB::table('cannibalization_evidence')->get() as $r) {
            $append('cannibalization_records', 'cannibalization_id', $r->cannibalization_id, 'evidence_urls', fn ($c) => [...$c, $r->url]);
        }
        foreach (DB::table('readiness_check_items')->get() as $r) {
            $append('vehicle_readiness_checks', 'readiness_check_id', $r->readiness_check_id, 'checklist', fn ($c) => [...$c, ['item' => $r->item, 'passed' => (bool) $r->passed]]);
        }
        foreach (DB::table('vehicle_custom_values')->get() as $r) {
            $append('vehicles', 'vehicle_id', $r->vehicle_id, 'custom_values', fn ($c) => $c + [$r->field_key => $r->field_value]);
        }
        foreach (DB::table('vehicle_type_field_options')->get() as $r) {
            $append('vehicle_type_fields', 'field_id', $r->field_id, 'options', fn ($c) => [...$c, $r->option_value]);
        }
        foreach (DB::table('ticket_decisions')->get() as $d) {
            $details = DB::table('ticket_decision_details')->where('decision_id', $d->id)->pluck('detail_value', 'detail_key')->map(fn ($v) => json_decode($v, true))->all();
            $append('maintenance_tickets', 'ticket_id', $d->ticket_id, 'decision_history', fn ($c) => [...$c, ['event' => $d->event, 'user_id' => $d->user_id, 'at' => date('c', strtotime($d->decided_at)), 'details' => $details]]);
        }

        foreach (['ticket_decision_details', 'ticket_decisions', 'readiness_check_items', 'cannibalization_evidence', 'vehicle_hub_aliases', 'ticket_sub_issue_prior_mechanics', 'vehicle_custom_values', 'vehicle_type_field_options'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
