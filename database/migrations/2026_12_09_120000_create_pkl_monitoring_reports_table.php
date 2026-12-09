<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pkl_monitoring_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('dudi_id')->constrained('dudis')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->date('date');
            $table->string('stage', 40);
            $table->text('notes');
            $table->string('activity_photo')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'dudi_id', 'date'], 'pkl_mon_teacher_dudi_date_idx');
            $table->index(['dudi_id', 'stage'], 'pkl_mon_dudi_stage_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pkl_monitoring_reports');
    }
};
