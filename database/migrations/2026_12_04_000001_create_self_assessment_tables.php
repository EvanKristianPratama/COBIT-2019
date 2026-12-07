<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('trs_self_assessment_assignments')) {
            Schema::create('trs_self_assessment_assignments', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('eval_id');
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 30)->default('assigned');
                $table->text('assessor_note')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();

                $table->foreign('eval_id', 'sa_assignment_eval_fk')
                    ->references('eval_id')
                    ->on('mst_eval')
                    ->cascadeOnDelete();

                $table->unique(['eval_id', 'user_id'], 'sa_assignment_eval_user_unique');
                $table->index(['user_id', 'status'], 'sa_assignment_user_status_idx');
            });
        }

        if (! Schema::hasTable('trs_self_assessment_gamos')) {
            Schema::create('trs_self_assessment_gamos', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('assignment_id');
                $table->string('objective_id', 255);
                $table->timestamps();

                $table->foreign('assignment_id', 'sa_gamo_assignment_fk')
                    ->references('id')
                    ->on('trs_self_assessment_assignments')
                    ->cascadeOnDelete();

                $table->unique(['assignment_id', 'objective_id'], 'sa_gamo_assignment_obj_unique');
                $table->index('objective_id', 'sa_gamo_objective_idx');
            });
        }

        if (! Schema::hasTable('trs_self_assessment_entries')) {
            Schema::create('trs_self_assessment_entries', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('assignment_id');
                $table->unsignedBigInteger('eval_id');
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('activity_id');
                $table->enum('level_achieved', ['N', 'P', 'L', 'F'])->nullable();
                $table->text('evidence')->nullable();
                $table->json('evidence_names')->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('adopted_at')->nullable();
                $table->foreignId('adopted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->foreign('assignment_id', 'sa_entry_assignment_fk')
                    ->references('id')
                    ->on('trs_self_assessment_assignments')
                    ->cascadeOnDelete();
                $table->foreign('eval_id', 'sa_entry_eval_fk')
                    ->references('eval_id')
                    ->on('mst_eval')
                    ->cascadeOnDelete();
                $table->foreign('activity_id', 'sa_entry_activity_fk')
                    ->references('activity_id')
                    ->on('mst_activities')
                    ->cascadeOnDelete();

                $table->unique(['assignment_id', 'activity_id'], 'sa_entry_assignment_activity_unique');
                $table->index(['eval_id', 'user_id'], 'sa_entry_eval_user_idx');
            });
        }

        if (Schema::hasTable('mst_evidence') && ! Schema::hasColumn('mst_evidence', 'created_by')) {
            Schema::table('mst_evidence', function (Blueprint $table): void {
                $table->foreignId('created_by')
                    ->nullable()
                    ->after('organization_id')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mst_evidence') && Schema::hasColumn('mst_evidence', 'created_by')) {
            Schema::table('mst_evidence', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('created_by');
            });
        }

        Schema::dropIfExists('trs_self_assessment_entries');
        Schema::dropIfExists('trs_self_assessment_gamos');
        Schema::dropIfExists('trs_self_assessment_assignments');
    }
};
