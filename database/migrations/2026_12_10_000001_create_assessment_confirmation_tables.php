<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mst_eval')) {
            Schema::table('mst_eval', function (Blueprint $table): void {
                if (! Schema::hasColumn('mst_eval', 'confirmation_status')) {
                    $table->string('confirmation_status', 32)
                        ->default('none')
                        ->after('status');
                }

                if (! Schema::hasColumn('mst_eval', 'final_confirmed_at')) {
                    $table->timestamp('final_confirmed_at')
                        ->nullable()
                        ->after('confirmation_status');
                }
            });
        }

        if (! Schema::hasTable('trs_assessment_confirmations')) {
            Schema::create('trs_assessment_confirmations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('eval_id');
                $table->unsignedBigInteger('assignment_id')->nullable();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('activity_id');
                $table->string('status', 24)->default('pending');
                $table->enum('confirmed_level', ['N', 'P', 'L', 'F'])->nullable();
                $table->string('assessor_snapshot_hash', 64)->nullable();
                $table->text('objection_note')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamps();

                $table->foreign('eval_id', 'confirm_eval_fk')
                    ->references('eval_id')
                    ->on('mst_eval')
                    ->cascadeOnDelete();
                $table->foreign('assignment_id', 'confirm_assignment_fk')
                    ->references('id')
                    ->on('trs_self_assessment_assignments')
                    ->nullOnDelete();
                $table->foreign('activity_id', 'confirm_activity_fk')
                    ->references('activity_id')
                    ->on('mst_activities')
                    ->cascadeOnDelete();

                $table->unique(['eval_id', 'user_id', 'activity_id'], 'confirm_eval_user_activity_unique');
                $table->index(['eval_id', 'status'], 'confirm_eval_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trs_assessment_confirmations');

        if (Schema::hasTable('mst_eval')) {
            Schema::table('mst_eval', function (Blueprint $table): void {
                if (Schema::hasColumn('mst_eval', 'final_confirmed_at')) {
                    $table->dropColumn('final_confirmed_at');
                }

                if (Schema::hasColumn('mst_eval', 'confirmation_status')) {
                    $table->dropColumn('confirmation_status');
                }
            });
        }
    }
};
