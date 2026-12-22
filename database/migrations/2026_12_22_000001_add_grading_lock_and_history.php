<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * QA feedback, December 2026:
 *  - a grade can be changed for one hour after the carcass is first graded; after that only an
 *    approver or IT can reopen it, for one more hour (first_graded_at, reopened_until);
 *  - every grade, regrade and reopening is kept (qa_grading_history), shown in a "Graded by" column;
 *  - a condemned carcass records whether the animal was dead before slaughter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qa_grading', function (Blueprint $table) {
            if (! Schema::hasColumn('qa_grading', 'first_graded_at')) {
                $table->dateTime('first_graded_at')->nullable();
            }
            if (! Schema::hasColumn('qa_grading', 'reopened_until')) {
                $table->dateTime('reopened_until')->nullable();
            }
            if (! Schema::hasColumn('qa_grading', 'dead_before_slaughter')) {
                $table->boolean('dead_before_slaughter')->nullable();
            }
        });

        // Carcasses graded before this change: their last save is the best time we have.
        DB::table('qa_grading')->whereNotNull('graded_by')->whereNull('first_graded_at')
            ->update(['first_graded_at' => DB::raw('updated_at')]);

        if (! Schema::hasTable('qa_grading_history')) {
            Schema::create('qa_grading_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('qa_grading_id')->index();
                $table->string('action', 20); // graded, regraded, reopened
                $table->smallInteger('qa_classification')->nullable();
                $table->string('classification_code', 20)->nullable();
                $table->string('dentition', 50)->nullable();
                $table->string('fat_cover', 50)->nullable();
                $table->string('fat_color', 50)->nullable();
                $table->string('meat_color', 50)->nullable();
                $table->string('bruising', 50)->nullable();
                $table->string('muscle_conformation', 50)->nullable();
                $table->boolean('dead_before_slaughter')->nullable();
                $table->string('narration', 255)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->dateTime('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_grading_history');
        Schema::table('qa_grading', function (Blueprint $table) {
            foreach (['first_graded_at', 'reopened_until', 'dead_before_slaughter'] as $column) {
                if (Schema::hasColumn('qa_grading', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
