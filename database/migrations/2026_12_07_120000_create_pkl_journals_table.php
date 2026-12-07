<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pkl_journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('academic_event_id')->nullable()->constrained('academic_events')->nullOnDelete();
            $table->date('date');
            $table->enum('status', ['Hadir', 'Sakit', 'Izin'])->default('Hadir');
            $table->string('workplace_name', 150)->nullable();
            $table->text('activity_description');
            $table->string('activity_photo')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'date']);
            $table->index(['date', 'classroom_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pkl_journals');
    }
};
