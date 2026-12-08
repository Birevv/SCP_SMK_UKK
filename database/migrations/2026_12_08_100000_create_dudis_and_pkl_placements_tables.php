<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dudis', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->nullable()->unique();
            $table->string('name', 150)->unique();
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('contact_person', 120)->nullable();
            $table->foreignId('industry_mentor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pkl_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('dudi_id')->constrained('dudis')->restrictOnDelete();
            $table->foreignId('supervisor_teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->enum('status', ['Aktif', 'Selesai', 'Dibatalkan'])->default('Aktif');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'status']);
            $table->index(['supervisor_teacher_id', 'status']);
            $table->index(['dudi_id', 'status']);
        });

        Schema::table('pkl_journals', function (Blueprint $table) {
            $table->foreignId('dudi_id')->nullable()->after('academic_event_id')->constrained('dudis')->nullOnDelete();
            $table->foreignId('pkl_placement_id')->nullable()->after('dudi_id')->constrained('pkl_placements')->nullOnDelete();

            $table->index('dudi_id');
            $table->index('pkl_placement_id');
        });
    }

    public function down(): void
    {
        Schema::table('pkl_journals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pkl_placement_id');
            $table->dropConstrainedForeignId('dudi_id');
        });

        Schema::dropIfExists('pkl_placements');
        Schema::dropIfExists('dudis');
    }
};
